<?php
// Nettoyer le tampon de sortie pour éviter de corrompre le PDF avec des espaces ou des erreurs PHP
ob_start();
require_once '../config/database.php';

// Vérification et inclusion de FPDF
// Assurez-vous que le dossier "libs/fpdf" existe à la racine du projet
if (file_exists('../libs/fpdf/fpdf.php')) {
    require('../libs/fpdf/fpdf.php');
} else {
    die("Erreur : La librairie FPDF est introuvable dans ../libs/fpdf/fpdf.php");
}

if (!isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

$idPaiement = $_GET['id'] ?? 0;

if (!$idPaiement) {
    header('Location: parent.php');
    exit;
}

// Récupérer les informations du paiement (même requête que pour l'affichage HTML)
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

// Restriction parent
if (getUserType() === 'parent') {
    $sql .= " AND p.idParent = ?";
    $params[] = $_SESSION['user_id'];
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$paiement = $stmt->fetch();

if (!$paiement) {
    die("Paiement introuvable.");
}

// --- CALCULS FINANCIERS ---
// 1. Montant total (Défaut 25 000 ou config BDD)
$stmtFrais = $pdo->prepare("SELECT montant_total FROM frais_scolarite WHERE idClasse = ? AND annee_scolaire = '2024-2025'");
$stmtFrais->execute([$paiement['idClasse']]);
$fraisConfig = $stmtFrais->fetch();
$montantTotalScolarite = $fraisConfig ? $fraisConfig['montant_total'] : 25000; // Défaut 25000 pour inscription si non configuré

// 2. Total payé (inclus ce paiement)
$stmtPaye = $pdo->prepare("SELECT SUM(montant) FROM paiements WHERE idEleve = ? AND statut = 'valide'");
$stmtPaye->execute([$paiement['idEleve']]);
$totalPaye = $stmtPaye->fetchColumn() ?: 0;
$resteAPayer = $montantTotalScolarite - $totalPaye;
// ---------------------------

// Classe PDF personnalisée pour l'en-tête et le pied de page
class PDF extends FPDF {
    function Header() {
        $this->SetFont('Arial','B',16);
        $this->SetTextColor(79, 70, 229); // Couleur primaire (#4f46e5)
        $this->Cell(0,10,utf8_decode('ÉCOLE PRIMAIRE'),0,1,'C');
        
        $this->SetFont('Arial','',10);
        $this->SetTextColor(100, 116, 139); // Gris
        $this->Cell(0,5,utf8_decode('Reçu de Paiement Officiel'),0,1,'C');
        
        $this->Ln(10);
        $this->SetDrawColor(226, 232, 240); // Ligne grise
        $this->Line(10, 35, 200, 35);
        $this->Ln(10);
    }

    function Footer() {
        $this->SetY(-20);
        $this->SetFont('Arial','I',8);
        $this->SetTextColor(148, 163, 184);
        $this->Cell(0,5,utf8_decode('Ce document est généré électroniquement et fait foi de paiement.'),0,1,'C');
        $this->Cell(0,5,utf8_decode('Page ').$this->PageNo().'/{nb}',0,0,'C');
    }

    function SectionTitle($label) {
        $this->SetFont('Arial','B',12);
        $this->SetTextColor(30, 41, 59); // Dark blue/grey
        $this->SetFillColor(241, 245, 249); // Light grey bg
        $this->Cell(0,8,utf8_decode("  " . $label),0,1,'L',true);
        $this->Ln(4);
    }
}

// Création du PDF
$pdf = new PDF();
$pdf->AliasNbPages();
$pdf->AddPage();

// Référence
$pdf->SetFont('Arial','B',11);
$pdf->Cell(40,10,utf8_decode('Référence : '),0,0);
$pdf->SetFont('Courier','B',11); // Police monospace pour la ref
$pdf->Cell(0,10,$paiement['reference'],0,1);
$pdf->Ln(5);

// Section 1 : Informations
$pdf->SectionTitle('Informations Générales');
$pdf->SetFont('Arial','',11);

$pdf->Cell(50,8,utf8_decode('Parent : '),0,0);
$pdf->SetFont('Arial','B',11);
$pdf->Cell(0,8,utf8_decode($paiement['parent_prenom'] . ' ' . $paiement['parent_nom']),0,1);

$pdf->SetFont('Arial','',11);
$pdf->Cell(50,8,utf8_decode('Élève : '),0,0);
$pdf->SetFont('Arial','B',11);
$pdf->Cell(0,8,utf8_decode($paiement['enfant_prenom'] . ' ' . $paiement['enfant_nom']),0,1);

$pdf->SetFont('Arial','',11);
$pdf->Cell(50,8,utf8_decode('Classe : '),0,0);
$pdf->Cell(0,8,utf8_decode($paiement['classe_nom'] ?? 'Non assignée'),0,1);
$pdf->Ln(5);

// Section 2 : Détails Financiers
$pdf->SectionTitle('Détails de la Transaction');
$pdf->SetFont('Arial','',11);

$type = $paiement['type_paiement'] == 'tranche' ? 'Tranche '.$paiement['numero_tranche'] : ucfirst($paiement['type_paiement']);
$pdf->Cell(50,8,utf8_decode('Type de paiement : '),0,0);
$pdf->Cell(0,8,utf8_decode($type),0,1);

$pdf->Cell(50,8,utf8_decode('Date : '),0,0);
$pdf->Cell(0,8,date('d/m/Y à H:i', strtotime($paiement['date_paiement'])),0,1);

$pdf->Cell(50,8,utf8_decode('Mode de règlement : '),0,0);
$pdf->Cell(0,8,utf8_decode(ucfirst($paiement['mode_paiement'])),0,1);

$pdf->Ln(5);
$pdf->SetFont('Arial','B',14);
$pdf->Cell(50,12,utf8_decode('Montant Payé : '),0,0);
$pdf->SetTextColor(16, 185, 129); // Vert succès
$pdf->Cell(0,12,number_format($paiement['montant'], 0, ',', ' ') . ' FCFA',0,1);

// --- NOUVELLE SECTION : SITUATION FINANCIERE ---
$pdf->Ln(5);
$pdf->SectionTitle('Situation Financiere');
$pdf->SetFont('Arial','',10);
$pdf->SetTextColor(50, 50, 50);
$pdf->Cell(60, 6, utf8_decode('Montant Total Scolarité :'), 0, 0);
$pdf->Cell(0, 6, number_format($montantTotalScolarite, 0, ',', ' ') . ' FCFA', 0, 1);
$pdf->Cell(60, 6, utf8_decode('Total Payé (à ce jour) :'), 0, 0);
$pdf->Cell(0, 6, number_format($totalPaye, 0, ',', ' ') . ' FCFA', 0, 1);
$pdf->SetTextColor(220, 38, 38); // Rouge pour le reste à payer
$pdf->Cell(60, 6, utf8_decode('RESTE À PAYER :'), 0, 0);
$pdf->SetFont('Arial','B',10);
$pdf->Cell(0, 6, number_format($resteAPayer, 0, ',', ' ') . ' FCFA', 0, 1);

// Sortie du fichier (D = Download)
// Nettoyage final avant envoi
ob_end_clean();
$nomFichier = 'Recu_' . $paiement['reference'] . '.pdf';
$pdf->Output('D', $nomFichier);
?>