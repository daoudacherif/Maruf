<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="BAH - MAROUF - Vendeur de matériaux de construction à Sonfonia T7, Conakry, Guinée. Tubes carrés, rectangulaires et ronds, cornières, fers plats, IPN, fer à U, tôles noires et galvanisées, fer à béton, ciment, fil d'attache, pelles, brouettes, contreplaqué et Isorel.">
  <meta name="keywords" content="matériaux de construction, fer à béton, tubes carrés, cornières, IPN, fer à U, tôles galvanisées, ciment, Sonfonia, Conakry, Guinée">
  <meta name="author" content="BAH - MAROUF">
  <title>BAH - MAROUF - Vendeur de Matériaux de Construction | Sonfonia T7, Conakry</title>

  <!-- Open Graph / Facebook -->
  <meta property="og:type" content="website">
  <meta property="og:title" content="BAH - MAROUF - Vendeur de Matériaux de Construction">
  <meta property="og:description" content="Fer, tôles, ciment, outillage et divers à Sonfonia T7, Conakry - République de Guinée">

  <!-- Twitter -->
  <meta property="twitter:card" content="summary">
  <meta property="twitter:title" content="BAH - MAROUF - Vendeur de Matériaux de Construction">
  <meta property="twitter:description" content="Fer, tôles, ciment, outillage et divers à Sonfonia T7, Conakry - République de Guinée">

  <!-- Favicons -->
  <link rel="icon" href="/favicon.ico" sizes="any">
  <link rel="icon" type="image/png" href="/favicon-32.png" sizes="32x32">
  <link rel="apple-touch-icon" href="/apple-touch-icon.png">
  <link rel="manifest" href="/site.webmanifest">
  <meta name="theme-color" content="#fffaf3">

  <!-- Polices -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,600;12..96,700;12..96,800&family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet">

  <!-- Icônes -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" integrity="sha512-iecdLmaskl7CVkqkXNQ/ZH/XLlvWZOJyj7Yy7tcenmpD1ypASozpmT/E0iPtmFIB46ZmdtAc9eNBvH0H/ZpiBw==" crossorigin="anonymous" referrerpolicy="no-referrer" />

  <style>
    /* ============================================================
       BAH - MAROUF — Identité visuelle
       Blanc chaud, latérite de Conakry, gris aluminium des profilés
    ============================================================ */
    :root {
      /* Lumière */
      --fond:        #fffaf3;   /* blanc chaud lumineux */
      --fond-doux:   #fdf2e3;   /* sable clair */
      --blanc:       #ffffff;

      /* Chaleur */
      --laterite:    #e0622e;   /* terre rouge-orangée de Conakry */
      --laterite-f:  #c24e20;
      --laterite-pale: #fceadf;

      /* Métal : l'aluminium de vos profilés */
      --alu:        #7e8b96;    /* gris aluminium */
      --alu-fonce:  #5c6770;
      --alu-pale:   #eef1f4;    /* alu brossé très clair */

      /* Encre chaude */
      --encre:       #33271d;
      --texte:       #6b5c4e;
      --texte-doux:  #9a8a7a;
      --ligne:       #eee0cf;

      --whatsapp:    #25d366;

      --f-display: 'Bricolage Grotesque', 'Segoe UI', sans-serif;
      --f-body:    'Figtree', 'Segoe UI', sans-serif;

      --ombre-douce: 0 10px 30px rgba(120, 80, 40, .08);
      --ombre-forte: 0 22px 48px rgba(120, 80, 40, .14);
      --arrondi: 20px;

      /* Finitions réelles des profilés */
      --fin-blanc:     #f4f4f2;
      --fin-noir:      #2e2b29;
      --fin-champagne: #d3b27c;
      --fin-naturel:   #c4c9cc;
      --fin-bois:      #8a5a33;
      --fin-gris:      #8d9298;
    }

    * { margin: 0; padding: 0; box-sizing: border-box; }
    html { scroll-behavior: smooth; scroll-padding-top: 92px; }

    body {
      font-family: var(--f-body);
      background: var(--fond);
      color: var(--texte);
      line-height: 1.7;
      -webkit-font-smoothing: antialiased;
    }

    img, svg { display: block; max-width: 100%; }
    a { color: inherit; text-decoration: none; }
    ul { list-style: none; }
    button { font-family: inherit; cursor: pointer; }
    strong { color: var(--encre); }

    .container { width: 100%; max-width: 1220px; margin: 0 auto; padding: 0 1.25rem; }
    @media (min-width: 768px) { .container { padding: 0 2rem; } }

    h1, h2, h3, h4 { font-family: var(--f-display); color: var(--encre); line-height: 1.15; }

    .etiquette {
      display: inline-flex; align-items: center; gap: .55rem;
      font-weight: 700; font-size: .82rem;
      letter-spacing: .04em; text-transform: uppercase;
      color: var(--laterite);
      background: var(--laterite-pale);
      padding: .45rem 1.1rem;
      border-radius: 50px;
    }
    .etiquette i { font-size: .75rem; }

    .titre-section {
      font-weight: 800;
      font-size: clamp(2rem, 4.6vw, 3rem);
      margin: 1rem 0 .9rem;
      letter-spacing: -.01em;
    }
    .intro { max-width: 620px; font-size: 1.08rem; color: var(--texte); }

    /* ---- Pastilles de finitions (signature) ---- */
    .finitions { display: flex; align-items: center; gap: .45rem; flex-wrap: wrap; }
    .pastille {
      width: 22px; height: 22px; border-radius: 50%;
      border: 2px solid #fff;
      box-shadow: 0 1px 4px rgba(60, 40, 20, .25);
      position: relative;
      transition: transform .2s ease;
    }
    .pastille:hover { transform: scale(1.25); z-index: 2; }
    .pastille::after {
      content: attr(data-nom);
      position: absolute; bottom: calc(100% + 8px); left: 50%;
      transform: translateX(-50%) scale(.9);
      background: var(--encre); color: #fff;
      font-size: .68rem; font-weight: 600;
      padding: .25rem .6rem; border-radius: 6px;
      white-space: nowrap;
      opacity: 0; pointer-events: none;
      transition: opacity .2s ease, transform .2s ease;
    }
    .pastille:hover::after { opacity: 1; transform: translateX(-50%) scale(1); }

    /* ============ HEADER ============ */
    header {
      position: sticky; top: 0; z-index: 60;
      background: rgba(255, 250, 243, .92);
      backdrop-filter: blur(10px);
      border-bottom: 1px solid var(--ligne);
      transition: transform .35s ease, box-shadow .35s ease;
    }
    header.ombre { box-shadow: var(--ombre-douce); }
    header.cache { transform: translateY(-100%); }

    .header-inner {
      display: flex; align-items: center; justify-content: space-between;
      gap: 1rem; padding: .8rem 0;
    }

    .logo { display: flex; align-items: center; gap: .75rem; }
    .logo-badge {
      width: 46px; height: 46px;
      display: grid; place-items: center;
      font-family: var(--f-display); font-weight: 800; font-size: 1.45rem;
      color: #fff;
      border-radius: 14px;
      background: linear-gradient(135deg, var(--laterite), #f08a4b);
      box-shadow: 0 6px 16px rgba(224, 98, 46, .35);
    }
    .logo h1 { font-weight: 800; font-size: 1.4rem; letter-spacing: .01em; }
    .logo p { font-size: .72rem; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--texte-doux); }

    .nav-desktop { display: none; align-items: center; gap: 1.7rem; }
    @media (min-width: 1024px) { .nav-desktop { display: flex; } }

    .nav-desktop > a, .nav-desktop .menu-deroulant > button {
      font-size: .95rem; font-weight: 600; color: var(--texte);
      background: none; border: none;
      padding: .5rem .2rem;
      display: inline-flex; align-items: center; gap: .4rem;
      border-bottom: 2px solid transparent;
      transition: color .25s ease, border-color .25s ease;
    }
    .nav-desktop > a:hover, .nav-desktop .menu-deroulant > button:hover {
      color: var(--laterite); border-bottom-color: var(--laterite);
    }

    .menu-deroulant { position: relative; }
    .menu-deroulant > button i { font-size: .65rem; transition: transform .25s ease; }
    .menu-deroulant.ouvert > button i { transform: rotate(180deg); }

    .menu-liste {
      position: absolute; top: calc(100% + 10px); left: 50%;
      transform: translate(-50%, -8px);
      min-width: 220px;
      background: var(--blanc);
      border: 1px solid var(--ligne);
      border-radius: 16px;
      padding: .5rem;
      opacity: 0; pointer-events: none;
      transition: opacity .25s ease, transform .25s ease;
      box-shadow: var(--ombre-forte);
    }
    .menu-deroulant.ouvert .menu-liste { opacity: 1; pointer-events: auto; transform: translate(-50%, 0); }

    .menu-liste a {
      display: flex; align-items: center; gap: .7rem;
      padding: .7rem 1rem;
      border-radius: 10px;
      font-size: .92rem; font-weight: 500; color: var(--texte);
      transition: background .2s ease, color .2s ease;
    }
    .menu-liste a:hover { background: var(--laterite-pale); color: var(--laterite-f); }
    .menu-liste a i { color: var(--laterite); font-size: .85rem; }

    .btn-tel {
      display: none;
      align-items: center; gap: .55rem;
      font-weight: 700; font-size: .92rem;
      color: #fff;
      padding: .65rem 1.25rem; border-radius: 50px;
      background: linear-gradient(135deg, var(--laterite), #f08a4b);
      box-shadow: 0 6px 16px rgba(224, 98, 46, .3);
      transition: transform .25s ease, box-shadow .25s ease;
    }
    .btn-tel:hover { transform: translateY(-2px); box-shadow: 0 10px 22px rgba(224, 98, 46, .4); }
    @media (min-width: 768px) { .btn-tel { display: inline-flex; } }

    #menu-toggle {
      background: var(--blanc); border: 1px solid var(--ligne);
      border-radius: 12px; color: var(--encre);
      width: 44px; height: 44px; font-size: 1.1rem;
    }
    @media (min-width: 1024px) { #menu-toggle { display: none; } }

    /* ---- Menu mobile ---- */
    #menu-mobile {
      position: fixed; inset: 0; top: 78px; z-index: 55;
      background: var(--fond);
      padding: 1.2rem 1.25rem 2rem;
      overflow-y: auto;
      transform: translateX(100%);
      transition: transform .35s ease;
    }
    #menu-mobile.ouvert { transform: translateX(0); }
    #menu-mobile a, #menu-mobile button.sous-menu-toggle {
      display: flex; align-items: center; gap: .9rem;
      width: 100%;
      padding: 1rem .8rem;
      font-size: 1.05rem; font-weight: 600; color: var(--encre);
      border: none; background: none;
      border-bottom: 1px solid var(--ligne);
    }
    #menu-mobile i.fa-fw { color: var(--laterite); }
    #menu-mobile .sous-menu-toggle { justify-content: space-between; }
    #menu-mobile .sous-menu-toggle > span { display: flex; align-items: center; gap: .9rem; }
    #menu-mobile .sous-menu { display: none; padding-left: 1.8rem; }
    #menu-mobile .sous-menu.ouvert { display: block; }
    #menu-mobile .sous-menu a { font-size: .95rem; color: var(--texte); font-weight: 500; }
    .btn-tel-mobile {
      margin-top: 1.4rem;
      display: flex !important; justify-content: center;
      background: linear-gradient(135deg, var(--laterite), #f08a4b);
      border-radius: 50px; border-bottom: none !important;
      color: #fff !important;
    }

    /* ============ HERO ============ */
    .hero {
      position: relative;
      padding: 4rem 0 5.5rem;
      overflow: hidden;
      background:
        radial-gradient(ellipse 55% 60% at 85% 0%, rgba(246, 197, 122, .35), transparent 65%),
        radial-gradient(ellipse 45% 45% at 0% 100%, rgba(224, 98, 46, .1), transparent 60%),
        var(--fond);
    }
    /* soleil doux */
    .hero::before {
      content: "";
      position: absolute; top: -180px; right: -120px;
      width: 480px; height: 480px; border-radius: 50%;
      background: radial-gradient(circle, rgba(247, 184, 96, .4), rgba(247, 184, 96, 0) 70%);
      pointer-events: none;
    }

    .hero-grid {
      position: relative;
      display: grid; gap: 3.5rem;
      grid-template-columns: 1fr;
      align-items: center;
    }
    @media (min-width: 1024px) { .hero-grid { grid-template-columns: 1.1fr .9fr; } }

    .hero h2 {
      font-weight: 800;
      font-size: clamp(2.5rem, 6.2vw, 4.2rem);
      letter-spacing: -.02em;
      line-height: 1.06;
      margin: 1.3rem 0 1.4rem;
    }
    .hero h2 .accent {
      color: var(--laterite);
      position: relative; display: inline-block;
    }
    .hero h2 .accent svg {
      position: absolute; left: 0; bottom: -6px; width: 100%; height: 12px;
    }

    .hero-texte { max-width: 540px; font-size: 1.12rem; margin-bottom: 2rem; }

    .hero-actions { display: flex; flex-wrap: wrap; gap: 1rem; margin-bottom: 2.6rem; }

    .btn {
      display: inline-flex; align-items: center; gap: .7rem;
      font-weight: 700; font-size: 1rem;
      padding: .95rem 1.8rem;
      border-radius: 50px;
      transition: transform .25s ease, box-shadow .25s ease;
    }
    .btn-chaleur {
      background: linear-gradient(135deg, var(--laterite), #f08a4b);
      color: #fff;
      box-shadow: 0 10px 24px rgba(224, 98, 46, .32);
    }
    .btn-chaleur:hover { transform: translateY(-3px); box-shadow: 0 16px 32px rgba(224, 98, 46, .4); }
    .btn-doux {
      background: var(--blanc);
      border: 1.5px solid var(--ligne);
      color: var(--encre);
      box-shadow: var(--ombre-douce);
    }
    .btn-doux:hover { transform: translateY(-3px); border-color: var(--alu); box-shadow: var(--ombre-forte); }

    .hero-finitions {
      display: inline-flex; align-items: center; gap: .9rem;
      background: var(--blanc);
      border: 1px solid var(--ligne);
      border-radius: 50px;
      padding: .65rem 1.2rem;
      box-shadow: var(--ombre-douce);
      font-size: .88rem; font-weight: 600; color: var(--texte);
    }

    .hero-points { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1.2rem; max-width: 560px; margin-top: 2.4rem; }
    .point { display: flex; flex-direction: column; gap: .15rem; }
    .point i {
      width: 38px; height: 38px; border-radius: 12px;
      display: grid; place-items: center;
      background: var(--alu-pale); color: var(--alu);
      font-size: .95rem; margin-bottom: .5rem;
    }
    .point strong { font-size: .92rem; }
    .point span { font-size: .8rem; color: var(--texte-doux); }

    /* ---- Visuel hero ---- */
    .hero-visuel { position: relative; display: flex; justify-content: center; }
    .scene {
      position: relative;
      width: 100%; max-width: 440px;
      background: var(--blanc);
      border-radius: 28px;
      box-shadow: var(--ombre-forte);
      padding: 2rem;
      border: 1px solid var(--ligne);
    }
    .scene svg { width: 100%; height: auto; }

    .carte-flottante {
      position: absolute;
      background: var(--blanc);
      border: 1px solid var(--ligne);
      border-radius: 18px;
      padding: .9rem 1.2rem;
      box-shadow: var(--ombre-forte);
      display: flex; align-items: center; gap: .8rem;
    }
    .carte-tel { bottom: -20px; right: -8px; }
    .carte-tel .rond {
      width: 44px; height: 44px; border-radius: 14px;
      background: linear-gradient(135deg, var(--laterite), #f08a4b);
      display: grid; place-items: center; color: #fff; font-size: 1rem;
    }
    .carte-tel small { display: block; font-size: .72rem; color: var(--texte-doux); }
    .carte-tel a { font-weight: 800; font-family: var(--f-display); color: var(--encre); font-size: 1rem; }
    .carte-tel a:hover { color: var(--laterite); }

    .carte-stat { top: -18px; left: -8px; flex-direction: column; align-items: flex-start; gap: 0; padding: .8rem 1.3rem; }
    .carte-stat .compteur { font-family: var(--f-display); font-weight: 800; font-size: 1.9rem; line-height: 1.1; color: var(--laterite); }
    .carte-stat small { font-size: .74rem; color: var(--texte-doux); font-weight: 600; }

    /* ============ BANDEAU CHIFFRES ============ */
    .bandeau-chiffres {
      background: var(--blanc);
      border-top: 1px solid var(--ligne);
      border-bottom: 1px solid var(--ligne);
      padding: 1.8rem 0;
    }
    .bandeau-chiffres .container {
      display: grid; grid-template-columns: repeat(2, 1fr); gap: 1.5rem;
      text-align: center;
    }
    @media (min-width: 768px) { .bandeau-chiffres .container { grid-template-columns: repeat(4, 1fr); } }
    .chiffre .compteur { font-family: var(--f-display); font-weight: 800; font-size: 2.2rem; color: var(--encre); }
    .chiffre .compteur::after { content: attr(data-suffixe); color: var(--laterite); }
    .chiffre small { display: block; font-size: .85rem; color: var(--texte-doux); font-weight: 600; }

    /* ============ SECTIONS ============ */
    .section { padding: 5.5rem 0; }
    .section-sable { background: var(--fond-doux); }
    .entete-section { margin-bottom: 3rem; }
    .entete-centree { text-align: center; }
    .entete-centree .intro { margin: 0 auto; }

    /* ============ PRODUITS ============ */
    .grille-produits { display: grid; gap: 1.6rem; grid-template-columns: 1fr; }
    @media (min-width: 700px)  { .grille-produits { grid-template-columns: repeat(2, 1fr); } }
    @media (min-width: 1024px) { .grille-produits { grid-template-columns: repeat(3, 1fr); } }

    .carte-produit {
      background: var(--blanc);
      border: 1px solid var(--ligne);
      border-radius: var(--arrondi);
      padding: 1.8rem;
      display: flex; flex-direction: column;
      transition: transform .3s ease, box-shadow .3s ease, border-color .3s ease;
    }
    .carte-produit:hover {
      transform: translateY(-6px);
      box-shadow: var(--ombre-forte);
      border-color: var(--alu);
    }

    .carte-produit .icone {
      width: 60px; height: 60px; border-radius: 18px;
      display: grid; place-items: center;
      font-size: 1.4rem;
      margin-bottom: 1.3rem;
    }
    .icone-laterite  { background: var(--laterite-pale);  color: var(--laterite); }
    .icone-alu { background: var(--alu-pale); color: var(--alu); }

    .carte-produit h3 { font-weight: 700; font-size: 1.35rem; margin-bottom: .5rem; }
    .carte-produit > p { font-size: .95rem; flex: 1; }

    .exemples {
      margin-top: 1rem;
      font-size: .82rem; color: var(--texte-doux);
      background: var(--fond);
      border-radius: 12px;
      padding: .7rem .9rem;
    }
    .exemples strong { font-size: .78rem; text-transform: uppercase; letter-spacing: .05em; color: var(--alu); display: block; margin-bottom: .15rem; }

    .carte-produit .finitions { margin-top: 1rem; }
    .carte-produit .finitions span.legende { font-size: .76rem; font-weight: 600; color: var(--texte-doux); margin-right: .2rem; }

    .carte-produit-pied {
      margin-top: 1.4rem; padding-top: 1.2rem;
      border-top: 1px dashed var(--ligne);
      display: flex; align-items: flex-end; justify-content: space-between; gap: .8rem;
    }
    .prix { line-height: 1.25; }
    .prix small { display: block; font-size: .72rem; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: var(--texte-doux); }
    .prix strong { font-family: var(--f-display); font-weight: 800; font-size: 1.15rem; color: var(--encre); }
    .lien-commande {
      font-weight: 700; font-size: .92rem; color: var(--laterite);
      display: inline-flex; align-items: center; gap: .45rem;
      transition: gap .25s ease;
      white-space: nowrap;
    }
    .lien-commande:hover { gap: .8rem; }

    .note-catalogue {
      margin-top: 2.6rem;
      background: var(--blanc);
      border: 1px solid var(--ligne);
      border-radius: var(--arrondi);
      padding: 1.6rem 2rem;
      display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1.2rem;
      box-shadow: var(--ombre-douce);
    }
    .note-catalogue p { font-size: 1rem; }
    .note-catalogue p strong { color: var(--laterite); }

    /* ============ SERVICES ============ */
    .grille-services { display: grid; gap: 1.6rem; grid-template-columns: 1fr; }
    @media (min-width: 700px)  { .grille-services { grid-template-columns: repeat(2, 1fr); } }
    @media (min-width: 1100px) { .grille-services { grid-template-columns: repeat(4, 1fr); } }

    .carte-service {
      background: var(--blanc);
      border-radius: var(--arrondi);
      padding: 2rem 1.7rem;
      box-shadow: var(--ombre-douce);
      border: 1px solid transparent;
      transition: transform .3s ease, box-shadow .3s ease, border-color .3s ease;
    }
    .carte-service:hover { transform: translateY(-6px); box-shadow: var(--ombre-forte); border-color: var(--alu); }
    .carte-service .icone {
      width: 56px; height: 56px; border-radius: 18px;
      display: grid; place-items: center;
      font-size: 1.3rem; color: #fff;
      background: linear-gradient(135deg, var(--laterite), #f08a4b);
      box-shadow: 0 8px 18px rgba(224, 98, 46, .28);
      margin-bottom: 1.3rem;
    }
    .carte-service h3 { font-size: 1.25rem; font-weight: 700; margin-bottom: .55rem; }
    .carte-service p { font-size: .94rem; }
    .carte-service .mention {
      display: inline-block; margin-top: 1.1rem;
      font-size: .78rem; font-weight: 700;
      color: var(--alu);
      background: var(--alu-pale);
      padding: .35rem .9rem; border-radius: 50px;
    }

    /* ============ À PROPOS ============ */
    .apropos-grid { display: grid; gap: 3.5rem; grid-template-columns: 1fr; align-items: start; }
    @media (min-width: 1024px) { .apropos-grid { grid-template-columns: 1.05fr .95fr; } }

    .atout { display: flex; gap: 1.2rem; padding: 1.4rem 0; border-bottom: 1px solid var(--ligne); }
    .atout:first-child { padding-top: 0; }
    .atout .puce {
      width: 46px; height: 46px; border-radius: 16px; flex-shrink: 0;
      display: grid; place-items: center;
      background: var(--laterite-pale); color: var(--laterite);
      font-size: 1.05rem;
    }
    .atout h3 { font-size: 1.25rem; font-weight: 700; margin-bottom: .35rem; }
    .atout p { font-size: .96rem; }

    .bloc-engagement {
      margin-top: 2.2rem;
      background: linear-gradient(135deg, var(--alu-pale), var(--laterite-pale));
      border-radius: var(--arrondi);
      padding: 2rem;
    }
    .bloc-engagement h3 { font-size: 1.35rem; margin-bottom: .8rem; }
    .bloc-engagement blockquote { font-style: italic; font-size: 1rem; }
    .bloc-engagement .signature { display: flex; align-items: center; gap: .9rem; margin-top: 1.3rem; }
    .bloc-engagement .signature .logo-badge { width: 42px; height: 42px; font-size: 1.25rem; border-radius: 12px; }
    .bloc-engagement .signature strong { display: block; font-size: .95rem; }
    .bloc-engagement .signature span { font-size: .82rem; color: var(--texte-doux); }

    .carte-identite {
      background: var(--blanc);
      border: 1px solid var(--ligne);
      border-radius: var(--arrondi);
      padding: 1.9rem 2rem;
      box-shadow: var(--ombre-douce);
    }
    .carte-identite h4 {
      font-size: 1.1rem; font-weight: 700;
      margin-bottom: 1.1rem;
      display: flex; align-items: center; gap: .6rem;
    }
    .carte-identite h4 i { color: var(--laterite); }
    .ligne-identite {
      display: flex; justify-content: space-between; gap: 1rem;
      padding: .65rem 0; border-bottom: 1px dashed var(--ligne);
      font-size: .92rem;
    }
    .ligne-identite:last-child { border-bottom: none; }
    .ligne-identite span { color: var(--texte-doux); }
    .ligne-identite strong { text-align: right; }

    .nuancier {
      margin-top: 1.6rem;
      background: var(--blanc);
      border: 1px solid var(--ligne);
      border-radius: var(--arrondi);
      padding: 1.9rem 2rem;
      box-shadow: var(--ombre-douce);
    }
    .nuancier h4 { font-size: 1.1rem; font-weight: 700; margin-bottom: .4rem; display: flex; align-items: center; gap: .6rem; }
    .nuancier h4 i { color: var(--alu); }
    .nuancier p { font-size: .88rem; margin-bottom: 1.1rem; }
    .nuancier-grille { display: grid; grid-template-columns: repeat(3, 1fr); gap: .8rem; }
    @media (min-width: 560px) { .nuancier-grille { grid-template-columns: repeat(6, 1fr); } }
    .nuance { text-align: center; font-size: .74rem; font-weight: 600; color: var(--texte); }
    .nuance .echantillon {
      height: 44px; border-radius: 12px;
      border: 1px solid rgba(60, 40, 20, .12);
      margin-bottom: .4rem;
      transition: transform .2s ease;
    }
    .nuance:hover .echantillon { transform: translateY(-3px); }

    /* ============ TÉMOIGNAGES ============ */
    .grille-temoignages { display: grid; gap: 1.6rem; grid-template-columns: 1fr; }
    @media (min-width: 900px) { .grille-temoignages { grid-template-columns: repeat(3, 1fr); } }

    .carte-temoignage {
      background: var(--blanc);
      border-radius: var(--arrondi);
      padding: 2rem 1.8rem;
      box-shadow: var(--ombre-douce);
      display: flex; flex-direction: column;
      transition: transform .3s ease, box-shadow .3s ease;
    }
    .carte-temoignage:hover { transform: translateY(-5px); box-shadow: var(--ombre-forte); }
    .carte-temoignage .etoiles { color: #f2a341; font-size: .85rem; margin-bottom: 1rem; }
    .carte-temoignage blockquote { font-size: .98rem; flex: 1; margin-bottom: 1.5rem; }
    .temoignage-pied { display: flex; align-items: center; gap: .9rem; border-top: 1px solid var(--ligne); padding-top: 1.2rem; }
    .avatar {
      width: 46px; height: 46px; border-radius: 50%; flex-shrink: 0;
      display: grid; place-items: center;
      font-family: var(--f-display); font-weight: 800; font-size: 1.15rem;
      color: #fff;
      background: linear-gradient(135deg, var(--alu), #aeb9c2);
    }
    .avatar.av-2 { background: linear-gradient(135deg, var(--laterite), #f08a4b); }
    .avatar.av-3 { background: linear-gradient(135deg, var(--alu-fonce), #828d96); }
    .temoignage-pied strong { display: block; font-size: .95rem; }
    .temoignage-pied span { font-size: .8rem; color: var(--texte-doux); }
    .projet-ref { display: block; font-size: .74rem; color: var(--alu); font-weight: 600; margin-top: .15rem; }

    /* ============ CONTACT ============ */
    .contact-grid { display: grid; gap: 3.5rem; grid-template-columns: 1fr; }
    @media (min-width: 1024px) { .contact-grid { grid-template-columns: .95fr 1.05fr; } }

    .sous-titre { font-size: 1.45rem; font-weight: 700; margin-bottom: 1.5rem; }

    .coordonnee {
      display: flex; gap: 1.1rem; align-items: flex-start;
      padding: 1.1rem; border-radius: 16px;
      transition: background .25s ease;
    }
    .coordonnee:hover { background: var(--blanc); }
    .coordonnee .icone {
      width: 48px; height: 48px; border-radius: 16px; flex-shrink: 0;
      display: grid; place-items: center;
      color: var(--laterite); font-size: 1.05rem;
      background: var(--laterite-pale);
    }
    .coordonnee strong { display: block; margin-bottom: .1rem; }
    .coordonnee a { color: var(--texte); font-weight: 600; transition: color .2s ease; }
    .coordonnee a:hover { color: var(--laterite); }
    .coordonnee small { display: block; font-size: .8rem; margin-top: .15rem; color: var(--texte-doux); }

    .grille-magasins { display: grid; grid-template-columns: 1fr; gap: 1rem; margin-top: .5rem; }
    @media (min-width: 560px) { .grille-magasins { grid-template-columns: repeat(3, 1fr); } }
    .carte-magasin {
      background: var(--blanc);
      border: 1px solid var(--ligne);
      border-radius: 16px;
      padding: 1.2rem 1.3rem;
      transition: transform .25s ease, border-color .25s ease, box-shadow .25s ease;
    }
    .carte-magasin:hover { transform: translateY(-4px); border-color: var(--alu); box-shadow: var(--ombre-forte); }
    .carte-magasin i { color: var(--laterite); font-size: 1.05rem; }
    .carte-magasin strong { display: block; margin: .55rem 0 .05rem; font-size: .98rem; }
    .carte-magasin span { font-size: .78rem; color: var(--texte-doux); }

    .carte-localisation {
      margin-top: .5rem;
      border-radius: var(--arrondi);
      overflow: hidden;
      background: linear-gradient(135deg, var(--alu-pale), var(--laterite-pale));
      height: 220px;
      display: grid; place-items: center; text-align: center;
    }
    .carte-localisation i { font-size: 2.4rem; color: var(--laterite); margin-bottom: .5rem; }
    .carte-localisation strong { display: block; }
    .carte-localisation span { font-size: .85rem; color: var(--texte); }

    /* ---- Formulaire ---- */
    .panneau-formulaire {
      background: var(--blanc);
      border: 1px solid var(--ligne);
      border-radius: 24px;
      padding: 2.2rem;
      box-shadow: var(--ombre-forte);
    }

    .champ { margin-bottom: 1.25rem; }
    .deux-colonnes { display: grid; grid-template-columns: 1fr; gap: 1.25rem 1.2rem; margin-bottom: 1.25rem; }
    @media (min-width: 600px) { .deux-colonnes { grid-template-columns: 1fr 1fr; } }
    .deux-colonnes .champ { margin-bottom: 0; }

    label { display: block; font-weight: 600; font-size: .9rem; color: var(--encre); margin-bottom: .4rem; }
    input[type="text"], input[type="tel"], input[type="email"], select, textarea {
      width: 100%;
      font-family: var(--f-body); font-size: .96rem; color: var(--encre);
      background: var(--fond);
      border: 1.5px solid var(--ligne);
      border-radius: 14px;
      padding: .85rem 1rem;
      transition: border-color .2s ease, box-shadow .2s ease, background .2s ease;
    }
    textarea { resize: vertical; min-height: 130px; }
    input:focus, select:focus, textarea:focus {
      outline: none; background: #fff;
      border-color: var(--laterite);
      box-shadow: 0 0 0 4px rgba(224, 98, 46, .12);
    }
    .erreur-champ { display: none; font-size: .79rem; color: #cf4225; margin-top: .35rem; font-weight: 600; }
    .invalide { border-color: #cf4225 !important; }

    .consentement { display: flex; gap: .7rem; align-items: flex-start; font-size: .85rem; margin-bottom: 1.5rem; }
    .consentement input { width: 18px; height: 18px; margin-top: .15rem; accent-color: var(--laterite); flex-shrink: 0; }
    .consentement a { color: var(--laterite); text-decoration: underline; }

    .btn-envoyer { width: 100%; justify-content: center; border: none; font-size: 1.05rem; }
    .btn-envoyer:disabled { opacity: .65; cursor: wait; transform: none; }

    .message-form { display: none; margin-top: 1.2rem; padding: 1rem 1.2rem; border-radius: 14px; font-size: .9rem; }
    .message-form.visible { display: block; }
    .message-succes { background: #e9f8ef; border: 1px solid #b7e6c8; color: #1d7a44; }
    .message-erreur { background: #fdebe5; border: 1px solid #f3c4b3; color: #b03a1d; }

    /* ============ FOOTER ============ */
    footer {
      background: var(--encre);
      color: #d9cbbd;
      padding: 4.5rem 0 2rem;
      border-radius: 36px 36px 0 0;
      margin-top: 1rem;
    }

    .footer-grid { display: grid; gap: 2.8rem; grid-template-columns: 1fr; }
    @media (min-width: 700px)  { .footer-grid { grid-template-columns: 1fr 1fr; } }
    @media (min-width: 1024px) { .footer-grid { grid-template-columns: 1.3fr 1fr 1fr 1.2fr; } }

    .footer-grid h3 { color: #fff; font-size: 1.12rem; font-weight: 700; margin-bottom: 1.2rem; }
    .footer-grid p, .footer-grid li, .footer-grid a { font-size: .92rem; color: #cbb9a6; }
    .footer-grid li { margin-bottom: .6rem; }
    .footer-grid a { transition: color .2s ease; }
    .footer-grid a:hover { color: #f5a878; }

    .reseaux { display: flex; gap: .8rem; margin-top: 1.4rem; }
    .reseaux a {
      width: 42px; height: 42px; border-radius: 14px;
      display: grid; place-items: center;
      background: rgba(255, 255, 255, .08);
      color: #e8dccd; font-size: 1rem;
      transition: background .25s ease, color .25s ease, transform .25s ease;
    }
    .reseaux a:hover { background: var(--laterite); color: #fff; transform: translateY(-3px); }

    .footer-contact li { display: flex; gap: .8rem; align-items: flex-start; margin-bottom: 1rem; }
    .footer-contact i { color: #f08a4b; margin-top: .25rem; }
    .footer-contact small { display: block; font-size: .76rem; color: #9d8a76; }

    .footer-bas {
      margin-top: 3.2rem; padding-top: 1.8rem;
      border-top: 1px solid rgba(255, 255, 255, .12);
      display: flex; flex-direction: column; gap: 1rem;
      align-items: center; justify-content: space-between;
      font-size: .82rem; color: #9d8a76;
      text-align: center;
    }
    @media (min-width: 900px) { .footer-bas { flex-direction: row; text-align: left; } }
    .footer-bas a { color: #9d8a76; margin-left: 1.2rem; }
    .footer-bas a:first-child { margin-left: 0; }
    .footer-bas a:hover { color: #f5a878; }

    /* ============ ÉLÉMENTS FLOTTANTS ============ */
    .btn-whatsapp {
      position: fixed; bottom: 24px; right: 24px; z-index: 70;
      width: 60px; height: 60px; border-radius: 50%;
      display: grid; place-items: center;
      background: var(--whatsapp); color: #fff; font-size: 1.7rem;
      box-shadow: 0 12px 28px rgba(37, 211, 102, .4);
      transition: transform .25s ease;
    }
    .btn-whatsapp:hover { transform: scale(1.1); }

    .btn-haut {
      position: fixed; bottom: 98px; right: 32px; z-index: 69;
      width: 44px; height: 44px; border-radius: 14px;
      border: 1px solid var(--ligne);
      background: var(--blanc); color: var(--encre);
      box-shadow: var(--ombre-douce);
      display: grid; place-items: center; font-size: .95rem;
      opacity: 0; visibility: hidden; transform: translateY(12px);
      transition: all .3s ease;
    }
    .btn-haut.visible { opacity: 1; visibility: visible; transform: translateY(0); }
    .btn-haut:hover { color: var(--laterite); border-color: var(--laterite); }

    .barre-progression {
      position: fixed; top: 0; left: 0; z-index: 80;
      height: 3px; width: 0;
      background: linear-gradient(90deg, var(--alu), var(--laterite));
    }

    /* ---- Apparition au défilement ---- */
    .reveler { opacity: 0; transform: translateY(22px); transition: opacity .6s ease, transform .6s ease; }
    .reveler.visible { opacity: 1; transform: translateY(0); }

    /* ---- Accessibilité ---- */
    @media (prefers-reduced-motion: reduce) {
      html { scroll-behavior: auto; }
      *, *::before, *::after { animation: none !important; transition: none !important; }
      .reveler { opacity: 1; transform: none; }
    }
    a:focus-visible, button:focus-visible, input:focus-visible, select:focus-visible, textarea:focus-visible {
      outline: 2.5px solid var(--laterite); outline-offset: 2px;
    }
  </style>
</head>

<body>
  <!-- Barre de progression -->
  <div class="barre-progression" id="barreProgression"></div>

  <!-- Bouton retour en haut -->
  <button class="btn-haut" id="btnHaut" aria-label="Retour en haut">
    <i class="fas fa-chevron-up"></i>
  </button>

  <!-- Bouton WhatsApp flottant -->
  <a href="https://wa.me/224622495525" class="btn-whatsapp" target="_blank" rel="noopener noreferrer" aria-label="Contactez-nous sur WhatsApp">
    <i class="fab fa-whatsapp"></i>
  </a>

  <!-- ============ HEADER ============ -->
  <header id="enTete">
    <div class="container header-inner">
      <a href="#accueil" class="logo">
        <div class="logo-badge" aria-hidden="true">M</div>
        <div>
          <h1>BAH - MAROUF</h1>
          <p>Matériaux de construction</p>
        </div>
      </a>

      <!-- Navigation bureau -->
      <nav class="nav-desktop" aria-label="Navigation principale">
        <a href="#accueil">Accueil</a>
        <a href="#produits">Produits</a>
        <a href="#services">Services</a>
        <a href="#apropos">À Propos</a>
        <a href="#contact">Contact</a>
        <a href="admin/login.php"><i class="fas fa-user-circle"></i>&nbsp;Connexion</a>
      </nav>

      <div style="display:flex; align-items:center; gap:.8rem;">
        <a href="tel:+224622495525" class="btn-tel">
          <i class="fas fa-phone"></i> 622 49 55 25
        </a>
        <button id="menu-toggle" aria-expanded="false" aria-controls="menu-mobile" aria-label="Menu mobile">
          <i class="fas fa-bars"></i>
        </button>
      </div>
    </div>
  </header>

  <!-- ============ MENU MOBILE ============ -->
  <div id="menu-mobile" aria-hidden="true">
    <a href="#accueil"><i class="fas fa-home fa-fw"></i>Accueil</a>
    <a href="#produits"><i class="fas fa-boxes fa-fw"></i>Produits</a>
    <a href="#services"><i class="fas fa-cogs fa-fw"></i>Services</a>
    <a href="#apropos"><i class="fas fa-info-circle fa-fw"></i>À Propos</a>
    <a href="#contact"><i class="fas fa-envelope fa-fw"></i>Contact</a>
    <a href="admin/login.php"><i class="fas fa-user-circle fa-fw"></i>Connexion</a>
    <a href="tel:+224622495525" class="btn-tel-mobile"><i class="fas fa-phone"></i>&nbsp;Appeler : 622 49 55 25</a>
  </div>

  <!-- ============ HERO ============ -->
  <section id="accueil" class="hero">
    <div class="container hero-grid">
      <div>
        <span class="etiquette"><i class="fas fa-sun"></i>Sonfonia T7 · Conakry · Guinée</span>

        <h2>
          Les matériaux solides<br>
          pour <span class="accent">vos chantiers
            <svg viewBox="0 0 200 12" preserveAspectRatio="none" aria-hidden="true">
              <path d="M3 9 C 50 2, 150 2, 197 8" stroke="#e0622e" stroke-width="5" fill="none" stroke-linecap="round" opacity=".45"/>
            </svg>
          </span>
        </h2>

        <p class="hero-texte">
          <strong>BAH - MAROUF</strong>, vendeur de matériaux de construction à Sonfonia T7 :
          tubes carrés, rectangulaires et ronds, cornières, fers plats, IPN, fer à U, fer à béton,
          tôles noires et galvanisées, ciment, fil d'attache, pointes, pelles, brouettes,
          contreplaqué, Isorel et bien plus encore.
        </p>

        <div class="hero-actions">
          <a href="#produits" class="btn btn-chaleur">
            <i class="fas fa-boxes"></i> Découvrir nos produits
          </a>
          <a href="#contact" class="btn btn-doux">
            <i class="fas fa-file-invoice-dollar"></i> Demander un devis
          </a>
        </div>

        <div class="hero-points">
          <div class="point">
            <i class="fas fa-warehouse"></i>
            <strong>Large choix</strong>
            <span>Fer, tôles, ciment & divers</span>
          </div>
          <div class="point">
            <i class="fas fa-handshake"></i>
            <strong>Bons conseils</strong>
            <span>Pour bien choisir</span>
          </div>
          <div class="point">
            <i class="fas fa-tag"></i>
            <strong>Prix justes</strong>
            <span>Devis sur demande</span>
          </div>
        </div>
      </div>

      <!-- Visuel : fenêtre coulissante ensoleillée -->
      <div class="hero-visuel">
        <div class="scene">
          <svg viewBox="0 0 360 320" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Illustration d'une fenêtre ensoleillée">
            <defs>
              <linearGradient id="ciel" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="#fde6c4"/><stop offset="1" stop-color="#fbd1a8"/>
              </linearGradient>
              <!-- Aluminium brossé : gris froids avec reflet clair -->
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
            <circle cx="285" cy="58" r="48" fill="#f5b860" opacity=".25"/>
            <!-- fenêtre -->
            <g>
              <rect x="38" y="34" width="284" height="252" rx="10" fill="url(#cadre)"/>
              <!-- stries de brossage du métal -->
              <g stroke="#ffffff" stroke-width="1" opacity=".45">
                <line x1="48" y1="38" x2="48" y2="282"/><line x1="318" y1="40" x2="318" y2="280"/>
                <line x1="42" y1="44" x2="316" y2="44"/><line x1="44" y1="278" x2="318" y2="278"/>
              </g>
              <g stroke="#6b7681" stroke-width=".8" opacity=".35">
                <line x1="44" y1="40" x2="44" y2="280"/><line x1="314" y1="42" x2="314" y2="282"/>
              </g>
              <rect x="52" y="48" width="256" height="224" rx="4" fill="url(#ciel)"/>
              <!-- montant central (2 rails) -->
              <rect x="171" y="48" width="18" height="224" fill="url(#montant)"/>
              <line x1="180" y1="48" x2="180" y2="272" stroke="#7e8b96" stroke-width="1" opacity=".5"/>
              <!-- poignée en métal foncé -->
              <rect x="159" y="144" width="8" height="34" rx="4" fill="#4a545d"/>
              <rect x="161" y="146" width="2" height="30" rx="1" fill="#8d99a3"/>
              <!-- collines -->
              <path d="M52 236 Q 110 196 170 226 T 308 222 V272 H52 Z" fill="#e88b4f" opacity=".55"/>
              <path d="M52 252 Q 130 222 200 246 T 308 244 V272 H52 Z" fill="#d96c34" opacity=".6"/>
              <!-- oiseaux -->
              <path d="M96 92 q6 -7 12 0 M104 84 q5 -6 10 0" stroke="#c2703d" stroke-width="2.4" fill="none" stroke-linecap="round"/>
            </g>
            <!-- moustiquaire suggérée -->
            <g stroke="#8f99a3" stroke-width=".7" opacity=".4">
              <line x1="196" y1="48" x2="196" y2="272"/><line x1="216" y1="48" x2="216" y2="272"/>
              <line x1="236" y1="48" x2="236" y2="272"/><line x1="256" y1="48" x2="256" y2="272"/>
              <line x1="276" y1="48" x2="276" y2="272"/><line x1="296" y1="48" x2="296" y2="272"/>
              <line x1="188" y1="72" x2="308" y2="72"/><line x1="188" y1="96" x2="308" y2="96"/>
              <line x1="188" y1="120" x2="308" y2="120"/><line x1="188" y1="144" x2="308" y2="144"/>
              <line x1="188" y1="168" x2="308" y2="168"/><line x1="188" y1="192" x2="308" y2="192"/>
            </g>
            <!-- appui en aluminium -->
            <rect x="24" y="286" width="312" height="14" rx="7" fill="url(#appui)"/>
            <line x1="32" y1="290" x2="328" y2="290" stroke="#ffffff" stroke-width="1" opacity=".6"/>
          </svg>

          <div class="carte-flottante carte-tel">
            <div class="rond"><i class="fas fa-phone-alt"></i></div>
            <div>
              <small>Appelez-nous</small>
              <a href="tel:+224622495525" style="display:block">+224 622 49 55 25</a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- ============ PRODUITS ============ -->
  <section id="produits" class="section">
    <div class="container">
      <div class="entete-section entete-centree reveler">
        <span class="etiquette"><i class="fas fa-boxes"></i>Notre catalogue</span>
        <h2 class="titre-section">Tout pour vos constructions</h2>
        <p class="intro">Fer, tôles, ciment, outillage et accessoires : l'essentiel du chantier, au même endroit à Sonfonia T7.</p>
      </div>

      <div class="grille-produits">
        <!-- Tubes -->
        <article class="carte-produit reveler">
          <div class="icone icone-laterite"><i class="fas fa-border-all"></i></div>
          <h3>Tubes Carrés, Rectangulaires & Ronds</h3>
          <p>Tubes métalliques carrés, rectangulaires et ronds pour charpentes, portails, grilles, clôtures et structures.</p>
          <div class="exemples">
            <strong>Exemples en stock</strong>
            Tube carré · Tube rectangulaire · Tube rond
          </div>
          <div class="carte-produit-pied">
            <div class="prix"><small>Tarif</small><strong>Sur demande</strong></div>
            <a href="#contact" class="lien-commande">Commander <i class="fas fa-arrow-right"></i></a>
          </div>
        </article>

        <!-- Profilés -->
        <article class="carte-produit reveler">
          <div class="icone icone-alu"><i class="fas fa-ruler-combined"></i></div>
          <h3>Cornières, Fers Plats, IPN & Fer à U</h3>
          <p>Profilés acier pour la menuiserie métallique, les poutres, les renforts et les ouvrages de soudure.</p>
          <div class="exemples">
            <strong>Exemples en stock</strong>
            Cornière · Fer plat · IPN · Fer à U · Baguettes
          </div>
          <div class="carte-produit-pied">
            <div class="prix"><small>Tarif</small><strong>Sur demande</strong></div>
            <a href="#contact" class="lien-commande">Commander <i class="fas fa-arrow-right"></i></a>
          </div>
        </article>

        <!-- Fer à béton -->
        <article class="carte-produit reveler">
          <div class="icone icone-laterite"><i class="fas fa-grip-lines"></i></div>
          <h3>Fer à Béton & Fil d'Attache</h3>
          <p>Fer à béton pour fondations, poteaux et dalles, avec le fil d'attache et les pointes qui vont avec.</p>
          <div class="exemples">
            <strong>Exemples en stock</strong>
            Fer à béton · Fil d'attache · Pointes
          </div>
          <div class="carte-produit-pied">
            <div class="prix"><small>Tarif</small><strong>Sur demande</strong></div>
            <a href="#contact" class="lien-commande">Commander <i class="fas fa-arrow-right"></i></a>
          </div>
        </article>

        <!-- Tôles -->
        <article class="carte-produit reveler">
          <div class="icone icone-alu"><i class="fas fa-layer-group"></i></div>
          <h3>Tôles Noires & Galvanisées</h3>
          <p>Tôles noires et galvanisées pour la toiture, le bardage, la chaudronnerie et la fabrication.</p>
          <div class="exemples">
            <strong>Exemples en stock</strong>
            Tôle noire · Tôle galvanisée
          </div>
          <div class="carte-produit-pied">
            <div class="prix"><small>Tarif</small><strong>Sur demande</strong></div>
            <a href="#contact" class="lien-commande">Commander <i class="fas fa-arrow-right"></i></a>
          </div>
        </article>

        <!-- Ciment -->
        <article class="carte-produit reveler">
          <div class="icone icone-laterite"><i class="fas fa-cubes"></i></div>
          <h3>Ciment</h3>
          <p>Ciment pour vos travaux de maçonnerie, de dallage et de fondation, du petit chantier au gros œuvre.</p>
          <div class="exemples">
            <strong>Disponible</strong>
            Ciment en sacs
          </div>
          <div class="carte-produit-pied">
            <div class="prix"><small>Tarif</small><strong>Sur demande</strong></div>
            <a href="#contact" class="lien-commande">Commander <i class="fas fa-arrow-right"></i></a>
          </div>
        </article>

        <!-- Outillage & divers -->
        <article class="carte-produit reveler">
          <div class="icone icone-alu"><i class="fas fa-toolbox"></i></div>
          <h3>Outillage, Bois & Divers</h3>
          <p>Pelles, brouettes, contreplaqué, Isorel et de nombreux articles divers pour équiper votre chantier.</p>
          <div class="exemples">
            <strong>Exemples en stock</strong>
            Pelle · Brouette · Contreplaqué · Isorel
          </div>
          <div class="carte-produit-pied">
            <div class="prix"><small>Tarif</small><strong>Sur demande</strong></div>
            <a href="#contact" class="lien-commande">Commander <i class="fas fa-arrow-right"></i></a>
          </div>
        </article>
      </div>

      <div class="note-catalogue reveler">
        <p><strong>Vous ne trouvez pas un article ?</strong> Appelez-nous ou passez au magasin à Sonfonia T7 : dites-nous ce qu'il vous faut, on vous prépare tout.</p>
        <a href="#contact" class="btn btn-chaleur">
          <i class="fas fa-list-alt"></i> Demander un devis
        </a>
      </div>
    </div>
  </section>

  <!-- ============ SERVICES ============ -->
  <section id="services" class="section section-sable">
    <div class="container">
      <div class="entete-section entete-centree reveler">
        <span class="etiquette"><i class="fas fa-hands-helping"></i>À votre service</span>
        <h2 class="titre-section">Du devis à l'enlèvement, on vous accompagne</h2>
        <p class="intro">Particuliers, maçons, soudeurs et entrepreneurs : nous vous aidons à trouver les bons matériaux au bon prix.</p>
      </div>

      <div class="grille-services">
        <div class="carte-service reveler">
          <div class="icone"><i class="fas fa-warehouse"></i></div>
          <h3>Large Choix</h3>
          <p>Fer, tôles, profilés, ciment et outillage disponibles au magasin de Sonfonia T7.</p>
          <span class="mention">Tout au même endroit</span>
        </div>

        <div class="carte-service reveler">
          <div class="icone"><i class="fas fa-calculator"></i></div>
          <h3>Devis Personnalisés</h3>
          <p>Envoyez-nous votre liste de matériaux : nous vous établissons un devis clair et rapide.</p>
          <span class="mention">Gratuit</span>
        </div>

        <div class="carte-service reveler">
          <div class="icone"><i class="fas fa-file-invoice"></i></div>
          <h3>Facture à Chaque Achat</h3>
          <p>Chaque vente est enregistrée et facturée, pour un suivi clair de vos achats et de vos paiements.</p>
          <span class="mention">Suivi des comptes</span>
        </div>

        <div class="carte-service reveler">
          <div class="icone"><i class="fas fa-headset"></i></div>
          <h3>Conseil</h3>
          <p>Nous vous aidons à choisir les sections, épaisseurs et quantités adaptées à votre ouvrage.</p>
          <span class="mention">Par téléphone ou au magasin</span>
        </div>
      </div>
    </div>
  </section>

  <!-- ============ À PROPOS ============ -->
  <section id="apropos" class="section">
    <div class="container">
      <div class="entete-section reveler">
        <span class="etiquette"><i class="fas fa-heart"></i>Notre différence</span>
        <h2 class="titre-section">Pourquoi choisir BAH - MAROUF&nbsp;?</h2>
      </div>

      <div class="apropos-grid">
        <div>
          <div class="atout reveler">
            <div class="puce"><i class="fas fa-certificate"></i></div>
            <div>
              <h3>Des matériaux de qualité</h3>
              <p>Fer, tôles et profilés sélectionnés pour la solidité et la durabilité de vos ouvrages.</p>
            </div>
          </div>
          <div class="atout reveler">
            <div class="puce"><i class="fas fa-tags"></i></div>
            <div>
              <h3>Des prix justes</h3>
              <p>Des tarifs clairs et compétitifs, avec un devis gratuit pour vos commandes.</p>
            </div>
          </div>
          <div class="atout reveler">
            <div class="puce"><i class="fas fa-user-check"></i></div>
            <div>
              <h3>Un accueil à votre écoute</h3>
              <p>Une équipe disponible au magasin et au téléphone pour répondre à vos questions.</p>
            </div>
          </div>

          <div class="bloc-engagement reveler">
            <h3><i class="fas fa-quote-left" style="color:var(--laterite); margin-right:.5rem;"></i>Notre engagement</h3>
            <blockquote>« Chez BAH - MAROUF, nous voulons que chaque client reparte avec les bons matériaux, au bon prix, pour bâtir solide. »</blockquote>
            <div class="signature">
              <div class="logo-badge" aria-hidden="true">M</div>
              <div>
                <strong>Le Gérant</strong>
                <span>BAH - MAROUF</span>
              </div>
            </div>
          </div>
        </div>

        <div>
          <div class="carte-identite reveler">
            <h4><i class="fas fa-id-card"></i>Fiche d'identité</h4>
            <div class="ligne-identite"><span>Activité</span><strong>Vente de matériaux de construction</strong></div>
            <div class="ligne-identite"><span>Produits</span><strong>Fer, tôles, ciment & divers</strong></div>
            <div class="ligne-identite"><span>Implantation</span><strong>Sonfonia T7, Conakry</strong></div>
            <div class="ligne-identite"><span>Pays</span><strong>République de Guinée</strong></div>
            <div class="ligne-identite"><span>Téléphone</span><strong>(+224) 622 49 55 25</strong></div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- ============ CONTACT ============ -->
  <section id="contact" class="section section-sable">
    <div class="container">
      <div class="entete-section entete-centree reveler">
        <span class="etiquette"><i class="fas fa-envelope-open-text"></i>Parlons de votre projet</span>
        <h2 class="titre-section">Contactez-nous, on vous répond vite</h2>
        <p class="intro">Obtenez un devis gratuit ou passez commande : appelez-nous, écrivez-nous sur WhatsApp ou passez au magasin.</p>
      </div>

      <div class="contact-grid">
        <div>
          <h3 class="sous-titre reveler">Nos coordonnées</h3>

          <div class="reveler">
            <div class="coordonnee">
              <div class="icone"><i class="fas fa-map-marker-alt"></i></div>
              <div>
                <strong>Adresse</strong>
                <p>A Sonfonia T7 - Conakry</p>
                <small>République de Guinée</small>
              </div>
            </div>

            <div class="coordonnee">
              <div class="icone"><i class="fas fa-phone-alt"></i></div>
              <div>
                <strong>Téléphones</strong>
                <a href="tel:+224622495525" style="display:block">+224 622 49 55 25</a>
                <a href="tel:+224664866303" style="display:block">+224 664 86 63 03</a>
                <a href="tel:+224655771515" style="display:block">+224 655 77 15 15</a>
                <a href="tel:+224662770707" style="display:block">+224 662 77 07 07</a>
              </div>
            </div>

            <div class="coordonnee">
              <div class="icone"><i class="fab fa-whatsapp"></i></div>
              <div>
                <strong>WhatsApp</strong>
                <a href="https://wa.me/224622495525" target="_blank" rel="noopener noreferrer">+224 622 49 55 25</a>
                <small>Envoyez-nous votre liste de matériaux</small>
              </div>
            </div>
          </div>

          <h3 class="sous-titre reveler" style="margin-top:2.4rem;">Localisation</h3>
          <div class="carte-localisation reveler">
            <div>
              <i class="fas fa-map-marked-alt"></i>
              <strong>Sonfonia T7, Conakry, Guinée</strong>
              <span>BAH - MAROUF</span>
            </div>
          </div>
        </div>

        <div>
          <div class="panneau-formulaire reveler">
            <h3 class="sous-titre">Envoyez-nous un message</h3>
            <form id="formulaire-contact" novalidate>
              <div class="deux-colonnes">
                <div class="champ">
                  <label for="name">Nom complet *</label>
                  <input type="text" id="name" name="name" required placeholder="Votre nom et prénom" aria-required="true" />
                  <div class="erreur-champ" id="name-error">Veuillez entrer votre nom</div>
                </div>
                <div class="champ">
                  <label for="phone">Téléphone *</label>
                  <input type="tel" id="phone" name="phone" required placeholder="Votre numéro de téléphone" aria-required="true" />
                  <div class="erreur-champ" id="phone-error">Veuillez entrer un numéro valide</div>
                </div>
              </div>

              <div class="champ">
                <label for="subject">Sujet *</label>
                <select id="subject" name="subject" required aria-required="true">
                  <option value="" disabled selected>Sélectionnez un sujet</option>
                  <option value="Demande de devis">Demande de devis</option>
                  <option value="Commande de produits">Commande de produits</option>
                  <option value="Information produit">Information produit</option>
                  <option value="Autre demande">Autre demande</option>
                </select>
                <div class="erreur-champ" id="subject-error">Veuillez sélectionner un sujet</div>
              </div>

              <div class="champ">
                <label for="message">Message *</label>
                <textarea id="message" name="message" rows="5" required placeholder="Décrivez votre besoin : articles, dimensions, quantités..." aria-required="true"></textarea>
                <div class="erreur-champ" id="message-error">Veuillez entrer votre message</div>
              </div>

              <button type="submit" class="btn btn-chaleur btn-envoyer" id="btn-envoyer">
                <span id="texte-envoi"><i class="fab fa-whatsapp"></i> Envoyer par WhatsApp</span>
                <span id="chargement-envoi" style="display:none;"><i class="fas fa-spinner fa-spin"></i> Ouverture de WhatsApp...</span>
              </button>

              <div id="form-succes" class="message-form message-succes" role="status">
                <i class="fas fa-check-circle"></i> <strong style="color:inherit;">WhatsApp s'est ouvert avec votre message.</strong><br>
                Il ne vous reste plus qu'à appuyer sur « Envoyer ».
              </div>
              <div id="form-erreur" class="message-form message-erreur" role="alert">
                <i class="fas fa-exclamation-circle"></i> <strong style="color:inherit;">Une erreur est survenue.</strong><br>
                Veuillez réessayer ou nous appeler au 622 49 55 25.
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- ============ FOOTER ============ -->
  <footer>
    <div class="container">
      <div class="footer-grid">
        <div>
          <div class="logo" style="margin-bottom:1.3rem;">
            <div class="logo-badge" aria-hidden="true">M</div>
            <div>
              <h3 style="color:#fff; margin:0;">BAH - MAROUF</h3>
              <p style="font-size:.7rem; font-weight:600; letter-spacing:.08em; text-transform:uppercase; color:#9d8a76;">Matériaux de construction</p>
            </div>
          </div>
          <p>Vendeur de matériaux de construction à Sonfonia T7, Conakry : tubes, profilés, fer à béton, tôles, ciment, outillage et divers.</p>
          <div class="reseaux">
            <a href="https://wa.me/224622495525" aria-label="WhatsApp" target="_blank" rel="noopener noreferrer"><i class="fab fa-whatsapp"></i></a>
            <a href="tel:+224622495525" aria-label="Téléphone"><i class="fas fa-phone"></i></a>
          </div>
        </div>

        <div>
          <h3>Navigation</h3>
          <ul>
            <li><a href="#accueil">Accueil</a></li>
            <li><a href="#produits">Produits</a></li>
            <li><a href="#services">Services</a></li>
            <li><a href="#apropos">À Propos</a></li>
            <li><a href="#contact">Contact</a></li>
            <li><a href="admin/login.php">Connexion</a></li>
          </ul>
        </div>

        <div>
          <h3>Produits</h3>
          <ul>
            <li><a href="#produits">Tubes carrés, rectangulaires & ronds</a></li>
            <li><a href="#produits">Cornières, fers plats, IPN & fer à U</a></li>
            <li><a href="#produits">Fer à béton & fil d'attache</a></li>
            <li><a href="#produits">Tôles noires & galvanisées</a></li>
            <li><a href="#produits">Ciment</a></li>
            <li><a href="#produits">Outillage, bois & divers</a></li>
          </ul>
        </div>

        <div>
          <h3>Contact rapide</h3>
          <ul class="footer-contact">
            <li>
              <i class="fas fa-map-marker-alt"></i>
              <span>A Sonfonia T7 - Conakry, Guinée</span>
            </li>
            <li>
              <i class="fas fa-phone-alt"></i>
              <div>
                <a href="tel:+224622495525" style="display:block">+224 622 49 55 25</a>
                <a href="tel:+224664866303" style="display:block">+224 664 86 63 03</a>
                <small>Appel / WhatsApp</small>
              </div>
            </li>
            <li>
              <i class="fas fa-phone-alt"></i>
              <div>
                <a href="tel:+224655771515" style="display:block">+224 655 77 15 15</a>
                <a href="tel:+224662770707" style="display:block">+224 662 77 07 07</a>
              </div>
            </li>
          </ul>
          <a href="#contact" class="btn btn-chaleur" style="margin-top:.8rem; padding:.75rem 1.4rem; font-size:.92rem;">
            <i class="fas fa-file-invoice-dollar"></i> Demander un devis
          </a>
        </div>
      </div>

      <div class="footer-bas">
        <p>
          &copy; <span id="annee-courante">2026</span> BAH - MAROUF. Tous droits réservés.
          <span>| Vendeur de matériaux de construction à Sonfonia T7, Conakry, Guinée</span>
        </p>
      </div>
      <p style="text-align:center; font-size:.78rem; color:#9d8a76; margin-top:1.2rem;">
        NB : Les marchandises vendues ne sont ni reprises, ni échangées.
      </p>
    </div>
  </footer>

  <script>
    // ===== Année courante =====
    document.getElementById('annee-courante').textContent = new Date().getFullYear();

    // ===== Menu déroulant Magasins (bureau) - Version corrigée =====
    const menuMagasins = document.getElementById('menuMagasins');
    const boutonMagasins = document.getElementById('boutonMagasins');
    let timeoutMenu = null;

    if (menuMagasins && boutonMagasins) {
      const ouvrirMenu = () => {
        if (timeoutMenu) {
          clearTimeout(timeoutMenu);
          timeoutMenu = null;
        }
        menuMagasins.classList.add('ouvert');
        boutonMagasins.setAttribute('aria-expanded', 'true');
      };

      const fermerMenu = () => {
        // Petit délai pour permettre à la souris d'atteindre le menu déroulant
        timeoutMenu = setTimeout(() => {
          // Vérifier si la souris est sur le menu ou le bouton
          if (!menuMagasins.matches(':hover') && !boutonMagasins.matches(':hover')) {
            menuMagasins.classList.remove('ouvert');
            boutonMagasins.setAttribute('aria-expanded', 'false');
          }
          timeoutMenu = null;
        }, 200); // Délai de 200ms
      };

      // Clic sur le bouton
      boutonMagasins.addEventListener('click', (e) => {
        e.stopPropagation();
        if (menuMagasins.classList.contains('ouvert')) {
          fermerMenu();
        } else {
          ouvrirMenu();
        }
      });

      // Survol du bouton
      boutonMagasins.addEventListener('mouseenter', () => {
        if (window.innerWidth >= 1024) {
          ouvrirMenu();
        }
      });

      // Survol du menu lui-même (empêche la fermeture)
      menuMagasins.addEventListener('mouseenter', () => {
        if (timeoutMenu) {
          clearTimeout(timeoutMenu);
          timeoutMenu = null;
        }
      });

      // Quand la souris quitte le menu
      menuMagasins.addEventListener('mouseleave', (e) => {
        if (window.innerWidth >= 1024) {
          // Vérifier si on va vers le bouton
          const target = e.relatedTarget;
          if (target && (menuMagasins.contains(target) || boutonMagasins.contains(target))) {
            return;
          }
          fermerMenu();
        }
      });

      // Fermer avec Echap
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          fermerMenu();
        }
      });

      // Fermer si on clique ailleurs
      document.addEventListener('click', (e) => {
        if (!menuMagasins.contains(e.target)) {
          fermerMenu();
        }
      });
    }

    // ===== Menu mobile =====
    const menuMobile = document.getElementById('menu-mobile');
    const menuToggle = document.getElementById('menu-toggle');
    const toggleMagasinsMobile = document.getElementById('toggleMagasinsMobile');
    const sousMenuMagasins = document.getElementById('sousMenuMagasins');
    const chevronMagasinsMobile = document.getElementById('chevronMagasinsMobile');

    const fermerMenuMobile = () => {
      menuMobile.classList.remove('ouvert');
      menuMobile.setAttribute('aria-hidden', 'true');
      menuToggle.setAttribute('aria-expanded', 'false');
      menuToggle.innerHTML = '<i class="fas fa-bars"></i>';
      document.body.style.overflow = '';
    };

    if (menuToggle && menuMobile) {
      menuToggle.addEventListener('click', () => {
        const ouvert = menuMobile.classList.toggle('ouvert');
        menuMobile.setAttribute('aria-hidden', String(!ouvert));
        menuToggle.setAttribute('aria-expanded', String(ouvert));
        menuToggle.innerHTML = ouvert ? '<i class="fas fa-times"></i>' : '<i class="fas fa-bars"></i>';
        document.body.style.overflow = ouvert ? 'hidden' : '';
      });

      menuMobile.addEventListener('click', (e) => {
        const lien = e.target.closest('a');
        if (lien && lien.getAttribute('href') && lien.getAttribute('href').startsWith('#')) {
          fermerMenuMobile();
        }
      });
    }

    if (toggleMagasinsMobile && sousMenuMagasins) {
      toggleMagasinsMobile.addEventListener('click', () => {
        const ouvert = sousMenuMagasins.classList.toggle('ouvert');
        toggleMagasinsMobile.setAttribute('aria-expanded', String(ouvert));
        if (chevronMagasinsMobile) chevronMagasinsMobile.style.transform = ouvert ? 'rotate(180deg)' : 'rotate(0deg)';
      });
    }

    // ===== Défilement : header, barre de progression, retour en haut =====
    const enTete = document.getElementById('enTete');
    const barreProgression = document.getElementById('barreProgression');
    const btnHaut = document.getElementById('btnHaut');
    let dernierScroll = 0;

    window.addEventListener('scroll', () => {
      const scrollTop = window.pageYOffset || document.documentElement.scrollTop;

      enTete.classList.toggle('ombre', scrollTop > 30);

      // Masquer/afficher le header
      if (scrollTop > dernierScroll && scrollTop > 250 && !menuMobile.classList.contains('ouvert')) {
        enTete.classList.add('cache');
      } else {
        enTete.classList.remove('cache');
      }
      dernierScroll = scrollTop;

      // Barre de progression
      if (barreProgression) {
        const hauteurDoc = document.documentElement.scrollHeight - window.innerHeight;
        barreProgression.style.width = `${(scrollTop / hauteurDoc) * 100}%`;
      }

      // Bouton retour en haut
      if (btnHaut) btnHaut.classList.toggle('visible', scrollTop > 500);
    }, { passive: true });

    if (btnHaut) {
      btnHaut.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
    }

    // ===== Apparition au défilement =====
    const observateurReveler = new IntersectionObserver((entrees) => {
      entrees.forEach(entree => {
        if (entree.isIntersecting) {
          entree.target.classList.add('visible');
          observateurReveler.unobserve(entree.target);
        }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });

    document.querySelectorAll('.reveler').forEach(el => observateurReveler.observe(el));

    // ===== Compteurs animés =====
    const animerCompteur = (compteur) => {
      const cible = +compteur.getAttribute('data-cible');
      const duree = 1400;
      const debut = performance.now();
      const etape = (maintenant) => {
        const progression = Math.min((maintenant - debut) / duree, 1);
        compteur.textContent = Math.round(cible * progression);
        if (progression < 1) requestAnimationFrame(etape);
      };
      requestAnimationFrame(etape);
    };

    const observateurCompteur = new IntersectionObserver((entrees) => {
      entrees.forEach(entree => {
        if (entree.isIntersecting) {
          animerCompteur(entree.target);
          observateurCompteur.unobserve(entree.target);
        }
      });
    }, { threshold: 0.5 });

    document.querySelectorAll('.compteur').forEach(c => observateurCompteur.observe(c));

    // ===== Formulaire de contact =====
    const formulaire = document.getElementById('formulaire-contact');
    if (formulaire) {
      const btnEnvoyer = document.getElementById('btn-envoyer');
      const texteEnvoi = document.getElementById('texte-envoi');
      const chargementEnvoi = document.getElementById('chargement-envoi');
      const formSucces = document.getElementById('form-succes');
      const formErreur = document.getElementById('form-erreur');
      const champs = formulaire.querySelectorAll('input[type="text"], input[type="tel"], input[type="email"], select, textarea');

      const validerChamp = (champ) => {
        const erreur = document.getElementById(`${champ.id}-error`);
        if (!erreur) return true;
        const valeur = champ.value.trim();
        let valide = true;

        if (!valeur) {
          valide = false;
        } else if (champ.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(valeur)) {
          erreur.textContent = 'Veuillez entrer un email valide';
          valide = false;
        } else if (champ.type === 'tel' && !/^[0-9+\-\s()]{8,20}$/.test(valeur)) {
          erreur.textContent = 'Veuillez entrer un numéro valide';
          valide = false;
        }

        erreur.style.display = valide ? 'none' : 'block';
        champ.classList.toggle('invalide', !valide);
        return valide;
      };

      champs.forEach(champ => {
        champ.addEventListener('input', () => validerChamp(champ));
        champ.addEventListener('blur', () => validerChamp(champ));
      });

      formulaire.addEventListener('submit', async (e) => {
        e.preventDefault();

        let valide = true;
        champs.forEach(champ => { if (!validerChamp(champ)) valide = false; });

        if (!valide) {
          const premierInvalide = formulaire.querySelector('.invalide');
          if (premierInvalide) {
            premierInvalide.scrollIntoView({ behavior: 'smooth', block: 'center' });
            premierInvalide.focus();
          }
          return;
        }

        texteEnvoi.style.display = 'none';
        chargementEnvoi.style.display = 'inline-flex';
        btnEnvoyer.disabled = true;

        try {
          // Envoi du message sur le WhatsApp de BAH - MAROUF
          const donnees = Object.fromEntries(new FormData(formulaire));
          const texte = 'Bonjour BAH - MAROUF,\n\n'
            + 'Nom : ' + donnees.name + '\n'
            + 'Téléphone : ' + donnees.phone + '\n'
            + 'Sujet : ' + donnees.subject + '\n\n'
            + donnees.message;
          window.open('https://wa.me/224622495525?text=' + encodeURIComponent(texte), '_blank', 'noopener');

          formSucces.classList.add('visible');
          formErreur.classList.remove('visible');
          formulaire.reset();
          setTimeout(() => formSucces.classList.remove('visible'), 6000);
        } catch (erreur) {
          console.error('Erreur d\'envoi :', erreur);
          formErreur.classList.add('visible');
          formSucces.classList.remove('visible');
        } finally {
          texteEnvoi.style.display = 'inline-flex';
          chargementEnvoi.style.display = 'none';
          btnEnvoyer.disabled = false;
        }
      });
    }
  </script>
</body>
</html>