<?php
require_once '../config/database.php';
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'parent') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$idEcheance = $data['idEcheance'] ?? 0;
$modePaiement = $data['modePaiement'] ?? 'carte';

if (!$idEcheance) {
    echo json_encode(['success' => false, 'message' => 'ID échéance manquant']);
    exit;
}

// Vérification supplémentaire : Montant minimum
// Bien que vérifié en frontend, on sécurise l'API aussi
// Note : ici on traite une échéance existante, donc le montant est déjà fixé,
// mais c'est ici qu'on validerait si c'était un montant libre.

try {
    $pdo->beginTransaction();
    
    // Vérifier que l'échéance appartient bien à ce parent et est en attente
    $stmt = $pdo->prepare("
        SELECT e.*, d.idDemande, el.prenom as enfant_prenom, el.nom as enfant_nom,
               c.nom as classe_nom
        FROM echeances_paiement e
        JOIN demandeInscription d ON e.idDemande = d.idDemande
        JOIN eleve el ON d.idEleve = el.idEleve
        LEFT JOIN classe c ON el.idClasse = c.idClasse
        WHERE e.idEcheance = ? AND d.idParent = ? AND e.statut = 'en_attente'
    ");
    $stmt->execute([$idEcheance, $_SESSION['user_id']]);
    $echeance = $stmt->fetch();
    
    if (!$echeance) {
        echo json_encode(['success' => false, 'message' => 'Échéance non trouvée ou déjà payée']);
        exit;
    }
    
    // Simuler un délai de traitement (1 seconde)
    sleep(1);
    
    // Générer une référence unique
    $reference = 'PAIEMENT-' . date('Ymd') . '-' . strtoupper(uniqid());
    
    // Marquer l'échéance comme payée
    $stmt = $pdo->prepare("
        UPDATE echeances_paiement 
        SET statut = 'paye', 
            date_paiement = NOW(),
            reference_paiement = ?,
            mode_paiement = ?
        WHERE idEcheance = ?
    ");
    $stmt->execute([$reference, $modePaiement, $idEcheance]);
    
    // Enregistrer la transaction dans la table `paiements` pour l'historique
    $details = "Paiement de la tranche {$echeance['numero_tranche']} pour {$echeance['enfant_prenom']} {$echeance['enfant_nom']}";
    $stmt = $pdo->prepare("
        INSERT INTO paiements (idParent, idEleve, montant, date_paiement, type_paiement, numero_tranche, reference, mode_paiement, statut, details)
        VALUES (?, ?, ?, NOW(), 'tranche', ?, ?, ?, 'valide', ?)
    ");
    $stmt->execute([
        $_SESSION['user_id'],
        $echeance['idEleve'],
        $echeance['montant'],
        $echeance['numero_tranche'],
        $reference,
        $modePaiement,
        $details
    ]);
    $idPaiement = $pdo->lastInsertId();

    // Vérifier si toutes les échéances de cette demande sont payées
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM echeances_paiement 
        WHERE idDemande = ? AND statut != 'paye'
    ");
    $stmt->execute([$echeance['idDemande']]);
    $reste = $stmt->fetchColumn();
    
    if ($reste == 0) {
        // Toutes les tranches sont payées
        $pdo->prepare("UPDATE demandeInscription SET paiement_complet = 1 WHERE idDemande = ?")
            ->execute([$echeance['idDemande']]);
        
        // Notification de paiement complet
        $pdo->prepare("
            INSERT INTO notification (idDestinataire, message, type, dateEnvoi)
            VALUES (?, CONCAT('Tous les paiements pour ', ?, ' ', ?, ' sont terminés'), 'paiement', NOW())
        ")->execute([$_SESSION['user_id'], $echeance['enfant_prenom'], $echeance['enfant_nom']]);
    }
    
    // Notification de paiement réussi
    // On insère bien dans la table notification avec le type 'paiement'
    $pdo->prepare("
        INSERT INTO notification (idDestinataire, message, type, dateEnvoi)
        VALUES (?, CONCAT('Paiement de ', FORMAT(?, 0), ' FCFA pour ', ?, ' ', ?, ' réussi - Réf: ', ?), 'paiement', NOW())
    ")->execute([$_SESSION['user_id'], $echeance['montant'], $echeance['enfant_prenom'], $echeance['enfant_nom'], $reference]);

    // Notifier la scolarité
    $messageScolarite = "Nouveau paiement de " . number_format($echeance['montant'], 0, ',', ' ') . " FCFA reçu pour " . $echeance['enfant_prenom'] . " " . $echeance['enfant_nom'] . ".";
    $stmt = $pdo->prepare("
        INSERT INTO notification (idDestinataire, message, type, dateEnvoi)
        SELECT u.idUtilisateur, ?, 'paiement', NOW()
        FROM utilisateur u
        WHERE u.type_utilisateur = 'scolarite' LIMIT 1
    ");
    $stmt->execute([$messageScolarite]);
    
    $pdo->commit();
    
    echo json_encode([
        'success' => true, 
        'message' => '✅ Paiement effectué avec succès !',
        'idPaiement' => $idPaiement,
        'reference' => $reference,
        'montant' => $echeance['montant'],
        'enfant' => $echeance['enfant_prenom'] . ' ' . $echeance['enfant_nom'],
        'date' => date('d/m/Y H:i')
    ]);
    
} catch (Exception $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Erreur: ' . $e->getMessage()]);
}
?>