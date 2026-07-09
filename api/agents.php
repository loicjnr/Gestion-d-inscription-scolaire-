<?php
// Pas de session_start() ici car il est déjà appelé dans database.php
require_once '../config/database.php';

header('Content-Type: application/json');

// Vérifier l'authentification - on utilise les sessions déjà démarrées
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'directeur') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Non autorisé - Veuillez vous reconnecter']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

switch($method) {
    case 'GET':
        $id = $_GET['id'] ?? null;
        if (!$id) {
            echo json_encode(['success' => false, 'message' => 'ID agent manquant']);
            exit;
        }
        $stmt = $pdo->prepare("
            SELECT u.idUtilisateur as idScolarite, u.nom, u.prenom, u.email, u.est_actif, s.matricule
            FROM utilisateur u
            JOIN scolarite s ON u.idUtilisateur = s.idScolarite
            WHERE u.idUtilisateur = ? AND u.type_utilisateur = 'scolarite'
        ");
        $stmt->execute([$id]);
        $agent = $stmt->fetch(PDO::FETCH_ASSOC);
        
        echo json_encode($agent ? ['success' => true, 'data' => $agent] : ['success' => false, 'message' => 'Agent non trouvé']);
        break;

    case 'POST':
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        
        if (!$data) {
            echo json_encode(['success' => false, 'message' => 'Données JSON invalides']);
            exit;
        }
        
        $id = $data['id'] ?? null;
        $nom = trim($data['nom'] ?? '');
        $prenom = trim($data['prenom'] ?? '');
        $email = trim($data['email'] ?? '');
        $matricule = trim($data['matricule'] ?? '');
        
        if (empty($nom) || empty($prenom) || empty($email) || empty($matricule)) {
            echo json_encode(['success' => false, 'message' => 'Tous les champs sont requis']);
            exit;
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Email invalide']);
            exit;
        }
        
        try {
            $pdo->beginTransaction();

            if ($id) { // UPDATE
                // Vérifier unicité email (hors de l'utilisateur actuel)
                $check = $pdo->prepare("SELECT idUtilisateur FROM utilisateur WHERE email = ? AND idUtilisateur != ?");
                $check->execute([$email, $id]);
                if ($check->fetch()) {
                    throw new Exception("Cet email est déjà utilisé par un autre compte.");
                }

                $stmt = $pdo->prepare("UPDATE utilisateur SET nom = ?, prenom = ?, email = ? WHERE idUtilisateur = ?");
                $stmt->execute([$nom, $prenom, $email, $id]);

                $stmt = $pdo->prepare("UPDATE scolarite SET matricule = ? WHERE idScolarite = ?");
                $stmt->execute([$matricule, $id]);

                $message = 'Agent mis à jour avec succès';

            } else { // CREATE
                $password = $data['password'] ?? 'password123';
                if (empty($password)) {
                    throw new Exception("Le mot de passe est requis pour un nouvel agent.");
                }

                // Vérifier si l'email existe
                $check = $pdo->prepare("SELECT COUNT(*) FROM utilisateur WHERE email = ?");
                $check->execute([$email]);
                if ($check->fetchColumn() > 0) {
                    throw new Exception("Cet email est déjà utilisé");
                }
                
                // Créer l'utilisateur
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("
                    INSERT INTO utilisateur (nom, prenom, email, motDePasse, type_utilisateur, est_actif) 
                    VALUES (?, ?, ?, ?, 'scolarite', 1)
                ");
                $stmt->execute([$nom, $prenom, $email, $hashedPassword]);
                
                $idUtilisateur = $pdo->lastInsertId();
                
                // Créer l'agent
                $stmt = $pdo->prepare("
                    INSERT INTO scolarite (idScolarite, matricule) 
                    VALUES (?, ?)
                ");
                $stmt->execute([$idUtilisateur, $matricule]);

                $message = 'Agent ajouté avec succès';
            }
            
            $pdo->commit();
            
            echo json_encode([
                'success' => true, 
                'message' => $message
            ]);
            
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode([
                'success' => false, 
                'message' => $e->getMessage()
            ]);
        }
        break;
        
    case 'DELETE':
        $id = $_GET['id'] ?? null;
        if (!$id) {
            echo json_encode(['success' => false, 'message' => 'ID agent manquant']);
            exit;
        }
        
        try {
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("DELETE FROM scolarite WHERE idScolarite = ?");
            $stmt->execute([$id]);
            
            $stmt = $pdo->prepare("DELETE FROM utilisateur WHERE idUtilisateur = ? AND type_utilisateur = 'scolarite'");
            $stmt->execute([$id]);
            
            $pdo->commit();
            
            if ($stmt->rowCount() > 0) {
                echo json_encode(['success' => true, 'message' => 'Agent supprimé']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Agent non trouvé']);
            }
            
        } catch (PDOException $e) {
            $pdo->rollBack();
            echo json_encode([
                'success' => false, 
                'message' => 'Erreur SQL: ' . $e->getMessage()
            ]);
        }
        break;
        
    default:
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
}
?>