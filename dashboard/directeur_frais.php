<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';

if (!isLoggedIn() || getUserType() !== 'directeur') {
    header('Location: ../index.php');
    exit;
}

// Récupérer toutes les classes
$classes = $pdo->query("
    SELECT c.*, 
           CASE 
               WHEN f.idFrais IS NOT NULL THEN 'Configuré'
               ELSE 'Non configuré'
           END as statut_frais
    FROM classe c
    LEFT JOIN frais_scolarite f ON c.idClasse = f.idClasse AND f.annee_scolaire = '2024-2025'
    WHERE c.anneeScolaire = '2024-2025'
    ORDER BY c.niveau, c.nom
")->fetchAll();

// Initialiser les variables
$editData = null;
$tranches = [];

// Récupérer les frais existants pour modification
if (isset($_GET['edit']) && !empty($_GET['edit'])) {
    $stmt = $pdo->prepare("
        SELECT f.*
        FROM frais_scolarite f
        WHERE f.idClasse = ? AND f.annee_scolaire = '2024-2025'
    ");
    $stmt->execute([$_GET['edit']]);
    $editData = $stmt->fetch();
    
    // Si des frais existent, récupérer les tranches
    if ($editData && isset($editData['idFrais'])) {
        $stmtTranches = $pdo->prepare("
            SELECT * FROM tranches_paiement 
            WHERE idFrais = ? 
            ORDER BY numero_tranche
        ");
        $stmtTranches->execute([$editData['idFrais']]);
        $tranches = $stmtTranches->fetchAll();
    }
}

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idClasse = $_POST['idClasse'] ?? 0;
    $montant_total = $_POST['montant_total'] ?? 0;
    $frais_inscription = $_POST['frais_inscription'] ?? 0;
    $nb_tranches = $_POST['nb_tranches'] ?? 3;
    $date_debut = $_POST['date_debut'] ?? '';
    $date_fin = $_POST['date_fin'] ?? '';
    
    if (!$idClasse || !$montant_total || !$date_debut || !$date_fin) {
        $error = "Veuillez remplir tous les champs obligatoires";
    } else {
        try {
            $pdo->beginTransaction();
            
            // Vérifier si des frais existent déjà pour cette classe
            $stmt = $pdo->prepare("SELECT idFrais FROM frais_scolarite WHERE idClasse = ? AND annee_scolaire = '2024-2025'");
            $stmt->execute([$idClasse]);
            $existingFrais = $stmt->fetch();
            
            if ($existingFrais) {
                // Mise à jour
                $stmt = $pdo->prepare("
                    UPDATE frais_scolarite 
                    SET montant_total = ?, 
                        frais_inscription = ?, 
                        nb_tranches = ?, 
                        date_debut = ?, 
                        date_fin = ?,
                        updated_at = NOW()
                    WHERE idClasse = ? AND annee_scolaire = '2024-2025'
                ");
                $stmt->execute([$montant_total, $frais_inscription, $nb_tranches, $date_debut, $date_fin, $idClasse]);
                $idFrais = $existingFrais['idFrais'];
            } else {
                // Insertion
                $stmt = $pdo->prepare("
                    INSERT INTO frais_scolarite 
                    (idClasse, montant_total, frais_inscription, annee_scolaire, nb_tranches, date_debut, date_fin, created_by)
                    VALUES (?, ?, ?, '2024-2025', ?, ?, ?, ?)
                ");
                $stmt->execute([$idClasse, $montant_total, $frais_inscription, $nb_tranches, $date_debut, $date_fin, $_SESSION['user_id']]);
                $idFrais = $pdo->lastInsertId();
            }
            
            // Supprimer les anciennes tranches
            $pdo->prepare("DELETE FROM tranches_paiement WHERE idFrais = ?")->execute([$idFrais]);
            
            // Créer les nouvelles tranches
            $montantTranche = $montant_total / $nb_tranches;
            $intervalle = floor((strtotime($date_fin) - strtotime($date_debut)) / ($nb_tranches * 86400));
            
            for ($i = 1; $i <= $nb_tranches; $i++) {
                if ($i == $nb_tranches) {
                    $date_limite = $date_fin;
                } else {
                    $date_limite = date('Y-m-d', strtotime($date_debut . " + " . ($i * $intervalle) . " days"));
                }
                $pourcentage = round(100 / $nb_tranches);
                
                $stmt = $pdo->prepare("
                    INSERT INTO tranches_paiement (idFrais, numero_tranche, montant, date_limite, pourcentage)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$idFrais, $i, $montantTranche, $date_limite, $pourcentage]);
            }
            
            $pdo->commit();
            
            $success = "Frais configurés avec succès pour la classe !";
            
            // Recharger les données pour l'affichage
            $stmt = $pdo->prepare("SELECT * FROM frais_scolarite WHERE idFrais = ?");
            $stmt->execute([$idFrais]);
            $editData = $stmt->fetch();
            
            $stmtTranches = $pdo->prepare("SELECT * FROM tranches_paiement WHERE idFrais = ? ORDER BY numero_tranche");
            $stmtTranches->execute([$idFrais]);
            $tranches = $stmtTranches->fetchAll();
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Erreur : " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des frais - Directeur</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Segoe UI', sans-serif;
            background: #f1f5f9;
            padding: 30px;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .header {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .header h1 {
            color: #1e293b;
            margin-bottom: 10px;
        }
        
        .header p {
            color: #64748b;
        }
        
        .btn-retour {
            display: inline-block;
            padding: 10px 20px;
            background: #64748b;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            margin-bottom: 20px;
            transition: all 0.3s;
        }
        
        .btn-retour:hover {
            background: #475569;
        }
        
        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
        }
        
        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 30px;
        }
        
        .card-header {
            background: #4f46e5;
            color: white;
            padding: 20px;
        }
        
        .card-header h3 {
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .card-body {
            padding: 25px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #1e293b;
        }
        
        .form-group input, .form-group select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s;
        }
        
        .form-group input:focus, .form-group select:focus {
            border-color: #4f46e5;
            outline: none;
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }
        
        .btn-save {
            background: #10b981;
            color: white;
            border: none;
            padding: 15px;
            border-radius: 8px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            width: 100%;
            transition: all 0.3s;
        }
        
        .btn-save:hover {
            background: #059669;
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(16, 185, 129, 0.3);
        }
        
        .classes-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .classe-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px;
            background: #f8fafc;
            border-radius: 8px;
            border-left: 4px solid #4f46e5;
            transition: all 0.3s;
        }
        
        .classe-item:hover {
            transform: translateX(5px);
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
        }
        
        .classe-info h4 {
            color: #1e293b;
            margin-bottom: 5px;
        }
        
        .classe-info p {
            color: #64748b;
            font-size: 0.9rem;
        }
        
        .status {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status.configured {
            background: #d1fae5;
            color: #065f46;
        }
        
        .status.not-configured {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .btn-edit {
            padding: 8px 15px;
            background: #4f46e5;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            font-size: 0.9rem;
            margin-left: 10px;
            transition: all 0.3s;
        }
        
        .btn-edit:hover {
            background: #4338ca;
        }
        
        .alert-success {
            background: #d1fae5;
            color: #065f46;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #10b981;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid #ef4444;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .info-note {
            background: #f1f5f9;
            padding: 15px;
            border-radius: 8px;
            margin-top: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .info-note i {
            color: #4f46e5;
            font-size: 1.2rem;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th {
            background: #f1f5f9;
            padding: 12px;
            text-align: left;
            color: #475569;
            font-weight: 600;
        }
        
        td {
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
        }
        
        @media (max-width: 1024px) {
            .grid-2 {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <a href="directeur.php" class="btn-retour">
            <i class="fas fa-arrow-left"></i> Retour au tableau de bord
        </a>
        
        <div class="header">
            <h1>💰 Gestion des frais de scolarité</h1>
            <p>Configurez les frais pour chaque classe - Année scolaire 2024-2025 (9 mois)</p>
        </div>
        
        <?php if (isset($success)): ?>
            <div class="alert-success">
                <i class="fas fa-check-circle"></i> <?= $success ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
            <div class="alert-error">
                <i class="fas fa-exclamation-circle"></i> <?= $error ?>
            </div>
        <?php endif; ?>
        
        <div class="grid-2">
            <!-- Formulaire de configuration -->
            <div class="card">
                <div class="card-header">
                    <h3>
                        <i class="fas fa-euro-sign"></i> 
                        <?= ($editData && isset($editData['idFrais'])) ? 'Modifier les frais' : 'Configurer les frais' ?>
                    </h3>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <div class="form-group">
                            <label>📚 Classe</label>
                            <select name="idClasse" required>
                                <option value="">Sélectionner une classe...</option>
                                <?php foreach ($classes as $c): ?>
                                <option value="<?= $c['idClasse'] ?>" 
                                    <?= ($editData && isset($editData['idClasse']) && $editData['idClasse'] == $c['idClasse']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['nom']) ?> - <?= htmlspecialchars($c['niveau']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>💰 Montant total pour les 9 mois (FCFA)</label>
                            <input type="number" name="montant_total" min="0" step="1000" 
                                   value="<?= ($editData && isset($editData['montant_total'])) ? $editData['montant_total'] : '' ?>" 
                                   placeholder="Ex: 150000" required>
                        </div>
                        
                        <div class="form-group">
                            <label>📝 Frais d'inscription (FCFA)</label>
                            <input type="number" name="frais_inscription" min="0" step="1000" 
                                   value="<?= ($editData && isset($editData['frais_inscription'])) ? $editData['frais_inscription'] : '25000' ?>" 
                                   placeholder="Ex: 25000" required>
                        </div>
                        
                        <div class="form-group">
                            <label>🔢 Nombre de tranches</label>
                            <select name="nb_tranches" required>
                                <?php for ($i = 1; $i <= 6; $i++): ?>
                                <option value="<?= $i ?>" 
                                    <?= ($editData && isset($editData['nb_tranches']) && $editData['nb_tranches'] == $i) ? 'selected' : ($i == 3 ? 'selected' : '') ?>>
                                    <?= $i ?> tranche<?= $i > 1 ? 's' : '' ?>
                                </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>📅 Date de début des paiements</label>
                            <input type="date" name="date_debut" 
                                   value="<?= ($editData && isset($editData['date_debut'])) ? $editData['date_debut'] : date('Y-m-d') ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>📅 Date de fin des paiements</label>
                            <input type="date" name="date_fin" 
                                   value="<?= ($editData && isset($editData['date_fin'])) ? $editData['date_fin'] : date('Y-m-d', strtotime('+9 months')) ?>" required>
                        </div>
                        
                        <button type="submit" class="btn-save">
                            <i class="fas fa-save"></i> 
                            <?= ($editData && isset($editData['idFrais'])) ? 'Mettre à jour' : 'Enregistrer' ?>
                        </button>
                    </form>
                    
                    <div class="info-note">
                        <i class="fas fa-info-circle"></i>
                        <span><strong>Note :</strong> Les tranches seront automatiquement réparties sur la période choisie.</span>
                    </div>
                </div>
            </div>
            
            <!-- Liste des classes avec leurs frais -->
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-list"></i> Classes et leurs frais</h3>
                </div>
                <div class="card-body">
                    <div class="classes-list">
                        <?php foreach ($classes as $classe): ?>
                        <div class="classe-item">
                            <div class="classe-info">
                                <h4><?= htmlspecialchars($classe['nom']) ?></h4>
                                <p><?= htmlspecialchars($classe['niveau']) ?></p>
                            </div>
                            <div>
                                <span class="status <?= $classe['statut_frais'] == 'Configuré' ? 'configured' : 'not-configured' ?>">
                                    <?= $classe['statut_frais'] ?>
                                </span>
                                <a href="?edit=<?= $classe['idClasse'] ?>" class="btn-edit">
                                    <i class="fas fa-edit"></i> Modifier
                                </a>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Affichage des tranches si en mode édition -->
        <?php if (isset($_GET['edit']) && !empty($tranches)): ?>
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-chart-pie"></i> Tranches de paiement pour cette classe</h3>
            </div>
            <div class="card-body">
                <table>
                    <thead>
                        <tr>
                            <th>Tranche</th>
                            <th>Montant</th>
                            <th>Date limite</th>
                            <th>Pourcentage</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tranches as $t): ?>
                        <tr>
                            <td>Tranche <?= $t['numero_tranche'] ?></td>
                            <td><?= number_format($t['montant'], 0, ',', ' ') ?> FCFA</td>
                            <td><?= date('d/m/Y', strtotime($t['date_limite'])) ?></td>
                            <td><?= $t['pourcentage'] ?>%</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>