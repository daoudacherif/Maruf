# BAH - MAROUF — Gestion de stock, ventes et clients

Vendeur de matériaux de construction — A Sonfonia T7, Conakry, République de Guinée.
Tél : (+224) 622 49 55 25 / 664 86 63 03 / 655 77 15 15 / 662 77 07 07

- `index.php` : site vitrine public.
- `admin/` : application de gestion (ventes, factures, stock, clients, fournisseurs).
- `sync/` : synchronisation entre le PC du magasin et l'hébergement.
- `installer/` : installateur Windows du PC du magasin.

## Fonctionnement général

```
 Magasin (sans internet la plupart du temps)              Hébergement (en ligne)                Google Drive
 ┌───────────────────────────────────────────┐            ┌──────────────────────────────┐      ┌──────────────┐
 │ PC Windows : Apache + PHP + MariaDB       │  internet  │ Copie en ligne (consultation)│      │ Sauvegardes  │
 │  - l'application complète, hors connexion │ ─────────► │ sync/cloud : API + tableau   │ ───► │ par mois     │
 │  - téléphones/tablettes par le Wi-Fi      │ ◄───────── │   de bord de maintenance     │      └──────────────┘
 │  - agent de synchro toutes les 5 min      │            └──────────────────────────────┘
 └───────────────────────────────────────────┘
```

- **Le PC du magasin est la seule source des données.** Tout marche sans internet.
- Dès qu'internet est là (même le partage de connexion d'un téléphone quelques minutes),
  l'agent (`sync/agent.php`), toutes les 5 minutes :
  1. fait une sauvegarde locale par jour (et sur une clé USB contenant un dossier `SAUVEGARDE_MAROUF`) ;
  2. envoie les SMS restés en attente ;
  3. récupère les signatures faites en ligne par les clients ;
  4. applique les corrections et restaurations préparées depuis le tableau de bord ;
  5. envoie les factures/proformas générées (pour les liens WhatsApp) ;
  6. envoie la sauvegarde si la base a changé → l'hébergement met à jour la copie en ligne et la copie dans Google Drive ;
  7. installe les mises à jour publiées (contrôle de syntaxe, migrations, retour arrière automatique) ;
  8. envoie son état et ses erreurs au tableau de bord.
- **La copie en ligne est en lecture seule** (la base refuse toute écriture), sauf les pages de signature des clients.

## 1. Mettre en place l'hébergement (une fois)

1. Créez une base MySQL vide et un dossier de stockage **hors** de `public_html` (ex. `marouf_donnees`).
2. Envoyez le contenu du dépôt dans `public_html`.
3. Créez `admin/includes/db_config.php` (modèle `db_config.sample.php`) avec la base, et :
   `'lien_public' => 'https://votre-domaine'`, `'lecture_seule' => true`.
4. Créez `sync/cloud/config.php` (modèle `config.sample.php`) :
   - `cle_boutique` et `cle_publication` : deux clés différentes de 64 caractères hexadécimaux
     (`php -r "echo bin2hex(random_bytes(32));"`) ;
   - `admin_hash` : `php -r "echo password_hash('votre mot de passe', PASSWORD_DEFAULT);"` ;
   - `donnees` et `app_dir` : chemins complets du dossier de stockage et de `public_html`.
5. Tableau de bord de maintenance : `https://votre-domaine/sync/cloud/`.

## 2. Google Drive (une fois)

Suivez `sync/google_drive/LISEZMOI.md` (5 minutes), puis renseignez `'drive'` dans `sync/cloud/config.php`.

## 3. Fabriquer l'installateur du magasin

1. Créez `installer/clients/marouf.json` à partir de `installer/clients/exemple.json`
   (adresse du serveur, `cle` = `cle_boutique`, `lien_public`, clés SMS Nimba). **Ce fichier ne va jamais sur GitHub.**
   Pour une installation de démonstration, ajoutez `"demo": true` : la base sera remplie avec des
   produits, clients, ventes et paiements fictifs. Un compte `Demo / Demo2026!` est alors créé.
2. Sur votre PC (avec WampServer et, pour le `.exe`, Inno Setup 6) :
   `powershell -ExecutionPolicy Bypass -File installer\build.ps1 -Client marouf`
3. Résultat : `..\build\BAH-MAROUF-Setup-<version>.exe` (gardez-le privé : il contient la clé du magasin).

## 4. Installer au magasin (Windows 10/11, 64 bits)

Lancez `BAH-MAROUF-Setup-<version>.exe` (droits administrateur), c'est tout :

- programmes dans `C:\BahMarouf`, données dans `C:\BahMarouf\donnees` (jamais effacées, même à la désinstallation) ;
- services Windows `BahMaroufBDD` et `BahMaroufWeb` (démarrent avec le PC, redémarrent seuls en cas de plantage) ;
- tâche planifiée « BAH-MAROUF Synchronisation » toutes les 5 minutes ;
- pare-feu ouvert pour les appareils du magasin ; icône **BAH - MAROUF** sur le bureau ;
- mot de passe administrateur affiché à la fin (aussi dans `C:\BahMarouf\donnees\identifiants_admin.txt`).
- **PC de remplacement** : cochez « récupérer les données du magasin depuis le serveur ».

Téléphones et tablettes : dans l'application, cliquez sur l'indicateur de synchronisation en haut
(page « Connecter un appareil ») et scannez le QR code.

## 5. Publier une mise à jour

```
git commit ...                       # vos corrections
php sync/publier.php 1.0.1 "Ce qui change"
git push
```

`sync/publication_config.php` (hors GitHub) : `return array('serveur' => 'https://.../sync/cloud/api.php', 'cle_publication' => '...');`

La version est refusée si un fichier PHP contient une erreur de syntaxe. Les magasins l'installent seuls à leur
prochaine connexion ; la copie en ligne est mise à jour immédiatement. Changement de base de données :
ajoutez un fichier `migrations/NNN_description.sql` (appliqué une seule fois, dans l'ordre).

## 6. Corriger à distance

Tableau de bord → **Corrections à distance** : écrivez les requêtes SQL ; elles sont appliquées au magasin à la
prochaine synchronisation, après une sauvegarde de sécurité, et le résultat s'affiche.
En urgence : prise en main du PC avec RustDesk ou AnyDesk.

## 7. Restaurer

- Tableau de bord → **Sauvegardes** ou **Google Drive** → « Restaurer au magasin ».
- Sans hébergement : téléchargez la sauvegarde depuis Drive, puis sur le PC du magasin :
  `C:\BahMarouf\runtime\php\php.exe C:\BahMarouf\app\sync\agent.php restaurer-fichier "C:\chemin\sauvegarde.sql.gz"`

## 8. Caisse : rubriques et paiement fournisseur

Page **Transactions en espèces** (`admin/transact.php`) :

- Chaque dépôt/retrait peut être classé dans une **rubrique** (table `tblcashcategories`, créée par
  `migrations/001_rubriques_caisse.sql`). On ajoute ou désactive des rubriques depuis le bloc « Gérer les rubriques ».
- La rubrique **Paiement fournisseur** (retrait) affiche la liste des fournisseurs avec leur solde dû. À l'enregistrement,
  une seule opération débite la caisse **et** enregistre le règlement dans `tblsupplierpayments` : le solde du fournisseur
  baisse tout seul (plus besoin de passer par « Paiement fournisseur »). Le montant ne peut pas dépasser le solde dû.
  Elle est protégée : elle ne peut être ni renommée ni désactivée.
- **Contrôle de solde** : toute sortie supérieure au solde en caisse est refusée, **quelle que soit la date saisie**
  (avant, seule la date du jour était contrôlée : choisir une date passée permettait un solde négatif).
- Le solde dû d'un fournisseur = somme des arrivages (`Cost`) − somme de ses paiements, comme dans `supplier-payments.php`.

## Fichiers secrets (jamais sur GitHub)

`admin/includes/db_config.php`, `admin/includes/sms_config.php`, `admin/api_magasin/config.php`,
`sync/cloud/config.php`, `sync/agent_config.php`, `sync/publication_config.php`, `installer/clients/*.json`.
