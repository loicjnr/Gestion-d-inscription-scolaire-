<?php
require_once '../config/database.php';
header('Content-Type: application/json');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        // Récupérer les demandes selon le type d'utilisateur
        $type = getUserType();
        $userId = $_SESSION['user_id'];
        
        try {
            if ($type === 'parent') {
                $stmt = $pdo->prepare("
                    SELECT d.*, e.nom as enfant_nom, e.prenom as enfant_prenom, 
                           e.dateNaissance, e.sexe, e.niveauScolaire, c.nom as classe_nom
                    FROM demandeInscription d
                    JOIN eleve e ON d.idEleve = e.idEleve
                    LEFT JOIN classe c ON e.idClasse = c.idClasse
                    WHERE d.idParent = ? AND d.anneeScolaire = '2024-2025'
                    ORDER BY d.dateSoumission DESC
                ");
                $stmt->execute([$userId]);
            } else if ($type === 'scolarite' || $type === 'directeur') {
                $statut = $_GET['statut'] ?? null;
                $sql = "
                    SELECT d.*, e.nom as enfant_nom, e.prenom as enfant_prenom, 
                           e.dateNaissance, p.nom as parent_nom, p.prenom as parent_prenom,
                           p.telephone, c.nom as classe_nom
                    FROM demandeInscription d
                    JOIN eleve e ON d.idEleve = e.idEleve
                    JOIN parent p ON d.idParent = p.idParent
                    LEFT JOIN classe c ON e.idClasse = c.idClasse
                    WHERE d.anneeScolaire = '2024-2025'
                ";
                if ($statut) {
                    $sql .= " AND d.statut = ?";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([$statut]);
                } else {
                    $sql .= " ORDER BY d.dateSoumission DESC";
                    $stmt = $pdo->query($sql);
                }
            }
            
            $demandes = $stmt->fetchAll();
            echo json_encode(['success' => true, 'data' => $demandes]);
            
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        break;

    case 'POST':
        // Créer une nouvelle demande (Parent uniquement)
        if (getUserType() !== 'parent') {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Accès refusé']);
            exit;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        try {
            $pdo->beginTransaction();
            
            // Créer l'élève d'abord
            $stmt = $pdo->prepare("
                INSERT INTO eleve (idParent, nom, prenom, dateNaissance, sexe, niveauScolaire)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $_SESSION['user_id'],
                $data['nom'],
                $data['prenom'],
                $data['dateNaissance'],
                $data['sexe'],
                $data['niveauScolaire']
            ]);
            $eleveId = $pdo->lastInsertId();
            
            // Créer la demande d'inscription
            $stmt = $pdo->prepare("
                INSERT INTO demandeInscription (idParent, idEleve, anneeScolaire, statut)
                VALUES (?, ?, '2024-2025', 'en_attente')
            ");
            $stmt->execute([$_SESSION['user_id'], $eleveId]);
            $demandeId = $pdo->lastInsertId();
            
            // Mettre à jour le nombre d'enfants du parent
            $pdo->prepare("UPDATE parent SET nombreEnfants = nombreEnfants + 1 WHERE idParent = ?")
    ->execute([$_SESSION['user_id']]);
            
            // Créer une notification pour la scolarité
            $pdo->prepare("
                INSERT INTO notification (idDestinataire, message, type)
                SELECT idScolarite, ?, 'inscription' FROM scolarite LIMIT 1
            ")->execute(["Nouvelle demande d'inscription de {$data['prenom']} {$data['nom']}"]);
            
            $pdo->commit();
            
            echo json_encode([
                'success' => true, 
                'message' => 'Demande créée avec succès',
                'demandeId' => $demandeId
            ]);
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        break;

    case 'PUT':
        // Mise à jour du statut (Scolarité ou Directeur)
        if (!in_array(getUserType(), ['scolarite', 'directeur'])) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Accès refusé']);
            exit;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        $demandeId = $data['idDemande'];
        $nouveauStatut = $data['statut'];
        $commentaire = $data['commentaire'] ?? '';
        
        try {
            $pdo->beginTransaction();
            
            // Récupérer l'ID du parent pour la notification
            $stmt = $pdo->prepare("SELECT idParent, idEleve FROM demandeInscription WHERE idDemande = ?");
            $stmt->execute([$demandeId]);
            $demande = $stmt->fetch();
            
            // Mettre à jour le statut
            $stmt = $pdo->prepare("
                UPDATE demandeInscription 
                SET statut = ?, commentaire = ? 
                WHERE idDemande = ?
            ");
            $stmt->execute([$nouveauStatut, $commentaire, $demandeId]);
            
            // Si acceptée, affecter à une classe
            if ($nouveauStatut === 'acceptee' && !empty($data['idClasse'])) {
                $pdo->prepare("UPDATE eleve SET idClasse = ? WHERE idEleve = ?")
                    ->execute([$data['idClasse'], $demande['idEleve']]);
                
                // Mettre à jour le compteur de la classe
                $pdo->prepare("
                    UPDATE classe 
                    SET nbElevesInscrits = nbElevesInscrits + 1,
                        estComplete = (nbElevesInscrits + 1 >= capaciteMax)
                    WHERE idClasse = ?
                ")->execute([$data['idClasse']]);
            }
            
            // Créer notification pour le parent
            $message = match($nouveauStatut) {
                'documents_en_cours' => 'Veuillez compléter les documents de votre enfant',
                'verifiee' => 'Les documents ont été vérifiés. En attente de validation finale.',
                'acceptee' => 'Félicitations ! L\'inscription a été acceptée.',
                'refusee' => 'L\'inscription a été refusée. Raison: ' . $commentaire,
                default => 'Le statut de votre demande a été mis à jour: ' . $nouveauStatut
            };
            
            $pdo->prepare("
                INSERT INTO notification (idDestinataire, message, type)
                VALUES (?, ?, 'inscription')
            ")->execute([$demande['idParent'], $message]);
            
            $pdo->commit();
            
            echo json_encode(['success' => true, 'message' => 'Statut mis à jour']);
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        break;
}
?>