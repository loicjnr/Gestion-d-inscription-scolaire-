<?php
require_once '../config/database.php';  // Pas de session_start() ici

header('Content-Type: application/json');

// Vérifier l'authentification
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'directeur') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

switch($method) {
    case 'POST':
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        
        if (!$data) {
            echo json_encode(['success' => false, 'message' => 'Données JSON invalides']);
            exit;
        }
        
        $nom = trim($data['nom'] ?? '');
        $niveau = $data['niveau'] ?? '';
        $capaciteMax = intval($data['capaciteMax'] ?? 25);
        $anneeScolaire = $data['anneeScolaire'] ?? date('Y') . '-' . (date('Y') + 1);
        
        if (empty($nom) || empty($niveau)) {
            echo json_encode(['success' => false, 'message' => 'Champs requis manquants']);
            exit;
        }
        
        try {
            $stmt = $pdo->prepare("
                INSERT INTO classe (nom, niveau, capaciteMax, nbElevesInscrits, anneeScolaire, estComplete) 
                VALUES (?, ?, ?, 0, ?, 0)
            ");
            $result = $stmt->execute([$nom, $niveau, $capaciteMax, $anneeScolaire]);
            
            if ($result) {
                echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Erreur lors de l\'insertion']);
            }
            
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        break;
        
    case 'DELETE':
        $id = $_GET['id'] ?? null;
        if (!$id) {
            echo json_encode(['success' => false, 'message' => 'ID manquant']);
            exit;
        }
        
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM eleve WHERE idClasse = ?");
            $stmt->execute([$id]);
            if ($stmt->fetchColumn() > 0) {
                echo json_encode(['success' => false, 'message' => 'Impossible de supprimer une classe avec des élèves']);
                exit;
            }
            
            $stmt = $pdo->prepare("DELETE FROM classe WHERE idClasse = ?");
            $stmt->execute([$id]);
            
            if ($stmt->rowCount() > 0) {
                echo json_encode(['success' => true, 'message' => 'Classe supprimée']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Classe non trouvée']);
            }
            
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        break;
        
    default:
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
}
?>