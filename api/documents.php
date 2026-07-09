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
        $eleveId = $_GET['eleveId'] ?? null;
        
        if (!$eleveId) {
            echo json_encode(['success' => false, 'message' => 'ID élève requis']);
            exit;
        }
        
        // Vérifier que le parent est bien le propriétaire ou que c'est un agent
        if (getUserType() === 'parent') {
            $stmt = $pdo->prepare("SELECT idParent FROM eleve WHERE idEleve = ?");
            $stmt->execute([$eleveId]);
            $eleve = $stmt->fetch();
            if ($eleve['idParent'] != $_SESSION['user_id']) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Accès refusé']);
                exit;
            }
        }
        
        $stmt = $pdo->prepare("SELECT * FROM document WHERE idEleve = ? ORDER BY dateDepot DESC");
        $stmt->execute([$eleveId]);
        $documents = $stmt->fetchAll();
        
        echo json_encode(['success' => true, 'data' => $documents]);
        break;

    case 'POST':
        // Upload de document
        if (getUserType() !== 'parent') {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Seuls les parents peuvent uploader']);
            exit;
        }
        
        if (!isset($_FILES['document']) || !isset($_POST['eleveId']) || !isset($_POST['typeDocument'])) {
            echo json_encode(['success' => false, 'message' => 'Données manquantes']);
            exit;
        }
        
        $eleveId = $_POST['eleveId'];
        $typeDoc = $_POST['typeDocument'];
        $file = $_FILES['document'];
        
        // Vérifier propriété
        $stmt = $pdo->prepare("SELECT idParent FROM eleve WHERE idEleve = ?");
        $stmt->execute([$eleveId]);
        $eleve = $stmt->fetch();
        if ($eleve['idParent'] != $_SESSION['user_id']) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Accès refusé']);
            exit;
        }
        
        // Validation fichier
        $allowed = ['pdf', 'jpg', 'jpeg', 'png'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if (!in_array($ext, $allowed)) {
            echo json_encode(['success' => false, 'message' => 'Format non autorisé (PDF, JPG, PNG uniquement)']);
            exit;
        }
        
        if ($file['size'] > 5 * 1024 * 1024) { // 5MB max
            echo json_encode(['success' => false, 'message' => 'Fichier trop volumineux (max 5MB)']);
            exit;
        }
        
        // Créer dossier si inexistant
        $uploadDir = '../uploads/documents/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $filename = $eleveId . '_' . uniqid() . '.' . $ext;
        $filepath = $uploadDir . $filename;
        
        if (move_uploaded_file($file['tmp_name'], $filepath)) {
            $stmt = $pdo->prepare("
                INSERT INTO document (idEleve, typeDocument, chemin, dateDepot, estValide)
                VALUES (?, ?, ?, NOW(), 0)
            ");
            $stmt->execute([$eleveId, $typeDoc, $filename]);
            
            // Mettre à jour statut demande si nécessaire
            $pdo->prepare("
                UPDATE demandeInscription 
                SET statut = 'documents_en_cours' 
                WHERE idEleve = ? AND statut = 'en_attente'
            ")->execute([$eleveId]);
            
            echo json_encode(['success' => true, 'message' => 'Document uploadé avec succès']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Erreur lors de l\'upload']);
        }
    break;
    case 'PUT':
        // Validation de document (Scolarité uniquement)
        if (!in_array(getUserType(), ['scolarite', 'directeur'])) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Accès refusé']);
            exit;
        }
        
        $data = json_decode(file_get_contents('php://input'), true);
        $idDocument = $data['idDocument'] ?? 0;
        
        $stmt = $pdo->prepare("
            UPDATE document
            SET estValide = 1, dateValidation = NOW()
            WHERE idDocument = ?
        ");
        $stmt->execute([$idDocument]);
        
        echo json_encode(['success' => true, 'message' => 'Document validé avec succès']);
    break;
}
?>