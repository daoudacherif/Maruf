# Sauvegardes dans Google Drive — installation (une seule fois)

Le serveur d'hébergement envoie une copie de chaque sauvegarde du magasin dans votre Google Drive,
dossier **Sauvegardes BAH-MAROUF**, rangée par mois.

1. Ouvrez <https://script.google.com> avec le compte Google qui doit recevoir les sauvegardes.
2. **Nouveau projet**, nommez-le « Sauvegardes BAH-MAROUF ».
3. Remplacez tout le contenu de `Code.gs` par celui du fichier `Code.gs` de ce dossier, puis **Enregistrer**.
4. Menu **Paramètres du projet** (roue dentée) → **Propriétés du script** → **Ajouter une propriété** :
   - Propriété : `SECRET`
   - Valeur : une longue suite de caractères (la même que `drive.secret` dans `sync/cloud/config.php`).
5. **Déployer** → **Nouveau déploiement** → type **Application Web** :
   - Exécuter en tant que : **Moi**
   - Qui a accès : **Tout le monde** (le secret protège l'accès)
   - **Déployer**, puis **Autoriser l'accès** avec votre compte Google.
6. Copiez l'**URL de l'application Web** (elle se termine par `/exec`) dans `sync/cloud/config.php` :

```php
'drive' => array(
    'url' => 'https://script.google.com/macros/s/..../exec',
    'secret' => 'la même valeur que la propriété SECRET',
),
```

Si vous modifiez `Code.gs` plus tard : **Déployer → Gérer les déploiements → Modifier → Nouvelle version**
(l'URL reste la même).

## Restaurer depuis Google Drive

- **Normalement** : tableau de bord de maintenance → section « Google Drive » → **Restaurer au magasin**
  sur la sauvegarde voulue. Le PC du magasin l'applique à sa prochaine synchronisation, après une
  sauvegarde de sécurité de l'état actuel.
- **Si l'hébergement est indisponible** : téléchargez le fichier `.sql.gz` depuis Drive, copiez-le sur le
  PC du magasin, puis lancez dans une invite de commandes :
  `C:\BahMarouf\runtime\php\php.exe C:\BahMarouf\app\sync\agent.php restaurer-fichier "C:\chemin\vers\sauvegarde.sql.gz"`
