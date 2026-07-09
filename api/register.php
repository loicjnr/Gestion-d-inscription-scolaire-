<?php
require_once '../config/database.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Méthode non autorisée']);
    exit;
}

// Validation des données
$nom = htmlspecialchars($_POST['nom'] ?? '');
$prenom = htmlspecialchars($_POST['prenom'] ?? '');
$email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
$telephone = htmlspecialchars($_POST['telephone'] ?? '');
$adresse = htmlspecialchars($_POST['adresse'] ?? '');
$profession = htmlspecialchars($_POST['profession'] ?? '');
$password = $_POST['password'] ?? '';

if (!$nom || !$prenom || !$email || !$telephone || !$adresse || !$password) {
    echo json_encode(['success' => false, 'message' => 'Veuillez remplir tous les champs obligatoires']);
    exit;
}

if (strlen($password) < 6) {
    echo json_encode(['success' => false, 'message' => 'Le mot de passe doit contenir au moins 6 caractères']);
    exit;
}

try {
    $pdo->beginTransaction();
    
    // Vérifier si l'email existe déjà
    $stmt = $pdo->prepare("SELECT idUtilisateur FROM utilisateur WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Cet email est déjà utilisé']);
        exit;
    }
    
    // Créer l'utilisateur
    $hash = password_hash($password, PASSWORD_BCRYPT);
    $stmt = $pdo->prepare("INSERT INTO utilisateur (nom, prenom, email, motDePasse, type_utilisateur) VALUES (?, ?, ?, ?, 'parent')");
    $stmt->execute([$nom, $prenom, $email, $hash]);
    $userId = $pdo->lastInsertId();
    
    // Créer le profil parent
    $stmt = $pdo->prepare("INSERT INTO parent (idParent, telephone, adresse, profession) VALUES (?, ?, ?, ?)");
    $stmt->execute([$userId, $telephone, $adresse, $profession]);
    
    $pdo->commit();
    
    echo json_encode(['success' => true, 'message' => 'Inscription réussie']);
    
} catch (PDOException $e) {
    $pdo->rollBack();
    echo json_encode(['success' => false, 'message' => 'Erreur lors de l\'inscription: ' . $e->getMessage()]);
}
?>