-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Hôte : 127.0.0.1
-- Version du serveur : 10.4.32-MariaDB
-- Version de PHP : 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de données : `inscription_scolaire`
--

-- --------------------------------------------------------

--
-- Structure de la table `classe`
--

CREATE TABLE `classe` (
  `idClasse` int(11) NOT NULL,
  `nom` varchar(50) NOT NULL,
  `niveau` enum('Maternelle','Elementaire') NOT NULL,
  `capaciteMax` int(11) NOT NULL DEFAULT 25,
  `nbElevesInscrits` int(11) DEFAULT 0,
  `anneeScolaire` varchar(20) NOT NULL,
  `estComplete` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `classe`
--

INSERT INTO `classe` (`idClasse`, `nom`, `niveau`, `capaciteMax`, `nbElevesInscrits`, `anneeScolaire`, `estComplete`) VALUES
(1, 'Petite Section', 'Maternelle', 20, 0, '2024-2025', 0),
(2, 'Moyenne Section', 'Maternelle', 20, 0, '2024-2025', 0),
(3, 'Grande Section', 'Maternelle', 25, 0, '2024-2025', 0),
(4, 'CP', 'Elementaire', 25, 0, '2024-2025', 0),
(5, 'CE1', 'Elementaire', 25, 1, '2024-2025', 0),
(6, 'CE2', 'Elementaire', 25, 0, '2024-2025', 0),
(7, 'CM1', 'Elementaire', 25, 0, '2024-2025', 0),
(8, 'CM2', 'Elementaire', 25, 1, '2024-2025', 0);

-- --------------------------------------------------------

--
-- Structure de la table `demandeinscription`
--

CREATE TABLE `demandeinscription` (
  `idDemande` int(11) NOT NULL,
  `idParent` int(11) NOT NULL,
  `idEleve` int(11) NOT NULL,
  `dateSoumission` timestamp NOT NULL DEFAULT current_timestamp(),
  `statut` enum('en_attente','documents_en_cours','verifiee','acceptee','refusee','inscrit') DEFAULT 'en_attente',
  `commentaire` text DEFAULT NULL,
  `anneeScolaire` varchar(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `demandeinscription`
--

INSERT INTO `demandeinscription` (`idDemande`, `idParent`, `idEleve`, `dateSoumission`, `statut`, `commentaire`, `anneeScolaire`) VALUES
(1, 4, 1, '2026-03-09 05:40:21', 'refusee', 'manque de documents', '2024-2025'),
(2, 4, 2, '2026-03-09 06:11:09', 'refusee', 'kn', '2024-2025'),
(4, 4, 4, '2026-03-10 20:46:36', 'refusee', 'nihhu', '2024-2025'),
(5, 4, 7, '2026-03-11 04:07:09', 'refusee', 'dle,', '2024-2025'),
(6, 6, 8, '2026-03-17 10:41:32', 'refusee', 'fyfuydydydd', '2024-2025'),
(7, 7, 9, '2026-04-09 15:42:15', 'inscrit', NULL, '2024-2025');

-- --------------------------------------------------------

--
-- Structure de la table `directeur`
--

CREATE TABLE `directeur` (
  `idDirecteur` int(11) NOT NULL,
  `grade` varchar(50) DEFAULT NULL,
  `anneeNomination` year(4) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `directeur`
--

INSERT INTO `directeur` (`idDirecteur`, `grade`, `anneeNomination`) VALUES
(1, 'Directeur d\'école', '2020');

-- --------------------------------------------------------

--
-- Structure de la table `document`
--

CREATE TABLE `document` (
  `idDocument` int(11) NOT NULL,
  `idEleve` int(11) NOT NULL,
  `typeDocument` varchar(100) NOT NULL,
  `chemin` varchar(255) NOT NULL,
  `cheminFichier` varchar(255) NOT NULL,
  `dateDepot` timestamp NOT NULL DEFAULT current_timestamp(),
  `estValide` tinyint(1) DEFAULT 0,
  `commentaireValidation` text DEFAULT NULL,
  `dateValidation` datetime DEFAULT NULL,
  `validePar` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `document`
--


-- --------------------------------------------------------

--
-- Structure de la table `documents_requis`
--

CREATE TABLE `documents_requis` (
  `idDocRequis` int(11) NOT NULL,
  `type_document` varchar(100) NOT NULL,
  `obligatoire` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `documents_requis`
--

INSERT INTO `documents_requis` (`idDocRequis`, `type_document`, `obligatoire`) VALUES
(1, 'Bulletin année précédente', 1),
(2, 'Carnet médical', 1),
(3, 'Extrait de naissance', 1),
(4, 'Photo d\'identité', 1);

-- --------------------------------------------------------

--
-- Structure de la table `echeances_paiement`
--

CREATE TABLE `echeances_paiement` (
  `idEcheance` int(11) NOT NULL,
  `idDemande` int(11) NOT NULL,
  `numero_tranche` int(11) NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `date_echeance` date NOT NULL,
  `statut` enum('en_attente','paye','en_retard') DEFAULT 'en_attente',
  `date_paiement` datetime DEFAULT NULL,
  `reference_paiement` varchar(50) DEFAULT NULL,
  `mode_paiement` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `eleve`
--

CREATE TABLE `eleve` (
  `idEleve` int(11) NOT NULL,
  `idParent` int(11) NOT NULL,
  `nom` varchar(100) NOT NULL,
  `prenom` varchar(100) NOT NULL,
  `dateNaissance` date NOT NULL,
  `sexe` enum('M','F') NOT NULL,
  `niveauScolaire` varchar(50) DEFAULT NULL,
  `idClasse` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `eleve`
--

INSERT INTO `eleve` (`idEleve`, `idParent`, `nom`, `prenom`, `dateNaissance`, `sexe`, `niveauScolaire`, `idClasse`) VALUES
(1, 4, 'test', 'ere', '2026-02-23', 'M', 'Moyenne Section', 3),
(2, 4, 'ret', 'yhdfb', '2026-03-04', 'F', 'Petite Section', 5),
(4, 4, 'tata', 'tat', '2026-02-26', 'F', 'CE2', 7),
(6, 5, 'EF', 'NEI', '1212-12-12', 'M', 'CP', 5),
(7, 4, 'eie', 'IZJF', '2005-02-12', 'F', 'CM1', 8),
(8, 6, 'DJAKOU', 'LOIC', '2004-09-22', 'M', 'Grande Section', 4),
(9, 7, 'eeijf', 'ngri', '2020-02-04', 'M', 'CP', 5);

-- --------------------------------------------------------

--
-- Structure de la table `frais_scolarite`
--

CREATE TABLE `frais_scolarite` (
  `idFrais` int(11) NOT NULL,
  `idClasse` int(11) NOT NULL,
  `montant_total` decimal(10,2) NOT NULL COMMENT 'Montant total pour les 9 mois',
  `frais_inscription` decimal(10,2) NOT NULL DEFAULT 0.00,
  `annee_scolaire` varchar(20) NOT NULL,
  `nb_tranches` int(11) NOT NULL DEFAULT 3,
  `date_debut` date NOT NULL,
  `date_fin` date NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `frais_scolarite`
--

INSERT INTO `frais_scolarite` (`idFrais`, `idClasse`, `montant_total`, `frais_inscription`, `annee_scolaire`, `nb_tranches`, `date_debut`, `date_fin`, `created_at`, `updated_at`, `created_by`) VALUES
(1, 3, 250000.00, 25000.00, '2024-2025', 3, '2026-03-10', '2026-12-10', '2026-03-10 22:27:14', '2026-03-10 22:27:14', 1);

-- --------------------------------------------------------

--
-- Structure de la table `notification`
--

CREATE TABLE `notification` (
  `idNotification` int(11) NOT NULL,
  `idDestinataire` int(11) NOT NULL,
  `message` text NOT NULL,
  `type` enum('inscription','document','validation','paiement','general') NOT NULL,
  `dateEnvoi` timestamp NOT NULL DEFAULT current_timestamp(),
  `estLue` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `notification`
--

INSERT INTO `notification` (`idNotification`, `idDestinataire`, `message`, `type`, `dateEnvoi`, `estLue`) VALUES
(1, 2, 'Nouvelle demande de ere test', 'inscription', '2026-03-09 05:40:21', 0),
(2, 2, 'Nouvelle demande de yhdfb ret', 'inscription', '2026-03-09 06:11:09', 0),
(3, 2, 'Nouvelle inscription de tat tata avec documents', 'inscription', '2026-03-10 20:46:36', 0),
(4, 2, 'Nouvelle inscription de IZJF eie avec documents', 'inscription', '2026-03-11 04:07:09', 0),
(5, 4, 'Votre demande a été refusée : dle,', '', '2026-03-11 04:15:52', 1),
(6, 4, 'Votre demande a été refusée : kn', '', '2026-03-11 04:32:53', 1),
(7, 1, 'Une demande d\'inscription pour tat tata est prête pour votre approbation.', '', '2026-03-17 03:50:29', 0),
(8, 4, 'La demande d\'inscription de votre enfant a été vérifiée et est en attente d\'approbation finale.', 'validation', '2026-03-17 03:50:29', 1),
(9, 1, 'Une demande d\'inscription pour tat tata est prête pour votre approbation.', '', '2026-03-17 03:55:51', 0),
(10, 4, 'La demande d\'inscription de votre enfant a été vérifiée et est en attente d\'approbation finale.', 'validation', '2026-03-17 03:55:51', 1),
(11, 2, 'Nouvelle inscription de LOIC DJAKOU avec documents', 'inscription', '2026-03-17 10:41:32', 0),
(12, 2, 'Nouvelle inscription de ngri eeijf avec documents', 'inscription', '2026-04-09 15:42:15', 0),
(13, 1, 'Une demande d\'inscription pour ngri eeijf est prête pour votre approbation.', '', '2026-04-09 15:44:26', 0),
(14, 7, 'La demande d\'inscription de votre enfant a été vérifiée et est en attente d\'approbation finale.', 'validation', '2026-04-09 15:44:26', 0),
(15, 6, 'La demande d\'inscription de votre enfant a été refusée. Motif : fyfuydydydd', '', '2026-04-09 15:44:36', 0);

-- --------------------------------------------------------

--
-- Structure de la table `paiement`
--

CREATE TABLE `paiement` (
  `idPaiement` int(11) NOT NULL,
  `idEleve` int(11) NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `typePaiement` enum('OM','MOMO','espece','virement') NOT NULL,
  `datePaiement` timestamp NOT NULL DEFAULT current_timestamp(),
  `statut` enum('en_attente','valide','refuse') DEFAULT 'en_attente',
  `referenceTransaction` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `paiements`
--

CREATE TABLE `paiements` (
  `idPaiement` int(11) NOT NULL,
  `idParent` int(11) NOT NULL,
  `idEleve` int(11) NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `type_paiement` enum('inscription','tranche','total') NOT NULL,
  `numero_tranche` int(11) DEFAULT NULL,
  `reference` varchar(100) NOT NULL,
  `mode_paiement` varchar(50) NOT NULL,
  `date_paiement` datetime NOT NULL,
  `statut` varchar(50) DEFAULT 'valide',
  `details` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `paiements`
--

INSERT INTO `paiements` (`idPaiement`, `idParent`, `idEleve`, `montant`, `type_paiement`, `numero_tranche`, `reference`, `mode_paiement`, `date_paiement`, `statut`, `details`) VALUES
(1, 4, 1, 25000.00, 'inscription', 0, 'PAIEMENT-20260310-69B0A0179FECF', 'carte', '2026-03-10 23:49:59', 'valide', 'Paiement effectué pour ere test - Frais d\'inscription'),
(2, 6, 8, 1000.00, 'total', 0, 'PAIEMENT-20260317-69B930F02BF71', 'carte', '2026-03-17 11:46:08', 'valide', 'Paiement effectué pour LOIC DJAKOU');

-- --------------------------------------------------------

--
-- Structure de la table `parametres`
--

CREATE TABLE `parametres` (
  `cle` varchar(255) NOT NULL,
  `valeur` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `parametres`
--

INSERT INTO `parametres` (`cle`, `valeur`) VALUES
('annee_scolaire', '2024-2025'),
('capacite_max_classe', '25'),
('date_debut', '2024-09-16'),
('date_fin', '2025-06-30'),
('montant_scolarite', '50000'),
('nom_ecole', 'École Primaire Publique');

-- --------------------------------------------------------

--
-- Structure de la table `parent`
--

CREATE TABLE `parent` (
  `idParent` int(11) NOT NULL,
  `telephone` varchar(20) DEFAULT NULL,
  `adresse` text DEFAULT NULL,
  `profession` varchar(100) DEFAULT NULL,
  `nombreEnfants` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `parent`
--

INSERT INTO `parent` (`idParent`, `telephone`, `adresse`, `profession`, `nombreEnfants`) VALUES
(1, NULL, NULL, NULL, 0),
(4, '1234567890', 'TOTAL', 'DEV', 0),
(5, '123456789', 'total', 'dev', 0),
(6, '6786543690', 'Akwa', 'vibecoder', 0),
(7, '654653452', 'ZTFD6FZ6EG', 'OJEJIF', 0);

-- --------------------------------------------------------

--
-- Structure de la table `scolarite`
--

CREATE TABLE `scolarite` (
  `idScolarite` int(11) NOT NULL,
  `matricule` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `scolarite`
--

INSERT INTO `scolarite` (`idScolarite`, `matricule`) VALUES
(2, 'SCOL-2024-001'),
(3, 'SCOL-2024-XXX');

-- --------------------------------------------------------

--
-- Structure de la table `tranches_paiement`
--

CREATE TABLE `tranches_paiement` (
  `idTranche` int(11) NOT NULL,
  `idFrais` int(11) NOT NULL,
  `numero_tranche` int(11) NOT NULL,
  `montant` decimal(10,2) NOT NULL,
  `date_limite` date NOT NULL,
  `pourcentage` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `tranches_paiement`
--

INSERT INTO `tranches_paiement` (`idTranche`, `idFrais`, `numero_tranche`, `montant`, `date_limite`, `pourcentage`) VALUES
(1, 1, 1, 83333.33, '2026-06-09', 33),
(2, 1, 2, 83333.33, '2026-09-08', 33),
(3, 1, 3, 83333.33, '2026-12-10', 33);

-- --------------------------------------------------------

--
-- Structure de la table `utilisateur`
--

CREATE TABLE `utilisateur` (
  `idUtilisateur` int(11) NOT NULL,
  `nom` varchar(100) NOT NULL,
  `prenom` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `motDePasse` varchar(255) NOT NULL,
  `type_utilisateur` enum('parent','scolarite','directeur') NOT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  `est_actif` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `utilisateur`
--

INSERT INTO `utilisateur` (`idUtilisateur`, `nom`, `prenom`, `email`, `motDePasse`, `type_utilisateur`, `date_creation`, `est_actif`) VALUES
(1, 'Admin', 'Directeur', 'directeur@ecole.fr', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'directeur', '2026-03-08 05:51:31', 1),
(2, 'Agent', 'Scolarité', 'scolarite@ecole.fr', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'scolarite', '2026-03-08 05:51:31', 1),
(3, 'Test', 'tert', 'y@gmail.com', '$2y$10$dCUGuRWOUUAJm3Vvljzi..KQGCqCh5Z42x1j9iT1ee55bsU8tJEKS', 'scolarite', '2026-03-09 01:52:49', 1),
(4, 'test', 'lll', 'l@gmail.com', '$2y$10$4ExUqeFbanH/QObWnRZpR.yGfsgGYwuPXhRaye5TOxhWb.Nx7WmBO', 'parent', '2026-03-09 03:47:05', 1),
(5, 'Tcheumbou', 'Loic', 't@gmail.com', '$2y$10$B2axk5yniEQtucmTEt/aaO0tBpx70/6uJx0hjmetybMHP8IV5Riim', 'parent', '2026-03-09 10:26:19', 1),
(6, 'faith', 'fernanda', 'faithfernanda@gmail.com', '$2y$10$5L1SXlqJAe2ZKlk74CJwve9Xt4prPiSrxgTTECfV31/uClM08KQ3O', 'parent', '2026-03-17 10:33:18', 1),
(7, 'jifjf', 'ejff', 'y@trt.com', '$2y$10$dy9l9xe9wlkT9rfM6xzeLej3EMnI0uEEYBK8oaUf809c5JGbaq5A6', 'parent', '2026-04-09 15:24:04', 1);

--
-- Index pour les tables déchargées
--

--
-- Index pour la table `classe`
--
ALTER TABLE `classe`
  ADD PRIMARY KEY (`idClasse`);

--
-- Index pour la table `demandeinscription`
--
ALTER TABLE `demandeinscription`
  ADD PRIMARY KEY (`idDemande`),
  ADD KEY `idParent` (`idParent`),
  ADD KEY `idEleve` (`idEleve`),
  ADD KEY `idx_demande_statut` (`statut`);

--
-- Index pour la table `directeur`
--
ALTER TABLE `directeur`
  ADD PRIMARY KEY (`idDirecteur`);

--
-- Index pour la table `document`
--
ALTER TABLE `document`
  ADD PRIMARY KEY (`idDocument`),
  ADD KEY `idEleve` (`idEleve`);

--
-- Index pour la table `documents_requis`
--
ALTER TABLE `documents_requis`
  ADD PRIMARY KEY (`idDocRequis`);

--
-- Index pour la table `echeances_paiement`
--
ALTER TABLE `echeances_paiement`
  ADD PRIMARY KEY (`idEcheance`),
  ADD KEY `idDemande` (`idDemande`);

--
-- Index pour la table `eleve`
--
ALTER TABLE `eleve`
  ADD PRIMARY KEY (`idEleve`),
  ADD KEY `idParent` (`idParent`),
  ADD KEY `idx_eleve_classe` (`idClasse`);

--
-- Index pour la table `frais_scolarite`
--
ALTER TABLE `frais_scolarite`
  ADD PRIMARY KEY (`idFrais`),
  ADD KEY `idClasse` (`idClasse`),
  ADD KEY `created_by` (`created_by`);

--
-- Index pour la table `notification`
--
ALTER TABLE `notification`
  ADD PRIMARY KEY (`idNotification`),
  ADD KEY `idx_notification_non_lue` (`idDestinataire`,`estLue`);

--
-- Index pour la table `paiement`
--
ALTER TABLE `paiement`
  ADD PRIMARY KEY (`idPaiement`),
  ADD KEY `idEleve` (`idEleve`);

--
-- Index pour la table `paiements`
--
ALTER TABLE `paiements`
  ADD PRIMARY KEY (`idPaiement`),
  ADD UNIQUE KEY `reference` (`reference`),
  ADD KEY `idParent` (`idParent`),
  ADD KEY `idEleve` (`idEleve`);

--
-- Index pour la table `parametres`
--
ALTER TABLE `parametres`
  ADD PRIMARY KEY (`cle`);

--
-- Index pour la table `parent`
--
ALTER TABLE `parent`
  ADD PRIMARY KEY (`idParent`);

--
-- Index pour la table `scolarite`
--
ALTER TABLE `scolarite`
  ADD PRIMARY KEY (`idScolarite`),
  ADD UNIQUE KEY `matricule` (`matricule`);

--
-- Index pour la table `tranches_paiement`
--
ALTER TABLE `tranches_paiement`
  ADD PRIMARY KEY (`idTranche`),
  ADD KEY `idFrais` (`idFrais`);

--
-- Index pour la table `utilisateur`
--
ALTER TABLE `utilisateur`
  ADD PRIMARY KEY (`idUtilisateur`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT pour les tables déchargées
--

--
-- AUTO_INCREMENT pour la table `classe`
--
ALTER TABLE `classe`
  MODIFY `idClasse` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT pour la table `demandeinscription`
--
ALTER TABLE `demandeinscription`
  MODIFY `idDemande` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT pour la table `document`
--
ALTER TABLE `document`
  MODIFY `idDocument` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT pour la table `documents_requis`
--
ALTER TABLE `documents_requis`
  MODIFY `idDocRequis` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT pour la table `echeances_paiement`
--
ALTER TABLE `echeances_paiement`
  MODIFY `idEcheance` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `eleve`
--
ALTER TABLE `eleve`
  MODIFY `idEleve` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT pour la table `frais_scolarite`
--
ALTER TABLE `frais_scolarite`
  MODIFY `idFrais` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT pour la table `notification`
--
ALTER TABLE `notification`
  MODIFY `idNotification` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT pour la table `paiement`
--
ALTER TABLE `paiement`
  MODIFY `idPaiement` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `paiements`
--
ALTER TABLE `paiements`
  MODIFY `idPaiement` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `tranches_paiement`
--
ALTER TABLE `tranches_paiement`
  MODIFY `idTranche` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT pour la table `utilisateur`
--
ALTER TABLE `utilisateur`
  MODIFY `idUtilisateur` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Contraintes pour les tables déchargées
--

--
-- Contraintes pour la table `demandeinscription`
--
ALTER TABLE `demandeinscription`
  ADD CONSTRAINT `demandeinscription_ibfk_1` FOREIGN KEY (`idParent`) REFERENCES `parent` (`idParent`),
  ADD CONSTRAINT `demandeinscription_ibfk_2` FOREIGN KEY (`idEleve`) REFERENCES `eleve` (`idEleve`);

--
-- Contraintes pour la table `directeur`
--
ALTER TABLE `directeur`
  ADD CONSTRAINT `directeur_ibfk_1` FOREIGN KEY (`idDirecteur`) REFERENCES `utilisateur` (`idUtilisateur`) ON DELETE CASCADE;

--
-- Contraintes pour la table `document`
--
ALTER TABLE `document`
  ADD CONSTRAINT `document_ibfk_1` FOREIGN KEY (`idEleve`) REFERENCES `eleve` (`idEleve`) ON DELETE CASCADE;

--
-- Contraintes pour la table `echeances_paiement`
--
ALTER TABLE `echeances_paiement`
  ADD CONSTRAINT `echeances_paiement_ibfk_1` FOREIGN KEY (`idDemande`) REFERENCES `demandeinscription` (`idDemande`);

--
-- Contraintes pour la table `eleve`
--
ALTER TABLE `eleve`
  ADD CONSTRAINT `eleve_ibfk_1` FOREIGN KEY (`idParent`) REFERENCES `parent` (`idParent`) ON DELETE CASCADE,
  ADD CONSTRAINT `eleve_ibfk_2` FOREIGN KEY (`idClasse`) REFERENCES `classe` (`idClasse`) ON DELETE SET NULL;

--
-- Contraintes pour la table `frais_scolarite`
--
ALTER TABLE `frais_scolarite`
  ADD CONSTRAINT `frais_scolarite_ibfk_1` FOREIGN KEY (`idClasse`) REFERENCES `classe` (`idClasse`) ON DELETE CASCADE,
  ADD CONSTRAINT `frais_scolarite_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `utilisateur` (`idUtilisateur`);

--
-- Contraintes pour la table `notification`
--
ALTER TABLE `notification`
  ADD CONSTRAINT `notification_ibfk_1` FOREIGN KEY (`idDestinataire`) REFERENCES `utilisateur` (`idUtilisateur`) ON DELETE CASCADE;

--
-- Contraintes pour la table `paiement`
--
ALTER TABLE `paiement`
  ADD CONSTRAINT `paiement_ibfk_1` FOREIGN KEY (`idEleve`) REFERENCES `eleve` (`idEleve`);

--
-- Contraintes pour la table `paiements`
--
ALTER TABLE `paiements`
  ADD CONSTRAINT `paiements_ibfk_1` FOREIGN KEY (`idParent`) REFERENCES `parent` (`idParent`),
  ADD CONSTRAINT `paiements_ibfk_2` FOREIGN KEY (`idEleve`) REFERENCES `eleve` (`idEleve`);

--
-- Contraintes pour la table `parent`
--
ALTER TABLE `parent`
  ADD CONSTRAINT `parent_ibfk_1` FOREIGN KEY (`idParent`) REFERENCES `utilisateur` (`idUtilisateur`) ON DELETE CASCADE;

--
-- Contraintes pour la table `scolarite`
--
ALTER TABLE `scolarite`
  ADD CONSTRAINT `scolarite_ibfk_1` FOREIGN KEY (`idScolarite`) REFERENCES `utilisateur` (`idUtilisateur`) ON DELETE CASCADE;

--
-- Contraintes pour la table `tranches_paiement`
--
ALTER TABLE `tranches_paiement`
  ADD CONSTRAINT `tranches_paiement_ibfk_1` FOREIGN KEY (`idFrais`) REFERENCES `frais_scolarite` (`idFrais`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
