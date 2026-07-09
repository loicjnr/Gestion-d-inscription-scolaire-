<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';

if (!isLoggedIn() || getUserType() !== 'directeur') {
    header('Location: ../index.php');
    exit;
}

$idClasse = $_GET['classe'] ?? 0;

if (!$idClasse) {
    header('Location: directeur.php'); // Rediriger si pas de classe spécifiée
    exit;
}

// Récupérer les informations de la classe
$stmtClasse = $pdo->prepare("SELECT * FROM classe WHERE idClasse = ?");
$stmtClasse->execute([$idClasse]);
$classe = $stmtClasse->fetch();

if (!$classe) {
    header('Location: directeur.php'); // Rediriger si la classe n'existe pas
    exit;
}

// Récupérer les élèves de cette classe
$stmtEleves = $pdo->prepare("
    SELECT e.*, u.nom as parent_nom, u.prenom as parent_prenom, u.email as parent_email, pa.telephone as parent_telephone
    FROM eleve e
    JOIN parent pa ON e.idParent = pa.idParent
    JOIN utilisateur u ON pa.idParent = u.idUtilisateur
    WHERE e.idClasse = ?
    ORDER BY e.nom, e.prenom
");
$stmtEleves->execute([$idClasse]);
$eleves = $stmtEleves->fetchAll();

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Élèves de la classe <?= htmlspecialchars($classe['nom']) ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #4f46e5;
            --dark: #0f172a;
            --gray: #64748b;
            --light: #f8fafc;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', system-ui, sans-serif;
            background: var(--light);
            color: var(--dark);
            line-height: 1.6;
            padding: 30px;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            padding: 25px;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 15px;
        }
        .header h1 {
            font-size: 1.8rem;
            color: var(--primary);
        }
        .btn-retour {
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
            background: var(--gray);
            color: white;
            text-decoration: none;
        }
        .btn-retour:hover {
            background: #475569;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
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
            letter-spacing: 0.05em;
            background: #f8fafc;
        }
        tr:hover {
            background: #f8fafc;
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
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-users"></i> Élèves de la classe <?= htmlspecialchars($classe['nom']) ?> (<?= htmlspecialchars($classe['niveau']) ?>)</h1>
            <a href="directeur.php#classes" class="btn-retour">
                <i class="fas fa-arrow-left"></i> Retour aux classes
            </a>
        </div>

        <?php if (empty($eleves)): ?>
            <div class="empty-state">
                <i class="fas fa-user-graduate"></i>
                <h3>Aucun élève inscrit dans cette classe pour le moment.</h3>
                <p>La classe est vide ou les inscriptions sont en cours.</p>
            </div>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Nom complet</th>
                            <th>Date de naissance</th>
                            <th>Sexe</th>
                            <th>Parent</th>
                            <th>Contact Parent</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($eleves as $eleve): ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($eleve['prenom'] . ' ' . $eleve['nom']) ?></strong>
                            </td>
                            <td><?= date('d/m/Y', strtotime($eleve['dateNaissance'])) ?></td>
                            <td><?= $eleve['sexe'] === 'M' ? 'Masculin' : 'Féminin' ?></td>
                            <td>
                                <?= htmlspecialchars($eleve['parent_prenom'] . ' ' . $eleve['parent_nom']) ?>
                            </td>
                            <td>
                                <i class="fas fa-envelope"></i> <?= htmlspecialchars($eleve['parent_email']) ?><br>
                                <i class="fas fa-phone"></i> <?= htmlspecialchars($eleve['parent_telephone']) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>