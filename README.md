# BAH - MAROUF — Site et gestion de stock

Vendeur de matériaux de construction — A Sonfonia T7, Conakry, République de Guinée.
Tél : (+224) 622 49 55 25 / 664 86 63 03 / 655 77 15 15 / 662 77 07 07

- `index.php` : site vitrine public.
- `admin/` : application de gestion (ventes, factures, stock, clients, fournisseurs).

## Mise en ligne (hébergement PHP + MySQL)

1. Envoyer les fichiers dans `public_html`.
2. Créer une base MySQL, puis importer `database_schema.sql` (structure vide + un compte `Admin`).
3. Copier `admin/includes/db_config.sample.php` en `admin/includes/db_config.php` et renseigner la base.
4. Optionnel :
   - `admin/api_magasin/config.sample.php` → `config.php` (application magasinier) ;
   - `admin/includes/sms_config.sample.php` → `sms_config.php` (SMS Nimba, nom d'expéditeur à faire valider).
5. Se connecter sur `/admin/login.php` avec le compte `Admin` et changer le mot de passe tout de suite.

Les fichiers `db_config.php`, `config.php` et `sms_config.php` contiennent des mots de passe : ils sont exclus de Git et ne doivent jamais être envoyés sur GitHub.
