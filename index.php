<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>BAH - MAROUF | Matériaux de construction à Sonfonia T7, Conakry</title>
  <meta name="description" content="BAH - MAROUF, vendeur de matériaux de construction à Sonfonia T7, Conakry : tubes, cornières, fers plats, IPN, fer à U, fer à béton, tôles, ciment, fil d'attache, pointes, pelles, brouettes, contreplaqué, Isorel et divers.">
  <meta name="keywords" content="matériaux de construction, fer à béton, tubes carrés, cornières, IPN, fer à U, tôles galvanisées, ciment, Sonfonia, Conakry, Guinée">
  <meta name="author" content="BAH - MAROUF">
  <meta property="og:type" content="website">
  <meta property="og:title" content="BAH - MAROUF - Matériaux de construction">
  <meta property="og:description" content="Fer, tôles, ciment, outillage et divers à Sonfonia T7, Conakry. Tél : 622 49 55 25">

  <link rel="icon" href="/favicon.ico" sizes="any">
  <link rel="manifest" href="/site.webmanifest">
  <meta name="theme-color" content="#1c3f94">

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

  <style>
    :root {
      --bleu: #1c3f94;        /* bleu de la facture */
      --bleu-fonce: #142d6b;
      --bleu-pale: #eef2fb;
      --rouge: #c62828;       /* rouge du numéro de facture */
      --vert: #1fa855;        /* WhatsApp */
      --texte: #1d2433;
      --gris: #5b6475;
      --bord: #dfe4ee;
      --fond: #ffffff;
      --rayon: 12px;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    html { scroll-behavior: smooth; }
    body {
      font-family: "Inter", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      color: var(--texte); background: var(--fond); line-height: 1.6;
    }
    a { color: inherit; }
    .conteneur { width: 100%; max-width: 1080px; margin: 0 auto; padding: 0 20px; }

    /* ---------- En-tête ---------- */
    header { position: sticky; top: 0; z-index: 10; background: #fff; border-bottom: 1px solid var(--bord); }
    .entete { display: flex; align-items: center; justify-content: space-between; gap: 16px; height: 64px; }
    .marque { display: flex; align-items: center; gap: 10px; text-decoration: none; }
    .marque .badge {
      width: 38px; height: 38px; border-radius: 9px; background: var(--bleu); color: #fff;
      display: grid; place-items: center; font-weight: 800; font-size: 18px;
    }
    .marque strong { font-size: 18px; font-weight: 800; color: var(--bleu); letter-spacing: .3px; white-space: nowrap; }
    nav { display: flex; align-items: center; gap: 22px; font-size: 15px; font-weight: 500; }
    nav a { text-decoration: none; color: var(--gris); }
    nav a:hover { color: var(--bleu); }

    /* ---------- Boutons ---------- */
    .btn {
      display: inline-flex; align-items: center; justify-content: center; gap: 8px;
      padding: 13px 22px; border-radius: 10px; font-weight: 600; font-size: 16px;
      text-decoration: none; border: 2px solid transparent; transition: transform .15s, background .15s;
    }
    .btn:hover { transform: translateY(-1px); }
    .btn svg { width: 20px; height: 20px; flex-shrink: 0; }
    nav .btn-bleu, .btn-bleu { background: var(--bleu); color: #fff; }
    .btn-bleu:hover { background: var(--bleu-fonce); color: #fff; }
    .btn-vert { background: var(--vert); color: #fff; }
    .btn-blanc { background: #fff; color: var(--bleu); }
    .btn-petit { padding: 9px 16px; font-size: 15px; }

    /* ---------- Accueil ---------- */
    .accueil { background: var(--bleu); color: #fff; padding: 72px 0 80px; }
    .accueil .lieu {
      display: inline-block; font-size: 14px; font-weight: 600; letter-spacing: .5px;
      background: rgba(255,255,255,.14); padding: 6px 14px; border-radius: 99px; margin-bottom: 20px;
    }
    .accueil h1 { font-size: clamp(38px, 7vw, 64px); font-weight: 800; line-height: 1.05; letter-spacing: -.5px; }
    .accueil .activite { font-size: clamp(19px, 2.6vw, 24px); font-weight: 600; margin-top: 12px; opacity: .95; }
    .accueil .resume { max-width: 620px; margin-top: 18px; font-size: 17px; opacity: .88; }
    .actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 30px; }

    /* ---------- Sections ---------- */
    section { padding: 72px 0; }
    .titre { font-size: clamp(26px, 4vw, 34px); font-weight: 800; color: var(--bleu); letter-spacing: -.3px; }
    .sous-titre { color: var(--gris); margin-top: 8px; font-size: 17px; max-width: 640px; }

    /* ---------- Produits ---------- */
    .grille { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; margin-top: 34px; }
    .produit { border: 1px solid var(--bord); border-radius: var(--rayon); padding: 22px; background: #fff; }
    .produit h3 { font-size: 18px; font-weight: 700; margin-bottom: 8px; }
    .produit h3::before {
      content: ""; display: block; width: 32px; height: 4px; border-radius: 4px;
      background: var(--rouge); margin-bottom: 14px;
    }
    .produit p { color: var(--gris); font-size: 15.5px; }
    .note { margin-top: 26px; color: var(--gris); font-size: 16px; }
    .note a { color: var(--bleu); font-weight: 600; }

    /* ---------- Contact ---------- */
    .contact { background: var(--bleu-pale); }
    .contact-grille { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; margin-top: 34px; }
    .carte { background: #fff; border: 1px solid var(--bord); border-radius: var(--rayon); padding: 26px; }
    .carte h3 {
      display: flex; align-items: center; gap: 10px;
      font-size: 17px; font-weight: 700; color: var(--bleu); margin-bottom: 14px;
    }
    .carte h3 svg { width: 22px; height: 22px; }
    .telephones { list-style: none; display: grid; gap: 8px; }
    .telephones a {
      display: block; text-decoration: none; font-size: 20px; font-weight: 700;
      font-variant-numeric: tabular-nums;
    }
    .telephones a:hover { color: var(--bleu); }
    .adresse { font-size: 19px; font-weight: 600; }
    .carte .petit { color: var(--gris); font-size: 15px; margin-top: 4px; }
    .carte .boutons { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 18px; }

    /* ---------- Pied de page ---------- */
    footer { background: var(--bleu-fonce); color: rgba(255,255,255,.82); padding: 32px 0 90px; font-size: 14.5px; }
    .pied { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px 24px; align-items: center; }
    .pied strong { color: #fff; }
    .pied a { color: rgba(255,255,255,.82); }
    .nb { margin-top: 14px; padding-top: 14px; border-top: 1px solid rgba(255,255,255,.15); font-size: 14px; }

    /* ---------- Bouton WhatsApp flottant ---------- */
    .whatsapp-flottant {
      position: fixed; right: 18px; bottom: 18px; z-index: 20;
      width: 56px; height: 56px; border-radius: 50%; background: var(--vert);
      display: grid; place-items: center; box-shadow: 0 6px 18px rgba(0,0,0,.2);
    }
    .whatsapp-flottant svg { width: 30px; height: 30px; fill: #fff; }

    a:focus-visible { outline: 3px solid var(--rouge); outline-offset: 2px; }

    /* ---------- Mobile ---------- */
    @media (max-width: 860px) { .grille { grid-template-columns: repeat(2, 1fr); } }
    @media (max-width: 640px) {
      nav .lien { display: none; }
      .accueil { padding: 52px 0 60px; }
      section { padding: 56px 0; }
      .grille, .contact-grille { grid-template-columns: 1fr; }
      .actions .btn { flex: 1 1 100%; }
    }
  </style>
</head>
<body>

  <!-- En-tête -->
  <header>
    <div class="conteneur entete">
      <a href="#" class="marque" aria-label="BAH - MAROUF, accueil">
        <span class="badge" aria-hidden="true">M</span>
        <strong>BAH - MAROUF</strong>
      </a>
      <nav aria-label="Navigation principale">
        <a class="lien" href="#produits">Produits</a>
        <a class="lien" href="#contact">Contact</a>
        <a class="btn btn-bleu btn-petit" href="tel:+224622495525">
          <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2c.3-.3.7-.4 1-.2 1.1.4 2.3.6 3.6.6.6 0 1 .4 1 1V20c0 .6-.4 1-1 1A17 17 0 0 1 3 4c0-.6.4-1 1-1h3.5c.6 0 1 .4 1 1 0 1.3.2 2.5.6 3.6.1.3 0 .7-.2 1l-2.3 2.2z"/></svg>
          Appeler
        </a>
      </nav>
    </div>
  </header>

  <main>
    <!-- Accueil -->
    <section class="accueil" aria-labelledby="titre-accueil">
      <div class="conteneur">
        <span class="lieu">A Sonfonia T7 · Conakry · Rép. de Guinée</span>
        <h1 id="titre-accueil">BAH - MAROUF</h1>
        <p class="activite">Vendeur de matériaux de construction</p>
        <p class="resume">Fer, tubes, tôles, ciment, outillage et divers : tout ce qu'il faut pour vos chantiers, au même endroit.</p>
        <div class="actions">
          <a class="btn btn-blanc" href="tel:+224622495525">
            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2c.3-.3.7-.4 1-.2 1.1.4 2.3.6 3.6.6.6 0 1 .4 1 1V20c0 .6-.4 1-1 1A17 17 0 0 1 3 4c0-.6.4-1 1-1h3.5c.6 0 1 .4 1 1 0 1.3.2 2.5.6 3.6.1.3 0 .7-.2 1l-2.3 2.2z"/></svg>
            Appeler le 622 49 55 25
          </a>
          <a class="btn btn-vert" href="https://wa.me/224622495525" target="_blank" rel="noopener noreferrer">
            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm5.8 14.2c-.2.7-1.4 1.3-2 1.4-.5.1-1.2.1-1.9-.1-.4-.1-1-.3-1.7-.6-3-1.3-4.9-4.3-5.1-4.5-.1-.2-1.2-1.6-1.2-3.1s.8-2.2 1-2.5c.3-.3.6-.4.8-.4h.6c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.3.5-.4.4c-.1.1-.3.3-.1.6.2.3.7 1.2 1.5 1.9 1 .9 1.9 1.2 2.1 1.3.3.1.5.1.6-.1l.9-1c.2-.3.4-.2.6-.1l1.9.9c.3.1.5.2.5.3.1.2.1.7-.1 1.4z"/></svg>
            Écrire sur WhatsApp
          </a>
        </div>
      </div>
    </section>

    <!-- Produits -->
    <section id="produits" aria-labelledby="titre-produits">
      <div class="conteneur">
        <h2 class="titre" id="titre-produits">Nos produits</h2>
        <p class="sous-titre">Disponibles au magasin de Sonfonia T7. Prix sur demande.</p>

        <div class="grille">
          <article class="produit">
            <h3>Tubes</h3>
            <p>Tubes carrés, tubes rectangulaires et tubes ronds.</p>
          </article>
          <article class="produit">
            <h3>Profilés acier</h3>
            <p>Cornières, fers plats, IPN, fer à U et baguettes.</p>
          </article>
          <article class="produit">
            <h3>Fer à béton</h3>
            <p>Fer à béton, fil d'attache et pointes.</p>
          </article>
          <article class="produit">
            <h3>Tôles</h3>
            <p>Tôles noires et tôles galvanisées.</p>
          </article>
          <article class="produit">
            <h3>Ciment</h3>
            <p>Ciment pour vos travaux de maçonnerie et de béton.</p>
          </article>
          <article class="produit">
            <h3>Outillage & divers</h3>
            <p>Pelles, brouettes, contreplaqué, Isorel et articles divers.</p>
          </article>
        </div>

        <p class="note">Vous cherchez un article qui n'est pas dans la liste ? <a href="#contact">Contactez-nous</a>.</p>
      </div>
    </section>

    <!-- Contact -->
    <section id="contact" class="contact" aria-labelledby="titre-contact">
      <div class="conteneur">
        <h2 class="titre" id="titre-contact">Contact</h2>
        <p class="sous-titre">Appelez-nous, écrivez-nous sur WhatsApp ou passez au magasin.</p>

        <div class="contact-grille">
          <div class="carte">
            <h3>
              <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2c.3-.3.7-.4 1-.2 1.1.4 2.3.6 3.6.6.6 0 1 .4 1 1V20c0 .6-.4 1-1 1A17 17 0 0 1 3 4c0-.6.4-1 1-1h3.5c.6 0 1 .4 1 1 0 1.3.2 2.5.6 3.6.1.3 0 .7-.2 1l-2.3 2.2z"/></svg>
              Téléphones (+224)
            </h3>
            <ul class="telephones">
              <li><a href="tel:+224622495525">622 49 55 25</a></li>
              <li><a href="tel:+224664866303">664 86 63 03</a></li>
              <li><a href="tel:+224655771515">655 77 15 15</a></li>
              <li><a href="tel:+224662770707">662 77 07 07</a></li>
            </ul>
          </div>

          <div class="carte">
            <h3>
              <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/></svg>
              Adresse
            </h3>
            <p class="adresse">A Sonfonia T7 - Conakry</p>
            <p class="petit">Rond-point 7, Sonfonia — République de Guinée</p>
            <p class="petit">Code Google Maps : H9XM+44V</p>
            <div class="boutons">
              <a class="btn btn-bleu" href="https://www.google.com/maps/search/?api=1&amp;query=H9XM%2B44V+Conakry" target="_blank" rel="noopener noreferrer">Voir sur la carte</a>
              <a class="btn btn-vert" href="https://wa.me/224622495525" target="_blank" rel="noopener noreferrer">WhatsApp</a>
            </div>
          </div>
        </div>
      </div>
    </section>
  </main>

  <!-- Pied de page -->
  <footer>
    <div class="conteneur">
      <div class="pied">
        <p>&copy; <span id="annee">2026</span> <strong>BAH - MAROUF</strong>, vendeur de matériaux de construction, Sonfonia T7, Conakry.</p>
        <a href="admin/login.php">Espace gestion</a>
      </div>
      <p class="nb">NB : Les marchandises vendues ne sont ni reprises, ni échangées.</p>
    </div>
  </footer>

  <!-- WhatsApp flottant -->
  <a class="whatsapp-flottant" href="https://wa.me/224622495525" target="_blank" rel="noopener noreferrer" aria-label="Écrire sur WhatsApp">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm5.8 14.2c-.2.7-1.4 1.3-2 1.4-.5.1-1.2.1-1.9-.1-.4-.1-1-.3-1.7-.6-3-1.3-4.9-4.3-5.1-4.5-.1-.2-1.2-1.6-1.2-3.1s.8-2.2 1-2.5c.3-.3.6-.4.8-.4h.6c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.3.5-.4.4c-.1.1-.3.3-.1.6.2.3.7 1.2 1.5 1.9 1 .9 1.9 1.2 2.1 1.3.3.1.5.1.6-.1l.9-1c.2-.3.4-.2.6-.1l1.9.9c.3.1.5.2.5.3.1.2.1.7-.1 1.4z"/></svg>
  </a>

  <script>
    document.getElementById('annee').textContent = new Date().getFullYear();
  </script>
</body>
</html>
