<?php
session_start();
error_reporting(0);
include('includes/dbconnection.php');

// Updated login code to use AdminName instead of UserName
if(isset($_POST['login']))
{
    $adminname = $_POST['adminname']; // Changed to adminname 
    $password = $_POST['password']; 
    
    // Use prepared statement to prevent SQL injection - now using AdminName
    $stmt = $con->prepare("SELECT ID, UserName, Password, Status FROM tbladmin WHERE AdminName=?");
    $stmt->bind_param("s", $adminname);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        
        // Check if user is active
        if($user['Status'] == 0) {
            echo '<script>alert("Votre compte a été désactivé. Veuillez contacter l\'administrateur.")</script>';
        } 
        else {
            // Only check password if account is active
            // Verify password - if using password_hash, use password_verify
            if(password_verify($password, $user['Password'])) {
                $_SESSION['imsaid'] = $user['ID'];
                header('location:dashboard.php');
                exit(); // Add exit to stop further execution
            } 
            // For backward compatibility with md5 passwords
            else if(md5($password) == $user['Password']) {
                $_SESSION['imsaid'] = $user['ID'];
                
                // Optional: upgrade old MD5 password to new secure hash
                $new_hash = password_hash($password, PASSWORD_DEFAULT);
                $update_stmt = $con->prepare("UPDATE tbladmin SET Password=? WHERE ID=?");
                $update_stmt->bind_param("si", $new_hash, $user['ID']);
                $update_stmt->execute();
                
                header('location:dashboard.php');
                exit(); // Add exit to stop further execution
            }
            else {
                echo '<script>alert("Mot de passe incorrect. Veuillez réessayer.")</script>';
            }
        }
    } else {
        echo '<script>alert("Nom d\'administrateur invalide. Veuillez réessayer.")</script>';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>BAH - MAROUF || Connexion administrateur</title>
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#fffaf3">

  <!-- Polices (identiques à la page d'accueil) -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700;12..96,800&family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet">

  <!-- Icônes -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" integrity="sha512-iecdLmaskl7CVkqkXNQ/ZH/XLlvWZOJyj7Yy7tcenmpD1ypASozpmT/E0iPtmFIB46ZmdtAc9eNBvH0H/ZpiBw==" crossorigin="anonymous" referrerpolicy="no-referrer" />

  <?php include_once('includes/responsive.php'); ?>

  <style>
    /* ============================================================
       BAH - MAROUF — Connexion administrateur (écran scindé)
       Panneau de marque ensoleillé + formulaire premium
    ============================================================ */
    :root {
      --fond:        #fffaf3;
      --fond-doux:   #fdf2e3;
      --blanc:       #ffffff;

      --laterite:    #e0622e;
      --laterite-f:  #c24e20;
      --laterite-pale: #fceadf;

      --alu:        #7e8b96;
      --alu-fonce:  #5c6770;
      --alu-pale:   #eef1f4;

      --encre:       #33271d;
      --texte:       #6b5c4e;
      --texte-doux:  #9a8a7a;
      --ligne:       #eee0cf;

      --f-display: 'Bricolage Grotesque', 'Segoe UI', sans-serif;
      --f-body:    'Figtree', 'Segoe UI', sans-serif;

      --ombre-forte: 0 30px 70px rgba(120, 80, 40, .18);
    }

    * { margin: 0; padding: 0; box-sizing: border-box; }

    body {
      font-family: var(--f-body);
      color: var(--texte);
      line-height: 1.6;
      min-height: 100vh;
      display: flex; align-items: center; justify-content: center;
      padding: 1.5rem;
      background:
        radial-gradient(ellipse 60% 55% at 90% -5%, rgba(246, 197, 122, .4), transparent 65%),
        radial-gradient(ellipse 50% 50% at -5% 105%, rgba(224, 98, 46, .12), transparent 60%),
        var(--fond);
      -webkit-font-smoothing: antialiased;
    }

    a { text-decoration: none; color: inherit; }
    button { font-family: inherit; cursor: pointer; }

    /* ============ COQUE SCINDÉE ============ */
    .coque {
      width: 100%; max-width: 1020px;
      min-height: 620px;
      display: grid;
      grid-template-columns: 1fr;
      background: var(--blanc);
      border-radius: 28px;
      box-shadow: var(--ombre-forte);
      overflow: hidden;
      animation: apparition .6s ease both;
    }
    @media (min-width: 900px) { .coque { grid-template-columns: 1.05fr 1fr; } }

    @keyframes apparition {
      from { opacity: 0; transform: translateY(18px) scale(.985); }
      to   { opacity: 1; transform: translateY(0) scale(1); }
    }

    /* ============ PANNEAU DE MARQUE (gauche) ============ */
    .panneau-marque {
      position: relative;
      display: none;
      flex-direction: column;
      justify-content: space-between;
      padding: 2.8rem 2.8rem 2.4rem;
      overflow: hidden;
      background:
        radial-gradient(circle at 78% 16%, rgba(245, 184, 96, .55), transparent 42%),
        linear-gradient(160deg, #fde6c4 0%, #fbd1a8 45%, #f3a878 80%, #e88b4f 100%);
    }
    @media (min-width: 900px) { .panneau-marque { display: flex; } }

    /* collines latérite en bas du panneau */
    .panneau-marque::after {
      content: "";
      position: absolute; left: 0; right: 0; bottom: 0; height: 38%;
      background:
        radial-gradient(120% 100% at 20% 130%, rgba(216, 100, 47, .55), transparent 60%),
        radial-gradient(130% 110% at 85% 140%, rgba(194, 78, 32, .45), transparent 62%);
      pointer-events: none;
    }

    .marque-haut { position: relative; z-index: 2; display: flex; align-items: center; gap: .9rem; }
    .logo-badge {
      width: 50px; height: 50px;
      display: grid; place-items: center;
      font-family: var(--f-display); font-weight: 800; font-size: 1.55rem;
      color: #fff;
      border-radius: 16px;
      background: linear-gradient(135deg, var(--laterite), #f08a4b);
      box-shadow: 0 8px 20px rgba(194, 78, 32, .4);
      flex-shrink: 0;
    }
    .marque-haut h2 { font-family: var(--f-display); font-weight: 800; font-size: 1.5rem; color: #5a341c; line-height: 1.1; }
    .marque-haut p { font-size: .72rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: #8a5430; }

    /* fenêtre aluminium illustrée */
    .marque-illustration {
      position: relative; z-index: 2;
      margin: 1.8rem auto;
      width: 100%; max-width: 330px;
      filter: drop-shadow(0 26px 40px rgba(140, 70, 25, .35));
    }
    .marque-illustration svg { width: 100%; height: auto; }

    .marque-bas { position: relative; z-index: 2; }
    .marque-bas h3 {
      font-family: var(--f-display); font-weight: 800;
      font-size: 1.7rem; line-height: 1.15;
      color: #4d2c16;
      margin-bottom: .5rem;
    }
    .marque-bas p { font-size: .95rem; color: #6e4426; max-width: 360px; }

    .puces-marque { display: flex; gap: .6rem; margin-top: 1.2rem; flex-wrap: wrap; }
    .puce-marque {
      display: inline-flex; align-items: center; gap: .45rem;
      font-size: .78rem; font-weight: 700;
      color: #5a341c;
      background: rgba(255, 255, 255, .55);
      backdrop-filter: blur(4px);
      padding: .4rem .9rem;
      border-radius: 50px;
    }
    .puce-marque i { color: var(--laterite-f); font-size: .72rem; }

    /* ============ PANNEAU FORMULAIRE (droite) ============ */
    .panneau-form {
      position: relative;
      display: flex; flex-direction: column; justify-content: center;
      padding: 3rem 2.4rem;
    }
    @media (min-width: 900px) { .panneau-form { padding: 3.2rem 3.4rem; } }

    /* bandeau aluminium brossé vertical, rappel du métal */
    .panneau-form::before {
      content: "";
      position: absolute; top: 0; bottom: 0; left: 0; width: 6px;
      background:
        repeating-linear-gradient(0deg, rgba(255,255,255,.4) 0 1px, transparent 1px 4px),
        linear-gradient(180deg, #9aa4ad, #e6eaed 35%, #b4bdc4 60%, #f0f3f5 80%, #8f99a3);
      display: none;
    }
    @media (min-width: 900px) { .panneau-form::before { display: block; } }

    /* logo mobile (visible quand le panneau gauche est masqué) */
    .logo-mobile { display: flex; align-items: center; gap: .8rem; margin-bottom: 1.8rem; }
    .logo-mobile .logo-badge { width: 44px; height: 44px; font-size: 1.35rem; border-radius: 14px; }
    .logo-mobile h2 { font-family: var(--f-display); font-weight: 800; font-size: 1.3rem; color: var(--encre); line-height: 1.1; }
    .logo-mobile p { font-size: .68rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--texte-doux); }
    @media (min-width: 900px) { .logo-mobile { display: none; } }

    .salutation {
      display: inline-flex; align-items: center; gap: .5rem;
      font-size: .8rem; font-weight: 700;
      letter-spacing: .04em; text-transform: uppercase;
      color: var(--laterite);
      background: var(--laterite-pale);
      padding: .4rem 1rem;
      border-radius: 50px;
      margin-bottom: 1rem;
      align-self: flex-start;
    }

    .panneau-form h1 {
      font-family: var(--f-display); font-weight: 800;
      font-size: clamp(1.7rem, 3.4vw, 2.2rem);
      color: var(--encre);
      line-height: 1.12;
      margin-bottom: .5rem;
    }
    .panneau-form .aide {
      font-size: .96rem;
      margin-bottom: 2.1rem;
    }

    /* ---- Champs ---- */
    .champ { margin-bottom: 1.3rem; }

    label {
      display: block;
      font-weight: 600; font-size: .9rem;
      color: var(--encre);
      margin-bottom: .45rem;
    }

    .champ-icone { position: relative; }
    .champ-icone > i {
      position: absolute; left: 1.1rem; top: 50%;
      transform: translateY(-50%);
      color: var(--alu); font-size: .95rem;
      pointer-events: none;
      transition: color .2s ease;
    }
    .champ-icone:focus-within > i { color: var(--laterite); }

    input[type="text"], input[type="password"] {
      width: 100%;
      font-family: var(--f-body); font-size: 1rem; color: var(--encre);
      background: var(--fond);
      border: 1.5px solid var(--ligne);
      border-radius: 16px;
      padding: 1rem 3rem 1rem 2.8rem;
      transition: border-color .2s ease, box-shadow .2s ease, background .2s ease;
    }
    input:focus {
      outline: none; background: #fff;
      border-color: var(--laterite);
      box-shadow: 0 0 0 4px rgba(224, 98, 46, .13);
    }
    input::placeholder { color: var(--texte-doux); }

    .voir-mdp {
      position: absolute; right: .65rem; top: 50%;
      transform: translateY(-50%);
      width: 38px; height: 38px;
      display: grid; place-items: center;
      background: none; border: none;
      color: var(--texte-doux); font-size: .92rem;
      border-radius: 12px;
      transition: color .2s ease, background .2s ease;
    }
    .voir-mdp:hover { color: var(--laterite); background: var(--laterite-pale); }

    .avertissement-maj {
      display: none;
      align-items: center; gap: .45rem;
      font-size: .78rem; font-weight: 600;
      color: #a3641b;
      margin-top: .45rem;
    }
    .avertissement-maj.visible { display: inline-flex; }

    /* ---- Bouton ---- */
    .btn-connexion {
      width: 100%;
      display: inline-flex; align-items: center; justify-content: center; gap: .7rem;
      font-weight: 700; font-size: 1.05rem;
      color: #fff;
      padding: 1.05rem 1.8rem;
      border: none; border-radius: 50px;
      background: linear-gradient(135deg, var(--laterite), #f08a4b);
      box-shadow: 0 12px 26px rgba(224, 98, 46, .35);
      margin-top: .5rem;
      position: relative; overflow: hidden;
      transition: transform .25s ease, box-shadow .25s ease;
    }
    .btn-connexion::after {
      content: "";
      position: absolute; top: 0; left: -80%;
      width: 50%; height: 100%;
      background: linear-gradient(105deg, transparent, rgba(255,255,255,.35), transparent);
      transform: skewX(-20deg);
      transition: left .55s ease;
    }
    .btn-connexion:hover { transform: translateY(-2px); box-shadow: 0 18px 36px rgba(224, 98, 46, .42); }
    .btn-connexion:hover::after { left: 130%; }
    .btn-connexion:active { transform: translateY(0); }

    /* ---- Pied ---- */
    .pied-form {
      margin-top: 2rem; padding-top: 1.6rem;
      border-top: 1px dashed var(--ligne);
      display: flex; align-items: center; justify-content: space-between;
      gap: 1rem; flex-wrap: wrap;
    }
    .lien-accueil {
      display: inline-flex; align-items: center; gap: .55rem;
      font-weight: 700; font-size: .92rem;
      color: var(--texte);
      transition: color .2s ease, gap .25s ease;
    }
    .lien-accueil:hover { color: var(--laterite); gap: .8rem; }
    .lien-accueil i { color: var(--laterite); }

    .mention-securite {
      display: inline-flex; align-items: center; gap: .45rem;
      font-size: .78rem; color: var(--texte-doux);
    }
    .mention-securite i { color: var(--alu); }

    /* ---- Accessibilité ---- */
    a:focus-visible, button:focus-visible, input:focus-visible {
      outline: 2.5px solid var(--laterite); outline-offset: 2px;
    }
    @media (prefers-reduced-motion: reduce) {
      *, *::before, *::after { animation: none !important; transition: none !important; }
    }
  </style>
</head>

<body>
  <main class="coque">

    <!-- ============ PANNEAU DE MARQUE ============ -->
    <aside class="panneau-marque" aria-hidden="true">
      <div class="marque-haut">
        <div class="logo-badge">M</div>
        <div>
          <h2>BAH - MAROUF</h2>
          <p>Gestion d'inventaire</p>
        </div>
      </div>

      <div class="marque-illustration">
        <svg viewBox="0 0 360 320" xmlns="http://www.w3.org/2000/svg">
          <defs>
            <linearGradient id="ciel" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0" stop-color="#fff3dd"/><stop offset="1" stop-color="#fbd1a8"/>
            </linearGradient>
            <linearGradient id="cadre" x1="0" y1="0" x2="1" y2="1">
              <stop offset="0" stop-color="#9aa4ad"/><stop offset=".3" stop-color="#e6eaed"/>
              <stop offset=".55" stop-color="#b4bdc4"/><stop offset=".8" stop-color="#f0f3f5"/>
              <stop offset="1" stop-color="#8f99a3"/>
            </linearGradient>
            <linearGradient id="montant" x1="0" y1="0" x2="1" y2="0">
              <stop offset="0" stop-color="#8f99a3"/><stop offset=".5" stop-color="#e6eaed"/>
              <stop offset="1" stop-color="#9aa4ad"/>
            </linearGradient>
            <linearGradient id="appui" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0" stop-color="#eef1f3"/><stop offset="1" stop-color="#aeb7be"/>
            </linearGradient>
          </defs>
          <!-- soleil -->
          <circle cx="285" cy="58" r="34" fill="#f5b860"/>
          <circle cx="285" cy="58" r="48" fill="#f5b860" opacity=".3"/>
          <!-- fenêtre aluminium -->
          <g>
            <rect x="38" y="34" width="284" height="252" rx="10" fill="url(#cadre)"/>
            <g stroke="#ffffff" stroke-width="1" opacity=".45">
              <line x1="48" y1="38" x2="48" y2="282"/><line x1="318" y1="40" x2="318" y2="280"/>
              <line x1="42" y1="44" x2="316" y2="44"/><line x1="44" y1="278" x2="318" y2="278"/>
            </g>
            <g stroke="#6b7681" stroke-width=".8" opacity=".35">
              <line x1="44" y1="40" x2="44" y2="280"/><line x1="314" y1="42" x2="314" y2="282"/>
            </g>
            <rect x="52" y="48" width="256" height="224" rx="4" fill="url(#ciel)"/>
            <rect x="171" y="48" width="18" height="224" fill="url(#montant)"/>
            <line x1="180" y1="48" x2="180" y2="272" stroke="#7e8b96" stroke-width="1" opacity=".5"/>
            <rect x="159" y="144" width="8" height="34" rx="4" fill="#4a545d"/>
            <rect x="161" y="146" width="2" height="30" rx="1" fill="#8d99a3"/>
            <path d="M52 236 Q 110 196 170 226 T 308 222 V272 H52 Z" fill="#e88b4f" opacity=".55"/>
            <path d="M52 252 Q 130 222 200 246 T 308 244 V272 H52 Z" fill="#d96c34" opacity=".6"/>
            <path d="M96 92 q6 -7 12 0 M104 84 q5 -6 10 0" stroke="#c2703d" stroke-width="2.4" fill="none" stroke-linecap="round"/>
          </g>
          <!-- moustiquaire -->
          <g stroke="#8f99a3" stroke-width=".7" opacity=".4">
            <line x1="196" y1="48" x2="196" y2="272"/><line x1="216" y1="48" x2="216" y2="272"/>
            <line x1="236" y1="48" x2="236" y2="272"/><line x1="256" y1="48" x2="256" y2="272"/>
            <line x1="276" y1="48" x2="276" y2="272"/><line x1="296" y1="48" x2="296" y2="272"/>
            <line x1="188" y1="72" x2="308" y2="72"/><line x1="188" y1="96" x2="308" y2="96"/>
            <line x1="188" y1="120" x2="308" y2="120"/><line x1="188" y1="144" x2="308" y2="144"/>
            <line x1="188" y1="168" x2="308" y2="168"/><line x1="188" y1="192" x2="308" y2="192"/>
          </g>
          <rect x="24" y="286" width="312" height="14" rx="7" fill="url(#appui)"/>
          <line x1="32" y1="290" x2="328" y2="290" stroke="#ffffff" stroke-width="1" opacity=".6"/>
        </svg>
      </div>

      <div class="marque-bas">
        <h3>Vos magasins,<br>sous contrôle.</h3>
        <p>Gérez vos stocks, vos ventes et vos prix en toute simplicité.</p>
        <div class="puces-marque">
          <span class="puce-marque"><i class="fas fa-store"></i>Sonfonia T7</span>
          <span class="puce-marque"><i class="fas fa-boxes"></i>Matériaux de construction</span>
        </div>
      </div>
    </aside>

    <!-- ============ PANNEAU FORMULAIRE ============ -->
    <section class="panneau-form">
      <div class="logo-mobile">
        <div class="logo-badge" aria-hidden="true">M</div>
        <div>
          <h2>BAH - MAROUF</h2>
          <p>Gestion d'inventaire</p>
        </div>
      </div>

      <span class="salutation"><i class="fas fa-sun"></i><span id="texteSalutation">Bonjour</span></span>

      <h1>Heureux de vous revoir</h1>
      <p class="aide">Connectez-vous à votre espace administrateur pour gérer vos stocks et vos ventes.</p>

      <form id="loginform" method="post" autocomplete="off">
        <div class="champ">
          <label for="adminname">Nom d'administrateur</label>
          <div class="champ-icone">
            <i class="fas fa-user"></i>
            <input type="text" id="adminname" name="adminname" placeholder="Votre nom d'administrateur" required autofocus />
          </div>
        </div>

        <div class="champ">
          <label for="password">Mot de passe</label>
          <div class="champ-icone">
            <i class="fas fa-lock"></i>
            <input type="password" id="password" name="password" placeholder="Votre mot de passe" required />
            <button type="button" class="voir-mdp" id="voirMdp" aria-label="Afficher le mot de passe">
              <i class="fas fa-eye"></i>
            </button>
          </div>
          <span class="avertissement-maj" id="avertissementMaj">
            <i class="fas fa-triangle-exclamation"></i> Verrouillage majuscules activé
          </span>
        </div>

        <button type="submit" name="login" value="Se connecter" class="btn-connexion">
          <i class="fas fa-right-to-bracket"></i> Se connecter
        </button>
      </form>

      <div class="pied-form">
        <a href="../index.php" class="lien-accueil">
          <i class="fas fa-arrow-left"></i> Retour à l'accueil
        </a>
        <span class="mention-securite">
          <i class="fas fa-shield-halved"></i> Accès réservé au personnel
        </span>
      </div>
    </section>
  </main>

  <script>
    // ===== Salutation selon l'heure =====
    (function () {
      const heure = new Date().getHours();
      const texte = document.getElementById('texteSalutation');
      const icone = document.querySelector('.salutation i');
      if (heure >= 18 || heure < 5) {
        texte.textContent = 'Bonsoir';
        icone.className = 'fas fa-moon';
      } else {
        texte.textContent = 'Bonjour';
        icone.className = 'fas fa-sun';
      }
    })();

    // ===== Afficher / masquer le mot de passe =====
    const voirMdp = document.getElementById('voirMdp');
    const champMdp = document.getElementById('password');

    if (voirMdp && champMdp) {
      voirMdp.addEventListener('click', () => {
        const visible = champMdp.type === 'text';
        champMdp.type = visible ? 'password' : 'text';
        voirMdp.innerHTML = visible ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
        voirMdp.setAttribute('aria-label', visible ? 'Afficher le mot de passe' : 'Masquer le mot de passe');
      });

      // ===== Avertissement verrouillage majuscules =====
      const avertissement = document.getElementById('avertissementMaj');
      champMdp.addEventListener('keyup', (e) => {
        if (typeof e.getModifierState === 'function') {
          avertissement.classList.toggle('visible', e.getModifierState('CapsLock'));
        }
      });
      champMdp.addEventListener('blur', () => avertissement.classList.remove('visible'));
    }
  </script>
</body>
</html>