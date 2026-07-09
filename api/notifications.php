<?php
require_once '../config/database.php';
header('Content-Type: application/json');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit;
}

$userId = $_SESSION['user_id'];

// Marquer comme lue
if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    $data = json_decode(file_get_contents('php://input'), true);
    $notifId = $data['idNotification'];
    
    $stmt = $pdo->prepare("
        UPDATE notification SET estLue = 1 
        WHERE idNotification = ? AND idDestinataire = ?
    ");
    $stmt->execute([$notifId, $userId]);
    
    echo json_encode(['success' => true]);
    exit;
}

// Récupérer notifications
$stmt = $pdo->prepare("
    SELECT * FROM notification 
    WHERE idDestinataire = ? 
    ORDER BY dateEnvoi DESC 
    LIMIT 20
");
$stmt->execute([$userId]);
$notifications = $stmt->fetchAll();

// Compter non lues
$stmt = $pdo->prepare("
    SELECT COUNT(*) as count FROM notification 
    WHERE idDestinataire = ? AND estLue = 0
");
$stmt->execute([$userId]);
$nonLues = $stmt->fetch()['count'];

echo json_encode([
    'success' => true, 
    'data' => $notifications,
    'nonLues' => $nonLues
]);
?>