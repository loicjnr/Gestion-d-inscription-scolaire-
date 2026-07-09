<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

if (getUserType() !== 'parent') {
    header('Location: ../index.php');
    exit;
}

// Récupérer les informations du parent
$stmt = $pdo->prepare("
    SELECT p.*, u.nom, u.prenom, u.email 
    FROM parent p 
    JOIN utilisateur u ON p.idParent = u.idUtilisateur 
    WHERE p.idParent = ?
");
$stmt->execute([$_SESSION['user_id']]);
$parent = $stmt->fetch();

// Si le parent n'existe pas dans la table parent, le créer
if (!$parent) {
    try {
        $stmt = $pdo->prepare("INSERT INTO parent (idParent, nombreEnfants) VALUES (?, 0)");
        $stmt->execute([$_SESSION['user_id']]);
        
        // Recharger
        $stmt->execute([$_SESSION['user_id']]);
        $parent = $stmt->fetch();
    } catch (PDOException $e) {
        // Ignorer si déjà existant
    }
}

// Afficher le message de succès de paiement
if (isset($_GET['success']) && $_GET['success'] == 1) {
    $montant = $_GET['montant'] ?? 0;
    $ref = $_GET['ref'] ?? '';
}

// Récupérer les enfants et leurs inscriptions
$stmt = $pdo->prepare("
    SELECT e.*, d.statut, d.idDemande, c.nom as classe_nom, c.idClasse
    FROM eleve e
    LEFT JOIN demandeInscription d ON e.idEleve = d.idEleve AND d.anneeScolaire = '2024-2025'
    LEFT JOIN classe c ON e.idClasse = c.idClasse
    WHERE e.idParent = ?
    ORDER BY e.dateNaissance DESC
");
$stmt->execute([$_SESSION['user_id']]);
$enfants = $stmt->fetchAll();

// Récupérer les notifications non lues
$stmt = $pdo->prepare("
    SELECT * FROM notification 
    WHERE idDestinataire = ? AND estLue = 0 
    ORDER BY dateEnvoi DESC LIMIT 5
");
$stmt->execute([$_SESSION['user_id']]);
$notifications = $stmt->fetchAll();

// Note : La lecture automatique a été désactivée pour permettre à l'utilisateur de voir les notifications.
// Elles devront être marquées comme lues via une action spécifique (clic sur la cloche ou bouton).

// Statistiques
$stats = [
    'total_enfants' => count($enfants),
    'en_attente' => count(array_filter($enfants, fn($e) => in_array($e['statut'] ?? '', ['en_attente', 'documents_en_cours', 'verifiee', 'acceptee']))),
    'inscrits' => count(array_filter($enfants, fn($e) => ($e['statut'] ?? '') === 'inscrit')),
    'documents_manquants' => 0
];

// Compter les documents manquants
if (!empty($enfants)) {
    $ids = array_column($enfants, 'idEleve');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as total FROM document 
        WHERE idEleve IN ($placeholders) AND estValide = 0
    ");
    $stmt->execute($ids);
    $stats['documents_manquants'] = $stmt->fetchColumn();
}

// Récupérer les échéances de paiement
$echeances = [];
if (!empty($enfants)) {
    $stmt = $pdo->prepare("
        SELECT e.*, 
               el.prenom as enfant_prenom, 
               el.nom as enfant_nom,
               c.nom as classe_nom
        FROM echeances_paiement e
        JOIN demandeInscription d ON e.idDemande = d.idDemande
        JOIN eleve el ON d.idEleve = el.idEleve
        LEFT JOIN classe c ON el.idClasse = c.idClasse
        WHERE d.idParent = ?
        ORDER BY e.date_echeance
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $echeances = $stmt->fetchAll();
}

// Récupérer les classes disponibles pour l'inscription
$classesDispo = $pdo->query("
    SELECT c.* FROM classe c
    WHERE c.anneeScolaire = '2024-2025' 
    AND c.nbElevesInscrits < c.capaciteMax
    ORDER BY c.niveau, c.nom
")->fetchAll();

// Récupérer tous les documents uploadés par le parent
$documentsUploades = [];
if (!empty($enfants)) {
    $ids = array_column($enfants, 'idEleve');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    
    $stmt = $pdo->prepare("
        SELECT d.*, e.prenom, e.nom 
        FROM document d
        JOIN eleve e ON d.idEleve = e.idEleve
        WHERE d.idEleve IN ($placeholders)
        ORDER BY d.dateDepot DESC
    ");
    $stmt->execute($ids);
    $documentsUploades = $stmt->fetchAll();
}

// Traitement des actions POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    $action = $_POST['action'] ?? '';
    
    if ($action === 'inscription_avec_documents') {
        try {
            $pdo->beginTransaction();
            
            // 1. Ajouter l'élève
            $stmt = $pdo->prepare("
                INSERT INTO eleve (idParent, nom, prenom, dateNaissance, sexe, niveauScolaire, idClasse)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $_SESSION['user_id'],
                $_POST['nom'],
                $_POST['prenom'],
                $_POST['dateNaissance'],
                $_POST['sexe'],
                $_POST['niveauScolaire'],
                $_POST['idClasse']
            ]);
            $idEleve = $pdo->lastInsertId();
            
            // 2. Créer la demande d'inscription
            $stmt = $pdo->prepare("
                INSERT INTO demandeInscription (idParent, idEleve, anneeScolaire, statut, dateSoumission)
                VALUES (?, ?, '2024-2025', 'documents_en_cours', NOW())
            ");
            $stmt->execute([$_SESSION['user_id'], $idEleve]);
            $idDemande = $pdo->lastInsertId();
            
            // 3. Uploader les documents
            $uploadDir = '../uploads/documents/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            
            $documents = ['docBulletin', 'docCarnet', 'docNaissance', 'docPhoto'];
            $types = [
                'docBulletin' => 'Bulletin année précédente',
                'docCarnet' => 'Carnet médical',
                'docNaissance' => 'Extrait de naissance',
                'docPhoto' => 'Photo d\'identité'
            ];
            
            foreach ($documents as $doc) {
                if (isset($_FILES[$doc]) && $_FILES[$doc]['error'] === UPLOAD_ERR_OK) {
                    $extension = pathinfo($_FILES[$doc]['name'], PATHINFO_EXTENSION);
                    $fileName = $idEleve . '_' . $doc . '_' . uniqid() . '.' . $extension;
                    $uploadFile = $uploadDir . $fileName;
                    
                    if (move_uploaded_file($_FILES[$doc]['tmp_name'], $uploadFile)) {
                        $stmt = $pdo->prepare("
                            INSERT INTO document (idEleve, typeDocument, chemin, dateDepot, estValide)
                            VALUES (?, ?, ?, NOW(), 0)
                        ");
                        $stmt->execute([$idEleve, $types[$doc], $fileName]);
                    }
                }
            }
            
            // 4. Récupérer les frais
            $stmt = $pdo->prepare("
                SELECT * FROM frais_scolarite 
                WHERE idClasse = ? AND annee_scolaire = '2024-2025'
            ");
            $stmt->execute([$_POST['idClasse']]);
            $frais = $stmt->fetch();
            
            if ($frais) {
                $montantTranche = $frais['montant_annuel'] / 3;
                $dates = [
                    $frais['date_limite_tranche1'] ?? date('Y-m-d', strtotime('+3 months')),
                    $frais['date_limite_tranche2'] ?? date('Y-m-d', strtotime('+6 months')),
                    $frais['date_limite_tranche3'] ?? date('Y-m-d', strtotime('+9 months'))
                ];
                
                for ($i = 1; $i <= 3; $i++) {
                    $stmt = $pdo->prepare("
                        INSERT INTO echeances_paiement (idDemande, numero_tranche, montant, date_echeance, statut)
                        VALUES (?, ?, ?, ?, 'en_attente')
                    ");
                    $stmt->execute([$idDemande, $i, $montantTranche, $dates[$i-1]]);
                }
            }
            
            // 5. Notifier la scolarité
            $pdo->prepare("
                INSERT INTO notification (idDestinataire, message, type, dateEnvoi)
                SELECT idScolarite, CONCAT('Nouvelle inscription de ', ?, ' ', ?, ' avec documents'), 'inscription', NOW() 
                FROM scolarite LIMIT 1
            ")->execute([$_POST['prenom'], $_POST['nom']]);
            
            $pdo->commit();
            
            echo json_encode(['success' => true, 'message' => 'Inscription créée avec succès']);
            
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    if ($action === 'upload_document') {
        $idEleve = $_POST['idEleve'] ?? 0;
        $typeDocument = $_POST['typeDocument'] ?? '';
        
        // Vérifications
        if (!$idEleve || !$typeDocument) {
            echo json_encode(['success' => false, 'message' => 'Paramètres manquants']);
            exit;
        }
        
        if (!isset($_FILES['document']) || $_FILES['document']['error'] !== UPLOAD_ERR_OK) {
            $error = $_FILES['document']['error'] ?? 'Inconnu';
            echo json_encode(['success' => false, 'message' => 'Erreur upload: ' . $error]);
            exit;
        }
        
        // Créer le dossier d'upload s'il n'existe pas
        $uploadDir = '../uploads/documents/';
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0777, true)) {
                echo json_encode(['success' => false, 'message' => 'Impossible de créer le dossier uploads']);
                exit;
            }
        }
        
        // Sécuriser le nom du fichier
        $extension = strtolower(pathinfo($_FILES['document']['name'], PATHINFO_EXTENSION));
        $allowed = ['pdf', 'jpg', 'jpeg', 'png'];
        
        if (!in_array($extension, $allowed)) {
            echo json_encode(['success' => false, 'message' => 'Format non autorisé. Utilisez PDF, JPG ou PNG']);
            exit;
        }
        
        // Vérifier la taille (max 5Mo)
        if ($_FILES['document']['size'] > 5 * 1024 * 1024) {
            echo json_encode(['success' => false, 'message' => 'Fichier trop grand (max 5Mo)']);
            exit;
        }
        
        // Générer un nom unique
        $fileName = date('Ymd') . '_' . $idEleve . '_' . uniqid() . '.' . $extension;
        $uploadFile = $uploadDir . $fileName;
        
        if (move_uploaded_file($_FILES['document']['tmp_name'], $uploadFile)) {
            try {
                // Sauvegarder en base de données
                $stmt = $pdo->prepare("
                    INSERT INTO document (idEleve, typeDocument, chemin, dateDepot, estValide)
                    VALUES (?, ?, ?, NOW(), 0)
                ");
                $result = $stmt->execute([$idEleve, $typeDocument, $fileName]);
                
                if ($result) {
                    // Mettre à jour le statut de la demande
                    $stmt = $pdo->prepare("
                        UPDATE demandeInscription d 
                        JOIN eleve e ON d.idEleve = e.idEleve
                        SET d.statut = 'documents_en_cours'
                        WHERE e.idEleve = ? AND d.statut = 'en_attente'
                    ");
                    $stmt->execute([$idEleve]);
                    
                    echo json_encode(['success' => true, 'message' => 'Document uploadé avec succès']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Erreur base de données']);
                }
                
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Erreur SQL: ' . $e->getMessage()]);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'Erreur lors de la sauvegarde du fichier']);
        }
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Espace Parent - Tableau de bord</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Segoe UI', sans-serif;
            background: #f1f5f9;
            display: flex;
        }
        
        .sidebar {
            width: 280px;
            background: white;
            height: 100vh;
            position: fixed;
            box-shadow: 4px 0 10px rgba(0,0,0,0.1);
            padding: 20px 0;
        }
        
        .logo {
            padding: 0 25px 30px;
            border-bottom: 1px solid #e2e8f0;
            margin-bottom: 20px;
        }
        
        .logo h2 {
            color: #4f46e5;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .nav-item {
            padding: 15px 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            color: #64748b;
            text-decoration: none;
            transition: all 0.3s;
            border-left: 3px solid transparent;
            cursor: pointer;
        }
        
        .nav-item:hover, .nav-item.active {
            background: #f8fafc;
            color: #4f46e5;
            border-left-color: #4f46e5;
        }
        
        .nav-item i {
            width: 20px;
        }
        
        .main-content {
            margin-left: 280px;
            flex: 1;
            padding: 30px;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        
        .header h1 {
            color: #1e293b;
            font-size: 1.8rem;
        }
        
        .user-menu {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .notification-bell {
            position: relative;
            cursor: pointer;
            font-size: 1.2rem;
            color: #64748b;
        }
        
        .notification-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #ef4444;
            color: white;
            font-size: 0.7rem;
            padding: 2px 6px;
            border-radius: 10px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 16px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        
        .stat-icon.blue { background: #dbeafe; color: #2563eb; }
        .stat-icon.green { background: #d1fae5; color: #059669; }
        .stat-icon.orange { background: #ffedd5; color: #ea580c; }
        .stat-icon.purple { background: #f3e8ff; color: #9333ea; }
        
        .stat-info h3 {
            font-size: 2rem;
            color: #1e293b;
            margin-bottom: 5px;
        }
        
        .stat-info p {
            color: #64748b;
            font-size: 0.9rem;
        }
        
        .content-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
        }
        
        .card {
            background: white;
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            margin-bottom: 25px;
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .card-title {
            font-size: 1.2rem;
            color: #1e293b;
            font-weight: 600;
        }
        
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-primary {
            background: #4f46e5;
            color: white;
        }
        
        .btn-primary:hover {
            background: #4338ca;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.3);
        }
        
        .btn-success {
            background: #10b981;
            color: white;
        }
        
        .btn-success:hover {
            background: #059669;
        }
        
        .btn-secondary {
            background: #f1f5f9;
            color: #64748b;
        }
        
        .btn-sm {
            padding: 5px 10px;
            font-size: 0.8rem;
        }
        
        .children-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .child-item {
            display: flex;
            align-items: center;
            padding: 20px;
            background: #f8fafc;
            border-radius: 12px;
            border-left: 4px solid #4f46e5;
            transition: transform 0.2s;
        }
        
        .child-item:hover {
            transform: translateX(5px);
        }
        
        .child-avatar {
            width: 50px;
            height: 50px;
            background: #4f46e5;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            font-weight: bold;
            margin-right: 15px;
        }
        
        .child-info {
            flex: 1;
        }
        
        .child-info h4 {
            color: #1e293b;
            margin-bottom: 5px;
        }
        
        .child-info p {
            color: #64748b;
            font-size: 0.9rem;
        }
        
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            margin: 0 10px;
        }
        
        .status-en_attente { background: #fef3c7; color: #92400e; }
        .status-documents_en_cours { background: #dbeafe; color: #1e40af; }
        .status-verifiee { background: #e0e7ff; color: #3730a3; }
        .status-inscrit { background: #d1fae5; color: #065f46; }
        .status-paye { background: #d1fae5; color: #065f46; }
        
        .child-action-btn {
            background: #f1f5f9;
            border: none;
            width: 35px;
            height: 35px;
            border-radius: 8px;
            cursor: pointer;
            color: #4f46e5;
            transition: all 0.3s;
            margin-left: 10px;
        }
        
        .child-action-btn:hover {
            background: #4f46e5;
            color: white;
        }
        
        .notification-item {
            padding: 15px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            gap: 12px;
            align-items: start;
        }
        
        .notification-item:last-child {
            border-bottom: none;
        }
        
        .notification-icon {
            width: 35px;
            height: 35px;
            background: #f3f4f6;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #4f46e5;
            flex-shrink: 0;
        }
        
        .notification-content p {
            color: #1e293b;
            font-size: 0.9rem;
            margin-bottom: 5px;
        }
        
        .notification-time {
            color: #94a3b8;
            font-size: 0.8rem;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px;
            color: #94a3b8;
        }
        
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 15px;
        }
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .modal.active {
            display: flex;
        }
        
        .modal-content {
            background: white;
            border-radius: 16px;
            width: 90%;
            max-width: 700px;
            max-height: 90vh;
            overflow-y: auto;
            animation: slideUp 0.3s ease;
        }
        
        @keyframes slideUp {
            from { transform: translateY(50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        
        .modal-header {
            padding: 20px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-body {
            padding: 20px;
        }
        
        .modal-footer {
            padding: 20px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        .close-btn {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #64748b;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #1e293b;
        }
        
        .form-group input, .form-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-family: inherit;
        }
        
        .form-group input:focus, .form-group select:focus {
            outline: none;
            border-color: #4f46e5;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        
        .echeances-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .echeance-item {
            display: flex;
            align-items: center;
            padding: 20px;
            background: #f8fafc;
            border-radius: 12px;
            border-left: 4px solid #4f46e5;
            transition: all 0.3s;
        }
        
        .echeance-item.retard {
            border-left-color: #ef4444;
            background: #fee2e2;
        }
        
        .echeance-info {
            flex: 2;
        }
        
        .echeance-info h4 {
            color: #1e293b;
            margin-bottom: 5px;
        }
        
        .echeance-info p {
            color: #64748b;
            font-size: 0.9rem;
        }
        
        .echeance-info .date {
            font-size: 0.8rem;
            color: #94a3b8;
        }
        
        .echeance-montant {
            flex: 1;
            text-align: right;
            margin-right: 20px;
        }
        
        .echeance-montant .montant {
            display: block;
            font-size: 1.2rem;
            font-weight: bold;
            color: #1e293b;
            margin-bottom: 5px;
        }
        
        .echeance-action {
            min-width: 150px;
            text-align: right;
        }
        
        .section {
            display: none;
        }
        
        .section.active {
            display: block;
        }
        
        .documents-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .document-card {
            background: #f8fafc;
            border-radius: 12px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            transition: all 0.3s;
            border: 1px solid #e2e8f0;
        }

        .document-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .document-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .document-icon.valide {
            background: #d1fae5;
            color: #059669;
        }

        .document-icon.en-attente {
            background: #fef3c7;
            color: #d97706;
        }

        .document-details {
            flex: 1;
        }

        .document-details h4 {
            color: #1e293b;
            margin-bottom: 5px;
            font-size: 1rem;
        }

        .document-details p {
            color: #64748b;
            font-size: 0.85rem;
        }

        .document-date {
            font-size: 0.75rem;
            color: #94a3b8;
        }

        .document-status {
            min-width: 100px;
            text-align: right;
        }
        
        .documents-requis {
            display: flex;
            flex-direction: column;
            gap: 15px;
            margin-bottom: 20px;
        }

        .document-upload-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px;
            background: #f8fafc;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }

        .document-upload-item .document-info {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .document-upload-item .document-info i {
            font-size: 1.2rem;
        }

        .document-upload-item input[type="file"] {
            width: 250px;
        }
        
        @media (max-width: 1024px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
            .form-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<style>
    /* Styles pour le logo */
    .app-logo {
        height: 40px; /* Ajuste la taille selon tes besoins */
        vertical-align: middle;
    }
</style>
<body>
    <aside class="sidebar">
        <div class="logo">
            <h2><img src="../assets/images/logo.png" alt="Logo École" class="app-logo"> École Primaire</h2>
        </div>
        
        <nav>
            <div class="nav-item active" onclick="showSection('dashboard', this)">
                <i class="fas fa-home"></i>
                <span>Tableau de bord</span>
            </div>
            <div class="nav-item" onclick="showSection('enfants')">
                <i class="fas fa-user-graduate"></i>
                <span>Mes enfants</span>
            </div>
            <div class="nav-item" onclick="openNewInscriptionModal()">
                <i class="fas fa-file-signature"></i>
                <span>Nouvelle inscription</span>
            </div>
            <div class="nav-item" onclick="showSection('documents')">
                <i class="fas fa-folder-open"></i>
                <span>Documents</span>
                <?php if ($stats['documents_manquants'] > 0): ?>
                    <span style="margin-left: auto; background: #f59e0b; color: white; padding: 2px 8px; border-radius: 10px; font-size: 0.7rem;">
                        <?= $stats['documents_manquants'] ?>
                    </span>
                <?php endif; ?>
            </div>
            <a href="paiement.php" class="nav-item" onclick="showSection('paiements')">
                <i class="fas fa-credit-card"></i>
                <span>Paiements</span>
            </a>
            <a href="frais_scolarite.php" class="nav-item" onclick="showSection('frais_scolarite', this)">
                <i class="fas fa-euro-sign"></i>
                <span>Frais de scolarité</span>
            </a>
            <a href="#historique" class="nav-item" onclick="showSection('historique')">
                <i class="fas fa-history"></i>
                <span>Historique paiements</span>
            </a>
            <a href="../api/logout.php" class="nav-item">
                <i class="fas fa-sign-out-alt"></i>
                <span>Déconnexion</span>
            </a>
        </nav>
    </aside>

    <main class="main-content">
        <div class="header">
            <div>
                <h1>Bonjour, <?= htmlspecialchars($parent['prenom'] ?? 'Parent') ?> !</h1>
                <p style="color: #64748b;">Bienvenue dans votre espace parent</p>
            </div>
            
            <div class="user-menu">
                <div class="notification-bell" onclick="toggleNotifications()">
                    <i class="fas fa-bell"></i>
                    <?php if (count($notifications) > 0): ?>
                        <span class="notification-badge"><?= count($notifications) ?></span>
                    <?php endif; ?>
                </div>
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 40px; height: 40px; background: #4f46e5; color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: bold;">
                        <?= strtoupper(substr($parent['prenom'] ?? 'P', 0, 1)) ?>
                    </div>
                    <span style="color: #1e293b; font-weight: 600;"><?= htmlspecialchars($parent['prenom'] . ' ' . $parent['nom']) ?></span>
                </div>
            </div>
        </div>

        <!-- SECTION DASHBOARD -->
        <div id="section-dashboard" class="section active">
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $stats['total_enfants'] ?></h3>
                        <p>Total enfants</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon orange">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $stats['en_attente'] ?></h3>
                        <p>Inscriptions en attente</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon green">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $stats['inscrits'] ?></h3>
                        <p>Inscriptions validées</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon purple">
                        <i class="fas fa-file-alt"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?= $stats['documents_manquants'] ?></h3>
                        <p>Documents en cours</p>
                    </div>
                </div>
            </div>

            <div class="content-grid">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-user-graduate"></i> Mes enfants</h3>
                        <button class="btn btn-primary" onclick="openNewInscriptionModal()">
                            <i class="fas fa-plus"></i> Nouvelle inscription
                        </button>
                    </div>
                    
                    <div class="children-list">
                        <?php if (empty($enfants)): ?>
                            <div class="empty-state">
                                <i class="fas fa-user-plus"></i>
                                <p>Aucun enfant inscrit. Commencez une nouvelle inscription !</p>
                                <button class="btn btn-primary" style="margin-top: 15px;" onclick="openNewInscriptionModal()">
                                    <i class="fas fa-plus"></i> Nouvelle inscription
                                </button>
                            </div>
                        <?php else: ?>
                            <?php foreach (array_slice($enfants, 0, 3) as $enfant): ?>
                                <div class="child-item">
                                    <div class="child-avatar">
                                        <?= strtoupper(substr($enfant['prenom'], 0, 1)) ?>
                                    </div>
                                    <div class="child-info">
                                        <h4><?= htmlspecialchars($enfant['prenom'] . ' ' . $enfant['nom']) ?></h4>
                                        <p>
                                            Né(e) le <?= date('d/m/Y', strtotime($enfant['dateNaissance'])) ?> • 
                                            Niveau: <?= htmlspecialchars($enfant['niveauScolaire']) ?>
                                        </p>
                                    </div>
                                    <span class="status-badge status-<?= $enfant['statut'] ?? 'en_attente' ?>">
                                        <?= str_replace('_', ' ', $enfant['statut'] ?? 'En attente') ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                            
                            <?php if (count($enfants) > 3): ?>
                                <button class="btn btn-secondary" style="width: 100%;" onclick="showSection('enfants')">
                                    Voir tous les enfants
                                </button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-bell"></i> Notifications récentes</h3>
                    </div>
                    
                    <?php if (empty($notifications)): ?>
                        <div class="empty-state">
                            <i class="fas fa-bell-slash"></i>
                            <p>Aucune notification</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($notifications as $notif): ?>
                            <div class="notification-item">
                                <div class="notification-icon">
                                    <i class="fas fa-<?= match($notif['type'] ?? '') {
                                        'inscription' => 'user-plus',
                                        'document' => 'file-alt',
                                        'validation' => 'check-circle',
                                        'paiement' => 'credit-card',
                                        default => 'bell'
                                    } ?>"></i>
                                </div>
                                <div class="notification-content">
                                    <p><?= htmlspecialchars($notif['message']) ?></p>
                                    <span class="notification-time">
                                        <?= date('d/m/Y H:i', strtotime($notif['dateEnvoi'])) ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- SECTION ENFANTS -->
        <div id="section-enfants" class="section">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Liste de mes enfants</h3>
                    <button class="btn btn-primary" onclick="openNewInscriptionModal()">
                        <i class="fas fa-plus"></i> Ajouter un enfant
                    </button>
                </div>
                <div class="children-list">
                    <?php foreach ($enfants as $enfant): ?>
                        <div class="child-item">
                            <div class="child-avatar"><?= strtoupper(substr($enfant['prenom'], 0, 1)) ?></div>
                            <div class="child-info">
                                <h4><?= htmlspecialchars($enfant['prenom'] . ' ' . $enfant['nom']) ?></h4>
                                <p>
                                    Né(e) le <?= date('d/m/Y', strtotime($enfant['dateNaissance'])) ?><br>
                                    Niveau: <?= htmlspecialchars($enfant['niveauScolaire']) ?><br>
                                    Classe: <?= htmlspecialchars($enfant['classe_nom'] ?? 'Non assignée') ?>
                                </p>
                            </div>
                            <span class="status-badge status-<?= $enfant['statut'] ?? 'en_attente' ?>">
                                <?= str_replace('_', ' ', $enfant['statut'] ?? 'En attente') ?>
                            </span>
                            <button class="child-action-btn" onclick="uploadDocument(<?= $enfant['idEleve'] ?>, '<?= htmlspecialchars($enfant['prenom']) ?>')" title="Ajouter un document">
                                <i class="fas fa-upload"></i>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- SECTION DOCUMENTS -->
        <div id="section-documents" class="section">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-folder-open"></i> Mes documents</h3>
                </div>
                <div class="card-body">
                    <div class="documents-grid">
                        <?php if (empty($documentsUploades)): ?>
                            <div class="empty-state">
                                <i class="fas fa-file-upload"></i>
                                <p>Aucun document uploadé pour le moment</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($documentsUploades as $doc): ?>
                                <div class="document-card">
                                    <div class="document-icon <?= $doc['estValide'] ? 'valide' : 'en-attente' ?>">
                                        <i class="fas fa-file-pdf"></i>
                                    </div>
                                    <div class="document-details">
                                        <h4><?= htmlspecialchars($doc['typeDocument']) ?></h4>
                                        <p>Pour: <?= htmlspecialchars($doc['prenom'] . ' ' . $doc['nom']) ?></p>
                                        <p class="document-date">Déposé le <?= date('d/m/Y', strtotime($doc['dateDepot'])) ?></p>
                                    </div>
                                    <div class="document-status">
                                        <?php if ($doc['estValide']): ?>
                                            <span class="status-badge status-inscrit">
                                                <i class="fas fa-check-circle"></i> Validé
                                            </span>
                                        <?php else: ?>
                                            <span class="status-badge status-en_attente">
                                                <i class="fas fa-clock"></i> En attente
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-upload"></i> Uploader un document</h3>
                </div>
                <div class="card-body">
                    <div class="children-list">
                        <?php foreach ($enfants as $enfant): ?>
                            <div class="child-item">
                                <div class="child-avatar"><?= strtoupper(substr($enfant['prenom'], 0, 1)) ?></div>
                                <div class="child-info">
                                    <h4><?= htmlspecialchars($enfant['prenom'] . ' ' . $enfant['nom']) ?></h4>
                                    <p>Cliquez pour ajouter des documents</p>
                                </div>
                                <button class="btn btn-primary" onclick="uploadDocument(<?= $enfant['idEleve'] ?>, '<?= htmlspecialchars($enfant['prenom']) ?>')">
                                    <i class="fas fa-upload"></i> Uploader
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- SECTION PAIEMENTS -->
        <div id="section-paiements" class="section">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-credit-card"></i> Échéances de paiement</h3>
                </div>
                <div class="card-body">
                    <?php if (empty($echeances)): ?>
                        <div class="empty-state">
                            <i class="fas fa-check-circle" style="color: #10b981;"></i>
                            <p>Aucune échéance en attente. Vous êtes à jour !</p>
                        </div>
                    <?php else: ?>
                        <div class="echeances-list">
                            <?php foreach ($echeances as $echeance): 
                                $isLate = (strtotime($echeance['date_echeance']) < time() && $echeance['statut'] == 'en_attente');
                            ?>
                                <div class="echeance-item <?= $isLate ? 'retard' : '' ?>">
                                    <div class="echeance-info">
                                        <h4>Tranche <?= $echeance['numero_tranche'] ?> - <?= htmlspecialchars($echeance['enfant_prenom']) ?></h4>
                                        <p class="date">
                                            <i class="fas fa-calendar-alt"></i> Date limite : <?= date('d/m/Y', strtotime($echeance['date_echeance'])) ?>
                                            <?php if($isLate): ?>
                                                <span style="color: #ef4444; font-weight: bold;">(En retard)</span>
                                            <?php endif; ?>
                                        </p>
                                        <p>Classe : <?= htmlspecialchars($echeance['classe_nom'] ?? 'N/A') ?></p>
                                    </div>
                                    <div class="echeance-montant">
                                        <span class="montant"><?= number_format($echeance['montant'], 0, ',', ' ') ?> FCFA</span>
                                        <span class="status-badge status-<?= $echeance['statut'] ?>">
                                            <?= ucfirst(str_replace('_', ' ', $echeance['statut'])) ?>
                                        </span>
                                    </div>
                                    <div class="echeance-action">
                                        <?php if ($echeance['statut'] == 'en_attente'): ?>
                                            <button class="btn btn-primary btn-sm" onclick="ouvrirPaiement(<?= $echeance['idEcheance'] ?>, <?= $echeance['montant'] ?>, '<?= addslashes($echeance['enfant_prenom']) ?>')">
                                                <i class="fas fa-money-bill-wave"></i> Payer
                                            </button>
                                        <?php elseif ($echeance['statut'] == 'paye'): ?>
                                            <button class="btn btn-secondary btn-sm" disabled>
                                                <i class="fas fa-check"></i> Payé
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- SECTION HISTORIQUE PAIEMENTS -->
        <!-- SECTION HISTORIQUE PAIEMENTS -->
<div id="section-historique" class="section">
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-history"></i> Historique des paiements</h3>
        </div>
        <div class="card-body">
            <?php
            // Récupérer l'historique des paiements
            $historique = $pdo->prepare("
                SELECT p.*, e.prenom, e.nom, e.idEleve
                FROM paiements p
                JOIN eleve e ON p.idEleve = e.idEleve
                WHERE p.idParent = ?
                ORDER BY p.date_paiement DESC
            ");
            $historique->execute([$_SESSION['user_id']]);
            $paiements = $historique->fetchAll();
            ?>
            
            <?php if (empty($paiements)): ?>
                <div class="empty-state">
                    <i class="fas fa-credit-card" style="font-size: 3rem; color: #94a3b8;"></i>
                    <p style="margin-top: 15px;">Aucun paiement effectué pour le moment</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Élève</th>
                                <th>Type</th>
                                <th>Montant</th>
                                <th>Référence</th>
                                <th>Reçu</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($paiements as $p): ?>
                            <tr>
                                <td><?= date('d/m/Y H:i', strtotime($p['date_paiement'])) ?></td>
                                <td><?= htmlspecialchars($p['prenom'] . ' ' . $p['nom']) ?></td>
                                <td>
                                    <?php 
                                    if ($p['type_paiement'] == 'inscription') {
                                        echo '<span class="badge bg-info">Inscription</span>';
                                    } elseif ($p['type_paiement'] == 'tranche') {
                                        echo '<span class="badge bg-warning">Tranche ' . $p['numero_tranche'] . '</span>';
                                    } else {
                                        echo '<span class="badge bg-success">Total</span>';
                                    }
                                    ?>
                                </td>
                                <td><strong><?= number_format($p['montant'], 0, ',', ' ') ?> FCFA</strong></td>
                                <td><small style="color: #64748b;"><?= $p['reference'] ?></small></td>
                                <td>
                                    <a href="recu_paiement.php?id=<?= $p['idPaiement'] ?>" class="btn btn-sm btn-primary" target="_blank">
                                        <i class="fas fa-file-pdf"></i> Voir reçu
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
    .badge {
        padding: 4px 8px;
        border-radius: 4px;
        font-size: 0.75rem;
        font-weight: 600;
    }
    .bg-info {
        background: #dbeafe;
        color: #1e40af;
    }
    .bg-warning {
        background: #fef3c7;
        color: #92400e;
    }
    .bg-success {
        background: #d1fae5;
        color: #065f46;
    }
    .table-responsive {
        overflow-x: auto;
    }
    .table {
        width: 100%;
        border-collapse: collapse;
    }
    .table th, .table td {
        padding: 12px;
        text-align: left;
        border-bottom: 1px solid #e2e8f0;
    }
    .table th {
        background: #f8fafc;
        font-weight: 600;
        color: #475569;
    }
    .table tr:hover {
        background: #f8fafc;
    }
</style>                   
    </main>

    <!-- Modal Nouvelle Inscription -->
    <div id="modalInscription" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-plus"></i> Nouvelle inscription</h3>
                <button class="close-btn" onclick="closeModal()"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body">
                <form id="formInscription" enctype="multipart/form-data">
                    <h4 style="margin-bottom: 15px; color: #4f46e5;">Informations de l'enfant</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nom *</label>
                            <input type="text" id="nom" class="form-input" required>
                        </div>
                        <div class="form-group">
                            <label>Prénom *</label>
                            <input type="text" id="prenom" class="form-input" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Date de naissance *</label>
                            <input type="date" id="dateNaissance" class="form-input" required>
                        </div>
                        <div class="form-group">
                            <label>Sexe *</label>
                            <select id="sexe" class="form-select" required>
                                <option value="">Sélectionner...</option>
                                <option value="M">Masculin</option>
                                <option value="F">Féminin</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Niveau scolaire *</label>
                            <select id="niveauScolaire" class="form-select" required>
                                <option value="">Sélectionner...</option>
                                <option value="Petite Section">Petite Section</option>
                                <option value="Moyenne Section">Moyenne Section</option>
                                <option value="Grande Section">Grande Section</option>
                                <option value="CP">CP</option>
                                <option value="CE1">CE1</option>
                                <option value="CE2">CE2</option>
                                <option value="CM1">CM1</option>
                                <option value="CM2">CM2</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Classe souhaitée *</label>
                            <select id="classeSelect" class="form-select" required>
                                <option value="">Choisir une classe...</option>
                                <?php foreach ($classesDispo as $c): ?>
                                <option value="<?= $c['idClasse'] ?>">
                                    <?= htmlspecialchars($c['nom']) ?> (<?= $c['niveau'] ?>) - 
                                    <?= $c['capaciteMax'] - $c['nbElevesInscrits'] ?> places
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <h4 style="margin: 20px 0 15px; color: #4f46e5;">Documents requis</h4>
                    <p style="color: #64748b; margin-bottom: 15px;">Veuillez fournir les documents suivants (format PDF, JPG ou PNG, max 5Mo chacun)</p>
                    
                    <div class="documents-requis">
                        <div class="document-upload-item">
                            <div class="document-info">
                                <i class="fas fa-file-pdf" style="color: #ef4444;"></i>
                                <span><strong>Bulletin année précédente</strong> *</span>
                            </div>
                            <input type="file" id="docBulletin" accept=".pdf,.jpg,.jpeg,.png" class="form-input" style="padding: 8px;" required>
                        </div>

                        <div class="document-upload-item">
                            <div class="document-info">
                                <i class="fas fa-file-pdf" style="color: #ef4444;"></i>
                                <span><strong>Carnet médical</strong> *</span>
                            </div>
                            <input type="file" id="docCarnet" accept=".pdf,.jpg,.jpeg,.png" class="form-input" style="padding: 8px;" required>
                        </div>

                        <div class="document-upload-item">
                            <div class="document-info">
                                <i class="fas fa-file-pdf" style="color: #ef4444;"></i>
                                <span><strong>Extrait de naissance</strong> *</span>
                            </div>
                            <input type="file" id="docNaissance" accept=".pdf,.jpg,.jpeg,.png" class="form-input" style="padding: 8px;" required>
                        </div>

                        <div class="document-upload-item">
                            <div class="document-info">
                                <i class="fas fa-image" style="color: #3b82f6;"></i>
                                <span><strong>Photo d'identité</strong> *</span>
                            </div>
                            <input type="file" id="docPhoto" accept=".jpg,.jpeg,.png" class="form-input" style="padding: 8px;" required>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal()">Annuler</button>
                <button class="btn btn-primary" onclick="soumettreInscriptionAvecDocuments()">
                    <i class="fas fa-check"></i> Soumettre l'inscription
                </button>
            </div>
        </div>
    </div>

    <!-- Modal Upload Document -->
    <div id="modalUpload" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-upload"></i> Uploader un document</h3>
                <button class="close-btn" onclick="closeUploadModal()"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body">
                <form id="formUpload" enctype="multipart/form-data">
                    <input type="hidden" id="uploadIdEleve">
                    <div class="form-group">
                        <label>Type de document *</label>
                        <select id="typeDocument" required>
                            <option value="">Sélectionner...</option>
                            <option value="Bulletin année précédente">Bulletin année précédente</option>
                            <option value="Carnet médical">Carnet médical</option>
                            <option value="Extrait de naissance">Extrait de naissance</option>
                            <option value="Photo d'identité">Photo d'identité</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Fichier *</label>
                        <input type="file" id="documentFile" accept=".pdf,.jpg,.jpeg,.png" required>
                        <small style="color: #64748b;">Formats acceptés: PDF, JPG, PNG (max 5Mo)</small>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeUploadModal()">Annuler</button>
                <button class="btn btn-success" onclick="uploadDocument()">Uploader</button>
            </div>
        </div>
    </div>

    <!-- Modal Paiement -->
    <div id="modalPaiement" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-credit-card"></i> Effectuer un paiement</h3>
                <button class="close-btn" onclick="document.getElementById('modalPaiement').classList.remove('active')"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body">
                <div style="text-align: center; margin-bottom: 20px;">
                    <h2 id="paiementMontant" style="color: #4f46e5; font-size: 2rem;">0 FCFA</h2>
                    <p>Pour : <span id="paiementEnfant" style="font-weight: bold;"></span></p>
                </div>
                
                <form id="formPaiement">
                    <input type="hidden" id="paiementIdEcheance">
                    
                    <div class="form-group">
                        <label>Mode de paiement</label>
                        <select id="modePaiement" class="form-select">
                            <option value="carte">Carte Bancaire (Visa/Mastercard)</option>
                            <option value="mobile_money">Mobile Money (Orange/MTN/Moov)</option>
                        </select>
                    </div>
                    
                    <div class="alert" style="background: #eff6ff; padding: 10px; border-radius: 8px; color: #1e40af; font-size: 0.9rem; margin-top: 15px;">
                        <i class="fas fa-info-circle"></i> Ceci est une simulation. Aucun débit réel ne sera effectué.
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="document.getElementById('modalPaiement').classList.remove('active')">Annuler</button>
                <button class="btn btn-success" onclick="confirmerPaiement()">Confirmer le paiement</button>
            </div>
        </div>
    </div>

    <script>
        let currentEleveId = null;

        function showSection(section) {
            document.querySelectorAll('.nav-item').forEach(item => item.classList.remove('active'));
            document.querySelectorAll('.section').forEach(s => s.classList.remove('active'));
            
            document.getElementById('section-' + section).classList.add('active');
            event.currentTarget.classList.add('active');
        }

        function openNewInscriptionModal() {
            document.getElementById('modalInscription').classList.add('active');
        }

        function closeModal() {
            document.getElementById('modalInscription').classList.remove('active');
            document.getElementById('formInscription').reset();
        }

        function soumettreInscriptionAvecDocuments() {
            const nom = document.getElementById('nom').value.trim();
            const prenom = document.getElementById('prenom').value.trim();
            const dateNaissance = document.getElementById('dateNaissance').value;
            const sexe = document.getElementById('sexe').value;
            const niveauScolaire = document.getElementById('niveauScolaire').value;
            const idClasse = document.getElementById('classeSelect').value;

            const docBulletin = document.getElementById('docBulletin').files[0];
            const docCarnet = document.getElementById('docCarnet').files[0];
            const docNaissance = document.getElementById('docNaissance').files[0];
            const docPhoto = document.getElementById('docPhoto').files[0];

            if (!nom || !prenom || !dateNaissance || !sexe || !niveauScolaire || !idClasse) {
                // alert('Veuillez remplir tous les champs obligatoires pour l\'enfant.');
                return;
            }

            if (!docBulletin || !docCarnet || !docNaissance || !docPhoto) {
                // alert('Veuillez uploader tous les documents requis.');
                return;
            }

            const allowedTypes = ['application/pdf', 'image/jpeg', 'image/jpg', 'image/png'];
            const docs = [docBulletin, docCarnet, docNaissance, docPhoto];
            
            for (let doc of docs) {
                if (!allowedTypes.includes(doc.type)) {
                    // alert('Format de fichier non autorisé pour ' + doc.name + '. Utilisez PDF, JPG ou PNG.');
                    console.error('Format de fichier non autorisé pour ' + doc.name + '. Utilisez PDF, JPG ou PNG.');
                    // Consider a more subtle UI feedback here if alerts are not allowed.
                    return;
                }
                if (doc.size > 5 * 1024 * 1024) {
                    // alert('Le fichier ' + doc.name + ' est trop volumineux (max 5Mo).');
                    console.error('Le fichier ' + doc.name + ' est trop volumineux (max 5Mo).');
                    // Consider a more subtle UI feedback here if alerts are not allowed.
                    return;
                }
            }

            const formData = new FormData();
            formData.append('action', 'inscription_avec_documents');
            formData.append('nom', nom);
            formData.append('prenom', prenom);
            formData.append('dateNaissance', dateNaissance);
            formData.append('sexe', sexe);
            formData.append('niveauScolaire', niveauScolaire);
            formData.append('idClasse', idClasse);
            formData.append('docBulletin', docBulletin);
            formData.append('docCarnet', docCarnet);
            formData.append('docNaissance', docNaissance);
            formData.append('docPhoto', docPhoto);

            const submitBtn = document.querySelector('#modalInscription .btn-primary');
            const originalText = submitBtn.innerHTML;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Inscription en cours...';

            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    closeModal();
                    alert('✅ ' + data.message);
                    location.reload();
                } else {
                    alert('❌ Erreur: ' + data.message);
                }
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            })
            .catch(err => {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            });
        }

        function uploadDocument(idEleve, prenom) {
            currentEleveId = idEleve;
            document.getElementById('uploadIdEleve').value = idEleve;
            document.getElementById('modalUpload').classList.add('active');
        }

        function closeUploadModal() {
            document.getElementById('modalUpload').classList.remove('active');
            document.getElementById('formUpload').reset();
        }

        function uploadDocument() {
            const typeDocument = document.getElementById('typeDocument').value;
            const file = document.getElementById('documentFile').files[0];
            const idEleve = document.getElementById('uploadIdEleve').value;

            if (!typeDocument) {
                // alert('Veuillez sélectionner un type de document.');
                return;
            }

            if (!file) {
                // alert('Veuillez sélectionner un fichier.');
                return;
            }

            const allowedTypes = ['application/pdf', 'image/jpeg', 'image/jpg', 'image/png'];
            if (!allowedTypes.includes(file.type)) {
                // alert('Format non autorisé. Utilisez PDF, JPG ou PNG.');
                console.error('Format non autorisé. Utilisez PDF, JPG ou PNG.');
                // Consider a more subtle UI feedback here if alerts are not allowed.
                return;
            }

            if (file.size > 5 * 1024 * 1024) {
                // alert('Fichier trop grand (max 5Mo).');
                console.error('Fichier trop grand (max 5Mo).');
                // Consider a more subtle UI feedback here if alerts are not allowed.
                return;
            }

            const submitBtn = document.querySelector('#modalUpload .btn-success');
            const originalText = submitBtn.innerHTML;
            const formData = new FormData();
            formData.append('action', 'upload_document');
            formData.append('idEleve', idEleve);
            formData.append('typeDocument', typeDocument);
            formData.append('document', file);

            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Upload...';

            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(async response => {
                const text = await response.text();
                try {
                    return JSON.parse(text);
                } catch (e) {
                    throw new Error('Réponse non-JSON: ' + text);
                }
            })
            .then(data => {
                if (data.success) {
                    closeUploadModal();
                    alert('✅ ' + data.message);
                    location.reload();
                } else {
                    alert('❌ Erreur: ' + data.message);
                }
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            })
            .catch(err => {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalText;
            });
        }

        function ouvrirPaiement(idEcheance, montant, enfant) {
            document.getElementById('paiementIdEcheance').value = idEcheance;
            document.getElementById('paiementMontant').textContent = new Intl.NumberFormat('fr-FR').format(montant) + ' FCFA';
            document.getElementById('paiementEnfant').textContent = enfant;
            document.getElementById('modalPaiement').classList.add('active');
        }

        function confirmerPaiement() {
            const idEcheance = document.getElementById('paiementIdEcheance').value;
            const mode = document.getElementById('modePaiement').value;
            
            const btn = document.querySelector('#modalPaiement .btn-success');
            const originalText = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Traitement...';

            // Utiliser l'API de simulation
            fetch('../api/simuler_paiement.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    idEcheance: idEcheance,
                    modePaiement: mode
                })
            })
            .then(res => res.json())
            .then(data => {
                if(data.success) {
                    // Rediriger vers la page du reçu
                    window.location.href = 'recu_paiement.php?id=' + data.idPaiement;
                } else {
                    alert('❌ Erreur de paiement: ' + data.message);
                }
                btn.disabled = false;
                btn.innerHTML = originalText;
            })
            .catch(err => {
                btn.disabled = false;
                btn.innerHTML = originalText;
            });
        }

        function toggleNotifications() {
            // Logique de notification silencieuse
        }
    </script>
</body>
</html>