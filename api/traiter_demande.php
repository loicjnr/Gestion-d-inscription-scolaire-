<?php
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'directeur') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$action = $data['action'] ?? '';

try {
    $pdo->beginTransaction();
    
    if ($action === 'approuver_tout') {
        // Approuver toutes les demandes en attente
        $stmt = $pdo->query("SELECT idDemande, idEleve FROM demandeInscription WHERE statut = 'acceptee'");
        $demandes = $stmt->fetchAll();
        
        foreach ($demandes as $demande) {
            // Mettre à jour la demande
            $update = $pdo->prepare("UPDATE demandeInscription SET statut = 'inscrit' WHERE idDemande = ?");
            $update->execute([$demande['idDemande']]);
            
            // Incrémenter la classe
            $updateClasse = $pdo->prepare("
                UPDATE classe c 
                JOIN eleve e ON c.idClasse = e.idClasse 
                SET c.nbElevesInscrits = c.nbElevesInscrits + 1,
                    c.estComplete = (c.nbElevesInscrits + 1 >= c.capaciteMax)
                WHERE e.idEleve = ?
            ");
            $updateClasse->execute([$demande['idEleve']]);
        }
        
        $pdo->commit();
        echo json_encode(['success' => true, 'message' => count($demandes) . ' demandes approuvées']);
        exit;
    }
    
    $idDemande = $data['idDemande'] ?? null;
    if (!$idDemande) {
        echo json_encode(['success' => false, 'message' => 'ID demande manquant']);
        exit;
    }
    
    if ($action === 'approuver') {
        // Récupérer l'ID de l'élève
        $stmt = $pdo->prepare("SELECT idEleve FROM demandeInscription WHERE idDemande = ?");
        $stmt->execute([$idDemande]);
        $idEleve = $stmt->fetchColumn();
        
        if (!$idEleve) {
            throw new Exception('Demande non trouvée');
        }
        
        // Mettre à jour la demande
        $stmt = $pdo->prepare("UPDATE demandeInscription SET statut = 'inscrit' WHERE idDemande = ?");
        $stmt->execute([$idDemande]);
        
        // Incrémenter le compteur de la classe
        $stmt = $pdo->prepare("
            UPDATE classe c 
            JOIN eleve e ON c.idClasse = e.idClasse 
            SET c.nbElevesInscrits = c.nbElevesInscrits + 1,
                c.estComplete = (c.nbElevesInscrits + 1 >= c.capaciteMax)
            WHERE e.idEleve = ?
        ");
        $stmt->execute([$idEleve]);
        
    } else if ($action === 'refuser') {
        $motif = $data['motif'] ?? '';
        if (empty($motif)) {
            echo json_encode(['success' => false, 'message' => 'Motif de refus requis']);
            exit;
        }
        
        $stmt = $pdo->prepare("UPDATE demandeInscription SET statut = 'refusee', commentaire = ? WHERE idDemande = ?");
        $stmt->execute([$motif, $idDemande]);
        
        // Optionnel: Envoyer un email
        if (!empty($data['notifier'])) {
            // Logique d'envoi d'email à implémenter
        }
    }
    
    $pdo->commit();
    echo json_encode(['success' => true]);
    
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>