<?php
require_once '../config/database.php';
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$current = $data['current'] ?? '';
$nouveau = $data['nouveau'] ?? '';

if (empty($current) || empty($nouveau)) {
    echo json_encode(['success' => false, 'message' => 'Champs requis']);
    exit;
}

try {
    // Vérifier l'ancien mot de passe
    $stmt = $pdo->prepare("SELECT mot_de_passe FROM utilisateur WHERE idUtilisateur = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $hash = $stmt->fetchColumn();
    
    if (!password_verify($current, $hash)) {
        echo json_encode(['success' => false, 'message' => 'Mot de passe actuel incorrect']);
        exit;
    }
    
    // Mettre à jour
    $newHash = password_hash($nouveau, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE utilisateur SET mot_de_passe = ? WHERE idUtilisateur = ?");
    $stmt->execute([$newHash, $_SESSION['user_id']]);
    
    echo json_encode(['success' => true]);
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>