<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

if (getUserType() !== 'scolarite') {
    header('Location: ../index.php');
    exit;
}

// Récupérer les infos de l'agent connecté
$stmt = $pdo->prepare("
    SELECT s.*, u.nom, u.prenom, u.email 
    FROM scolarite s 
    JOIN utilisateur u ON s.idScolarite = u.idUtilisateur 
    WHERE s.idScolarite = ?
");
$stmt->execute([$_SESSION['user_id']]);
$agent = $stmt->fetch();

// Si l'agent n'existe pas, créer une entrée
if (!$agent) {
    try {
        $stmt = $pdo->prepare("INSERT INTO scolarite (idScolarite, matricule) VALUES (?, ?)");
        $stmt->execute([$_SESSION['user_id'], 'SCOL' . $_SESSION['user_id']]);
        
        // Recharger
        $stmt->execute([$_SESSION['user_id']]);
        $agent = $stmt->fetch();
    } catch (PDOException $e) {
        // Ignorer si déjà existant
    }
}

// Statistiques
$stats = [
    'total_demandes' => $pdo->query("SELECT COUNT(*) FROM demandeInscription")->fetchColumn() ?: 0,
    'en_attente' => $pdo->query("SELECT COUNT(*) FROM demandeInscription WHERE statut = 'en_attente'")->fetchColumn() ?: 0,
    'documents_en_cours' => $pdo->query("SELECT COUNT(*) FROM demandeInscription WHERE statut = 'documents_en_cours'")->fetchColumn() ?: 0,
    'a_valider' => $pdo->query("SELECT COUNT(*) FROM demandeInscription WHERE statut = 'verifiee'")->fetchColumn() ?: 0,
    'inscrits' => $pdo->query("SELECT COUNT(*) FROM demandeInscription WHERE statut = 'inscrit'")->fetchColumn() ?: 0,
    'refusees' => $pdo->query("SELECT COUNT(*) FROM demandeInscription WHERE statut = 'refusee'")->fetchColumn() ?: 0,
    'total_eleves' => $pdo->query("SELECT COUNT(*) FROM eleve")->fetchColumn() ?: 0,
    'documents_non_valides' => $pdo->query("SELECT COUNT(*) FROM document WHERE estValide = 0")->fetchColumn() ?: 0
];

// Classes disponibles
$classes = $pdo->query("
    SELECT * FROM classe 
    WHERE anneeScolaire = '2024-2025' 
    ORDER BY niveau, nom
")->fetchAll();

// Élèves avec détails complets
$eleves = $pdo->query("
    SELECT e.*, 
           c.nom as classe_nom, 
           u.nom as parent_nom, 
           u.prenom as parent_prenom,
           u.email as parent_email,
           p.telephone as parent_telephone,
           d.statut as statut_inscription,
           d.idDemande,
           (SELECT COUNT(*) FROM document WHERE idEleve = e.idEleve) as total_documents,
           (SELECT COUNT(*) FROM document WHERE idEleve = e.idEleve AND estValide = 1) as documents_valides
    FROM eleve e
    LEFT JOIN classe c ON e.idClasse = c.idClasse
    LEFT JOIN parent p ON e.idParent = p.idParent
    LEFT JOIN utilisateur u ON p.idParent = u.idUtilisateur
    LEFT JOIN demandeInscription d ON e.idEleve = d.idEleve AND d.anneeScolaire = '2024-2025'
    ORDER BY e.nom, e.prenom
")->fetchAll();

// Demandes
$demandes = $pdo->query("
    SELECT d.*, 
           e.nom as enfant_nom, e.prenom as enfant_prenom,
           e.dateNaissance, e.sexe, e.niveauScolaire,
           u.nom as parent_nom, u.prenom as parent_prenom,
           p.telephone, u.email as parent_email
    FROM demandeInscription d
    JOIN eleve e ON d.idEleve = e.idEleve
    JOIN parent p ON d.idParent = p.idParent
    JOIN utilisateur u ON p.idParent = u.idUtilisateur
    ORDER BY d.dateSoumission DESC
    LIMIT 50
")->fetchAll();

// Documents en attente
$docsEnAttente = $pdo->query("
    SELECT doc.*, e.nom, e.prenom, e.idEleve
    FROM document doc
    JOIN eleve e ON doc.idEleve = e.idEleve
    WHERE doc.estValide = 0
    ORDER BY doc.dateDepot DESC
    LIMIT 10
")->fetchAll();

// Traitement des actions POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    $action = $_POST['action'] ?? '';
    
    // VALIDER UNE DEMANDE
    if ($action === 'valider_demande') {
        $idDemande = $_POST['idDemande'] ?? 0;
        
        try {
            $pdo->beginTransaction();
            
            // Vérifier que la demande existe
            $stmt = $pdo->prepare("SELECT idEleve, idParent FROM demandeInscription WHERE idDemande = ?");
            $stmt->execute([$idDemande]);
            $demande = $stmt->fetch();
            
            if (!$demande) {
                throw new Exception("Demande non trouvée");
            }
            
            // Mettre à jour la demande
            $stmt = $pdo->prepare("UPDATE demandeInscription SET statut = 'acceptee' WHERE idDemande = ?");
            $stmt->execute([$idDemande]);
            
            // Notifier le directeur
            $stmt = $pdo->prepare("
                INSERT INTO notification (idDestinataire, message, type, dateEnvoi)
                SELECT u.idUtilisateur, CONCAT('Une demande d''inscription pour ', e.prenom, ' ', e.nom, ' est prête pour votre approbation.'), 'approbation', NOW()
                FROM utilisateur u
                JOIN eleve e ON e.idEleve = ?
                WHERE u.type_utilisateur = 'directeur' LIMIT 1
            ");
            $stmt->execute([$demande['idEleve']]);
    
            // Notifier le parent
            $stmt = $pdo->prepare("
                INSERT INTO notification (idDestinataire, message, type, dateEnvoi)
                VALUES (?, 'La demande d''inscription de votre enfant a été vérifiée et est en attente d''approbation finale.', 'validation', NOW())
            ");
            $stmt->execute([$demande['idParent']]);
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Demande transmise au directeur pour approbation.']);
            
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // REFUSER UNE DEMANDE
    if ($action === 'refuser_demande') {
        $idDemande = $_POST['idDemande'] ?? 0;
        $motif = $_POST['motif'] ?? '';
        
        if (empty($motif)) {
            echo json_encode(['success' => false, 'message' => 'Le motif du refus est requis']);
            exit;
        }
        
        try {
            $pdo->beginTransaction();
    
            $stmt = $pdo->prepare("SELECT idParent, idEleve FROM demandeInscription WHERE idDemande = ?");
            $stmt->execute([$idDemande]);
            $demande = $stmt->fetch();
    
            if (!$demande) {
                throw new Exception("Demande non trouvée");
            }
    
            $stmt = $pdo->prepare("UPDATE demandeInscription SET statut = 'refusee', commentaire = ? WHERE idDemande = ?");
            $stmt->execute([$motif, $idDemande]);
    
            // Notifier le parent
            $stmt = $pdo->prepare("
                INSERT INTO notification (idDestinataire, message, type, dateEnvoi)
                VALUES (?, CONCAT('La demande d''inscription de votre enfant a été refusée. Motif : ', ?), 'refus', NOW())
            ");
            $stmt->execute([$demande['idParent'], $motif]);
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Demande refusée']);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // VALIDER UN DOCUMENT
    if ($action === 'valider_document') {
        $idDocument = $_POST['idDocument'] ?? 0;
        
        try {
            $stmt = $pdo->prepare("UPDATE document SET estValide = 1, dateValidation = NOW() WHERE idDocument = ?");
            $stmt->execute([$idDocument]);
            echo json_encode(['success' => true, 'message' => 'Document validé']);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // AJOUTER UN ÉLÈVE
    if ($action === 'ajouter_eleve') {
        $nom = $_POST['nom'] ?? '';
        $prenom = $_POST['prenom'] ?? '';
        $dateNaissance = $_POST['dateNaissance'] ?? '';
        $sexe = $_POST['sexe'] ?? '';
        $niveauScolaire = $_POST['niveauScolaire'] ?? '';
        $idClasse = $_POST['idClasse'] ?? null;
        $idParent = $_POST['idParent'] ?? null;
        
        try {
            $stmt = $pdo->prepare("
                INSERT INTO eleve (idParent, nom, prenom, dateNaissance, sexe, niveauScolaire, idClasse)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$idParent, $nom, $prenom, $dateNaissance, $sexe, $niveauScolaire, $idClasse]);
            
            echo json_encode(['success' => true, 'message' => 'Élève ajouté avec succès']);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // MODIFIER UN ÉLÈVE
    if ($action === 'modifier_eleve') {
        $idEleve = $_POST['idEleve'] ?? 0;
        $nom = $_POST['nom'] ?? '';
        $prenom = $_POST['prenom'] ?? '';
        $dateNaissance = $_POST['dateNaissance'] ?? '';
        $sexe = $_POST['sexe'] ?? '';
        $niveauScolaire = $_POST['niveauScolaire'] ?? '';
        $idClasse = $_POST['idClasse'] ?? null;
        $idParent = $_POST['idParent'] ?? null;
        
        try {
            $stmt = $pdo->prepare("
                UPDATE eleve 
                SET nom = ?, prenom = ?, dateNaissance = ?, sexe = ?, niveauScolaire = ?, idClasse = ?, idParent = ?
                WHERE idEleve = ?
            ");
            $stmt->execute([$nom, $prenom, $dateNaissance, $sexe, $niveauScolaire, $idClasse, $idParent, $idEleve]);
            
            echo json_encode(['success' => true, 'message' => 'Élève modifié avec succès']);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // CHANGER CLASSE ELEVE
    if ($action === 'changer_classe_eleve') {
        $idEleve = $_POST['idEleve'] ?? 0;
        $idClasse = !empty($_POST['idClasse']) ? $_POST['idClasse'] : null;
        
        $stmt = $pdo->prepare("UPDATE eleve SET idClasse = ? WHERE idEleve = ?");
        $stmt->execute([$idClasse, $idEleve]);
        
        echo json_encode(['success' => true, 'message' => 'Classe modifiée.']);
        exit;
    }
    
    // SUPPRIMER UN ÉLÈVE
    if ($action === 'supprimer_eleve') {
        $idEleve = $_POST['idEleve'] ?? 0;
        
        try {
            // Vérifier s'il y a des documents liés
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM document WHERE idEleve = ?");
            $stmt->execute([$idEleve]);
            $nbDocs = $stmt->fetchColumn();
            
            if ($nbDocs > 0) {
                // Supprimer d'abord les documents
                $pdo->prepare("DELETE FROM document WHERE idEleve = ?")->execute([$idEleve]);
            }
            
            // Supprimer les demandes liées
            $pdo->prepare("DELETE FROM demandeInscription WHERE idEleve = ?")->execute([$idEleve]);
            
            // Supprimer l'élève
            $pdo->prepare("DELETE FROM eleve WHERE idEleve = ?")->execute([$idEleve]);
            
            echo json_encode(['success' => true, 'message' => 'Élève supprimé avec succès']);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // VOIR LES DÉTAILS D'UN ÉLÈVE
    if ($action === 'voir_eleve') {
        $idEleve = $_POST['idEleve'] ?? 0;
        
        try {
            $stmt = $pdo->prepare("
                SELECT e.*, c.nom as classe_nom, 
                       u.nom as parent_nom, u.prenom as parent_prenom, u.email as parent_email,
                       p.telephone as parent_telephone,
                       d.statut as statut_inscription
                FROM eleve e
                LEFT JOIN classe c ON e.idClasse = c.idClasse
                LEFT JOIN parent p ON e.idParent = p.idParent
                LEFT JOIN utilisateur u ON p.idParent = u.idUtilisateur
                LEFT JOIN demandeInscription d ON e.idEleve = d.idEleve AND d.anneeScolaire = '2024-2025'
                WHERE e.idEleve = ?
            ");
            $stmt->execute([$idEleve]);
            $eleve = $stmt->fetch();
            
            // Récupérer les documents de l'élève
            $stmt = $pdo->prepare("SELECT * FROM document WHERE idEleve = ? ORDER BY dateDepot DESC");
            $stmt->execute([$idEleve]);
            $documents = $stmt->fetchAll();
            
            echo json_encode(['success' => true, 'eleve' => $eleve, 'documents' => $documents]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // VOIR LES DÉTAILS D'UNE DEMANDE
    if ($action === 'voir_demande') {
        $idDemande = $_POST['idDemande'] ?? 0;
        
        try {
            $stmt = $pdo->prepare("
                SELECT d.*, 
                       e.nom as enfant_nom, e.prenom as enfant_prenom,
                       e.dateNaissance, e.sexe, e.niveauScolaire, e.idEleve,
                       u.nom as parent_nom, u.prenom as parent_prenom,
                       p.telephone, u.email as parent_email
                FROM demandeInscription d
                JOIN eleve e ON d.idEleve = e.idEleve
                JOIN parent p ON d.idParent = p.idParent
                JOIN utilisateur u ON p.idParent = u.idUtilisateur
                WHERE d.idDemande = ?
            ");
            $stmt->execute([$idDemande]);
            $demande = $stmt->fetch(PDO::FETCH_ASSOC);
    
            if (!$demande) {
                throw new Exception("Demande non trouvée.");
            }
    
            // Récupérer les documents de l'élève
            $stmt = $pdo->prepare("SELECT * FROM document WHERE idEleve = ? ORDER BY dateDepot DESC");
            $stmt->execute([$demande['idEleve']]);
            $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode(['success' => true, 'demande' => $demande, 'documents' => $documents]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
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
    <title>Espace Scolarité - Gestion complète</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        /* Styles identiques à ton code original */
        :root {
            --primary: #4f46e5;
            --primary-light: #6366f1;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #3b82f6;
            --dark: #0f172a;
            --gray: #64748b;
            --light: #f8fafc;
            --sidebar-width: 280px;
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Segoe UI', system-ui, sans-serif;
            background: #f1f5f9;
            color: var(--dark);
            line-height: 1.6;
            display: flex;
        }
        
        .sidebar {
            width: var(--sidebar-width);
            background: var(--dark);
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
        }
        
        .sidebar-header {
            padding: 25px;
            background: rgba(0,0,0,0.2);
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .sidebar-header h2 {
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .sidebar-header p {
            font-size: 0.85rem;
            color: #94a3b8;
            margin-top: 5px;
        }
        
        .nav-menu {
            padding: 20px 0;
        }
        
        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 25px;
            color: #94a3b8;
            text-decoration: none;
            transition: all 0.3s;
            border-left: 3px solid transparent;
            cursor: pointer;
        }
        
        .nav-item:hover, .nav-item.active {
            color: white;
            background: rgba(255,255,255,0.05);
            border-left-color: var(--primary);
        }
        
        .nav-item i {
            width: 20px;
            text-align: center;
        }
        
        .nav-section {
            padding: 0 25px;
            margin-top: 20px;
            font-size: 0.75rem;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.05em;
        }
        
        .main-content {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            width: calc(100% - var(--sidebar-width));
        }
        
        .top-bar {
            background: white;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .page-title h1 {
            font-size: 1.5rem;
            color: var(--dark);
        }
        
        .page-title p {
            color: var(--gray);
            font-size: 0.9rem;
        }
        
        .user-menu {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .user-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            padding: 8px 12px;
            border-radius: 8px;
            transition: background 0.3s;
        }
        
        .user-profile:hover {
            background: #f1f5f9;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            background: var(--primary);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }
        
        .content-wrapper {
            padding: 30px;
        }
        
        .section {
            display: none;
            animation: fadeIn 0.4s ease;
        }
        
        .section.active {
            display: block;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 24px;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            position: relative;
            overflow: hidden;
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
        }
        
        .stat-card.primary::before { background: var(--primary); }
        .stat-card.success::before { background: var(--success); }
        .stat-card.warning::before { background: var(--warning); }
        .stat-card.danger::before { background: var(--danger); }
        
        .stat-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 12px;
        }
        
        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        
        .stat-icon.blue { background: #dbeafe; color: #2563eb; }
        .stat-icon.green { background: #d1fae5; color: #059669; }
        .stat-icon.orange { background: #ffedd5; color: #ea580c; }
        .stat-icon.red { background: #fee2e2; color: #dc2626; }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 4px;
        }
        
        .stat-label {
            color: var(--gray);
            font-size: 0.9rem;
        }
        
        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            margin-bottom: 24px;
        }
        
        .card-header {
            padding: 20px 24px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .card-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--dark);
        }
        
        .card-body {
            padding: 24px;
        }
        
        .grid-2 {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 24px;
        }
        
        .grid-3 {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
        }
        
        .table-container {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        
        th {
            font-weight: 600;
            color: var(--gray);
            font-size: 0.75rem;
            text-transform: uppercase;
            background: #f8fafc;
        }
        
        tr:hover {
            background: #f8fafc;
        }
        
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-en_attente { background: #fef3c7; color: #92400e; }
        .status-acceptee { background: #dbeafe; color: #1e40af; }
        .status-inscrit { background: #d1fae5; color: #065f46; }
        .status-refusee { background: #fee2e2; color: #991b1b; }
        .status-documents_en_cours { background: #e0e7ff; color: #3730a3; }
        
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            border: none;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-primary { background: var(--primary); color: white; }
        .btn-success { background: var(--success); color: white; }
        .btn-danger { background: var(--danger); color: white; }
        .btn-warning { background: var(--warning); color: white; }
        .btn-secondary { background: #f1f5f9; color: var(--gray); }
        .btn-info { background: #3b82f6; color: white; }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        .btn-sm { padding: 6px 12px; font-size: 0.8rem; }
        
        .action-btns {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(4px);
        }
        
        .modal.active {
            display: flex;
        }
        
        .modal-content {
            background: white;
            border-radius: 16px;
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            animation: modalSlide 0.3s ease;
        }
        
        @keyframes modalSlide {
            from { opacity: 0; transform: scale(0.9) translateY(20px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }
        
        .modal-header {
            padding: 24px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-body {
            padding: 24px;
        }
        
        .modal-footer {
            padding: 20px 24px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: flex-end;
            gap: 12px;
        }
        
        .close-btn {
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--gray);
            cursor: pointer;
            padding: 4px;
            border-radius: 4px;
            transition: all 0.3s;
        }
        
        .close-btn:hover {
            background: #f1f5f9;
            color: var(--dark);
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--dark);
        }
        
        .form-input, .form-select, .form-textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-size: 0.95rem;
            transition: all 0.3s;
        }
        
        .form-input:focus, .form-select:focus, .form-textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }
        
        .progress-bar {
            width: 100%;
            height: 8px;
            background: #e2e8f0;
            border-radius: 4px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: var(--primary);
            border-radius: 4px;
            transition: width 0.3s;
        }
        
        .document-item {
            display: flex;
            align-items: center;
            padding: 16px;
            background: #f8fafc;
            border-radius: 10px;
            margin-bottom: 12px;
            border-left: 4px solid var(--warning);
            transition: all 0.3s;
        }
        
        .document-item:hover {
            background: #f1f5f9;
            transform: translateX(4px);
        }
        
        .document-icon {
            width: 50px;
            height: 50px;
            background: var(--primary);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            margin-right: 16px;
        }
        
        .document-info {
            flex: 1;
        }
        
        .document-info h4 {
            color: var(--dark);
            margin-bottom: 4px;
        }
        
        .document-info p {
            color: var(--gray);
            font-size: 0.85rem;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--gray);
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 16px;
            opacity: 0.5;
        }
        
        .badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .badge-success {
            background: #d1fae5;
            color: #065f46;
        }
        
        .badge-warning {
            background: #fef3c7;
            color: #92400e;
        }
        
        .badge-danger {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .badge-info {
            background: #dbeafe;
            color: #1e40af;
        }
        
        @media (max-width: 1024px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.open {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
                width: 100%;
            }
            
            .grid-2, .grid-3 {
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
    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h2><i class="fas fa-school"></i> Espace Scolarité</h2>
            <p>Gestion complète</p>
        </div>
        
        <nav class="nav-menu">
            <div class="nav-section" style="margin-top: 0;">Menu Principal</div>
            
            <div class="nav-item active" onclick="showSection('dashboard')">
                <i class="fas fa-tachometer-alt"></i>
                <span>Tableau de bord</span>
            </div>
            
            <div class="nav-item" onclick="showSection('demandes')">
                <i class="fas fa-clipboard-list"></i>
                <span>Demandes</span>
            </div>
            
            <div class="nav-item" onclick="showSection('documents')">
                <i class="fas fa-folder-open"></i>
                <span>Documents</span>
            </div>
            
            <div class="nav-item" onclick="showSection('archives_paiements')">
                <i class="fas fa-file-invoice-dollar"></i>
                <span>Archives Paiements</span>
            </div>

            <div class="nav-section">Gestion</div>
            
            <div class="nav-item" onclick="showSection('eleves')">
                <i class="fas fa-users"></i>
                <span>Élèves</span>
            </div>
            
            <div class="nav-item" onclick="showSection('classes')">
                <i class="fas fa-chalkboard"></i>
                <span>Classes</span>
            </div>
            
            <div class="nav-section">Système</div>
            
            <a href="../api/logout.php" class="nav-item">
                <i class="fas fa-sign-out-alt"></i>
                <span>Déconnexion</span>
            </a>
        </nav>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <!-- Top Bar -->
        <header class="top-bar">
            <div class="page-title">
                <h1 id="pageTitle">Tableau de bord - Scolarité</h1>
                <p>Année scolaire 2024-2025</p>
            </div>
            
            <div class="user-menu">
                <button class="btn btn-sm btn-secondary" onclick="refreshData()">
                    <i class="fas fa-sync-alt"></i>
                </button>
                
                <div class="user-profile">
                    <div class="user-avatar">
                        <?= strtoupper(substr($agent['prenom'] ?? 'A', 0, 1)) ?>
                    </div>
                    <div>
                        <div style="font-weight: 600;"><?= htmlspecialchars($agent['prenom'] . ' ' . $agent['nom']) ?></div>
                        <div style="font-size: 0.8rem; color: var(--gray);">Agent Scolarité</div>
                    </div>
                </div>
            </div>
        </header>

        <div class="content-wrapper">
            <!-- SECTION DASHBOARD -->
            <section id="section-dashboard" class="section active">
                <!-- Stats Cards -->
                <div class="stats-grid">
                    <div class="stat-card primary">
                        <div class="stat-header">
                            <div class="stat-icon blue">
                                <i class="fas fa-clipboard-list"></i>
                            </div>
                        </div>
                        <div class="stat-value"><?= $stats['total_demandes'] ?></div>
                        <div class="stat-label">Total demandes</div>
                    </div>
                    
                    <div class="stat-card warning">
                        <div class="stat-header">
                            <div class="stat-icon orange">
                                <i class="fas fa-clock"></i>
                            </div>
                        </div>
                        <div class="stat-value"><?= $stats['en_attente'] ?></div>
                        <div class="stat-label">En attente</div>
                    </div>
                    
                    <div class="stat-card" style="border-left-color: #8b5cf6;">
                        <div class="stat-header">
                            <div class="stat-icon" style="background: #ede9fe; color: #8b5cf6;">
                                <i class="fas fa-file-alt"></i>
                            </div>
                        </div>
                        <div class="stat-value"><?= $stats['documents_en_cours'] ?></div>
                        <div class="stat-label">Documents en cours</div>
                    </div>
                    
                    <div class="stat-card danger">
                        <div class="stat-header">
                            <div class="stat-icon red">
                                <i class="fas fa-check-circle"></i>
                            </div>
                        </div>
                        <div class="stat-value"><?= $stats['a_valider'] + $pdo->query("SELECT COUNT(*) FROM demandeInscription WHERE statut = 'acceptee'")->fetchColumn() ?></div>
                        <div class="stat-label">Prêt pour dir.</div>
                    </div>
                    
                    <div class="stat-card success">
                        <div class="stat-header">
                            <div class="stat-icon green">
                                <i class="fas fa-user-graduate"></i>
                            </div>
                        </div>
                        <div class="stat-value"><?= $stats['inscrits'] ?></div>
                        <div class="stat-label">Inscrits</div>
                    </div>
                    
                    <div class="stat-card" style="border-left-color: #6b7280;">
                        <div class="stat-header">
                            <div class="stat-icon" style="background: #f3f4f6; color: #6b7280;">
                                <i class="fas fa-times-circle"></i>
                            </div>
                        </div>
                        <div class="stat-value"><?= $stats['refusees'] ?></div>
                        <div class="stat-label">Refusées</div>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-clock"></i> Demandes en attente</h3>
                            <button class="btn btn-sm btn-primary" onclick="showSection('demandes')">
                                Voir tout <i class="fas fa-arrow-right"></i>
                            </button>
                        </div>
                        <div class="card-body">
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Élève</th>
                                            <th>Parent</th>
                                            <th>Date</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $enAttente = array_filter($demandes, fn($d) => $d['statut'] === 'en_attente');
                                        if (count($enAttente) > 0):
                                            foreach (array_slice($enAttente, 0, 5) as $d): 
                                        ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($d['enfant_prenom'] . ' ' . $d['enfant_nom']) ?></strong></td>
                                            <td><?= htmlspecialchars($d['parent_prenom'] . ' ' . $d['parent_nom']) ?><br><small><?= $d['telephone'] ?></small></td>
                                            <td><?= date('d/m', strtotime($d['dateSoumission'])) ?></td>
                                            <td>
                                                <div class="action-btns">
                                                    <button class="btn btn-sm btn-success" onclick="ouvrirModalValidation(<?= $d['idDemande'] ?>)">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-danger" onclick="ouvrirModalRefus(<?= $d['idDemande'] ?>)">
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php 
                                            endforeach;
                                        else:
                                        ?>
                                        <tr><td colspan="4" style="text-align: center; padding: 30px;">Aucune demande en attente</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-file-alt"></i> Documents à valider</h3>
                            <button class="btn btn-sm btn-primary" onclick="showSection('documents')">
                                Voir tout <i class="fas fa-arrow-right"></i>
                            </button>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($docsEnAttente)): 
                                foreach (array_slice($docsEnAttente, 0, 3) as $doc): ?>
                                <div class="document-item">
                                    <div class="document-icon">
                                        <i class="fas fa-file-pdf"></i>
                                    </div>
                                    <div class="document-info">
                                        <h4><?= htmlspecialchars($doc['typeDocument']) ?></h4>
                                        <p><?= htmlspecialchars($doc['prenom'] . ' ' . $doc['nom']) ?></p>
                                    </div>
                                    <button class="btn btn-sm btn-success" onclick="validerDocument(<?= $doc['idDocument'] ?>)">
                                        <i class="fas fa-check"></i>
                                    </button>
                                </div>
                                <?php endforeach; 
                            else: ?>
                            <div class="empty-state">
                                <i class="fas fa-check-circle"></i>
                                <p>Aucun document en attente</p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SECTION DEMANDES -->
            <section id="section-demandes" class="section">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-clipboard-list"></i> Toutes les demandes</h3>
                        <select class="form-select" style="width: 200px;" onchange="filtrerDemandes(this.value)">
                            <option value="">Tous les statuts</option>
                            <option value="en_attente">En attente</option>
                            <option value="documents_en_cours">Documents en cours</option>
                            <option value="verifiee">Vérifiée</option>
                            <option value="inscrit">Inscrit</option>
                            <option value="refusee">Refusée</option>
                        </select>
                    </div>
                    <div class="card-body">
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Élève</th>
                                        <th>Parent</th>
                                        <th>Date</th>
                                        <th>Statut</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="demandesTable">
                                    <?php foreach ($demandes as $d): ?>
                                    <tr data-statut="<?= $d['statut'] ?>">
                                        <td>
                                            <strong><?= htmlspecialchars($d['enfant_prenom'] . ' ' . $d['enfant_nom']) ?></strong>
                                            <br>
                                            <small style="color: #64748b;">
                                                <i class="fas fa-calendar-alt"></i> Né: <?= date('d/m/Y', strtotime($d['dateNaissance'])) ?><br>
                                                <i class="fas fa-venus-mars"></i> <?= $d['sexe'] === 'M' ? 'Garçon' : 'Fille' ?><br>
                                                <i class="fas fa-graduation-cap"></i> <?= htmlspecialchars($d['niveauScolaire']) ?>
                                            </small>
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($d['parent_prenom'] . ' ' . $d['parent_nom']) ?><br>
                                            <small>
                                                <i class="fas fa-phone"></i> <?= $d['telephone'] ?><br>
                                                <i class="fas fa-envelope"></i> <?= $d['parent_email'] ?>
                                            </small>
                                        </td>
                                        <td><?= date('d/m/Y', strtotime($d['dateSoumission'])) ?></td>
                                        <td>
                                            <span class="status-badge status-<?= $d['statut'] ?>">
                                                <?= str_replace(['_', 'verifiee'], [' ', 'Acceptée'], $d['statut']) ?>
                                            </span>
                                            <?php if (!empty($d['commentaire'])): ?>
                                                <br><small title="<?= htmlspecialchars($d['commentaire']) ?>">📝 <?= substr($d['commentaire'], 0, 20) ?>...</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="action-btns">
                                                <?php 
                                                if (!in_array($d['statut'], ['acceptee', 'inscrit', 'refusee'])): 
                                                ?>
                                                <button class="btn btn-sm btn-success" onclick="ouvrirModalValidation(<?= $d['idDemande'] ?>)">
                                                    <i class="fas fa-check"></i>
                                                </button>
                                                <button class="btn btn-sm btn-danger" onclick="ouvrirModalRefus(<?= $d['idDemande'] ?>)">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                                <?php endif; ?>
                                                <button class="btn btn-sm btn-info" onclick="voirDetailsDemande(<?= $d['idDemande'] ?>)">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SECTION DOCUMENTS -->
            <section id="section-documents" class="section">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-file-alt"></i> Documents à valider</h3>
                    </div>
                    <div class="card-body">
                        <?php if (empty($docsEnAttente)): ?>
                            <div class="empty-state">
                                <i class="fas fa-check-circle"></i>
                                <p>Aucun document en attente de validation</p>
                            </div>
                        <?php else: ?>
                            <div class="documents-list">
                                <?php foreach ($docsEnAttente as $doc): ?>
                                    <div class="document-item">
                                        <div class="document-icon">
                                            <i class="fas fa-file-pdf"></i>
                                        </div>
                                        <div class="document-info">
                                            <h4><?= htmlspecialchars($doc['typeDocument']) ?></h4>
                                            <p>
                                                <strong>Élève:</strong> <?= htmlspecialchars($doc['prenom'] . ' ' . $doc['nom']) ?><br>
                                                <small>Déposé le <?= date('d/m/Y H:i', strtotime($doc['dateDepot'])) ?></small>
                                            </p>
                                        </div>
                                        <div class="action-btns">
                                            <button class="btn btn-sm btn-success" onclick="validerDocument(<?= $doc['idDocument'] ?>)">
                                                <i class="fas fa-check"></i> Valider
                                            </button>
                                            <button class="btn btn-sm btn-info" onclick="voirDetailsEleve(<?= $doc['idEleve'] ?>)">
                                                <i class="fas fa-eye"></i> Voir élève
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- SECTION ARCHIVES PAIEMENTS (NOUVEAU) -->
            <section id="section-archives_paiements" class="section">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-archive"></i> Reçus de Paiement Validés</h3>
                    </div>
                    <div class="card-body table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Référence</th>
                                    <th>Élève</th>
                                    <th>Classe</th>
                                    <th>Montant</th>
                                    <th>Type</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $archives = $pdo->query("
                                    SELECT p.*, e.nom as e_nom, e.prenom as e_prenom, c.nom as c_nom
                                    FROM paiements p
                                    JOIN eleve e ON p.idEleve = e.idEleve
                                    LEFT JOIN classe c ON e.idClasse = c.idClasse
                                    WHERE p.statut = 'valide'
                                    ORDER BY p.date_paiement DESC
                                ")->fetchAll();
                                foreach ($archives as $arch): ?>
                                <tr>
                                    <td><?= date('d/m/Y', strtotime($arch['date_paiement'])) ?></td>
                                    <td><small><?= $arch['reference'] ?></small></td>
                                    <td><?= htmlspecialchars($arch['e_prenom'].' '.$arch['e_nom']) ?></td>
                                    <td><?= htmlspecialchars($arch['c_nom'] ?? 'N/A') ?></td>
                                    <td style="color:var(--success); font-weight:bold;"><?= number_format($arch['montant'], 0, ',', ' ') ?> FCFA</td>
                                    <td><?= ucfirst($arch['type_paiement']) ?></td>
                                    <td>
                                        <a href="recu_paiement.php?id=<?= $arch['idPaiement'] ?>" target="_blank" class="btn btn-sm btn-info">
                                            <i class="fas fa-eye"></i> Voir
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- SECTION ELEVES - CRUD COMPLET -->
            <section id="section-eleves" class="section">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-users"></i> Gestion des élèves</h3>
                        <button class="btn btn-primary" onclick="ouvrirModalAjoutEleve()">
                            <i class="fas fa-plus"></i> Ajouter un élève
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Nom</th>
                                        <th>Prénom</th>
                                        <th>Date naissance</th>
                                        <th>Classe</th>
                                        <th>Parent</th>
                                        <th>Documents</th>
                                        <th>Statut</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($eleves as $e): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($e['nom']) ?></td>
                                        <td><?= htmlspecialchars($e['prenom']) ?></td>
                                        <td><?= date('d/m/Y', strtotime($e['dateNaissance'])) ?></td>
                                        <td>
                                            <select class="form-select form-select-sm" onchange="changerClasse(<?= $e['idEleve'] ?>, this.value)">
                                                <option value="">Non assigné</option>
                                                <?php foreach ($classes as $c): ?>
                                                <option value="<?= $c['idClasse'] ?>" <?= ($c['idClasse'] == $e['idClasse']) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($c['nom']) ?>
                                                </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($e['parent_prenom'] . ' ' . $e['parent_nom']) ?><br>
                                            <small><?= $e['parent_telephone'] ?></small>
                                        </td>
                                        <td>
                                            <span class="badge badge-<?= ($e['total_documents'] == $e['documents_valides']) ? 'success' : 'warning' ?>">
                                                <?= $e['documents_valides'] ?>/<?= $e['total_documents'] ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-badge status-<?= $e['statut_inscription'] ?? 'en_attente' ?>">
                                                <?= str_replace('_', ' ', $e['statut_inscription'] ?? 'En attente') ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="action-btns">
                                                <button class="btn btn-sm btn-info" onclick="voirDetailsEleve(<?= $e['idEleve'] ?>)">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <button class="btn btn-sm btn-warning" onclick="ouvrirModalModifEleve(<?= $e['idEleve'] ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="btn btn-sm btn-danger" onclick="supprimerEleve(<?= $e['idEleve'] ?>)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SECTION CLASSES -->
            <section id="section-classes" class="section">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-chalkboard"></i> Classes</h3>
                    </div>
                    <div class="card-body">
                        <div class="grid-3">
                            <?php foreach ($classes as $classe): ?>
                            <?php 
                                $taux = $classe['capaciteMax'] > 0 ? round(($classe['nbElevesInscrits'] / $classe['capaciteMax']) * 100) : 0;
                                $placesLibres = $classe['capaciteMax'] - $classe['nbElevesInscrits'];
                            ?>
                            <div class="card" style="margin-bottom: 0;">
                                <div class="card-header" style="background: <?= $taux > 90 ? '#fee2e2' : ($taux > 70 ? '#ffedd5' : '#f0fdf4') ?>;">
                                    <h4 style="margin: 0;"><?= htmlspecialchars($classe['nom']) ?></h4>
                                    <span class="status-badge <?= $taux > 90 ? 'status-refusee' : ($taux > 70 ? 'status-acceptee' : 'status-inscrit') ?>">
                                        <?= $classe['nbElevesInscrits'] ?>/<?= $classe['capaciteMax'] ?>
                                    </span>
                                </div>
                                <div class="card-body">
                                    <p style="color: var(--gray); margin-bottom: 10px;"><?= htmlspecialchars($classe['niveau']) ?></p>
                                    <div class="progress-bar">
                                        <div class="progress-fill" style="width: <?= $taux ?>%;"></div>
                                    </div>
                                    <p style="margin-top: 10px; color: <?= $placesLibres > 0 ? 'var(--success)' : 'var(--danger)' ?>;">
                                        <?= $placesLibres > 0 ? "$placesLibres places libres" : "Complète" ?>
                                    </p>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <!-- MODAL VALIDATION DEMANDE -->
    <div id="modalValidation" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-check-circle"></i> Valider la demande</h3>
                <button class="close-btn" onclick="fermerModalValidation()"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body">
                <div style="text-align: center; padding: 20px;">
                    <i class="fas fa-info-circle" style="color: var(--primary); font-size: 3rem; margin-bottom: 15px;"></i>
                    <p style="font-size: 1.1rem; margin-bottom: 10px;">Confirmer la validation ?</p>
                    <p style="color: var(--gray);">La demande passera en statut "Acceptée" et sera transmise au directeur pour approbation finale.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="fermerModalValidation()">Annuler</button>
                <button class="btn btn-success" onclick="validerDemande(event)">Confirmer la validation</button>
            </div>
        </div>
    </div>

    <!-- MODAL REFUS DEMANDE -->
    <div id="modalRefus" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-times-circle"></i> Refuser la demande</h3>
                <button class="close-btn" onclick="fermerModalRefus()"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Motif du refus</label>
                    <textarea class="form-textarea" id="motifRefus" rows="4" placeholder="Expliquez pourquoi..." required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="fermerModalRefus()">Annuler</button>
                <button class="btn btn-danger" onclick="refuserDemande(event)">Confirmer le refus</button>
            </div>
        </div>
    </div>

    <!-- MODAL AJOUT/MODIFICATION ÉLÈVE -->
    <div id="modalEleve" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalEleveTitle"><i class="fas fa-user-plus"></i> Ajouter un élève</h3>
                <button class="close-btn" onclick="fermerModalEleve()"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body">
                <form id="formEleve">
                    <input type="hidden" id="eleveId">
                    <div class="form-group">
                        <label class="form-label">Nom</label>
                        <input type="text" class="form-input" id="eleveNom" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Prénom</label>
                        <input type="text" class="form-input" id="elevePrenom" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Date de naissance</label>
                        <input type="date" class="form-input" id="eleveDateNaissance" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Sexe</label>
                        <select class="form-select" id="eleveSexe" required>
                            <option value="">Sélectionner...</option>
                            <option value="M">Masculin</option>
                            <option value="F">Féminin</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Niveau scolaire</label>
                        <select class="form-select" id="eleveNiveau" required>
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
                        <label class="form-label">Classe</label>
                        <select class="form-select" id="eleveClasse">
                            <option value="">Non assigné</option>
                            <?php foreach ($classes as $classe): ?>
                            <option value="<?= $classe['idClasse'] ?>">
                                <?= htmlspecialchars($classe['nom']) ?> (<?= $classe['niveau'] ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Parent responsable</label>
                        <select class="form-select" id="eleveIdParent" required>
                            <option value="">Sélectionner un parent...</option>
                            <?php
                            $parents = $pdo->query("
                                SELECT p.idParent, u.nom, u.prenom, u.email 
                                FROM parent p
                                JOIN utilisateur u ON p.idParent = u.idUtilisateur
                                ORDER BY u.nom, u.prenom
                            ")->fetchAll();
                            
                            foreach ($parents as $parent):
                            ?>
                            <option value="<?= $parent['idParent'] ?>">
                                <?= htmlspecialchars($parent['prenom'] . ' ' . $parent['nom']) ?> (<?= $parent['email'] ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="fermerModalEleve()">Annuler</button>
                <button class="btn btn-success" onclick="sauvegarderEleve()">Enregistrer</button>
            </div>
        </div>
    </div>

    <!-- MODAL DÉTAILS ÉLÈVE -->
    <div id="modalDetailsEleve" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-graduate"></i> Détails de l'élève</h3>
                <button class="close-btn" onclick="fermerModalDetails()"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body" id="detailsEleveContent">
                <div style="text-align: center; padding: 40px;">
                    <i class="fas fa-spinner fa-spin fa-3x"></i>
                    <p>Chargement...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="fermerModalDetails()">Fermer</button>
            </div>
        </div>
    </div>

    <!-- MODAL DÉTAILS DEMANDE -->
    <div id="modalDetailsDemande" class="modal">
        <div class="modal-content" style="max-width: 700px;">
            <div class="modal-header">
                <h3><i class="fas fa-clipboard-check"></i> Détails de la demande</h3>
                <button class="close-btn" onclick="fermerModalDetailsDemande()"><i class="fas fa-times"></i></button>
            </div>
            <div class="modal-body" id="detailsDemandeContent">
                <div style="text-align: center; padding: 40px;">
                    <i class="fas fa-spinner fa-spin fa-3x"></i>
                    <p>Chargement...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="fermerModalDetailsDemande()">Fermer</button>
            </div>
        </div>
    </div>

    <script>
    let demandeActuelle = null;
    let eleveActuel = null;

    function showSection(section) {
        document.querySelectorAll('.nav-item').forEach(item => item.classList.remove('active'));
        document.querySelectorAll('.section').forEach(s => s.classList.remove('active'));
        
        document.getElementById('section-' + section).classList.add('active');
        event.currentTarget.classList.add('active');
        
        const titles = {
            'dashboard': 'Tableau de bord',
            'demandes': 'Gestion des demandes',
            'documents': 'Gestion des documents',
            'eleves': 'Gestion des élèves',
        };
        document.getElementById('pageTitle').innerText = titles[section] || 'Tableau de bord';
    }

    function fermerModalValidation() {
        document.getElementById('modalValidation').classList.remove('active');
    }

    function fermerModalRefus() {
        document.getElementById('modalRefus').classList.remove('active');
        document.getElementById('motifRefus').value = '';
    }

    function fermerModalEleve() {
        document.getElementById('modalEleve').classList.remove('active');
        document.getElementById('formEleve').reset();
    }

    function fermerModalDetails() {
        document.getElementById('modalDetailsEleve').classList.remove('active');
    }

    function fermerModalDetailsDemande() {
        document.getElementById('modalDetailsDemande').classList.remove('active');
    }

    function ouvrirModalValidation(id) {
        demandeActuelle = id;
        document.getElementById('modalValidation').classList.add('active');
    }

    function ouvrirModalRefus(id) {
        demandeActuelle = id;
        document.getElementById('modalRefus').classList.add('active');
    }

    function validerDemande(event) {
        const formData = new FormData();
        formData.append('action', 'valider_demande');
        formData.append('idDemande', demandeActuelle);

        const btn = event.target;
        const originalText = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Traitement...';
        btn.disabled = true;

        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                fermerModalValidation();
                location.reload();
            } else {
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        })
        .catch(err => {
            console.error('Erreur:', err);
            btn.innerHTML = originalText;
            btn.disabled = false;
        });
    }

    function refuserDemande(event) {
        const motif = document.getElementById('motifRefus').value.trim();
        
        if (!motif) {
            return;
        }

        const formData = new FormData();
        formData.append('action', 'refuser_demande');
        formData.append('idDemande', demandeActuelle);
        formData.append('motif', motif);

        const btn = event.target;
        const originalText = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Traitement...';
        btn.disabled = true;

        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                fermerModalRefus();
                location.reload();
            } else {
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        })
        .catch(err => {
            console.error('Erreur:', err);
            btn.innerHTML = originalText;
            btn.disabled = false;
        });
    }

    function validerDocument(id) {
        if (!confirm('Valider ce document ?')) return;

        const formData = new FormData();
        formData.append('action', 'valider_document');
        formData.append('idDocument', id);

        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('✅ ' + data.message);
                location.reload();
            } else {
                alert('❌ Erreur: ' + data.message);
            }
        })
        .catch(err => {
            alert('❌ Erreur de connexion');
        });
    }

    function ouvrirModalAjoutEleve() {
        document.getElementById('modalEleveTitle').innerHTML = '<i class="fas fa-user-plus"></i> Ajouter un élève';
        document.getElementById('formEleve').reset();
        document.getElementById('eleveId').value = '';
        document.getElementById('modalEleve').classList.add('active');
    }

    function ouvrirModalModifEleve(id) {
        document.getElementById('modalEleveTitle').innerHTML = '<i class="fas fa-edit"></i> Modifier l\'élève';
        
        const formData = new FormData();
        formData.append('action', 'voir_eleve');
        formData.append('idEleve', id);

        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const e = data.eleve;
                document.getElementById('eleveId').value = e.idEleve;
                document.getElementById('eleveNom').value = e.nom;
                document.getElementById('elevePrenom').value = e.prenom;
                document.getElementById('eleveDateNaissance').value = e.dateNaissance;
                document.getElementById('eleveSexe').value = e.sexe;
                document.getElementById('eleveNiveau').value = e.niveauScolaire;
                document.getElementById('eleveClasse').value = e.idClasse || '';
                
                const parentSelect = document.getElementById('eleveIdParent');
                if (parentSelect) {
                    for (let i = 0; i < parentSelect.options.length; i++) {
                        if (parentSelect.options[i].value == e.idParent) {
                            parentSelect.selectedIndex = i;
                            break;
                        }
                    }
                }
                
                document.getElementById('modalEleve').classList.add('active');
            } else {
                alert('❌ Erreur: ' + data.message);
            }
        });
    }

    function sauvegarderEleve() {
        const id = document.getElementById('eleveId').value;
        const nom = document.getElementById('eleveNom').value.trim();
        const prenom = document.getElementById('elevePrenom').value.trim();
        const dateNaissance = document.getElementById('eleveDateNaissance').value;
        const sexe = document.getElementById('eleveSexe').value;
        const niveauScolaire = document.getElementById('eleveNiveau').value;
        const idClasse = document.getElementById('eleveClasse').value;
        const idParent = document.getElementById('eleveIdParent').value;

        if (!nom || !prenom || !dateNaissance || !sexe || !niveauScolaire || !idParent) {
            alert('Veuillez remplir tous les champs obligatoires');
            return;
        }

        const action = id ? 'modifier_eleve' : 'ajouter_eleve';
        const formData = new FormData();
        formData.append('action', action);
        formData.append('idEleve', id);
        formData.append('nom', nom);
        formData.append('prenom', prenom);
        formData.append('dateNaissance', dateNaissance);
        formData.append('sexe', sexe);
        formData.append('niveauScolaire', niveauScolaire);
        formData.append('idClasse', idClasse || '');
        formData.append('idParent', idParent);

        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('✅ ' + data.message);
                fermerModalEleve();
                location.reload();
            } else {
                alert('❌ Erreur: ' + data.message);
            }
        })
        .catch(err => {
            alert('❌ Erreur de connexion');
        });
    }

    function supprimerEleve(id) {
        if (!confirm('⚠️ Êtes-vous sûr de vouloir supprimer cet élève ? Cette action est irréversible.')) {
            return;
        }

        const formData = new FormData();
        formData.append('action', 'supprimer_eleve');
        formData.append('idEleve', id);

        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            }
        })
        .catch(err => {
        });
    }

    function voirDetailsEleve(id) {
        const formData = new FormData();
        formData.append('action', 'voir_eleve');
        formData.append('idEleve', id);

        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const e = data.eleve;
                const docs = data.documents || [];
                
                let docsHtml = '';
                if (docs.length > 0) {
                    docs.forEach(doc => {
                        docsHtml += `
                            <div style="padding: 8px; background: #f8fafc; margin: 5px 0; border-radius: 4px; border-left: 4px solid ${doc.estValide ? '#10b981' : '#f59e0b'};">
                                <strong>${doc.typeDocument}</strong> 
                                <span style="float: right;">${doc.estValide ? '✅ Validé' : '⏳ En attente'}</span>
                                <br><small style="color: #64748b;">${new Date(doc.dateDepot).toLocaleString('fr-FR')}</small>
                            </div>
                        `;
                    });
                } else {
                    docsHtml = '<p style="color: #64748b; text-align: center;">Aucun document</p>';
                }

                const html = `
                    <div style="display: grid; gap: 20px;">
                        <div style="display: flex; gap: 20px; align-items: center;">
                            <div style="width: 80px; height: 80px; background: var(--primary); color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2rem; font-weight: bold;">
                                ${e.prenom ? e.prenom.charAt(0).toUpperCase() : '?'}
                            </div>
                            <div style="flex: 1;">
                                <h2 style="color: var(--dark); margin-bottom: 5px;">${e.prenom || ''} ${e.nom || ''}</h2>
                                <p style="color: var(--gray);"><i class="fas fa-calendar-alt"></i> Né(e) le: ${new Date(e.dateNaissance).toLocaleDateString('fr-FR')}</p>
                            </div>
                        </div>
                        
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                            <div style="background: #f8fafc; padding: 15px; border-radius: 8px;">
                                <h4 style="margin-bottom: 10px; color: var(--primary);"><i class="fas fa-info-circle"></i> Informations</h4>
                                <p><strong>Sexe:</strong> ${e.sexe === 'M' ? 'Masculin' : 'Féminin'}</p>
                                <p><strong>Niveau:</strong> ${e.niveauScolaire || 'Non défini'}</p>
                                <p><strong>Classe:</strong> ${e.classe_nom || 'Non assigné'}</p>
                            </div>
                            
                            <div style="background: #f8fafc; padding: 15px; border-radius: 8px;">
                                <h4 style="margin-bottom: 10px; color: var(--primary);"><i class="fas fa-users"></i> Parent</h4>
                                <p><strong>Nom:</strong> ${e.parent_prenom || ''} ${e.parent_nom || ''}</p>
                                <p><strong>Email:</strong> ${e.parent_email || 'Non renseigné'}</p>
                                <p><strong>Tél:</strong> ${e.parent_telephone || 'Non renseigné'}</p>
                            </div>
                        </div>
                        
                        <div style="background: #f8fafc; padding: 15px; border-radius: 8px;">
                            <h4 style="margin-bottom: 10px; color: var(--primary);"><i class="fas fa-file-alt"></i> Documents (${docs.length})</h4>
                            ${docsHtml}
                        </div>
                        
                        <div style="background: #f1f5f9; padding: 15px; border-radius: 8px; display: flex; justify-content: space-between; align-items: center;">
                            <span><strong>Statut d'inscription:</strong></span>
                            <span class="status-badge status-${e.statut_inscription || 'en_attente'}" style="font-size: 0.9rem;">
                                ${(e.statut_inscription || 'En attente').replace('_', ' ')}
                            </span>
                        </div>
                    </div>
                `;
                
                document.getElementById('detailsEleveContent').innerHTML = html;
                document.getElementById('modalDetailsEleve').classList.add('active');
            } else {
                alert('❌ Erreur: ' + data.message);
            }
        })
        .catch(err => {
            console.error('Erreur:', err);
            alert('❌ Erreur de chargement');
        });
    }

    function changerClasse(idEleve, idClasse) {
        const formData = new FormData();
        formData.append('action', 'changer_classe_eleve');
        formData.append('idEleve', idEleve);
        formData.append('idClasse', idClasse || '');

        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Notification discrète
                console.log(data.message);
            } else {
                alert('❌ Erreur: ' + data.message);
            }
        });
    }

    function filtrerDemandes(statut) {
        const rows = document.querySelectorAll('#demandesTable tr');
        rows.forEach(row => {
            if (!statut || row.dataset.statut === statut) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    }

    function refreshData() {
        location.reload();
    }

    function voirDetailsDemande(id) {
        const formData = new FormData();
        formData.append('action', 'voir_demande');
        formData.append('idDemande', id);

        const modal = document.getElementById('modalDetailsDemande');
        const content = document.getElementById('detailsDemandeContent');
        content.innerHTML = `<div style="text-align: center; padding: 40px;"><i class="fas fa-spinner fa-spin fa-3x"></i><p>Chargement...</p></div>`;
        modal.classList.add('active');

        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const d = data.demande;
                const docs = data.documents || [];
                
                let docsHtml = '';
                if (docs.length > 0) {
                    docs.forEach(doc => {
                        docsHtml += `
                            <div class="document-item" style="border-left-color: ${doc.estValide ? 'var(--success)' : 'var(--warning)'};">
                                <div class="document-icon" style="background: ${doc.estValide ? '#d1fae5' : '#ffedd5'}; color: ${doc.estValide ? '#059669' : '#d97706'};">
                                    <i class="fas fa-file-pdf"></i>
                                </div>
                                <div class="document-info">
                                    <h4><a href="../uploads/documents/${doc.chemin}" target="_blank" style="text-decoration:none; color:inherit;">${doc.typeDocument}</a></h4>
                                    <p>Déposé le ${new Date(doc.dateDepot).toLocaleDateString('fr-FR')}</p>
                                </div>
                                <span class="badge ${doc.estValide ? 'badge-success' : 'badge-warning'}">${doc.estValide ? 'Validé' : 'En attente'}</span>
                            </div>
                        `;
                    });
                } else {
                    docsHtml = '<div class="empty-state" style="padding: 20px;"><i class="fas fa-file-excel"></i><p>Aucun document fourni</p></div>';
                }

                const html = `
                    <div style="display: grid; gap: 20px;">
                        <div style="background: #f8fafc; padding: 15px; border-radius: 8px;">
                            <h4 style="margin-bottom: 10px; color: var(--primary);"><i class="fas fa-info-circle"></i> Informations sur la demande</h4>
                            <p><strong>Date de soumission:</strong> ${new Date(d.dateSoumission).toLocaleString('fr-FR')}</p>
                            <p><strong>Statut:</strong> <span class="status-badge status-${d.statut}">${d.statut.replace(/_/g, ' ')}</span></p>
                            ${d.commentaire ? `<p><strong>Commentaire:</strong> ${d.commentaire}</p>` : ''}
                        </div>
                        <div style="background: #f8fafc; padding: 15px; border-radius: 8px;">
                            <h4 style="margin-bottom: 10px; color: var(--primary);"><i class="fas fa-folder-open"></i> Documents (${docs.length})</h4>
                            ${docsHtml}
                        </div>
                    </div>
                `;
                
                content.innerHTML = html;
            } else {
                content.innerHTML = `<div class="empty-state"><i class="fas fa-exclamation-triangle"></i><p style="color: red;">Erreur: ${data.message}</p></div>`;
            }
        });
    }

    window.onclick = function(event) {
        if (event.target.classList.contains('modal')) {
            event.target.classList.remove('active');
        }
    }
    </script>
</body>
</html>