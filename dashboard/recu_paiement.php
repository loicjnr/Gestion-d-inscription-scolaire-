<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

$idPaiement = $_GET['id'] ?? 0;

if (!$idPaiement) {
    header('Location: parent.php');
    exit;
}

// Récupérer les informations du paiement

// Construction de la requête selon le rôle
$sql = "
    SELECT p.*, 
        u.nom as parent_nom, u.prenom as parent_prenom, u.email,
        e.nom as enfant_nom, e.prenom as enfant_prenom, e.dateNaissance, e.idClasse,
        c.nom as classe_nom
    FROM paiements p
    JOIN parent pa ON p.idParent = pa.idParent
    JOIN utilisateur u ON pa.idParent = u.idUtilisateur
    JOIN eleve e ON p.idEleve = e.idEleve
    LEFT JOIN classe c ON e.idClasse = c.idClasse
    WHERE p.idPaiement = ?
";

$params = [$idPaiement];

// Si c'est un parent, on vérifie qu'il ne voit que SES paiements
if (getUserType() === 'parent') {
    $sql .= " AND p.idParent = ?";
    $params[] = $_SESSION['user_id'];
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$paiement = $stmt->fetch();

if (!$paiement) {
    header('Location: parent.php');
    exit;
}

// Formatage du type de paiement
$typePaiementText = '';
if ($paiement['type_paiement'] == 'inscription') {
    $typePaiementText = "Frais d'inscription";
} elseif ($paiement['type_paiement'] == 'tranche' && $paiement['numero_tranche']) {
    $typePaiementText = "Tranche " . $paiement['numero_tranche'];
} else {
    $typePaiementText = "Paiement total";
}

// Calcul du montant restant
$montant_restant = 0;
$montant_total_annee = 0;
$total_paye = 0;

// 1. Récupérer le montant total de l'année pour la classe de l'enfant
if ($paiement['idClasse']) {
    $stmtFrais = $pdo->prepare("
        SELECT montant_total FROM frais_scolarite 
        WHERE idClasse = ? AND annee_scolaire = '2024-2025'
    ");
    $stmtFrais->execute([$paiement['idClasse']]);
    $montant_total_annee = $stmtFrais->fetchColumn();
}

// 2. Récupérer le total déjà payé pour cet enfant
$stmtPaye = $pdo->prepare("SELECT SUM(montant) FROM paiements WHERE idEleve = ? AND statut = 'valide'");
$stmtPaye->execute([$paiement['idEleve']]);
$total_paye = $stmtPaye->fetchColumn();

if ($montant_total_annee > 0) {
    $montant_restant = $montant_total_annee - $total_paye;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reçu de paiement #<?= $paiement['idPaiement'] ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f1f5f9;
            padding: 30px;
            display: flex;
            justify-content: center;
        }
        
        .receipt-wrapper {
            max-width: 900px;
            width: 100%;
        }
        
        .receipt-card {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .receipt-header {
            background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            color: white;
            padding: 40px;
            text-align: center;
        }
        
        .receipt-header i {
            font-size: 4rem;
            margin-bottom: 15px;
        }
        
        .receipt-header h1 {
            font-size: 2.2rem;
            margin-bottom: 10px;
        }
        
        .receipt-header p {
            opacity: 0.9;
            font-size: 1.1rem;
        }
        
        .receipt-body {
            padding: 40px;
        }
        
        .reference-box {
            background: #f8fafc;
            border-radius: 10px;
            padding: 15px 20px;
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-left: 4px solid #4f46e5;
        }
        
        .reference-box .label {
            color: #64748b;
            font-weight: 500;
        }
        
        .reference-box .value {
            font-weight: bold;
            color: #4f46e5;
            font-size: 1.1rem;
            font-family: monospace;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            margin-bottom: 30px;
        }
        
        .info-section {
            background: #f8fafc;
            border-radius: 12px;
            padding: 20px;
        }
        
        .info-section h3 {
            color: #1e293b;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .info-section h3 i {
            color: #4f46e5;
        }
        
        .info-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding: 5px 0;
        }
        
        .info-label {
            color: #64748b;
        }
        
        .info-value {
            font-weight: 600;
            color: #1e293b;
        }
        
        .payment-details {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border-radius: 12px;
            padding: 25px;
            margin: 30px 0;
        }
        
        .payment-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .payment-row:last-child {
            border-bottom: none;
        }
        
        .payment-label {
            color: #475569;
            font-weight: 500;
        }
        
        .payment-value {
            font-weight: 600;
            color: #1e293b;
        }
        
        .montant-final {
            font-size: 1.5rem;
            color: #10b981;
        }
        
        .actions {
            display: flex;
            gap: 15px;
            justify-content: center;
            margin: 30px 0 20px;
        }
        
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
        
        .btn-primary {
            background: #4f46e5;
            color: white;
        }
        
        .btn-primary:hover {
            background: #4338ca;
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(79, 70, 229, 0.3);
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
            color: #475569;
        }
        
        .btn-secondary:hover {
            background: #e2e8f0;
        }
        
        .footer {
            text-align: center;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e2e8f0;
            color: #94a3b8;
            font-size: 0.9rem;
        }
        
        @media print {
            body {
                background: white;
                padding: 0;
            }
            .actions, .btn {
                display: none;
            }
            .receipt-card {
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    <div class="receipt-wrapper">
        <div class="receipt-card">
            <div class="receipt-header">
                <i class="fas fa-check-circle"></i>
                <h1>Paiement confirmé !</h1>
                <p>Transaction effectuée avec succès</p>
            </div>
            
            <div class="receipt-body">
                <div class="reference-box">
                    <span class="label">Référence de transaction</span>
                    <span class="value"><?= htmlspecialchars($paiement['reference']) ?></span>
                </div>
                
                <div class="info-grid">
                    <div class="info-section">
                        <h3><i class="fas fa-user"></i> Parent</h3>
                        <div class="info-row">
                            <span class="info-label">Nom complet</span>
                            <span class="info-value"><?= htmlspecialchars($paiement['parent_prenom'] . ' ' . $paiement['parent_nom']) ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Email</span>
                            <span class="info-value"><?= htmlspecialchars($paiement['email']) ?></span>
                        </div>
                    </div>
                    
                    <div class="info-section">
                        <h3><i class="fas fa-user-graduate"></i> Élève</h3>
                        <div class="info-row">
                            <span class="info-label">Nom complet</span>
                            <span class="info-value"><?= htmlspecialchars($paiement['enfant_prenom'] . ' ' . $paiement['enfant_nom']) ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Date naissance</span>
                            <span class="info-value"><?= date('d/m/Y', strtotime($paiement['dateNaissance'])) ?></span>
                        </div>
                        <?php if (!empty($paiement['classe_nom'])): ?>
                        <div class="info-row">
                            <span class="info-label">Classe</span>
                            <span class="info-value"><?= htmlspecialchars($paiement['classe_nom']) ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="payment-details">
                    <h3 style="margin-bottom: 20px; color: #1e293b;">Sommaire Financier Annuel</h3>
                    <div class="payment-row">
                        <span class="payment-label">Total Annuel Scolarité</span>
                        <span class="payment-value"><?= number_format($montant_total_annee, 0, ',', ' ') ?> FCFA</span>
                    </div>
                    <div class="payment-row">
                        <span class="payment-label">Total Déjà Payé</span>
                        <span class="payment-value" style="color: #10b981;"><?= number_format($total_paye, 0, ',', ' ') ?> FCFA</span>
                    </div>
                    <div class="payment-row">
                        <span class="payment-label" style="font-weight: bold;">Montant Restant</span>
                        <span class="payment-value" style="font-weight: bold; color: #ef4444;"><?= number_format($montant_restant, 0, ',', ' ') ?> FCFA</span>
                    </div>
                </div>

                <div class="payment-details">
                    <h3 style="margin-bottom: 20px; color: #1e293b;">Détails du paiement</h3>
                    
                    <div class="payment-row">
                        <span class="payment-label">Type de paiement</span>
                        <span class="payment-value"><?= $typePaiementText ?></span>
                    </div>
                    
                    <div class="payment-row">
                        <span class="payment-label">Mode de paiement</span>
                        <span class="payment-value"><?= ucfirst($paiement['mode_paiement'] ?? 'Carte bancaire') ?></span>
                    </div>
                    
                    <div class="payment-row">
                        <span class="payment-label">Date et heure</span>
                        <span class="payment-value"><?= date('d/m/Y H:i', strtotime($paiement['date_paiement'])) ?></span>
                    </div>
                    
                    <div class="payment-row">
                        <span class="payment-label">Statut</span>
                        <span class="payment-value" style="color: #10b981;">Validé</span>
                    </div>
                    
                    <div class="payment-row">
                        <span class="payment-label">Montant total</span>
                        <span class="payment-value montant-final"><?= number_format($paiement['montant'], 0, ',', ' ') ?> FCFA</span>
                    </div>
                </div>
                
                <div class="actions">
                    <button class="btn btn-success" onclick="window.print()">
                        <i class="fas fa-print"></i> Imprimer
                    </button>
                    <a href="generer_pdf_recu.php?id=<?= $idPaiement ?>" class="btn btn-primary" target="_blank">
                        <i class="fas fa-file-pdf"></i> Télécharger PDF
                    </a>
                    <a href="parent.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Retour
                    </a>
                </div>
                
                <div class="footer">
                    <p>Ce reçu est généré automatiquement et a valeur de preuve de paiement.</p>
                    <p>© <?= date('Y') ?> École Primaire - Tous droits réservés</p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>