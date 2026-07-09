 pdf ne fonctionne pas<?php
require_once '../config/database.php';
session_start();

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'directeur') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Non autorisé']);
    exit;
}

$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'Données invalides']);
    exit;
}

try {
    $pdo->beginTransaction();

    // Exemple 1: Sauvegarde clé-valeur (structure flexible)
    // Table supposée: parametres (cle VARCHAR PK, valeur TEXT)
    $stmt = $pdo->prepare("INSERT INTO parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = ?");
    
    foreach ($data as $key => $value) {
        // Ignorer les clés système si nécessaire
        if (is_array($value)) $value = json_encode($value);
        $stmt->execute([$key, $value, $value]);
    }

    // Exemple 2 (Alternative): Si table unique 'config_ecole'
    /*
    $stmt = $pdo->prepare("UPDATE config_ecole SET nom_ecole = ?, annee_scolaire = ?, montant_inscription = ? WHERE id = 1");
    $stmt->execute([$data['nom_ecole'], $data['annee_scolaire'], $data['montant_inscription']]);
    */

    $pdo->commit();
    echo json_encode(['success' => true, 'message' => 'Paramètres sauvegardés avec succès']);

} catch (PDOException $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Erreur SQL: ' . $e->getMessage()]);
}
?>