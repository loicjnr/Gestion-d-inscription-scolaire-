<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
    exit;
}

$email = $_POST['email'] ?? '';
$password = $_POST['password'] ?? '';

if (!$email || !$password) {
    echo json_encode(['success' => false, 'message' => 'Veuillez remplir tous les champs']);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM utilisateur WHERE email = ? AND est_actif = 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user) {
        echo json_encode(['success' => false, 'message' => 'Email ou mot de passe incorrect']);
        exit;
    }

    if (password_verify($password, $user['motDePasse'])) {
        $_SESSION['user_id'] = $user['idUtilisateur'];
        $_SESSION['user_type'] = $user['type_utilisateur'];
        $_SESSION['user_name'] = $user['prenom'] . ' ' . $user['nom'];
        
        // Déterminer la redirection 
        if ($user['type_utilisateur'] === 'directeur') {
            $redirect = 'dashboard/directeur.php';
        } elseif ($user['type_utilisateur'] === 'scolarite') {
            $redirect = 'dashboard/scolarite.php';
        } elseif ($user['type_utilisateur'] === 'parent') {
            $redirect = 'dashboard/parent.php';
        } else {
            $redirect = 'index.php';
        }
        
        echo json_encode([
            'success' => true, 
            'redirect' => $redirect
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Email ou mot de passe incorrect']);
    }
    
} catch (PDOException $e) {
    error_log("Erreur: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erreur serveur']);
}
?>