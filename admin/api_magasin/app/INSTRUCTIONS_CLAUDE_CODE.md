# Instructions pour Claude Code — design de l'application magasinier BAH - MAROUF

## Contexte
PWA sans framework dans `admin/api_magasin/app/` : `index.html`, `style.css`, `app.js`, `sw.js`, `config.js`, `manifest.json`.
Le design est déjà appliqué dans `style.css` et dans les fonctions `entete()`, `navBas()`, `ecrans.accueil`, `ecrans.bord` de `app.js`.
**Ne pas changer** la logique (API, file d'attente IndexedDB, synchro) : seulement l'apparence, si on veut aller plus loin.

## Principes de design retenus (recherche)
- Zones tactiles ≥ 48 px, boutons principaux ≥ 64 px, actions principales en bas de l'écran (pouce) — voir Zebra « touch target ».
- Un geste = une action : toucher la case coche toute la ligne ; les options (quantité, autre article, annuler) sont dans la ligne dépliée.
- Fort contraste, grosses quantités, états visibles sans lire (vert = servi, orange = partiel, gris = à faire) — usage en entrepôt, parfois en plein soleil.
- Barre de navigation fixe en bas, bouton « Scanner » central, indicateur « Hors réseau / X à envoyer » toujours visible.
- Sources : https://developer.zebra.com/community/home/blog/2015/08/05/mobile-ui-mistakes-to-avoid-the-touch-target ; https://smartgladiator.com/best-practices-designing-ui-ux-warehouse-app ; https://www.cleverence.com/articles/wms-warehouse-apps/10-warehouse-apps-with-simple-tablet-ui-6384

## Cohérence avec la facture (`invoice.php`, bordereau de livraison imprimé)
- Couleurs : vert #2E8B57 (titre du bordereau), rouge #d9534f (montants/alertes), texte #222, fond blanc.
- En-tête centré : **BAH - MAROUF** / « Vendeur de Matériaux de Constructions » / tél. / adresse, trait noir dessous.
- Titre vert « Bordereau de Livraison #n° », tableau d'infos (Nom du client, Date de livraison), tableau d'articles (N°, Nom de l'article, Quantité), pied « Merci pour votre confiance ! » + « NB : Les marchandises vendues ne sont ni reprises, ni échangées. ».
- Les prix ne sont volontairement PAS affichés au magasinier.
- Si le bordereau imprimé change (`invoice.php`), répercuter dans `ecrans.bord` et les classes `.entreprise`, `.boite-facture`, `.infos`, `.articles`.

## Commandes à donner à Claude Code
1. « Ouvre `admin/api_magasin/app/`. Lis `style.css` et `app.js`. Ne modifie pas la logique d'API ni IndexedDB. »
2. « Améliore le design en gardant les principes ci-dessus : même aspect que le bordereau de livraison de `invoice.php`, cases tactiles ≥ 48 px, navigation du bas. »
3. « Après chaque modification : `node --check app.js`, puis incrémente `VERSION` dans `sw.js` (ex. `magasin-v2`) pour que les téléphones rechargent le nouveau design. »
4. « Teste sur un téléphone 390×780 (Chrome DevTools) : accueil, bordereau, retour, stock, suivi, hors réseau. »
