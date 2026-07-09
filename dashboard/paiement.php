<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../config/database.php';

if (!isLoggedIn() || getUserType() !== 'parent') {
    header('Location: ../index.php');
    exit;
}

// Récupérer les enfants du parent et infos de classe/frais
$enfantsStmt = $pdo->prepare(
    "SELECT e.idEleve, e.nom, e.prenom, e.idClasse, c.nom as classe_nom, COALESCE(f.montant_total, 25000) as montant_total " .
    "FROM eleve e " .
    "LEFT JOIN classe c ON e.idClasse = c.idClasse " .
    "LEFT JOIN frais_scolarite f ON e.idClasse = f.idClasse AND f.annee_scolaire = '2024-2025' " .
    "WHERE e.idParent = ?"
);
$enfantsStmt->execute([$_SESSION['user_id']]);
$enfants = $enfantsStmt->fetchAll();

// Ajouter le montant déjà versé pour chaque élève
foreach ($enfants as &$enfant) {
    $stmtPaiements = $pdo->prepare("SELECT COALESCE(SUM(montant), 0) FROM paiements WHERE idEleve = ? AND statut = 'valide'");
    $stmtPaiements->execute([$enfant['idEleve']]);
    $enfant['deja_paye'] = (float) $stmtPaiements->fetchColumn();
    $enfant['reste_a_payer'] = max($enfant['montant_total'] - $enfant['deja_paye'], 0);
}
unset($enfant);

// Traitement du paiement
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idEleve = $_POST['idEleve'] ?? 0;
    $montant = $_POST['montant'] ?? 0;
    $type_paiement = $_POST['type_paiement'] ?? 'tranche';
    $numero_tranche = $_POST['numero_tranche'] ?? null;
    
    if (!$idEleve || !$montant) {
        $error = "Veuillez sélectionner un enfant et entrer un montant";
    } else {
        try {
            // Générer une référence unique
            $reference = 'PAIEMENT-' . date('Ymd') . '-' . strtoupper(uniqid());
            
            // Récupérer les infos de l'enfant
            $stmt = $pdo->prepare("SELECT e.*, c.nom as classe_nom FROM eleve e LEFT JOIN classe c ON e.idClasse = c.idClasse WHERE e.idEleve = ?");
            $stmt->execute([$idEleve]);
            $enfant = $stmt->fetch();
            
            // --- DÉBUT MODIFICATION : Validation des montants ---
            // 1. Récupérer le montant total de la scolarité pour la classe (défaut 25000 si non configuré)
            $stmtFrais = $pdo->prepare("SELECT montant_total FROM frais_scolarite WHERE idClasse = ? AND annee_scolaire = '2024-2025'");
            $stmtFrais->execute([$enfant['idClasse']]);
            $fraisConfig = $stmtFrais->fetch();
            $montantTotalScolarite = $fraisConfig ? $fraisConfig['montant_total'] : 25000;

            // 2. Calculer ce qui a déjà été payé
            $stmtDejaPaye = $pdo->prepare("SELECT SUM(montant) FROM paiements WHERE idEleve = ? AND statut = 'valide'");
            $stmtDejaPaye->execute([$idEleve]);
            $dejaPaye = $stmtDejaPaye->fetchColumn() ?: 0;

            $resteAPayer = $montantTotalScolarite - $dejaPaye;

            // 3. Vérifications strictes
            // REGLE : Le montant minimum est de 10 000 FCFA pour que le paiement soit valide
            if ($montant < 10000) {
                throw new Exception("Paiement refusé : Le montant minimum accepté est de 10 000 FCFA.");
            }

            // REGLE : On ne peut pas payer plus que le reste dû
            if ($montant > $resteAPayer) {
                throw new Exception("Le montant saisi (" . number_format($montant, 0, ',', ' ') . " FCFA) dépasse le reste à payer pour cette scolarité (" . number_format($resteAPayer, 0, ',', ' ') . " FCFA).");
            }
            // --- FIN MODIFICATION ---
            
            // Enregistrer le paiement
            $stmt = $pdo->prepare("
                INSERT INTO paiements 
                (idParent, idEleve, montant, type_paiement, numero_tranche, reference, mode_paiement, date_paiement, details)
                VALUES (?, ?, ?, ?, ?, ?, 'carte', NOW(), ?)
            ");
            
            $details = "Paiement effectué pour " . $enfant['prenom'] . " " . $enfant['nom'];
            if ($type_paiement == 'inscription') {
                $details .= " - Frais d'inscription";
            } elseif ($type_paiement == 'tranche' && $numero_tranche) {
                $details .= " - Tranche " . $numero_tranche;
            }
            
            $stmt->execute([
                $_SESSION['user_id'], 
                $idEleve, 
                $montant, 
                $type_paiement, 
                $numero_tranche, 
                $reference, 
                $details
            ]);
            
            $idPaiement = $pdo->lastInsertId();
            
            // Redirection vers la page du reçu
            header("Location: recu_paiement.php?id=" . $idPaiement);
            exit;
            
        } catch (Exception $e) {
            $error = "Erreur : " . $e->getMessage();
        }
    }
}

// Récupérer le montant depuis l'URL si présent
$montantSuggest = isset($_GET['montant']) ? intval($_GET['montant']) : 0;
$classeSuggest = isset($_GET['classe']) ? intval($_GET['classe']) : 0;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paiement - Espace Parent</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .payment-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            width: 100%;
            max-width: 500px;
            overflow: hidden;
        }
        
        .payment-header {
            background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        
        .payment-header h1 {
            font-size: 1.8rem;
            margin-bottom: 10px;
        }
        
        .payment-header p {
            opacity: 0.9;
        }
        
        .payment-body {
            padding: 30px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #1e293b;
            font-weight: 500;
        }
        
        .form-group input, .form-group select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s;
        }
        
        .form-group input:focus, .form-group select:focus {
            border-color: #4f46e5;
            outline: none;
        }
        
        .row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        
        .btn-payer {
            width: 100%;
            padding: 15px;
            background: #10b981;
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 1.2rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 20px;
        }
        
        .btn-payer:hover {
            background: #059669;
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(16, 185, 129, 0.3);
        }
        
        .btn-retour {
            display: block;
            text-align: center;
            margin-top: 20px;
            color: #64748b;
            text-decoration: none;
        }
        
        .btn-retour:hover {
            color: #4f46e5;
        }
        
        .info-carte {
            display: flex;
            align-items: center;
            gap: 15px;
            background: #f1f5f9;
            padding: 15px;
            border-radius: 10px;
            margin: 20px 0;
        }
        
        .info-carte i {
            font-size: 2rem;
            color: #4f46e5;
        }
        
        .info-carte p {
            color: #64748b;
            font-size: 0.9rem;
        }
        
        .montant-suggere {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 15px;
        }
        
        .montant-suggere button {
            padding: 8px 15px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
            font-weight: 500;
        }
        
        .montant-suggere button:hover {
            background: #4f46e5;
            color: white;
            border-color: #4f46e5;
        }
        
        .type-paiement {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .type-option {
            flex: 1;
            padding: 15px;
            background: #f8fafc;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .type-option.selected {
            border-color: #4f46e5;
            background: #e0e7ff;
        }
        
        .type-option i {
            font-size: 1.5rem;
            color: #4f46e5;
            margin-bottom: 5px;
        }
        
        .type-option span {
            display: block;
            font-weight: 600;
        }
        
        .alert-error {
            background: #fee2e2;
            color: #dc2626;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            border-left: 4px solid #dc2626;
            display: flex;
            align-items: center;
            gap: 10px;
        }
    </style>
</head>
<style>
    /* Styles pour le logo si tu souhaites l'ajouter sur cette page */
    .app-logo {
        height: 40px; /* Ajuste la taille selon tes besoins */
        vertical-align: middle;
    }
</style>
<body>
    <div class="payment-container">
        <div class="payment-header">
            <h1>💳 Paiement en ligne</h1>
            <!-- <p>Simulation de paiement par carte bancaire</p> -->
        </div>
        
        <div class="payment-body">
            <?php if (isset($error)): ?>
                <div class="alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?= $error ?>
                </div>
            <?php endif; ?>
            
            <form method="POST" id="paymentForm">
                <div class="form-group">
                    <label>👤 Enfant concerné</label>
                    <select name="idEleve" id="idEleve" required>
                        <option value="">Sélectionner un enfant...</option>
                        <?php foreach ($enfants as $enfant): ?>
                        <option value="<?= $enfant['idEleve'] ?>">
                            <?= htmlspecialchars($enfant['prenom'] . ' ' . $enfant['nom']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>💰 Type de paiement</label>
                    <div class="type-paiement">
                        <div class="type-option selected" onclick="selectType('tranche', null, this)">
                            <i class="fas fa-layer-group"></i>
                            <span>Tranche</span>
                        </div>
                        <div class="type-option" onclick="selectType('inscription', null, this)">
                            <i class="fas fa-file-signature"></i>
                            <span>Inscription</span>
                        </div>
                        <div class="type-option" onclick="selectType('total', null, this)">
                            <i class="fas fa-check-circle"></i>
                            <span>Total</span>
                        </div>
                    </div>
                    <input type="hidden" name="type_paiement" id="type_paiement" value="tranche">
                    <input type="hidden" name="numero_tranche" id="numero_tranche">
                </div>
                
                <div id="trancheSelector" style="display: block;">
                    <div class="form-group">
                        <label>🔢 Choisir la tranche</label>
                        <select name="numero_tranche_select" id="numero_tranche_select" onchange="document.getElementById('numero_tranche').value=this.value">
                            <option value="1">Tranche 1</option>
                            <option value="2">Tranche 2</option>
                            <option value="3">Tranche 3</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>💰 Montant (FCFA)</label>
                    <div class="montant-suggere">
                        <button type="button" onclick="setMontant(25000)">25 000</button>
                        <button type="button" onclick="setMontant(50000)">50 000</button>
                        <button type="button" onclick="setMontant(75000)">75 000</button>
                        <button type="button" onclick="setMontant(100000)">100 000</button>
                        <button type="button" onclick="setMontant(150000)">150 000</button>
                    </div>
                    <input type="number" name="montant" id="montant" min="1000" step="1000" 
                           placeholder="Entrez le montant" value="<?= $montantSuggest ?>" required>
                </div>
                
                <div class="form-group">
                    <label>💳 Numéro de carte</label>
                    <input type="text" name="numeroCarte" id="numeroCarte" placeholder="1234 5678 9012 3456" maxlength="19" required>
                </div>
                
                <div class="row">
                    <div class="form-group">
                        <label>📅 Date d'expiration</label>
                        <input type="text" name="dateExp" id="dateExp" placeholder="MM/AA" maxlength="5" required>
                    </div>
                    <div class="form-group">
                        <label>🔒 CVV</label>
                        <input type="text" name="cvv" id="cvv" placeholder="123" maxlength="3" required>
                    </div>
                </div>
                
                <!-- <div class="info-carte">
                    <i class="fas fa-credit-card"></i>
                    <div>
                        <p><strong>💰 Simulation uniquement</strong></p>
                        <p>Entrez n'importe quel numéro de carte (16 chiffres)</p>
                    </div>
                </div> -->
                
                <button type="submit" class="btn-payer">
                    <i class="fas fa-lock"></i> Payer maintenant
                </button>
            </form>
            
            <a href="parent.php" class="btn-retour">
                <i class="fas fa-arrow-left"></i> Retour au tableau de bord
            </a>
        </div>
    </div>
    
    <script>
        let typeActuel = 'tranche';
        
        function selectType(type, tranche, element) {
            typeActuel = type;
            document.getElementById('type_paiement').value = type;
            
            // Mise à jour des styles
            document.querySelectorAll('.type-option').forEach(el => {
                el.classList.remove('selected');
            });
            element.classList.add('selected');
            
            // Afficher/cacher le sélecteur de tranche
            if (type === 'tranche') {
                document.getElementById('trancheSelector').style.display = 'block';
                document.getElementById('numero_tranche').value = document.getElementById('numero_tranche_select').value;
            } else {
                document.getElementById('trancheSelector').style.display = 'none';
                document.getElementById('numero_tranche').value = '';
            }
        }
        
        function setMontant(montant) {
            document.getElementById('montant').value = montant;
        }
        
        // Formatage automatique de la carte
        document.getElementById('numeroCarte').addEventListener('input', function(e) {
            let value = e.target.value.replace(/\s/g, '');
            let formatted = '';
            for (let i = 0; i < value.length; i++) {
                if (i > 0 && i % 4 === 0) {
                    formatted += ' ';
                }
                formatted += value[i];
            }
            e.target.value = formatted;
        });
        
        // Formatage de la date
        document.getElementById('dateExp').addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length >= 2) {
                value = value.substring(0, 2) + '/' + value.substring(2, 4);
            }
            e.target.value = value;
        });
        
        // Formatage du CVV
        document.getElementById('cvv').addEventListener('input', function(e) {
            e.target.value = e.target.value.replace(/\D/g, '');
        });
        
        // Validation du formulaire
        document.getElementById('paymentForm').addEventListener('submit', function(e) {
            const carte = document.getElementById('numeroCarte').value.replace(/\s/g, '');
            const dateExp = document.getElementById('dateExp').value;
            const cvv = document.getElementById('cvv').value;
            
            if (carte.length < 15) {
                e.preventDefault();
                return;
            }
            
            if (!dateExp.match(/^\d{2}\/\d{2}$/)) {
                e.preventDefault();
                return;
            }
            
            if (cvv.length < 3) {
                e.preventDefault();
                return;
            }
        });
    </script>
</body>
</html>