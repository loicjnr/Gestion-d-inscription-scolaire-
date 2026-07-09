Documentation Complète du Projet "Inscription Scolaire"
=======================================================

## 1. Vue d'ensemble et Philosophie du Projet

Ce projet est une application web conçue pour numériser et simplifier le processus d'inscription et de gestion scolaire. Il est bâti sur des technologies web standards et robustes :

*   **Backend (Logique serveur)** : **PHP**. C'est le moteur de l'application. Il communique avec la base de données, gère la logique métier (qui a le droit de faire quoi), et assure la sécurité.
*   **Frontend (Interface utilisateur)** : **HTML, CSS, et JavaScript**. C'est ce que l'utilisateur voit et avec quoi il interagit dans son navigateur. Le JavaScript est massivement utilisé pour rendre l'application dynamique et réactive, sans avoir à recharger les pages constamment.
*   **Base de données** : **MySQL**. C'est le cerveau de l'application, là où toutes les données sont stockées de manière permanente (informations des utilisateurs, élèves, paiements, etc.).
*   **Communication Frontend-Backend** : **API (via Fetch et JSON)**. Le JavaScript du navigateur communique avec le serveur PHP en lui envoyant des requêtes (par exemple, "valider cette demande"). Le serveur répond avec un format de données léger appelé **JSON** (ex: `{"success": true, "message": "Demande validée"}`).

L'application est conçue pour trois types d'utilisateurs distincts, chacun avec son propre tableau de bord et ses propres permissions :

1.  **Le Parent** : Peut créer un compte, inscrire ses enfants, suivre l'avancement de la demande, déposer des documents numérisés, et payer les frais de scolarité.
2.  **L'Agent de Scolarité** : Traite les nouvelles demandes, vérifie les documents, valide ou refuse les premières étapes de l'inscription, et gère la base de données des élèves.
3.  **Le Directeur** : A une vue d'ensemble sur toute l'école. Il voit les statistiques clés (financières, inscriptions), donne l'approbation finale pour les inscriptions, et gère les paramètres généraux de l'école ainsi que le personnel.

---

## 2. Structure des Fichiers

Le projet est organisé de manière logique pour séparer les différentes responsabilités.

*   `/` (racine) : Contient la page d'accueil (`index.php`).
*   `/config/` : Fichiers de configuration.
*   `/api/` : Scripts PHP qui agissent comme des mini-programmes répondant à des requêtes spécifiques du JavaScript.
*   `/dashboard/` : Les pages principales des tableaux de bord pour chaque type d'utilisateur.
*   `/libs/` : Contient les librairies externes, comme FPDF pour la génération de PDF.
*   `/uploads/` : Dossier où sont stockés les fichiers envoyés par les utilisateurs (documents, photos...).

---

## 3. Analyse Détaillée des Fichiers Clés

### 3.1. Le Cœur : Configuration et Connexion

#### `config/database.php`

Ce fichier est le plus important du projet. Il est inclus au début de presque tous les autres scripts PHP.

*   **Rôle** : Établir la connexion à la base de données et fournir des fonctions utilitaires globales.
*   **Détails du code** :
    *   `session_start();` : Démarre ou continue une session. Une session est une manière pour le serveur de se souvenir d'un utilisateur d'une page à l'autre. C'est grâce à ça que le site sait que vous êtes connecté.
    *   `$host, $dbname, $username, $password` : Ce sont les "coordonnées" de la base de données.
    *   `$pdo = new PDO(...)` : C'est la ligne qui crée l'objet de connexion à la base de données. **PDO (PHP Data Objects)** est une interface moderne et sécurisée pour parler à une base de données en PHP. Elle aide à prévenir des attaques de type "injection SQL".
    *   `$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);` : Une configuration très importante qui dit à PDO de générer une erreur fatale si une requête SQL échoue. Cela rend le débogage beaucoup plus simple.
    *   `function isLoggedIn()` et `function getUserType()` : Ce sont des "fonctions utilitaires". Elles permettent de vérifier rapidement et proprement si l'utilisateur est connecté et quel est son rôle, en lisant les informations stockées dans la `$_SESSION`.

### 3.2. Le Portail d'Entrée : Authentification

#### `index.php` (à la racine)

C'est la page d'accueil et la page de connexion.

*   **Rôle** : Afficher le formulaire de connexion/inscription ou rediriger les utilisateurs déjà connectés.
*   **Détails du code** :
    *   **Bloc PHP en haut** :
        *   `if (isLoggedIn()) { ... }` : Si l'utilisateur est déjà connecté, un `switch` sur son type (`getUserType()`) le redirige immédiatement vers le bon tableau de bord (`parent.php`, `scolarite.php`, etc.).
        *   `header('Location: ...'); exit;` : C'est la commande PHP pour rediriger le navigateur. `exit;` est crucial pour arrêter l'exécution du script immédiatement après.
    *   **Bloc HTML** : C'est la structure de la page, avec le formulaire de connexion (`#loginForm`) et le bouton pour ouvrir la modale d'inscription.
    *   **Bloc JavaScript en bas** :
        *   `document.getElementById('loginForm').addEventListener('submit', ...)` : Attache une fonction à l'événement "soumission" du formulaire de connexion.
        *   `e.preventDefault();` : Empêche le comportement par défaut du formulaire (qui est de recharger la page).
        *   `const formData = new FormData(e.target);` : Crée un objet contenant toutes les données du formulaire (email, mot de passe).
        *   `const response = await fetch('api/login.php', ...)` : C'est le cœur de l'interaction. Le JavaScript envoie les `formData` au script `api/login.php` en utilisant la méthode `POST`. `await` signifie qu'il attend la réponse du serveur.
        *   `const data = await response.json();` : Il convertit la réponse texte du serveur (qui est au format JSON) en un objet JavaScript utilisable.
        *   `if (data.success) { window.location.href = data.redirect; }` : Si le serveur répond que la connexion est un succès, le navigateur est redirigé vers l'URL fournie par le serveur.

#### `api/login.php`

Ce script ne produit aucune page visible. Il ne fait que recevoir des données, les traiter et renvoyer une réponse JSON.

*   **Rôle** : Vérifier les identifiants de connexion.
*   **Détails du code** :
    *   `header('Content-Type: application/json');` : Indique au navigateur que la réponse sera au format JSON.
    *   `$stmt = $pdo->prepare("SELECT * FROM utilisateur WHERE email = ? ...")` : Prépare une requête SQL pour trouver l'utilisateur par son email. L'utilisation d'un `?` est une "requête préparée", une mesure de sécurité essentielle.
    *   `$stmt->execute([$email]);` : Exécute la requête en remplaçant le `?` par la variable `$email` de manière sécurisée.
    *   `if (!$user || !password_verify($password, $user['motDePasse']))` : C'est la vérification de sécurité.
        *   `!$user` : Vérifie si un utilisateur a été trouvé.
        *   `password_verify(...)` : Compare le mot de passe entré par l'utilisateur (`$password`) avec le "hash" (une version cryptée et irréversible) stocké dans la base de données (`$user['motDePasse']`). C'est la seule manière correcte et sécurisée de vérifier un mot de passe.
    *   `$_SESSION['user_id'] = ...;` : Si tout est correct, les informations de l'utilisateur sont stockées dans la session.
    *   `echo json_encode([...]);` : Renvoie la réponse de succès (ou d'échec) au format JSON, que le JavaScript de `index.php` va pouvoir lire.

#### `api/register.php`

*   **Rôle** : Créer un nouveau compte parent.
*   **Détails du code** :
    *   `$pdo->beginTransaction();` : Démarre une "transaction". Cela signifie que toutes les opérations sur la base de données qui suivent doivent réussir. Si une seule échoue, tout est annulé. C'est crucial ici car on doit créer une entrée dans la table `utilisateur` ET dans la table `parent`.
    *   `$hash = password_hash($password, PASSWORD_BCRYPT);` : Crypte le mot de passe de l'utilisateur avant de le stocker. On ne stocke **jamais** les mots de passe en clair.
    *   `$userId = $pdo->lastInsertId();` : Récupère l'ID de l'utilisateur qui vient d'être créé pour pouvoir l'utiliser lors de la création du profil `parent`.
    *   `$pdo->commit();` : Si toutes les requêtes ont réussi, la transaction est validée et les changements sont sauvegardés de manière permanente.
    *   `$pdo->rollBack();` : En cas d'erreur (dans le bloc `catch`), cette commande annule tous les changements effectués depuis `beginTransaction()`.

### 3.3. Le Tableau de Bord Parent

#### `dashboard/parent.php`

C'est la page la plus complexe du côté parent, car elle sert à la fois de page d'affichage et de point d'entrée pour les actions (via des requêtes POST sur elle-même).

*   **Rôle** : Afficher un résumé de la situation du parent (enfants, notifications, paiements) et fournir les interfaces pour toutes les actions parentales.
*   **Détails du code** :
    *   **Partie PHP (en haut)** :
        *   Une série de requêtes SQL (`SELECT`) pour récupérer toutes les données nécessaires à l'affichage : infos du parent, liste de ses enfants, notifications, échéances de paiement, etc.
        *   Le bloc `if ($_SERVER['REQUEST_METHOD'] === 'POST')` est une "API interne". Quand le JavaScript soumet un formulaire (comme la nouvelle inscription), il l'envoie à cette même page. Ce bloc intercepte la requête, traite les données (ajoute l'élève, uploade les fichiers), renvoie une réponse JSON, puis s'arrête avec `exit;` pour ne pas afficher le HTML.
    *   **Partie HTML (au milieu)** :
        *   Utilise des boucles PHP (`foreach`) pour afficher dynamiquement les listes (enfants, notifications, etc.). Par exemple, `foreach ($enfants as $enfant): ... endforeach;`.
        *   `<?= htmlspecialchars(...) ?>` : Une fonction de sécurité très importante qui "échappe" les données avant de les afficher. Elle transforme les caractères spéciaux HTML (comme `<` ou `>`) en leur équivalent texte, empêchant ainsi des attaques de type **XSS (Cross-Site Scripting)**.
        *   Les "modales" (fenêtres pop-up) pour les formulaires (inscription, upload, paiement) sont définies en HTML mais cachées par défaut (`display: none;`).
    *   **Partie JavaScript (en bas)** :
        *   `showSection(section)` : Gère la navigation entre les onglets (Tableau de bord, Mes enfants, etc.) en jouant avec les classes CSS pour afficher/cacher les bonnes sections.
        *   `openNewInscriptionModal()`, `closeModal()` : Fonctions pour afficher ou cacher les modales.
        *   `soumettreInscriptionAvecDocuments()` : Récupère toutes les données du formulaire d'inscription, y compris les fichiers, les valide, puis les envoie avec `fetch()` à la page `parent.php` elle-même.
        *   `confirmerPaiement()` : Envoie une requête à `api/simuler_paiement.php` et, en cas de succès, redirige vers la page de reçu.

#### `dashboard/recu_paiement.php`

*   **Rôle** : Afficher un reçu détaillé et téléchargeable après un paiement.
*   **Détails du code** :
    *   `$idPaiement = $_GET['id'] ?? 0;` : Récupère l'ID du paiement depuis l'URL (ex: `...recu_paiement.php?id=123`).
    *   **Calcul du sommaire financier** : C'est une logique métier importante. Le script ne se contente pas d'afficher le paiement actuel. Il va chercher le **coût total de la scolarité** pour la classe de l'enfant, calcule la **somme de tous les paiements déjà effectués** pour cet enfant, et en déduit le **montant restant à payer**. C'est une information à forte valeur ajoutée pour le parent.
    *   **Boutons d'action** :
        *   `onclick="window.print()"` : Utilise la fonction native du navigateur pour imprimer la page.
        *   `<a href="generer_pdf_recu.php?id=...">` : Crée un lien vers le script qui va générer la version PDF de ce même reçu.

#### `dashboard/generer_pdf_recu.php`

*   **Rôle** : Créer un fichier PDF à la volée.
*   **Détails du code** :
    *   `require('../libs/fpdf/fpdf.php');` : Inclut la librairie externe FPDF.
    *   `class PDF extends FPDF { ... }` : Crée une classe PDF personnalisée qui hérite de FPDF. Cela permet de définir des en-têtes (`Header`) et pieds de page (`Footer`) qui seront automatiquement ajoutés à chaque page du document.
    *   `$pdf = new PDF();` : Crée une instance du document.
    *   `$pdf->AddPage();` : Ajoute une page.
    *   `$pdf->Cell(...)`, `$pdf->SetFont(...)`, `$pdf->SetTextColor(...)` : Ce sont les commandes de FPDF pour écrire du texte, changer la police, la couleur, etc.
    *   `utf8_decode(...)` : FPDF ne gère pas nativement l'encodage UTF-8 (pour les accents). Cette fonction convertit le texte dans un format qu'il peut comprendre.
    *   `$pdf->Output('D', $nomFichier);` : C'est la commande finale. Elle génère le PDF et force le navigateur à le télécharger (`'D'` pour Download) avec le nom de fichier spécifié.

### 3.4. Le Tableau de Bord Scolarité

#### `dashboard/scolarite.php`

*   **Rôle** : Permettre au personnel de la scolarité de traiter les demandes d'inscription, de valider les documents et de gérer les élèves.
*   **Détails du code** :
    *   **Partie PHP (en haut)** :
        *   Récupération de nombreuses statistiques pour le tableau de bord (nombre de demandes par statut, etc.).
        *   Récupération des listes principales : toutes les demandes, tous les élèves, tous les documents en attente.
        *   **Bloc de traitement des actions POST** : C'est le cœur de la logique de ce tableau de bord.
            *   `valider_demande` : Change le statut de la demande à "acceptee" et **notifie le directeur** qu'une demande est prête pour son approbation finale.
            *   `refuser_demande` : Change le statut à "refusee", enregistre le motif du refus, et **notifie le parent**.
            *   `valider_document` : Met à jour le statut d'un document spécifique.
            *   **CRUD sur les élèves** : Le script contient aussi la logique pour Créer (`ajouter_eleve`), Lire (`voir_eleve`), Mettre à jour (`modifier_eleve`, `changer_classe_eleve`) et Supprimer (`supprimer_eleve`) un élève.
    *   **Partie HTML/JavaScript (en bas)** :
        *   Affiche les données dans des tableaux et des cartes.
        *   Le JavaScript est utilisé pour :
            *   Filtrer les tableaux (ex: n'afficher que les demandes "en attente").
            *   Ouvrir les modales pour les actions (validation, refus, ajout/modification d'élève).
            *   Envoyer les requêtes `fetch` au backend (à la page elle-même) pour exécuter les actions. Par exemple, `validerDemande(event)` envoie l'ID de la demande à l'action `valider_demande` du bloc PHP.
            *   `voirDetailsDemande(id)` : Une fonction qui fait un appel `fetch` pour récupérer toutes les informations d'une demande (élève, parent, documents) et les affiche dans une modale sans recharger la page.

### 3.5. Le Tableau de Bord Directeur

#### `dashboard/directeur.php`

*   **Rôle** : Fournir une vue d'ensemble stratégique et des outils de gestion de haut niveau.
*   **Détails du code** :
    *   **Partie PHP** :
        *   Récupération de statistiques très complètes : revenus totaux, taux d'occupation des classes, nombre total d'élèves/parents, etc.
        *   Récupération des données spécifiquement pour les graphiques (répartition par niveau, par genre, évolution des inscriptions...).
        *   Récupération de la liste des demandes à approuver (celles qui ont le statut "acceptee").
    *   **Partie HTML/JavaScript** :
        *   **Chart.js** : C'est la librairie utilisée pour les graphiques. Le PHP prépare les données sous forme de tableau, puis `json_encode()` les transforme en un format que JavaScript peut lire directement.
        *   `new Chart(ctx, { type: 'doughnut', data: ... })` : C'est l'instruction qui crée un nouveau graphique. `ctx` est l'élément `<canvas>` HTML où le graphique sera dessiné, et `data` contient les labels et les valeurs préparés par PHP.
        *   **Logique d'approbation** : Le directeur a des boutons "Approuver"/"Refuser". Le JavaScript associé appelle une API dédiée (`api/traiter_demande.php`) pour finaliser le statut de l'inscription.
        *   **Gestion des paramètres** : Le directeur peut modifier les paramètres de l'école (nom, année scolaire) via un formulaire qui appelle `api/parametres.php`.

---

## 4. Concepts Transversaux

*   **Sécurité** :
    *   **Gestion des accès** : Chaque page de tableau de bord vérifie `isLoggedIn()` et `getUserType()` pour s'assurer que seul un utilisateur autorisé peut y accéder.
    *   **Prévention des injections SQL** : L'utilisation systématique des requêtes préparées de PDO (`prepare` et `execute`) est la meilleure défense.
    *   **Prévention XSS** : L'utilisation de `htmlspecialchars()` avant d'afficher toute donnée venant de la base de données ou d'un utilisateur empêche l'injection de code malveillant dans les pages HTML.
    *   **Mots de passe** : Les mots de passe sont toujours "hachés" avec `password_hash()` et vérifiés avec `password_verify()`.

*   **Expérience Utilisateur (UX)** :
    *   **Application "Single Page" (par section)** : L'utilisateur navigue entre les différentes sections de son tableau de bord sans recharger la page, ce qui est rapide et fluide.
    *   **Feedback visuel** : Des spinners (icônes qui tournent) s'affichent pendant les chargements, et des messages de succès ou d'erreur clairs apparaissent après chaque action.
    *   **Modales** : L'utilisation de fenêtres modales pour les formulaires permet de rester dans le contexte de la page actuelle, ce qui est plus intuitif que d'être redirigé vers une nouvelle page pour chaque petite action.

Ce document couvre l'essentiel de l'architecture et de la logique du projet. En comprenant ces briques fondamentales, vous devriez être en mesure de naviguer dans le code, de comprendre le rôle de chaque fichier et d'expliquer comment les différentes parties interagissent pour former une application complète et fonctionnelle.