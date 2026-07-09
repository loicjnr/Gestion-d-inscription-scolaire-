<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once 'config/database.php';

// Redirection automatique si l'utilisateur est déjà connecté
if (isLoggedIn()) {
    $type = getUserType();
    switch ($type) {
        case 'parent': header('Location: dashboard/parent.php'); exit;
        case 'scolarite': header('Location: dashboard/scolarite.php'); exit;
        case 'directeur': header('Location: dashboard/directeur.php'); exit;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bienvenue - Système d'Inscription Scolaire</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --secondary: #10b981;
            --dark: #1e293b;
            --light: #f8fafc;
            --gray: #64748b;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', system-ui, sans-serif;
        }

        body {
            background-color: var(--light);
            color: var(--dark);
            line-height: 1.6;
        }

        /* Navigation */
        nav {
            background: white;
            padding: 20px 10%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            position: fixed;
            width: 100%;
            top: 0;
            z-index: 1000;
        }

        .logo {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }

        .nav-links {
            display: flex;
            gap: 30px;
            align-items: center;
        }

        .nav-links a {
            text-decoration: none;
            color: var(--gray);
            font-weight: 500;
            transition: color 0.3s;
        }

        .nav-links a:hover {
            color: var(--primary);
        }

        .btn-login {
            background: var(--primary);
            color: white !important;
            padding: 10px 25px;
            border-radius: 8px;
            transition: all 0.3s;
        }

        .btn-login:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }

        /* Hero Section */
        .hero {
            height: 100vh;
            background: linear-gradient(135deg, rgba(79, 70, 229, 0.9) 0%, rgba(124, 58, 237, 0.9) 100%), 
                        url('https://images.unsplash.com/photo-1523050854058-8df90110c9f1?ixlib=rb-4.0.3&auto=format&fit=crop&w=1350&q=80');
            background-size: cover;
            background-position: center;
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            color: white;
            padding: 0 20px;
            padding-top: 80px;
        }

        .hero-content h1 {
            font-size: 3.5rem;
            margin-bottom: 20px;
            font-weight: 800;
        }

        .hero-content p {
            font-size: 1.25rem;
            margin-bottom: 40px;
            max-width: 700px;
            margin-left: auto;
            margin-right: auto;
            opacity: 0.9;
        }

        .cta-buttons {
            display: flex;
            gap: 20px;
            justify-content: center;
        }

        .btn-main {
            padding: 15px 35px;
            border-radius: 10px;
            font-size: 1.1rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s;
        }

        .btn-white {
            background: white;
            color: var(--primary);
        }

        .btn-outline {
            border: 2px solid white;
            color: white;
        }

        .btn-main:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.2);
        }

        /* Features */
        .features {
            padding: 100px 10%;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 40px;
            background: white;
        }

        .feature-card {
            text-align: center;
            padding: 40px;
            border-radius: 20px;
            background: var(--light);
            transition: transform 0.3s;
        }

        .feature-card:hover {
            transform: translateY(-10px);
        }

        .feature-icon {
            width: 80px;
            height: 80px;
            background: white;
            color: var(--primary);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            margin: 0 auto 25px;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05);
        }

        .feature-card h3 {
            margin-bottom: 15px;
            font-size: 1.4rem;
        }

        .feature-card p {
            color: var(--gray);
        }

        /* Modales */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.6);
            backdrop-filter: blur(5px);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            width: 95%;
            max-width: 520px;
            max-height: 90vh;
            overflow-y: auto;
            padding: 32px 28px 24px;
            border-radius: 20px;
            position: relative;
            animation: slideDown 0.4s ease;
            scrollbar-width: thin;
            scrollbar-color: #cbd5e1 transparent;
        }

        .modal-content::-webkit-scrollbar {
            width: 5px;
        }

        .modal-content::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 10px;
        }

        #registerForm .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0 14px;
        }

        #registerForm .form-grid .form-group {
            margin-bottom: 12px;
        }

        #registerForm .form-group.full-width {
            grid-column: 1 / -1;
        }

        @media (max-width: 480px) {
            #registerForm .form-grid {
                grid-template-columns: 1fr;
            }
            #registerForm .form-group.full-width {
                grid-column: 1;
            }
            .modal-content {
                padding: 22px 16px 18px;
                width: 98%;
            }
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-50px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .close-modal {
            position: absolute;
            top: 20px;
            right: 20px;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--gray);
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            margin-bottom: 6px;
            font-weight: 600;
            font-size: 0.82rem;
            color: #374151;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .form-group input {
            width: 100%;
            padding: 10px 12px;
            border: 1.5px solid #e2e8f0;
            border-radius: 8px;
            outline: none;
            font-size: 0.95rem;
            color: #1e293b;
            background: #f8fafc;
            transition: border-color 0.2s, background 0.2s, box-shadow 0.2s;
        }

        .form-group input::placeholder {
            color: #b0bec5;
            font-size: 0.88rem;
        }

        .form-group input:focus {
            border-color: var(--primary);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(79,70,229,0.10);
        }

        .btn-submit {
            width: 100%;
            padding: 12px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            font-size: 1rem;
            margin-top: 6px;
            transition: background 0.2s;
        }

        .btn-submit:hover {
            background: var(--primary-dark);
        }

        .switch-form {
            text-align: center;
            margin-top: 16px;
            font-size: 0.9rem;
            color: var(--gray);
        }

        .switch-form a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
        }

        footer {
            background: var(--dark);
            color: white;
            padding: 50px 10% 20px;
            text-align: center;
        }

        .footer-content {
            margin-bottom: 30px;
        }

        .social-links {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-top: 20px;
        }

        .social-links a {
            color: white;
            font-size: 1.5rem;
            opacity: 0.7;
            transition: opacity 0.3s;
        }

        .social-links a:hover { opacity: 1; }

        @media (max-width: 768px) {
            .hero-content h1 { font-size: 2.2rem; }
            .nav-links { display: none; }
            .hero { padding-top: 60px; }
        }
        .app-logo {
            height: 40px; /* Ajuste la taille selon tes besoins */
            vertical-align: middle;
        }
        h2 {
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 12px;
        }
    </style>
</head>
<body>

    <nav>
        <h2 >
            <img src="assets/images/logo.png" alt="Logo École" class="app-logo">
            Mon Ecole d'excellence
        </h2>   
        <div class="nav-links" style="display: flex; align-items: center; gap: 10px;">
            <a href="#services">Services</a>
            <a href="#contact">Contact</a>
            <a href="javascript:void(0)" onclick="openModal('loginModal')" class="btn-login">Connexion</a>
        </div>
    </nav>

    <section class="hero">
        <div class="hero-content">
            <h1>L'éducation de votre enfant commence ici</h1>
            <p>Inscrivez vos enfants en quelques clics, suivez leur dossier en temps réel et simplifiez vos démarches administratives.</p>
            <div class="cta-buttons">
                <a href="javascript:void(0)" onclick="openModal('registerModal')" class="btn-main btn-white">Commencer l'inscription</a>
                <a href="#services" class="btn-main btn-outline">En savoir plus</a>
            </div>
        </div>
    </section>

    <section class="features" id="services">
        <div class="feature-card">
            <div class="feature-icon"><i class="fas fa-file-signature"></i></div>
            <h3>Inscription Simplifiée</h3>
            <p>Plus besoin de faire la queue. Remplissez les formulaires en ligne depuis chez vous.</p>
        </div>
        <div class="feature-card">
            <div class="feature-icon"><i class="fas fa-credit-card"></i></div>
            <h3>Paiement Sécurisé</h3>
            <p>Réglez les frais de scolarité par carte bancaire ou Mobile Money en toute sécurité.</p>
        </div>
        <div class="feature-card">
            <div class="feature-icon"><i class="fas fa-bell"></i></div>
            <h3>Suivi en Temps Réel</h3>
            <p>Recevez des notifications instantanées sur l'avancement du dossier de votre enfant.</p>
        </div>
    </section>

    <!-- Modal Connexion -->
    <div id="loginModal" class="modal">
        <div class="modal-content">
            <span class="close-modal" onclick="closeModal('loginModal')">&times;</span>
            <h2 style="margin-bottom: 25px; text-align: center;">Connexion</h2>
            <form id="loginForm">
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" required placeholder="votre@email.com">
                </div>
                <div class="form-group">
                    <label>Mot de passe</label>
                    <input type="password" name="password" required placeholder="••••••••">
                </div>
                <button type="submit" class="btn-submit">Se connecter</button>
                <div class="switch-form">
                    Pas encore de compte ? <a href="javascript:void(0)" onclick="closeModal('loginModal'); openModal('registerModal')">Créer un compte</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Inscription -->
    <div id="registerModal" class="modal">
        <div class="modal-content">
            <span class="close-modal" onclick="closeModal('registerModal')">&times;</span>
            <h2 style="margin-bottom: 25px; text-align: center;">Créer un compte Parent</h2>
            <form id="registerForm">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nom</label>
                        <input type="text" name="nom" required placeholder="Votre nom">
                    </div>
                    <div class="form-group">
                        <label>Prénom</label>
                        <input type="text" name="prenom" required placeholder="Votre prénom">
                    </div>
                    <div class="form-group full-width">
                        <label>Email</label>
                        <input type="email" name="email" required placeholder="votre@email.com">
                    </div>
                    <div class="form-group">
                        <label>Téléphone</label>
                        <input type="tel" name="telephone" required placeholder="699 000 000">
                    </div>
                    <div class="form-group">
                        <label>Profession</label>
                        <input type="text" name="profession" placeholder="Optionnel">
                    </div>
                    <div class="form-group full-width">
                        <label>Adresse</label>
                        <input type="text" name="adresse" required placeholder="Votre adresse complète">
                    </div>
                    <div class="form-group full-width">
                        <label>Mot de passe</label>
                        <input type="password" name="password" required placeholder="••••••••">
                    </div>
                </div>
                <button type="submit" class="btn-submit">S'inscrire</button>
                <div class="switch-form">
                    Déjà inscrit ? <a href="javascript:void(0)" onclick="closeModal('registerModal'); openModal('loginModal')">Se connecter</a>
                </div>
            </form>
        </div>
    </div>

    <footer id="contact">
        <div class="footer-content">
            <h2 >
                <img src="assets/images/logo.png" alt="Logo École" class="app-logo">
                Mon Ecole d'excellence
            </h2> 
            <p>Le futur de la gestion scolaire entre vos mains.</p>
            <div class="social-links">
                <a href="#"><i class="fab fa-facebook"></i></a>
                <a href="#"><i class="fab fa-twitter"></i></a>
                <a href="#"><i class="fab fa-instagram"></i></a>
            </div>
        </div>
        <p style="font-size: 0.8rem; opacity: 0.5;">&copy; <?= date('Y') ?> Système d'Inscription Scolaire. Tous droits réservés.</p>
    </footer>

    <script>
        function openModal(id) {
            document.getElementById(id).style.display = 'flex';
        }

        function closeModal(id) {
            document.getElementById(id).style.display = 'none';
        }

        // Fermeture au clic à l'extérieur
        window.onclick = function(event) {
            if (event.target.className === 'modal') {
                event.target.style.display = "none";
            }
        }

        // Gestion de la connexion (appel API)
        document.getElementById('loginForm').onsubmit = async (e) => {
            e.preventDefault();
            const formData = new FormData(e.target);
            const response = await fetch('api/login.php', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();
            if (data.success) {
                window.location.href = data.redirect;
            }
        };

        // Gestion de l'inscription (appel API)
        // document.getElementById('registerForm').onsubmit = async (e) => {
        document.getElementById('registerForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(e.target);
            
           
           
            try {
                const response = await fetch('api/register.php', {
                method: 'POST',
                body: formData
            });

            const data = await response.json();

            if (data.success) {
                alert('reussi');
                closeModal('registerModal');
                openModal('loginModal');
            }else{
                throw new Error(data.message);
                
            }

            } catch (error) {
             alert(error.message);     
            }
        });
    </script>
</body>
</html>