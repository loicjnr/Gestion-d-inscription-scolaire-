<?php
require_once '../config/database.php';

if (!isLoggedIn() || getUserType() !== 'parent') {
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

// Récupérer toutes les échéances du parent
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

// Statistiques de paiement
$total_paye = 0;
$total_restant = 0;
$echeances_retard = 0;

foreach ($echeances as $e) {
    if ($e['statut'] === 'paye') {
        $total_paye += $e['montant'];
    } else {
        $total_restant += $e['montant'];
        if (strtotime($e['date_echeance']) < time()) {
            $echeances_retard++;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paiements - Espace Parent</title>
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
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 16px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
        }
        
        .stat-card h3 {
            color: #64748b;
            font-size: 0.9rem;
            margin-bottom: 10px;
        }
        
        .stat-card .amount {
            font-size: 2rem;
            font-weight: bold;
            color: #1e293b;
        }
        
        .stat-card.paye { border-left: 4px solid #10b981; }
        .stat-card.restant { border-left: 4px solid #f59e0b; }
        .stat-card.retard { border-left: 4px solid #ef4444; }
        
        .card {
            background: white;
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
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
        }
        
        .echeance-item.paye {
            border-left-color: #10b981;
            background: #f0fdf4;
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
        }
        
        .echeance-montant .classe {
            font-size: 0.8rem;
            color: #64748b;
        }
        
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status-paye {
            background: #d1fae5;
            color: #065f46;
        }
        
        .status-en_attente {
            background: #fef3c7;
            color: #92400e;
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
        
        .btn-success {
            background: #10b981;
            color: white;
        }
        
        .btn-success:hover {
            background: #059669;
            transform: translateY(-2px);
        }
        
        .btn-secondary {
            background: #f1f5f9;
            color: #64748b;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px;
            color: #64748b;
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        
        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #4f46e5;
            text-decoration: none;
        }
        
        .back-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <aside class="sidebar">
        <div class="logo">
            <h2><i class="fas fa-school"></i> École Primaire</h2>
        </div>
        
        <nav>
            <a href="parent.php" class="nav-item">
                <i class="fas fa-home"></i>
                <span>Tableau de bord</span>
            </a>
            <a href="parent.php#enfants" class="nav-item">
                <i class="fas fa-user-graduate"></i>
                <span>Mes enfants</span>
            </a>
            <a href="parent.php" onclick="openNewInscriptionModal()" class="nav-item">
                <i class="fas fa-file-signature"></i>
                <span>Nouvelle inscription</span>
            </a>
            <a href="parent.php#documents" class="nav-item">
                <i class="fas fa-folder-open"></i>
                <span>Documents</span>
            </a>
            <a href="paiement.php" class="nav-item active">
                <i class="fas fa-credit-card"></i>
                <span>Paiements</span>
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
                <a href="parent.php" class="back-link">
                    <i class="fas fa-arrow-left"></i> Retour au tableau de bord
                </a>
                <h1>Gestion des paiements</h1>
                <p style="color: #64748b;">Bonjour, <?= htmlspecialchars($parent['prenom']) ?></p>
            </div>
        </div>

        <div class="stats-grid">
            <div class="stat-card paye">
                <h3>Total payé</h3>
                <div class="amount"><?= number_format($total_paye, 0, ',', ' ') ?> FCFA</div>
            </div>
            <div class="stat-card restant">
                <h3>Reste à payer</h3>
                <div class="amount"><?= number_format($total_restant, 0, ',', ' ') ?> FCFA</div>
            </div>
            <div class="stat-card retard">
                <h3>Échéances en retard</h3>
                <div class="amount"><?= $echeances_retard ?></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-calendar-alt"></i> Toutes les échéances</h3>
            </div>
            
            <?php if (empty($echeances)): ?>
                <div class="empty-state">
                    <i class="fas fa-credit-card"></i>
                    <p>Aucune échéance de paiement pour le moment</p>
                </div>
            <?php else: ?>
                <div class="echeances-list">
                    <?php foreach ($echeances as $e): 
                        $estEnRetard = $e['statut'] === 'en_attente' && strtotime($e['date_echeance']) < time();
                        $classe = $e['statut'] === 'paye' ? 'paye' : ($estEnRetard ? 'retard' : '');
                    ?>
                    <div class="echeance-item <?= $classe ?>">
                        <div class="echeance-info">
                            <h4><?= htmlspecialchars($e['enfant_prenom'] . ' ' . $e['enfant_nom']) ?></h4>
                            <p>Tranche <?= $e['numero_tranche'] ?>/3 • Classe: <?= htmlspecialchars($e['classe_nom'] ?? 'Non assignée') ?></p>
                            <p class="date">Échéance: <?= date('d/m/Y', strtotime($e['date_echeance'])) ?></p>
                        </div>
                        <div class="echeance-montant">
                            <span class="montant"><?= number_format($e['montant'], 0, ',', ' ') ?> FCFA</span>
                            <span class="classe"><?= htmlspecialchars($e['classe_nom'] ?? '') ?></span>
                        </div>
                        <div>
                            <span class="status-badge status-<?= $e['statut'] === 'paye' ? 'paye' : 'en_attente' ?>">
                                <?= $e['statut'] === 'paye' ? 'Payé' : 'À payer' ?>
                            </span>
                        </div>
                        <div style="margin-left: 20px;">
                            <?php if ($e['statut'] === 'en_attente'): ?>
                                <button class="btn btn-success btn-sm" onclick="simulerPaiement(<?= $e['idEcheance'] ?>, <?= $e['montant'] ?>)">
                                    Simuler le paiement
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
        function simulerPaiement(idEcheance, montant) {
            if (!confirm(`Simuler le paiement de ${montant.toLocaleString()} FCFA ?`)) {
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'simuler_paiement');
            formData.append('idEcheance', idEcheance);
            
            fetch('parent.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('✅ Paiement simulé avec succès !');
                    location.reload();
                } else {
                    alert('❌ Erreur: ' + data.message);
                }
            });
        }
    </script>
</body>
</html>