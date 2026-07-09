<?php
require_once '../config/database.php';

if (!isLoggedIn() || getUserType() !== 'parent') {
    header('Location: ../index.php');
    exit;
}

// Récupérer tous les frais par classe avec leurs tranches
$fraisParClasse = $pdo->query("
    SELECT f.*, c.nom as classe_nom, c.niveau, c.nbElevesInscrits, c.capaciteMax,
           GROUP_CONCAT(CONCAT(t.numero_tranche, ':', t.montant, ':', t.date_limite) ORDER BY t.numero_tranche SEPARATOR '|') as tranches
    FROM frais_scolarite f
    JOIN classe c ON f.idClasse = c.idClasse
    LEFT JOIN tranches_paiement t ON f.idFrais = t.idFrais
    WHERE f.annee_scolaire = '2024-2025'
    GROUP BY f.idFrais
    ORDER BY c.niveau, c.nom
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Frais de scolarité - Espace Parent</title>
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
        
        .main-content {
            margin-left: 280px;
            flex: 1;
            padding: 30px;
        }
        
        .header {
            background: white;
            padding: 20px 30px;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .header h1 {
            color: #1e293b;
            font-size: 1.8rem;
        }
        
        .header p {
            color: #64748b;
            margin-top: 5px;
        }
        
        .frais-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 25px;
        }
        
        .frais-card {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            transition: transform 0.3s, box-shadow 0.3s;
        }
        
        .frais-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);
        }
        
        .card-header {
            background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            color: white;
            padding: 20px;
        }
        
        .card-header h3 {
            font-size: 1.3rem;
            margin-bottom: 5px;
        }
        
        .card-header p {
            opacity: 0.9;
            font-size: 0.9rem;
        }
        
        .card-body {
            padding: 20px;
        }
        
        .prix-principal {
            text-align: center;
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .prix-annuel {
            font-size: 2rem;
            font-weight: bold;
            color: #1e293b;
        }
        
        .prix-annuel small {
            font-size: 1rem;
            color: #64748b;
            font-weight: normal;
        }
        
        .frais-inscription {
            color: #64748b;
            margin-top: 5px;
        }
        
        .tranches {
            margin: 20px 0;
        }
        
        .tranche-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px;
            background: #f8fafc;
            border-radius: 10px;
            margin-bottom: 10px;
            border-left: 4px solid #4f46e5;
        }
        
        .tranche-item .numero {
            font-weight: bold;
            color: #4f46e5;
        }
        
        .tranche-item .montant {
            font-weight: bold;
            color: #1e293b;
        }
        
        .tranche-item .date {
            color: #64748b;
            font-size: 0.85rem;
        }
        
        .places {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 15px 0;
            padding: 10px;
            background: #f1f5f9;
            border-radius: 8px;
        }
        
        .places .disponibles {
            color: #10b981;
            font-weight: bold;
        }
        
        .places .complet {
            color: #ef4444;
            font-weight: bold;
        }
        
        .btn-payer {
            width: 100%;
            padding: 12px;
            background: #10b981;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
        }
        
        .btn-payer:hover {
            background: #059669;
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(16, 185, 129, 0.3);
        }
        
        .btn-payer.disabled {
            background: #94a3b8;
            cursor: not-allowed;
            pointer-events: none;
        }
        
        .info-badge {
            display: inline-block;
            padding: 4px 8px;
            background: #f1f5f9;
            border-radius: 20px;
            font-size: 0.8rem;
            color: #64748b;
        }
        
        @media (max-width: 1024px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .main-content {
                margin-left: 0;
            }
        }
    </style>
</head>
<body>
    <aside class="sidebar">
        <div class="logo">
            <h2><img src="../assets/images/logo.png" alt="Logo École" class="app-logo"> École Primaire</h2>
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
            <a href="frais_scolarite.php" class="nav-item active">
                <i class="fas fa-euro-sign"></i>
                <span>Frais de scolarité</span>
            </a>
            <a href="paiement.php" class="nav-item">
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
            <h1>📋 Frais de scolarité 2024-2025</h1>
            <p>Découvrez les tarifs par classe et payez en 3 tranches</p>
        </div>

        <div class="frais-grid">
            <?php foreach ($fraisParClasse as $frais):
                $placesRestantes = $frais['capaciteMax'] - $frais['nbElevesInscrits'];
                $estComplet = $placesRestantes <= 0;
            ?>
            <div class="frais-card">
                <div class="card-header">
                    <h3><?= htmlspecialchars($frais['classe_nom']) ?></h3>
                    <p><?= htmlspecialchars($frais['niveau']) ?></p>
                </div>
                <div class="card-body">
                    <div class="prix-principal">
                        <div class="prix-annuel">
                            <?= number_format($frais['montant_total'], 0, ',', ' ') ?> <small>FCFA/an</small>
                        </div>
                        <div class="frais-inscription">
                            + <?= number_format($frais['frais_inscription'], 0, ',', ' ') ?> FCFA (inscription)
                        </div>
                    </div>

                    <div class="tranches">
                        <h4 style="margin-bottom: 10px;">Paiement en <?= $frais['nb_tranches'] ?> tranches</h4>
                        <?php
                        if (!empty($frais['tranches'])) {
                            $tranches_list = explode('|', $frais['tranches']);
                            foreach ($tranches_list as $tranche_str) {
                                $parts = explode(':', $tranche_str);
                                if (count($parts) >= 3) {
                                    $num = $parts[0];
                                    $montant = $parts[1];
                                    $date_limite = $parts[2];
                        ?>
                        <div class="tranche-item">
                            <span class="numero">Tranche <?= htmlspecialchars($num) ?></span>
                            <span class="montant"><?= number_format($montant, 0, ',', ' ') ?> FCFA</span>
                            <span class="date"><?= date('d/m/Y', strtotime($date_limite)) ?></span>
                        </div>
                        <?php
                                }
                            }
                        } else {
                            echo '<p style="color:#64748b; font-style:italic;">Aucune tranche configurée.</p>';
                        }
                        ?>
                    </div>

                    <div class="places">
                        <span>Disponibilité :</span>
                        <span class="<?= $estComplet ? 'complet' : 'disponibles' ?>">
                            <?= $estComplet ? 'COMPLET' : $placesRestantes . ' places' ?>
                        </span>
                    </div>

                    <a href="paiement.php?montant=<?= $frais['frais_inscription'] ?>" class="btn-payer <?= $estComplet ? 'disabled' : '' ?>">
                        <i class="fas fa-credit-card"></i> Payer l'inscription
                    </a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </main>
</body>
</html>