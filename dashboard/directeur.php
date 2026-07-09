<?php
require_once '../config/database.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

if (getUserType() !== 'directeur') {
    header('Location: ../index.php');
    exit;
}

// Récupérer les infos du directeur connecté (directement depuis utilisateur)
$stmt = $pdo->prepare("
    SELECT idUtilisateur, nom, prenom, email, type_utilisateur 
    FROM utilisateur 
    WHERE idUtilisateur = ? AND type_utilisateur = 'directeur'
");
$stmt->execute([$_SESSION['user_id']]);
$directeur = $stmt->fetch();

if (!$directeur) {
    // Si le directeur n'est pas trouvé, déconnexion
    session_destroy();
    header('Location: ../index.php?error=session_invalide');
    exit;
}

// Statistiques globales
$stats = [
    'total_eleves' => $pdo->query("SELECT COUNT(*) FROM eleve")->fetchColumn(),
    'total_classes' => $pdo->query("SELECT COUNT(*) FROM classe WHERE anneeScolaire = '2024-2025'")->fetchColumn(),
    'taux_occupation' => round($pdo->query("
        SELECT AVG((nbElevesInscrits/capaciteMax)*100) 
        FROM classe WHERE anneeScolaire = '2024-2025'
    ")->fetchColumn() ?? 0, 1),
    'revenus' => $pdo->query("SELECT COALESCE(SUM(montant), 0) FROM paiements WHERE statut = 'valide'")->fetchColumn(),
    'demandes_en_attente' => $pdo->query("SELECT COUNT(*) FROM demandeInscription WHERE statut = 'acceptee'")->fetchColumn(),
    'total_parents' => $pdo->query("SELECT COUNT(*) FROM utilisateur WHERE type_utilisateur = 'parent'")->fetchColumn()
];

// Répartition par niveau pour le graphique
$repartition = $pdo->query("
    SELECT c.niveau, COUNT(e.idEleve) as count
    FROM classe c
    LEFT JOIN eleve e ON c.idClasse = e.idClasse
    WHERE c.anneeScolaire = '2024-2025'
    GROUP BY c.niveau ORDER BY c.niveau
")->fetchAll();

// Répartition par classe détaillée
$classesStats = $pdo->query("
    SELECT c.*, 
           (c.capaciteMax - c.nbElevesInscrits) as placesRestantes,
           ROUND((c.nbElevesInscrits/c.capaciteMax)*100, 1) as tauxRemplissage
    FROM classe c 
    WHERE c.anneeScolaire = '2024-2025'
    ORDER BY c.niveau, c.nom
")->fetchAll();

// Demandes à approuver (validées par scolarité, en attente du directeur)
$aApprouver = $pdo->query("
    SELECT d.*, e.nom as enfant_nom, e.prenom as enfant_prenom,
           e.dateNaissance, e.sexe,
           u.nom as parent_nom, u.prenom as parent_prenom,
           p.telephone, c.nom as classe_nom
    FROM demandeInscription d
    JOIN eleve e ON d.idEleve = e.idEleve
    JOIN parent p ON d.idParent = p.idParent
    JOIN utilisateur u ON p.idParent = u.idUtilisateur
    LEFT JOIN classe c ON e.idClasse = c.idClasse
    WHERE d.statut = 'acceptee'
    ORDER BY d.dateSoumission DESC
")->fetchAll();

// Historique des validations du directeur
$historique = $pdo->query("
    SELECT d.*, e.nom as enfant_nom, e.prenom as enfant_prenom,
           u.nom as parent_nom, c.nom as classe_nom,
           CASE 
               WHEN d.statut = 'inscrit' THEN 'Approuvée'
               WHEN d.statut = 'refusee' THEN 'Refusée'
           END as decision
    FROM demandeInscription d
    JOIN eleve e ON d.idEleve = e.idEleve
    JOIN parent p ON d.idParent = p.idParent
    JOIN utilisateur u ON p.idParent = u.idUtilisateur
    LEFT JOIN classe c ON e.idClasse = c.idClasse
    WHERE d.statut IN ('inscrit', 'refusee')
    ORDER BY d.dateSoumission DESC
    LIMIT 10
")->fetchAll();

// Données financières par mois
$finances = $pdo->query("
    SELECT 
        DATE_FORMAT(date_paiement, '%Y-%m') as mois,
        SUM(montant) as montant_valide,
        COUNT(*) as nb_transactions
    FROM paiements
    WHERE statut = 'valide' AND date_paiement >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(date_paiement, '%Y-%m')
    ORDER BY mois DESC
")->fetchAll();

// Données pour les graphiques statistiques
$repartition_genre = $pdo->query("
    SELECT sexe, COUNT(*) as count 
    FROM eleve e
    JOIN demandeInscription d ON e.idEleve = d.idEleve
    WHERE d.statut = 'inscrit'
    GROUP BY e.sexe
")->fetchAll(PDO::FETCH_KEY_PAIR);

$evolution_inscriptions = $pdo->query("
    SELECT 
        DATE_FORMAT(dateSoumission, '%Y-%m') as mois,
        COUNT(*) as count
    FROM demandeInscription
    WHERE dateSoumission >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(dateSoumission, '%Y-%m')
    ORDER BY mois ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Liste des agents scolarité
$agents = $pdo->query("
    SELECT s.*, u.nom, u.prenom, u.email, u.est_actif
    FROM scolarite s
    JOIN utilisateur u ON s.idScolarite = u.idUtilisateur
")->fetchAll();

// Charger les paramètres depuis la base de données
$params_from_db = $pdo->query("SELECT cle, valeur FROM parametres")->fetchAll(PDO::FETCH_KEY_PAIR);
$parametres = [
    'nom_ecole' => $params_from_db['nom_ecole'] ?? 'École Primaire',
    'annee_scolaire' => $params_from_db['annee_scolaire'] ?? '2024-2025',
    'date_debut' => $params_from_db['date_debut'] ?? '2024-09-16',
    'date_fin' => $params_from_db['date_fin'] ?? '2025-06-30',
    'montant_scolarite' => $params_from_db['montant_scolarite'] ?? 50000,
    'capacite_max_classe' => $params_from_db['capacite_max_classe'] ?? 25
];

// Traitement direct du formulaire d'ajout de classe
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_classe') {
    $nom = $_POST['nom'] ?? '';
    $niveau = $_POST['niveau'] ?? '';
    $capacite = $_POST['capaciteMax'] ?? 25;
    $annee = $_POST['anneeScolaire'] ?? $parametres['annee_scolaire'];
    
    if ($nom && $niveau) {
        try {
            $stmt = $pdo->prepare("INSERT INTO classe (nom, niveau, capaciteMax, nbElevesInscrits, anneeScolaire) VALUES (?, ?, ?, 0, ?)");
            $stmt->execute([$nom, $niveau, $capacite, $annee]);
            $success = "Classe ajoutée avec succès!";
            header('Location: directeur.php?success=classe_ajoutee');
            exit;
        } catch (Exception $e) {
            $error = "Erreur: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Espace Directeur - <?= htmlspecialchars($parametres['nom_ecole']) ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Tes styles existants restent identiques */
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
        }
        
        /* Sidebar */
        .sidebar {
            width: var(--sidebar-width);
            background: var(--dark);
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            transition: transform 0.3s;
            z-index: 1000;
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
        
        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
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
        
        .notification-btn {
            position: relative;
            background: none;
            border: none;
            font-size: 1.2rem;
            color: var(--gray);cursor: pointer;
            padding: 8px;
            border-radius: 8px;
            transition: background 0.3s;
        }
        
        .notification-btn:hover {
            background: #f1f5f9;
        }
        
        .badge {
            position: absolute;
            top: 0;
            right: 0;
            background: var(--danger);
            color: white;
            font-size: 0.7rem;
            padding: 2px 6px;
            border-radius: 10px;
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
        
        /* Sections */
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
        
        /* Stats Grid */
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
        .stat-card.info::before { background: var(--info); }
        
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
        .stat-icon.purple { background: #f3e8ff; color: #9333ea; }
        
        .stat-trend {
            font-size: 0.75rem;
            padding: 4px 8px;
            border-radius: 12px;
            font-weight: 500;
        }
        
        .trend-up { background: #d1fae5; color: #059669; }
        .trend-down { background: #fee2e2; color: #dc2626; }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 4px;}
        
        .stat-label {
            color: var(--gray);
            font-size: 0.9rem;
        }
        
        /* Cards */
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
        
        /* Grid Layouts */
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
        
        /* Tables */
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
            letter-spacing: 0.05em;
            background: #f8fafc;
        }
        
        tr:hover {
            background: #f8fafc;
        }
        
        /* Status Badges */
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
        
        /* Buttons */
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
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        .btn-sm { padding: 6px 12px; font-size: 0.8rem; }
        
        /* Approval Items */
        .approval-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        
        .approval-item {
            display: flex;
            align-items: center;
            padding: 16px;
            background: #f8fafc;
            border-radius: 10px;
            border-left: 4px solid var(--warning);
            transition: all 0.3s;
        }
        
        .approval-item:hover {
            background: #f1f5f9;
            transform: translateX(4px);
        }
        
        .approval-avatar {
            width: 50px;
            height: 50px;
            background: var(--primary);
            color: white;border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            margin-right: 16px;
        }
        
        .approval-info {
            flex: 1;
        }
        
        .approval-info h4 {
            color: var(--dark);
            margin-bottom: 4px;
        }
        
        .approval-info p {
            color: var(--gray);
            font-size: 0.85rem;
        }
        
        .approval-actions {
            display: flex;
            gap: 8px;
        }
        
        /* Charts */
        .chart-container {
            position: relative;
            height: 300px;
        }
        
        /* Modal */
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
        
        /* Forms */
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
        
        /* Empty State */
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
        
        /* Progress Bar */
        .progress-bar {
            width: 100%;
            height: 8px;
            background: #e2e8f0;
            border-radius: 4px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;background: var(--primary);
            border-radius: 4px;
            transition: width 0.3s;
        }
        
        /* Responsive */
        @media (max-width: 1024px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.open {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .grid-2, .grid-3 {
                grid-template-columns: 1fr;
            }
        }
        
        /* Utilities */
        .text-success { color: var(--success); }
        .text-danger { color: var(--danger); }
        .text-warning { color: var(--warning); }
        .text-gray { color: var(--gray); }
        
        .mb-0 { margin-bottom: 0; }
        .mt-4 { margin-top: 16px; }
        
        .flex { display: flex; }
        .items-center { align-items: center; }
        .justify-between { justify-content: space-between; }
        .gap-2 { gap: 8px; }
        .gap-4 { gap: 16px; }
        
        /* Styles Notifications */
        .notification-item {
            padding: 15px;
            border-bottom: 1px solid #e2e8f0;
            cursor: pointer;
            transition: background 0.2s;
        }
        .notification-item:hover { background: #f8fafc; }
        .notification-item.unread { background: #eff6ff; border-left: 3px solid #4f46e5; }
        .notification-item small { color: #94a3b8; display: block; margin-top: 5px; }
    </style>
</head>
<body>
    <!-- Sidebar (identique à ton code) -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h2><img src="../assets/images/logo.png" alt="Logo École" class="app-logo"> Espace Directeur</h2>
            <p><?= htmlspecialchars($parametres['nom_ecole']) ?></p>
        </div>
        
        <nav class="nav-menu">
            <div class="nav-section">Menu Principal</div>
            
            <a href="#" class="nav-item active" onclick="showSection('overview', this)">
                <i class="fas fa-chart-line"></i>
                <span>Vue d'ensemble</span>
            </a>
            
            <a href="#" class="nav-item" onclick="showSection('statistics', this)">
                <i class="fas fa-chart-pie"></i>
                <span>Statistiques</span>
            </a>
            
            <a href="#" class="nav-item" onclick="showSection('finances', this)">
                <i class="fas fa-money-bill-wave"></i>
                <div class="nav-section">Finances</div>
            </a>
            <a href="#" class="nav-item" onclick="showSection('archives_paiements', this)">
                <i class="fas fa-file-invoice-dollar"></i>
                <span>Archives Paiements</span>
            </a>
            <a href="#" class="nav-item" onclick="showSection('frais', this)">
                <i class="fas fa-euro-sign"></i>
                <span>Frais de scolarité</span>
            </a>

            <a href="#" class="nav-item" onclick="showSection('approvals', this)">
                <i class="fas fa-check-double"></i>
                <span>Approbations</span>
                <?php if ($stats['demandes_en_attente'] > 0): ?>
                    <span style="margin-left: auto; background: var(--danger); color: white; padding: 2px 8px; border-radius: 10px; font-size: 0.7rem;">
                        <?= $stats['demandes_en_attente'] ?>
                    </span>
                <?php endif; ?>
            </a>
            
            <div class="nav-section">Gestion</div>
            
            <a href="#" class="nav-item" onclick="showSection('classes', this)">
                <i class="fas fa-chalkboard"></i>
                <span>Classes & Élèves</span>
            </a>
            
            <a href="#" class="nav-item" onclick="showSection('staff', this)">
                <i class="fas fa-users-cog"></i>
                <span>Personnel</span>
            </a>
            
            <a href="#" class="nav-item" onclick="showSection('settings', this)">
                <i class="fas fa-cog"></i>
                <span>Paramètres</span>
            </a>
            
            <div class="nav-section">Système</div>
            
            <a href="../api/logout.php" class="nav-item">
                <i class="fas fa-sign-out-alt"></i>
                <span>Déconnexion</span>
            </a>
        </nav>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <!-- Top Bar (identique à ton code) -->
        <header class="top-bar">
            <div class="page-title">
                <h1 id="pageTitle">Tableau de bord</h1>
                <p>Année scolaire <?= $parametres['annee_scolaire'] ?></p>
            </div>
            
            <div class="user-menu">
                <button class="notification-btn" onclick="refreshData()">
                    <i class="fas fa-sync-alt"></i>
                </button>
                
                <button class="notification-btn" onclick="showNotifications()">
                    <i class="fas fa-bell"></i>
                    <?php if ($stats['demandes_en_attente'] > 0): ?>
                        <span class="badge"><?= $stats['demandes_en_attente'] ?></span>
                    <?php endif; ?>
                </button>
                
                <div class="user-profile" onclick="toggleProfileMenu()">
                    <div class="user-avatar">
                        <?= strtoupper(substr($directeur['prenom'], 0, 1)) ?>
                    </div>
                    <div>
                        <div style="font-weight: 600;"><?= htmlspecialchars($directeur['prenom'] . ' ' . $directeur['nom']) ?></div>
                        <div style="font-size: 0.8rem; color: var(--gray);">Directeur</div>
                    </div>
                    <i class="fas fa-chevron-down" style="color: var(--gray);"></i>
                </div>
            </div>
        </header>

        <!-- Content Wrapper -->
        <div class="content-wrapper">
            
            <!-- SECTION 1: VUE D'ENSEMBLE (Overview) -->
            <section id="overview" class="section active">
                <!-- Stats Cards -->
                <div class="stats-grid">
                    <div class="stat-card primary">
                        <div class="stat-header">
                            <div class="stat-icon blue">
                                <i class="fas fa-users"></i>
                            </div>
                            <span class="stat-trend trend-up">
                                <i class="fas fa-arrow-up"></i> +12%
                            </span>
                        </div>
                        <div class="stat-value"><?= $stats['total_eleves'] ?></div>
                        <div class="stat-label">Total Élèves Inscrits</div>
                    </div>
                    
                    <div class="stat-card success">
                        <div class="stat-header">
                            <div class="stat-icon green">
                                <i class="fas fa-chalkboard"></i>
                            </div>
                        </div>
                        <div class="stat-value"><?= $stats['total_classes'] ?></div>
                        <div class="stat-label">Classes Actives</div>
                    </div>
                    
                    <div class="stat-card warning">
                        <div class="stat-header">
                            <div class="stat-icon orange">
                                <i class="fas fa-percentage"></i>
                            </div>
                        </div>
                        <div class="stat-value"><?= $stats['taux_occupation'] ?>%</div>
                        <div class="stat-label">Taux d'Occupation</div>
                    </div>
                    
                    <div class="stat-card info">
                        <div class="stat-header">
                            <div class="stat-icon purple">
                                <i class="fas fa-coins"></i>
                            </div>
                            <span class="stat-trend trend-up">
                                <i class="fas fa-arrow-up"></i> +8%
                            </span>
                        </div>
                        <div class="stat-value"><?= number_format($stats['revenus'], 0, ',', ' ') ?></div>
                        <div class="stat-label">FCFA Revenus Validés</div>
                    </div>
                    
                    <div class="stat-card danger">
                        <div class="stat-header">
                            <div class="stat-icon red">
                                <i class="fas fa-clock"></i>
                            </div>
                        </div>
                        <div class="stat-value"><?= $stats['demandes_en_attente'] ?></div>
                        <div class="stat-label">En Attente d'Approbation</div>
                    </div>
                </div>

                <div class="grid-2">
                    <!-- Chart -->
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-chart-pie"></i> Répartition des Élèves</h3>
                            <button class="btn btn-sm btn-secondary" onclick="exportChart()">
                                <i class="fas fa-download"></i> Export
                            </button>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="repartitionChart"></canvas>
                            </div>
                        </div>
                    </div>

                    <!-- Approvals -->
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-check-circle"></i> À Approuver</h3>
                            <?php if ($stats['demandes_en_attente'] > 0): ?>
                                <span class="status-badge status-acceptee"><?= $stats['demandes_en_attente'] ?> en attente</span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <?php if (empty($aApprouver)): ?>
                                <div class="empty-state">
                                    <i class="fas fa-check-double"></i>
                                    <h3>Tout est à jour !</h3>
                                    <p>Aucune inscription en attente d'approbation</p>
                                </div>
                            <?php else: ?>
                                <div class="approval-list">
                                    <?php foreach (array_slice($aApprouver, 0, 3) as $item): ?>
                                    <div class="approval-item">
                                        <div class="approval-avatar">
                                            <i class="fas fa-user-graduate"></i>
                                        </div>
                                        <div class="approval-info">
                                            <h4><?= htmlspecialchars($item['enfant_prenom'] . ' ' . $item['enfant_nom']) ?></h4>
                                            <p>
                                                Né(e) le <?= date('d/m/Y', strtotime($item['dateNaissance'])) ?> • 
                                                Classe: <?= $item['classe_nom'] ?? 'Non assignée' ?><br>
                                                <small>Parent: <?= htmlspecialchars($item['parent_prenom'] . ' ' . $item['parent_nom']) ?></small>
                                            </p>
                                        </div>
                                        <div class="approval-actions">
                                            <button class="btn btn-sm btn-success" onclick="approuverInscription(<?= $item['idDemande'] ?>, true)">
                                                <i class="fas fa-check"></i>
                                            </button>
                                            <button class="btn btn-sm btn-danger" onclick="approuverInscription(<?= $item['idDemande'] ?>, false)">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                    
                                    <?php if (count($aApprouver) > 3): ?>
                                        <button class="btn btn-secondary" style="width: 100%; margin-top: 10px;" onclick="showSection('approvals', document.querySelectorAll('.nav-item')[3])">
                                            Voir les <?= count($aApprouver) - 3 ?> autres demandes
                                        </button>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-bolt"></i> Actions Rapides</h3>
                    </div>
                    <div class="card-body">
                        <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                            <button class="btn btn-primary" onclick="openModal('configAnneeModal')">
                                <i class="fas fa-calendar-alt"></i> Configurer Année Scolaire
                            </button>
                            <button class="btn btn-success" onclick="openAddAgentModal()">
                                <i class="fas fa-user-plus"></i> Ajouter Agent Scolarité
                            </button>
                            <button class="btn btn-warning" onclick="genererRapport()">
                                <i class="fas fa-file-pdf"></i> Générer Rapport Global
                            </button>
                            <button class="btn btn-secondary" onclick="exportData()">
                                <i class="fas fa-file-export"></i> Exporter les Données
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SECTION 2: STATISTIQUES -->
            <section id="statistics" class="section">
                <div class="grid-3">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Par Niveau</h3>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="niveauChart"></canvas>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Par Genre</h3>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="genreChart"></canvas>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">Évolution Mensuelle</h3>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="evolutionChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-table"></i> Statistiques Détaillées par Classe</h3>
                        <button class="btn btn-sm btn-secondary" onclick="exportTable('statsTable')">
                            <i class="fas fa-download"></i> Excel
                        </button>
                    </div>
                    <div class="card-body table-container">
                        <table id="statsTable">
                            <thead>
                                <tr>
                                    <th>Classe</th>
                                    <th>Niveau</th>
                                    <th>Capacité</th>
                                    <th>Inscrits</th>
                                    <th>Places Restantes</th>
                                    <th>Taux Remplissage</th>
                                    <th>Statut</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($classesStats as $classe): ?>
                                <tr>
                                    <td><strong><?= $classe['nom'] ?></strong></td>
                                    <td><?= $classe['niveau'] ?></td>
                                    <td><?= $classe['capaciteMax'] ?></td>
                                    <td><?= $classe['nbElevesInscrits'] ?></td>
                                    <td><?= $classe['placesRestantes'] ?></td>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 8px;">
                                            <div class="progress-bar" style="flex: 1;">
                                                <div class="progress-fill" style="width: <?= $classe['tauxRemplissage'] ?>%; background: <?= $classe['tauxRemplissage'] > 90 ? '#ef4444' : ($classe['tauxRemplissage'] > 70 ? '#f59e0b' : '#10b981') ?>;"></div>
                                            </div>
                                            <span style="font-size: 0.85rem; min-width: 40px;"><?= $classe['tauxRemplissage'] ?>%</span>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($classe['estComplete']): ?>
                                            <span class="status-badge status-refusee">Complète</span>
                                        <?php elseif ($classe['tauxRemplissage'] > 80): ?>
                                            <span class="status-badge status-acceptee">Presque pleine</span>
                                        <?php else: ?>
                                            <span class="status-badge status-inscrit">Disponible</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- SECTION 3: FINANCES -->
            <section id="finances" class="section">
                <div class="stats-grid">
                    <div class="stat-card success">
                        <div class="stat-header">
                            <div class="stat-icon green">
                                <i class="fas fa-check-circle"></i>
                            </div>
                        </div>
                        <div class="stat-value"><?= number_format($stats['revenus'], 0, ',', ' ') ?> FCFA</div>
                        <div class="stat-label">Total Validé</div>
                    </div>
                    
                    <div class="stat-card warning">
                        <div class="stat-header">
                            <div class="stat-icon orange">
                                <i class="fas fa-clock"></i>
                            </div>
                        </div>
                        <div class="stat-value">
                            <?php 
                                $enAttente = $pdo->query("SELECT COALESCE(SUM(montant), 0) FROM paiements WHERE statut = 'en_attente'")->fetchColumn();
                                echo number_format($enAttente ?? 0, 0, ',', ' ');
                            ?> FCFA
                        </div>
                        <div class="stat-label">En Attente</div>
                    </div>
                    
                    <div class="stat-card info">
                        <div class="stat-header">
                            <div class="stat-icon blue">
                                <i class="fas fa-exchange-alt"></i>
                            </div>
                        </div>
                        <div class="stat-value">
                            <?= $pdo->query("SELECT COUNT(*) FROM paiements")->fetchColumn() ?>
                        </div>
                        <div class="stat-label">Transactions Totales</div>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-chart-bar"></i> Revenus par Mois</h3>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="financesChart"></canvas>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-list"></i> Dernières Transactions</h3>
                        </div>
                        <div class="card-body">
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Montant</th>
                                            <th>Type</th>
                                            <th>Statut</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $transactions = $pdo->query("
                                            SELECT p.*
                                            FROM paiements p
                                            ORDER BY p.date_paiement DESC
                                            LIMIT 10
                                        ")->fetchAll();
                                        
                                        foreach ($transactions as $t): ?>
                                        <tr>
                                            <td><?= date('d/m/Y', strtotime($t['date_paiement'])) ?></td>
                                            <td><strong><?= number_format($t['montant'], 0, ',', ' ') ?> FCFA</strong></td>
                                            <td><?= $t['type_paiement'] ?></td>
                                            <td>
                                                <span class="status-badge status-<?= $t['statut'] == 'valide' ? 'inscrit' : 'en_attente' ?>">
                                                    <?= $t['statut'] ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SECTION ARCHIVES PAIEMENTS (NOUVEAU) -->
            <section id="archives_paiements" class="section">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-archive"></i> Historique des Paiements Validés</h3>
                        <button class="btn btn-sm btn-secondary" onclick="window.print()"><i class="fas fa-print"></i> Imprimer liste</button>
                    </div>
                    <div class="card-body table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Référence</th>
                                    <th>Élève</th>
                                    <th>Classe</th>
                                    <th>Parent</th>
                                    <th>Montant</th>
                                    <th>Type</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $archives = $pdo->query("
                                    SELECT p.*, e.nom as e_nom, e.prenom as e_prenom, c.nom as c_nom, 
                                           u.nom as p_nom, u.prenom as p_prenom
                                    FROM paiements p
                                    JOIN eleve e ON p.idEleve = e.idEleve
                                    LEFT JOIN classe c ON e.idClasse = c.idClasse
                                    JOIN parent par ON p.idParent = par.idParent
                                    JOIN utilisateur u ON par.idParent = u.idUtilisateur
                                    WHERE p.statut = 'valide'
                                    ORDER BY p.date_paiement DESC
                                ")->fetchAll();
                                foreach ($archives as $arch): ?>
                                <tr>
                                    <td><?= date('d/m/Y H:i', strtotime($arch['date_paiement'])) ?></td>
                                    <td><small><?= $arch['reference'] ?></small></td>
                                    <td><?= htmlspecialchars($arch['e_prenom'].' '.$arch['e_nom']) ?></td>
                                    <td><?= htmlspecialchars($arch['c_nom'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($arch['p_prenom'].' '.$arch['p_nom']) ?></td>
                                    <td style="color:var(--success); font-weight:bold;"><?= number_format($arch['montant'], 0, ',', ' ') ?> FCFA</td>
                                    <td><?= ucfirst($arch['type_paiement']) ?></td>
                                    <td>
                                        <a href="recu_paiement.php?id=<?= $arch['idPaiement'] ?>" target="_blank" class="btn btn-sm btn-info">
                                            <i class="fas fa-file-pdf"></i> Voir Reçu
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- SECTION 4: APPROBATIONS -->
            <section id="approvals" class="section">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-check-double"></i> Inscriptions en Attente de Validation Finale</h3>
                        <div>
                            <button class="btn btn-sm btn-success" onclick="approuverTout()">
                                <i class="fas fa-check"></i> Tout Approuver
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (empty($aApprouver)): ?>
                            <div class="empty-state">
                                <i class="fas fa-clipboard-check"></i>
                                <h3>Aucune inscription en attente</h3>
                                <p>Toutes les inscriptions validées par la scolarité ont été approuvées.</p>
                            </div>
                        <?php else: ?>
                            <div class="approval-list">
                                <?php foreach ($aApprouver as $item): ?>
                                <div class="approval-item" style="margin-bottom: 16px;">
                                    <div class="approval-avatar">
                                        <?= strtoupper(substr($item['enfant_prenom'], 0, 1)) ?>
                                    </div>
                                    <div class="approval-info" style="flex: 2;">
                                        <h4><?= htmlspecialchars($item['enfant_prenom'] . ' ' . $item['enfant_nom']) ?></h4>
                                        <p>
                                            <strong>Date de naissance:</strong> <?= date('d/m/Y', strtotime($item['dateNaissance'])) ?><br>
                                            <strong>Sexe:</strong> <?= $item['sexe'] === 'M' ? 'Masculin' : 'Féminin' ?><br>
                                            <strong>Classe proposée:</strong> <?= $item['classe_nom'] ?? 'À déterminer' ?>
                                        </p>
                                    </div>
                                    <div style="flex: 1;">
                                        <strong>Parent:</strong><br>
                                        <?= htmlspecialchars($item['parent_prenom'] . ' ' . $item['parent_nom']) ?><br>
                                        <i class="fas fa-phone"></i> <?= $item['telephone'] ?>
                                    </div>
                                    <div class="approval-actions">
                                        <button class="btn btn-success" onclick="approuverInscription(<?= $item['idDemande'] ?>, true)">
                                            <i class="fas fa-check"></i> Approuver
                                        </button>
                                        <button class="btn btn-danger" onclick="approuverInscription(<?= $item['idDemande'] ?>, false)">
                                            <i class="fas fa-times"></i> Refuser
                                        </button>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Historique -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-history"></i> Historique des Décisions</h3>
                    </div>
                    <div class="card-body table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Élève</th>
                                    <th>Parent</th>
                                    <th>Classe</th>
                                    <th>Décision</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($historique as $h): ?>
                                <tr>
                                    <td><?= date('d/m/Y H:i', strtotime($h['dateSoumission'])) ?></td>
                                    <td><?= htmlspecialchars($h['enfant_prenom'] . ' ' . $h['enfant_nom']) ?></td>
                                    <td><?= htmlspecialchars($h['parent_nom']) ?></td>
                                    <td><?= $h['classe_nom'] ?></td>
                                    <td>
                                        <span class="status-badge status-<?= $h['statut'] ?>">
                                            <?= $h['decision'] ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- SECTION 5: CLASSES & ÉLÈVES -->
            <section id="classes" class="section">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-chalkboard-teacher"></i> Gestion des Classes</h3>
                        <button class="btn btn-primary" onclick="openModal('addClasseModal')">
                            <i class="fas fa-plus"></i> Nouvelle Classe
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="grid-3">
                            <?php foreach ($classesStats as $classe): ?>
                            <div class="card" style="margin-bottom: 0; position: relative;">
                                <?php if ($classe['nbElevesInscrits'] == 0): ?>
                                <button onclick="deleteClasse(<?= $classe['idClasse'] ?>)" 
                                        style="position: absolute; top: 10px; right: 10px; background: #fee2e2; border: none; color: #dc2626; width: 30px; height: 30px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center;"
                                        title="Supprimer cette classe">
                                    <i class="fas fa-trash" style="font-size: 0.8rem;"></i>
                                </button>
                                <?php endif; ?>
                                
                                <div class="card-header" style="background: <?= $classe['estComplete'] ? '#fee2e2' : ($classe['tauxRemplissage'] > 80 ? '#ffedd5' : '#f0fdf4') ?>; padding: 15px;">
                                    <div>
                                        <h3 class="card-title" style="margin: 0;"><?= $classe['nom'] ?></h3>
                                        <small style="color: var(--gray);"><?= $classe['niveau'] ?></small>
                                    </div>
                                    <span class="status-badge status-<?= $classe['estComplete'] ? 'refusee' : ($classe['tauxRemplissage'] > 80 ? 'acceptee' : 'inscrit') ?>">
                                        <?= $classe['nbElevesInscrits'] ?>/<?= $classe['capaciteMax'] ?>
                                    </span>
                                </div>
                                <div class="card-body" style="padding: 20px;">
                                    <div style="margin-bottom: 15px;">
                                        <div style="display: flex; justify-content: space-between; margin-bottom: 5px; font-size: 0.9rem;">
                                            <span>Remplissage</span>
                                            <span style="font-weight: 600; color: <?= $classe['tauxRemplissage'] > 90 ? '#dc2626' : ($classe['tauxRemplissage'] > 70 ? '#ea580c' : '#059669') ?>;">
                                                <?= $classe['tauxRemplissage'] ?>%
                                            </span>
                                        </div>
                                        <div class="progress-bar">
                                            <div class="progress-fill" 
                                                style="width: <?= $classe['tauxRemplissage'] ?>%; 
                                                        background: <?= $classe['tauxRemplissage'] > 90 ? '#ef4444' : ($classe['tauxRemplissage'] > 70 ? '#f59e0b' : '#10b981') ?>;">
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 15px; font-size: 0.85rem; color: var(--gray);">
                                        <div>
                                            <i class="fas fa-users" style="color: var(--primary);"></i> 
                                            <?= $classe['placesRestantes'] ?> libres
                                        </div>
                                        <div>
                                            <i class="fas fa-door-open" style="color: var(--success);"></i> 
                                            <?= $classe['capaciteMax'] ?> max
                                        </div>
                                    </div>
                                    <button class="btn btn-secondary" style="width: 100%;" onclick="voirEleves(<?= $classe['idClasse'] ?>)">
                                        <i class="fas fa-eye"></i> Voir les élèves (<?= $classe['nbElevesInscrits'] ?>)
                                    </button>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <?php if (empty($classesStats)): ?>
                        <div class="empty-state">
                            <i class="fas fa-chalkboard"></i>
                            <h3>Aucune classe créée</h3>
                            <p>Commencez par créer votre première classe pour l'année scolaire <?= $parametres['annee_scolaire'] ?></p>
                            <button class="btn btn-primary" onclick="openModal('addClasseModal')" style="margin-top: 20px;">
                                <i class="fas fa-plus"></i> Créer une classe
                            </button>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- SECTION 6: PERSONNEL -->
            <section id="staff" class="section">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-users-cog"></i> Gestion du Personnel</h3>
                        <button class="btn btn-primary" onclick="openModal('addAgentModal')">
                            <i class="fas fa-user-plus"></i> Ajouter un Agent
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Nom</th>
                                        <th>Email</th>
                                        <th>Matricule</th>
                                        <th>Statut</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($agents as $agent): ?>
                                    <tr>
                                        <td>
                                            <div style="display: flex; align-items: center; gap: 10px;">
                                                <div style="width: 35px; height: 35px; background: var(--primary); color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                                                    <?= strtoupper(substr($agent['prenom'], 0, 1)) ?>
                                                </div>
                                                <div>
                                                    <div style="font-weight: 600;"><?= htmlspecialchars($agent['prenom'] . ' ' . $agent['nom']) ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?= $agent['email'] ?></td>
                                        <td><code><?= $agent['matricule'] ?></code></td>
                                        <td>
                                            <span class="status-badge status-<?= $agent['est_actif'] ? 'inscrit' : 'refusee' ?>">
                                                <?= $agent['est_actif'] ? 'Actif' : 'Inactif' ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-secondary" onclick="editAgent(<?= $agent['idScolarite'] ?>)">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn btn-sm btn-danger" onclick="deleteAgent(<?= $agent['idScolarite'] ?>)">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SECTION 7: PARAMÈTRES -->
            <section id="settings" class="section">
                <div class="grid-2">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-school"></i> Informations de l'École</h3>
                        </div>
                        <div class="card-body">
                            <form id="ecoleForm" onsubmit="saveEcoleSettings(event)">
                                <div class="form-group">
                                    <label class="form-label">Nom de l'école</label>
                                    <input type="text" class="form-input" name="nom_ecole" value="<?= $parametres['nom_ecole'] ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Année Scolaire en cours</label>
                                    <input type="text" class="form-input" name="annee_scolaire" value="<?= $parametres['annee_scolaire'] ?>">
                                </div>
                                <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                                    <div class="form-group">
                                        <label class="form-label">Date début</label>
                                        <input type="date" class="form-input" name="date_debut" value="<?= $parametres['date_debut'] ?>">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Date fin</label>
                                        <input type="date" class="form-input" name="date_fin" value="<?= $parametres['date_fin'] ?>">
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Montant Scolarité (FCFA)</label>
                                    <input type="number" class="form-input" name="montant_scolarite" value="<?= $parametres['montant_scolarite'] ?>">
                                </div>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i> Enregistrer
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-shield-alt"></i> Sécurité</h3>
                        </div>
                        <div class="card-body">
                            <form onsubmit="changePassword(event)">
                                <div class="form-group">
                                    <label class="form-label">Mot de passe actuel</label>
                                    <input type="password" class="form-input" id="current_password" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Nouveau mot de passe</label>
                                    <input type="password" class="form-input" id="new_password" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Confirmer le nouveau mot de passe</label>
                                    <input type="password" class="form-input" id="confirm_password" required>
                                </div>
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-key"></i> Changer le mot de passe
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="card" style="background: #fee2e2; border: 1px solid #fecaca;">
                    <div class="card-header" style="border-bottom-color: #fecaca;">
                        <h3 class="card-title text-danger"><i class="fas fa-exclamation-triangle"></i> Zone Dangereuse</h3>
                    </div>
                    <div class="card-body">
                        <p style="margin-bottom: 15px;">Ces actions sont irréversibles. Utilisez-les avec précaution.</p>
                        <div style="display: flex; gap: 10px;">
                            <button class="btn btn-danger" onclick="viderCache()">
                                <i class="fas fa-trash"></i> Vider le Cache
                            </button>
                            <button class="btn btn-danger" onclick="reinitialiserAnnee()">
                                <i class="fas fa-redo"></i> Nouvelle Année Scolaire
                            </button>
                            <button class="btn btn-secondary" onclick="exporterSauvegarde()">
                                <i class="fas fa-database"></i> Exporter la Base
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SECTION 8: FRAIS -->
            <section id="frais" class="section">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-euro-sign"></i> Configuration des frais par classe</h3>
                        <a href="directeur_frais.php" class="btn btn-primary">
                            <i class="fas fa-cogs"></i> Gérer les frais
                        </a>
                    </div>
                    <div class="card-body">
                        <table>
                            <thead>
                                <tr>
                                    <th>Classe</th>
                                    <th>Montant annuel</th>
                                    <th>Frais inscription</th>
                                    <th>1ère tranche</th>
                                    <th>2ème tranche</th>
                                    <th>3ème tranche</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="fraisTable">
                                <?php
                                $fraisList = $pdo->query("
                                    SELECT f.*, c.nom as classe_nom, c.niveau 
                                    FROM frais_scolarite f
                                    JOIN classe c ON f.idClasse = c.idClasse
                                    WHERE f.annee_scolaire = '2024-2025'
                                ")->fetchAll();
                                
                                foreach ($fraisList as $f):
                                    $tranche = ($f['montant_total'] ?? 0) / 3;
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars($f['classe_nom']) ?> (<?= $f['niveau'] ?>)</td>
                                    <td><?= number_format($f['montant_total'] ?? 0, 0, ',', ' ') ?> FCFA</td>
                                    <td><?= number_format($f['frais_inscription'] ?? 0, 0, ',', ' ') ?> FCFA</td>
                                    <td><?= number_format($tranche, 0, ',', ' ') ?> FCFA</td>
                                    <td><?= number_format($tranche, 0, ',', ' ') ?> FCFA</td>
                                    <td><?= number_format($tranche, 0, ',', ' ') ?> FCFA</td>
                                    <td>
                                        <a href="directeur_frais.php?edit=<?= $f['idClasse'] ?>" class="btn btn-sm btn-warning">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

        </div>
    </main>

    <!-- MODALS -->

    <!-- Modal Config Année -->
    <div id="configAnneeModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-calendar-alt"></i> Configurer l'Année Scolaire</h3>
                <button class="close-btn" onclick="closeModal('configAnneeModal')">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Année Scolaire</label>
                    <input type="text" class="form-input" id="newAnnee" placeholder="2025-2026">
                </div>
                <div class="form-group">
                    <label class="form-label">Date de début</label>
                    <input type="date" class="form-input" id="newDateDebut">
                </div>
                <div class="form-group">
                    <label class="form-label">Date de fin</label>
                    <input type="date" class="form-input" id="newDateFin">
                </div>
                <div class="alert" style="background: #fef3c7; padding: 12px; border-radius: 8px; margin-top: 15px;">
                    <i class="fas fa-info-circle"></i> Cette opération créera automatiquement les classes pour la nouvelle année.
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('configAnneeModal')">Annuler</button>
                <button class="btn btn-primary" onclick="saveAnneeConfig()">Enregistrer</button>
            </div>
        </div>
    </div>

    <!-- Modal Ajouter Agent -->
    <div id="addAgentModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-plus"></i> Ajouter un Agent de Scolarité</h3>
                <button class="close-btn" onclick="closeModal('addAgentModal')">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <form id="addAgentForm">
                    <input type="hidden" id="agentId" name="id">
                    <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                        <div class="form-group">
                            <label class="form-label">Nom</label>
                            <input type="text" class="form-input" name="nom" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Prénom</label>
                            <input type="text" class="form-input" name="prenom" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-input" name="email" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Matricule</label>
                        <input type="text" class="form-input" name="matricule" placeholder="SCOL-2024-XXX" required>
                    </div>
                    <div class="form-group" id="passwordGroup">
                        <label class="form-label">Mot de passe temporaire</label>
                        <input type="password" class="form-input" name="password" value="password123" readonly>
                        <small style="color: var(--gray);">L'agent devra changer ce mot de passe à la première connexion.</small>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('addAgentModal')">Annuler</button>
                <button class="btn btn-primary" onclick="saveAgent()">Ajouter</button>
            </div>
        </div>
    </div>

    <!-- Modal Refus -->
    <div id="refusModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-times-circle"></i> Refuser une Inscription</h3>
                <button class="close-btn" onclick="closeModal('refusModal')">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label">Motif du refus (obligatoire)</label>
                    <textarea class="form-textarea" id="motifRefus" rows="4" placeholder="Expliquez pourquoi cette inscription est refusée..."></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label">
                        <input type="checkbox" id="notifierParent" checked>
                        Notifier le parent par email
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('refusModal')">Annuler</button>
                <button class="btn btn-danger" onclick="confirmerRefus()">Confirmer le refus</button>
            </div>
        </div>
    </div>

    <!-- Modal Ajouter Classe -->
    <div id="addClasseModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-plus-circle"></i> Nouvelle Classe</h3>
                <button class="close-btn" onclick="closeModal('addClasseModal')">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <form id="addClasseForm">
                    <div class="form-group">
                        <label class="form-label">Nom de la classe *</label>
                        <input type="text" class="form-input" name="nom" placeholder="Ex: CP A, CE1 B..." required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Niveau *</label>
                        <select class="form-select" name="niveau" required>
                            <option value="">Sélectionner...</option>
                            <optgroup label="Maternelle">
                                <option value="Petite Section">Petite Section</option>
                                <option value="Moyenne Section">Moyenne Section</option>
                                <option value="Grande Section">Grande Section</option>
                            </optgroup>
                            <optgroup label="Élémentaire">
                                <option value="CP">CP</option>
                                <option value="CE1">CE1</option>
                                <option value="CE2">CE2</option>
                                <option value="CM1">CM1</option>
                                <option value="CM2">CM2</option>
                            </optgroup>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Capacité maximale *</label>
                        <input type="number" class="form-input" name="capaciteMax" value="25" min="5" max="50" required>
                        <small style="color: var(--gray);">Nombre maximum d'élèves dans cette classe</small>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Année scolaire *</label>
                        <input type="text" class="form-input" name="anneeScolaire" value="<?= $parametres['annee_scolaire'] ?>" readonly>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeModal('addClasseModal')">Annuler</button>
                <button class="btn btn-primary" onclick="saveClasse()">
                    <i class="fas fa-save"></i> Créer la classe
                </button>
            </div>
        </div>
    </div>

    <script>
// Variables globales
let currentDemandeId = null;

// Navigation
function showSection(id, el) {
    document.querySelectorAll('.section').forEach(s => s.classList.remove('active'));
    document.getElementById(id).classList.add('active');
    document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
    el.classList.add('active');
}

// Modals
function openModal(id) {
    document.getElementById(id).style.display = 'flex';
}

function closeModal(id) {
    document.getElementById(id).style.display = 'none';
}

// Fermer en cliquant dehors
document.querySelectorAll('.modal').forEach(m => {
    m.onclick = function(e) {
        if (e.target === this) this.style.display = 'none';
    }
});

// CRÉATION CLASSE
function saveClasse() {
    const form = document.getElementById('addClasseForm');
    const nom = form.nom.value.trim();
    const niveau = form.niveau.value;
    const capacite = form.capaciteMax.value;
    
    // Validation
    if (!nom) {
        alert('Veuillez saisir un nom de classe');
        return;
    }
    if (!niveau) {
        alert('Veuillez sélectionner un niveau');
        return;
    }
    if (!capacite || capacite < 1) {
        alert('Veuillez saisir une capacité valide');
        return;
    }
    
    // Désactiver le bouton
    const submitBtn = document.querySelector('#addClasseModal .modal-footer .btn-primary');
    const originalText = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Création...';
    
    // Afficher l'URL pour déboguer
    console.log('Envoi vers: ../api/classes.php');
    console.log('Données:', { nom, niveau, capacite, anneeScolaire: '<?= $parametres['annee_scolaire'] ?>' });
    
    fetch('../api/classes.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({
            nom: nom,
            niveau: niveau,
            capaciteMax: capacite,
            anneeScolaire: '<?= $parametres['annee_scolaire'] ?>'
        })
    })
    .then(async response => {
        console.log('Status réponse:', response.status);
        const text = await response.text(); // Lire d'abord comme texte
        console.log('Réponse brute:', text);
        
        try {
            return JSON.parse(text); // Essayer de parser en JSON
        } catch (e) {
            throw new Error('Réponse non-JSON: ' + text);
        }
    })
    .then(data => {
        console.log('Données parsées:', data);
        if (data.success) {
            alert('✅ Classe créée avec succès !');
            closeModal('addClasseModal');
            location.reload();
        } else {
            alert('❌ Erreur: ' + (data.message || 'Erreur inconnue'));
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalText;
        }
    })
    .catch(err => {
        console.error('Erreur complète:', err);
        alert('❌ Erreur de connexion au serveur: ' + err.message);
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;
    });
}

function openAddAgentModal() {
    const form = document.getElementById('addAgentForm');
    form.reset();
    
    if (document.getElementById('agentId')) {
        document.getElementById('agentId').value = '';
    }
    document.getElementById('passwordGroup').style.display = 'block';

    document.querySelector('#addAgentModal h3').innerHTML = '<i class="fas fa-user-plus"></i> Ajouter un Agent de Scolarité';
    const saveButton = document.querySelector('#addAgentModal .btn-primary');
    saveButton.innerHTML = '<i class="fas fa-plus"></i> Ajouter';
    
    openModal('addAgentModal');
}

// Suppression classe
function deleteClasse(id) {
    if (!confirm('⚠️ Supprimer cette classe ? Cette action est irréversible.')) {
        return;
    }
    
    fetch('../api/classes.php?id=' + id, {
        method: 'DELETE',
        headers: {
            'Content-Type': 'application/json',
        }
    })
    .then(async response => {
        const text = await response.text();
        console.log('Réponse brute:', text);
        
        try {
            return JSON.parse(text);
        } catch (e) {
            throw new Error('Réponse non-JSON: ' + text.substring(0, 100));
        }
    })
    .then(data => {
        if (data.success) {
            alert('✅ ' + (data.message || 'Classe supprimée'));
            location.reload();
        } else {
            alert('❌ ' + (data.message || 'Erreur lors de la suppression'));
        }
    })
    .catch(err => {
        console.error('Erreur:', err);
        alert('❌ Erreur: ' + err.message);
    });
}

// Approuver/Refuser inscription
function approuverInscription(id, approuver) {
    if (!confirm(approuver ? 'Approuver cette inscription ?' : 'Refuser cette inscription ?')) {
        return;
    }
    
    if (!approuver) {
        currentDemandeId = id;
        openModal('refusModal');
        return;
    }
    
    fetch('../api/traiter_demande.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            idDemande: id,
            action: 'approuver'
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('✅ Inscription approuvée !');
            location.reload();
        } else {
            alert('❌ Erreur: ' + data.message);
        }
    })
    .catch(err => {
        console.error('Erreur:', err);
        alert('❌ Erreur de connexion');
    });
}

function confirmerRefus() {
    const motif = document.getElementById('motifRefus').value.trim();
    const notifier = document.getElementById('notifierParent').checked;
    
    if (!motif) {
        alert('Veuillez saisir un motif de refus');
        return;
    }
    
    fetch('../api/traiter_demande.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            idDemande: currentDemandeId,
            action: 'refuser',
            motif: motif,
            notifier: notifier
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('✅ Demande refusée');
            closeModal('refusModal');
            location.reload();
        } else {
            alert('❌ Erreur: ' + data.message);
        }
    })
    .catch(err => {
        console.error('Erreur:', err);
        alert('❌ Erreur de connexion');
    });
}

function approuverTout() {
    if (!confirm('Approuver toutes les demandes en attente ?')) {
        return;
    }
    
    fetch('../api/traiter_demande.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            action: 'approuver_tout'
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('✅ Toutes les demandes ont été approuvées !');
            location.reload();
        } else {
            alert('❌ Erreur: ' + data.message);
        }
    })
    .catch(err => {
        console.error('Erreur:', err);
        alert('❌ Erreur de connexion');
    });
}

function editAgent(id) {
    fetch('../api/agents.php?id=' + id)
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            const agent = data.data;
            const form = document.getElementById('addAgentForm');
            
            document.getElementById('agentId').value = agent.idScolarite;
            form.nom.value = agent.nom;
            form.prenom.value = agent.prenom;
            form.email.value = agent.email;
            form.matricule.value = agent.matricule;
            
            document.getElementById('passwordGroup').style.display = 'none';

            document.querySelector('#addAgentModal h3').innerHTML = '<i class="fas fa-user-edit"></i> Modifier l\'Agent';
            const saveButton = document.querySelector('#addAgentModal .btn-primary');
            saveButton.innerHTML = '<i class="fas fa-save"></i> Mettre à jour';
            
            openModal('addAgentModal');
        } else {
            alert('❌ Erreur: ' + data.message);
        }
    })
    .catch(err => {
        console.error('Erreur:', err);
        alert('❌ Erreur de connexion');
    });
}

function saveAgent() {
    const form = document.getElementById('addAgentForm');
    const id = form.id.value;
    const nom = form.nom.value.trim();
    const prenom = form.prenom.value.trim();
    const email = form.email.value.trim();
    const matricule = form.matricule.value.trim();
    const password = form.password.value;
    
    // Validation
    if (!nom) {
        alert('Veuillez saisir le nom');
        return;
    }
    if (!prenom) {
        alert('Veuillez saisir le prénom');
        return;
    }
    if (!email) {
        alert('Veuillez saisir l\'email');
        return;
    }
    if (!matricule) {
        alert('Veuillez saisir le matricule');
        return;
    }
    
    // Validation email simple
    if (!email.includes('@') || !email.includes('.')) {
        alert('Veuillez saisir un email valide');
        return;
    }
    
    // Désactiver le bouton
    const submitBtn = document.querySelector('#addAgentModal .modal-footer .btn-primary');
    const originalText = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Ajout...';
    
    const payload = {
        nom: nom,
        prenom: prenom,
        email: email,
        matricule: matricule,
    };

    if (id) {
        payload.id = id;
    } else {
        payload.password = password;
    }
    
    fetch('../api/agents.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify(payload)
    })
    .then(async response => {
        console.log('Status réponse:', response.status);
        const text = await response.text();
        console.log('Réponse brute:', text);
        
        try {
            return JSON.parse(text);
        } catch (e) {
            throw new Error('Réponse non-JSON: ' + text.substring(0, 100));
        }
    })
    .then(data => {
        console.log('Données parsées:', data);
        if (data.success) {
            alert('✅ Agent ajouté avec succès !');
            closeModal('addAgentModal');
            location.reload();
        } else {
            alert('❌ Erreur: ' + (data.message || 'Erreur inconnue'));
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalText;
        }
    })
    .catch(err => {
        console.error('Erreur complète:', err);
        alert('❌ Erreur de connexion: ' + err.message);
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;
    });
}

function deleteAgent(id) {
    if (!confirm('Supprimer cet agent ?')) return;
    
    fetch('../api/agents.php?id=' + id, {method: 'DELETE'})
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('✅ Agent supprimé');
            location.reload();
        } else {
            alert('❌ Erreur: ' + data.message);
        }
    })
    .catch(err => {
        console.error('Erreur:', err);
        alert('❌ Erreur de connexion');
    });
}

// Paramètres école
function saveEcoleSettings(e) {
    e.preventDefault();
    
    const form = e.target;
    const data = {
        nom_ecole: form.nom_ecole.value,
        annee_scolaire: form.annee_scolaire.value,
        date_debut: form.date_debut.value,
        date_fin: form.date_fin.value,
        montant_scolarite: form.montant_scolarite.value
    };
    
    fetch('../api/parametres.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(data)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('✅ Paramètres enregistrés');
        } else {
            alert('❌ Erreur: ' + data.message);
        }
    })
    .catch(err => {
        console.error('Erreur:', err);
        alert('❌ Erreur de connexion');
    });
}

function changePassword(e) {
    e.preventDefault();
    
    const current = document.getElementById('current_password').value;
    const nouveau = document.getElementById('new_password').value;
    const confirm = document.getElementById('confirm_password').value;
    
    if (!current || !nouveau || !confirm) {
        alert('Veuillez remplir tous les champs');
        return;
    }
    
    if (nouveau !== confirm) {
        alert('Les nouveaux mots de passe ne correspondent pas');
        return;
    }
    
    fetch('../api/changer_password.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            current: current,
            nouveau: nouveau
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('✅ Mot de passe changé avec succès');
            e.target.reset();
        } else {
            alert('❌ Erreur: ' + data.message);
        }
    })
    .catch(err => {
        console.error('Erreur:', err);
        alert('❌ Erreur de connexion');
    });
}

function saveAnneeConfig() {
    const annee = document.getElementById('newAnnee').value;
    const dateDebut = document.getElementById('newDateDebut').value;
    const dateFin = document.getElementById('newDateFin').value;
    
    if (!annee || !dateDebut || !dateFin) {
        alert('Veuillez remplir tous les champs');
        return;
    }
    
    fetch('../api/config_annee.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            annee: annee,
            date_debut: dateDebut,
            date_fin: dateFin
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('✅ Année scolaire configurée');
            closeModal('configAnneeModal');
            location.reload();
        } else {
            alert('❌ Erreur: ' + data.message);
        }
    })
    .catch(err => {
        console.error('Erreur:', err);
        alert('❌ Erreur de connexion');
    });
}

// Autres fonctions
function genererRapport() {
    window.open('../api/rapport_global.php', '_blank');
}

function exportData() {
    window.location.href = '../api/export_donnees.php';
}

function exportChart() {
    alert('Fonction d\'export à implémenter');
}

function exportTable(id) {
    alert('Fonction d\'export Excel à implémenter');
}

function viderCache() {
    if (!confirm('Vider le cache ?')) return;
    
    fetch('../api/vider_cache.php')
    .then(() => alert('Cache vidé'));
}

function reinitialiserAnnee() {
    if (!confirm('⚠️ ATTENTION: Cette action va archiver toutes les données et préparer la nouvelle année. Continuer ?')) return;
    
    fetch('../api/nouvelle_annee.php', {method: 'POST'})
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('✅ Nouvelle année préparée');
            location.reload();
        } else {
            alert('❌ Erreur: ' + data.message);
        }
    });
}

function exporterSauvegarde() {
    window.location.href = '../api/sauvegarde_bd.php';
}

function voirEleves(id) {
    window.location.href = 'liste_eleves.php?classe=' + id;
}

function refreshData() {
    location.reload();
}

function showNotifications() {
    const modal = document.getElementById('notificationsModal');
    const container = document.getElementById('notificationsList');
    
    // Afficher le modal
    modal.style.display = 'flex';
    container.innerHTML = '<div style="text-align:center; padding:20px;"><i class="fas fa-spinner fa-spin"></i> Chargement...</div>';
    
    fetch('../api/notifications.php')
        .then(res => res.json())
        .then(data => {
            if(data.success) {
                if(data.data.length === 0) {
                    container.innerHTML = '<div class="empty-state" style="padding:20px"><p>Aucune notification</p></div>';
                } else {
                    container.innerHTML = data.data.map(n => `
                        <div class="notification-item ${n.estLue == 0 ? 'unread' : ''}" onclick="markAsRead(${n.idNotification}, this)">
                            <div><strong>${n.type.toUpperCase()}</strong></div>
                            <div>${n.message}</div>
                            <small>${new Date(n.dateEnvoi).toLocaleString()}</small>
                        </div>
                    `).join('');
                }
            }
        })
        .catch(err => {
            container.innerHTML = '<p class="text-danger" style="padding:20px">Erreur de chargement</p>';
        });
}

function markAsRead(id, el) {
    if(!el.classList.contains('unread')) return;
    
    fetch('../api/notifications.php', {
        method: 'PUT',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({idNotification: id})
    }).then(() => {
        el.classList.remove('unread');
        // Mettre à jour le badge si nécessaire (rechargement simple ici)
    });
}

// Graphiques
document.addEventListener('DOMContentLoaded', function() {
    // Graphique répartition
    const ctxRepartition = document.getElementById('repartitionChart');
    if (ctxRepartition) {
        const repartitionData = <?= json_encode($repartition) ?>;
        new Chart(ctxRepartition, {
            type: 'doughnut',
            data: {
                labels: repartitionData.map(d => d.niveau),
                datasets: [{
                    data: repartitionData.map(d => d.count),
                    backgroundColor: ['#4f46e5', '#10b981', '#f59e0b', '#3b82f6', '#8b5cf6', '#ef4444', '#64748b']
                }]
            },
            options: { responsive: true, maintainAspectRatio: false }
        });
    }
    
    // Graphique par niveau (bar)
    const ctxNiveau = document.getElementById('niveauChart');
    if(ctxNiveau) {
        const repartitionData = <?= json_encode($repartition) ?>;
        new Chart(ctxNiveau, {
            type: 'bar',
            data: {
                labels: repartitionData.map(d => d.niveau),
                datasets: [{
                    label: 'Nombre d\'élèves',
                    data: repartitionData.map(d => d.count),
                    backgroundColor: '#4f46e5'
                }]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
        });
    }

    // Graphique par genre
    const ctxGenre = document.getElementById('genreChart');
    if(ctxGenre) {
        const genreData = <?= json_encode($repartition_genre) ?>;
        new Chart(ctxGenre, {
            type: 'pie',
            data: {
                labels: ['Garçons', 'Filles'],
                datasets: [{
                    data: [genreData['M'] || 0, genreData['F'] || 0],
                    backgroundColor: ['#3b82f6', '#ec4899']
                }]
            },
            options: { responsive: true, maintainAspectRatio: false }
        });
    }

    // Graphique évolution inscriptions
    const ctxEvo = document.getElementById('evolutionChart');
    if(ctxEvo) {
        const evoData = <?= json_encode($evolution_inscriptions) ?>;
        new Chart(ctxEvo, {
            type: 'line',
            data: {
                labels: evoData.map(d => d.mois),
                datasets: [{
                    label: 'Nouvelles Inscriptions',
                    data: evoData.map(d => d.count),
                    borderColor: '#10b981',
                    tension: 0.3,
                    fill: true,
                    backgroundColor: 'rgba(16, 185, 129, 0.1)'
                }]
            },
            options: { responsive: true, maintainAspectRatio: false }
        });
    }

    // Graphique finances
    const ctxFinances = document.getElementById('financesChart');
    if(ctxFinances) {
        const financesData = <?= json_encode(array_reverse($finances)) ?>; // Reverse to get chronological order
        new Chart(ctxFinances, {
            type: 'bar',
            data: {
                labels: financesData.map(d => d.mois),
                datasets: [{
                    label: 'Revenus (FCFA)',
                    data: financesData.map(d => d.montant_valide),
                    backgroundColor: '#8b5cf6'
                }]
            }
        });
    }
    
    // Autres graphiques si besoin...
});
</script>
    
</body>
<style>
    /* Styles pour le logo */
    .app-logo {
        height: 40px; /* Ajuste la taille selon tes besoins */
        vertical-align: middle;
    }
</style>
</html>