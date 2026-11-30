<#
.SYNOPSIS
  Installe ou met à niveau BAH - MAROUF sur le PC du magasin (Windows 10/11, 64 bits).
  Appelé par BAH-MAROUF-Setup.exe ; peut aussi être lancé à la main en administrateur.

.PARAMETER Racine     Dossier d'installation (défaut C:\BahMarouf). Les données (donnees\) ne sont JAMAIS effacées.
.PARAMETER Restaurer  PC de remplacement : récupère les données depuis le serveur après l'installation.
.PARAMETER Test       Essai sur un PC de développement : pas de service Windows, de pare-feu, de tâche ni de raccourci ;
                      MariaDB et Apache sont lancés comme simples programmes.
#>
param(
    [string]$Racine = 'C:\BahMarouf',
    [switch]$Restaurer,
    [switch]$Test,
    [int]$PortWeb = 0,
    [int]$PortBdd = 0
)
$ErrorActionPreference = 'Stop'
$paquet = Split-Path $PSScriptRoot -Parent
$client = Get-Content (Join-Path $PSScriptRoot 'client.json') -Raw -Encoding UTF8 | ConvertFrom-Json
$version = (Get-Content (Join-Path $PSScriptRoot 'version.txt') -Raw).Trim()
$sansBom = New-Object System.Text.UTF8Encoding $false
$journal = $null

function Etape($texte) { Write-Host "==> $texte"; if ($journal) { Add-Content $journal "$(Get-Date -Format s)  $texte" } }
function Ecrire($chemin, $texte) { [IO.File]::WriteAllText($chemin, $texte, $sansBom) }
function Secret([int]$octets = 24) {
    $b = New-Object byte[] $octets
    [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b)
    return -join ($b | ForEach-Object { $_.ToString('x2') })
}
function PortLibre([int]$depart) {
    for ($p = $depart; $p -lt $depart + 50; $p++) {
        $occupe = Get-NetTCPConnection -LocalPort $p -State Listen -ErrorAction SilentlyContinue
        if (-not $occupe) { return $p }
    }
    throw "Aucun port libre à partir de $depart"
}
function Attendre($test, $secondes, $message) {
    $fin = (Get-Date).AddSeconds($secondes)
    while ((Get-Date) -lt $fin) { if (& $test) { return } ; Start-Sleep -Milliseconds 500 }
    throw $message
}
function PhpChaine($s) { return "'" + ($s -replace '\\', '\\' -replace "'", "\'") + "'" }
# Lance un programme : sa sortie d'erreur n'interrompt pas le script (PowerShell 5.1), seul le code de retour compte
function Natif($exe, [string[]]$arguments) {
    $ancien = $ErrorActionPreference; $ErrorActionPreference = 'Continue'
    try { $sortie = & $exe @arguments 2>&1 | ForEach-Object { "$_" } } finally { $ErrorActionPreference = $ancien }
    return ($sortie -join "`n")
}

if (-not $Test) {
    $admin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
    if (-not $admin) { throw "Lancez l'installation en tant qu'administrateur." }
}

$Racine = [IO.Path]::GetFullPath($Racine)
$donnees = Join-Path $Racine 'donnees'
foreach ($d in 'mariadb', 'sauvegardes', 'journaux', 'sessions') { New-Item -ItemType Directory -Force (Join-Path $donnees $d) | Out-Null }
$journal = Join-Path $donnees 'journaux\installation.log'
Etape "Installation de BAH - MAROUF $version dans $Racine"

$infoFichier = Join-Path $donnees 'installation.json'
$info = if (Test-Path $infoFichier) { Get-Content $infoFichier -Raw | ConvertFrom-Json } else { $null }
$miseANiveau = [bool]$info

# ---------- Arrêt de l'ancienne installation (mise à niveau) ----------
$svcWeb = 'BahMaroufWeb'; $svcBdd = 'BahMaroufBDD'
if (-not $Test) {
    foreach ($s in $svcWeb) { if (Get-Service $s -ErrorAction SilentlyContinue) { Etape "Arrêt du service $s"; Stop-Service $s -Force } }
}

# ---------- Copie des programmes ----------
Etape 'Copie des programmes'
$rt = Join-Path $Racine 'runtime'
& robocopy (Join-Path $paquet 'runtime') $rt /MIR /XD 'data' /NFL /NDL /NJH /NJS /NP /R:2 /W:2 | Out-Null
if ($LASTEXITCODE -ge 8) { throw 'Copie des programmes échouée' }
$release = Join-Path $Racine "releases\$version"
& robocopy (Join-Path $paquet "app\$version") $release /E /NFL /NDL /NJH /NJS /NP /R:2 /W:2 | Out-Null
if ($LASTEXITCODE -ge 8) { throw "Copie de l'application échouée" }
& robocopy $PSScriptRoot (Join-Path $Racine 'installer') /E /NFL /NDL /NJH /NJS /NP | Out-Null

# ---------- Ports ----------
if ($info) { $PortWeb = [int]$info.port_web; $PortBdd = [int]$info.port_bdd }
if (-not $PortWeb) { $PortWeb = PortLibre 8080 }
if (-not $PortBdd) { $PortBdd = PortLibre 3310 }
Etape "Ports : application $PortWeb, base de données $PortBdd"

# ---------- Configuration PHP et Apache ----------
$r = $Racine -replace '\\', '/'
Ecrire (Join-Path $rt 'php\php.ini') ((Get-Content (Join-Path $PSScriptRoot 'php.ini.modele') -Raw -Encoding UTF8) -replace '@@RACINE@@', $r)
New-Item -ItemType Directory -Force (Join-Path $rt 'apache\conf') | Out-Null
Ecrire (Join-Path $rt 'apache\conf\httpd.conf') ((Get-Content (Join-Path $PSScriptRoot 'httpd.conf.modele') -Raw -Encoding UTF8) -replace '@@RACINE@@', $r -replace '@@PORT@@', $PortWeb)
if (-not (Test-Path (Join-Path $rt 'apache\conf\mime.types'))) {
    Copy-Item (Join-Path $paquet 'runtime\apache\conf\mime.types') (Join-Path $rt 'apache\conf\') -ErrorAction SilentlyContinue
}
$phpExe = Join-Path $rt 'php\php.exe'
$phpIni = Join-Path $rt 'php\php.ini'

# ---------- Base de données ----------
$bin = Join-Path $rt 'mariadb\bin'
$datadir = Join-Path $donnees 'mariadb'
$cnf = Join-Path $datadir 'my.ini'
$rootMdp = if ($info) { $info.root } else { Secret 18 }
$nouvelleBase = -not (Test-Path (Join-Path $datadir 'mysql'))
if ($nouvelleBase) {
    Etape 'Création de la base de données'
    $a = @("--datadir=$datadir", "--password=$rootMdp", "--port=$PortBdd")
    if (-not $Test) { $a += "--service=$svcBdd" }
    $sortieInit = Natif (Join-Path $bin 'mariadb-install-db.exe') $a
    if ($LASTEXITCODE -ne 0) { throw "Initialisation de MariaDB échouée : $sortieInit" }
    Add-Content $cnf @"

[mysqld]
bind-address=127.0.0.1
character-set-server=utf8mb4
collation-server=utf8mb4_general_ci
innodb_buffer_pool_size=256M
max_allowed_packet=64M
log-error=$($donnees -replace '\\','/')/journaux/mariadb.err
"@
}

if ($Test) {
    Etape 'Démarrage de MariaDB (mode essai)'
    Start-Process (Join-Path $bin 'mariadbd.exe') -ArgumentList "--defaults-file=`"$cnf`"" -WindowStyle Hidden
} else {
    Etape 'Démarrage du service base de données'
    Set-Service $svcBdd -StartupType Automatic
    & sc.exe failure $svcBdd reset= 86400 actions= restart/5000/restart/10000/restart/30000 | Out-Null
    Start-Service $svcBdd
}
$mariadb = Join-Path $bin 'mariadb.exe'
$optRoot = Join-Path $env:TEMP "mrf_$(Secret 6).cnf"
Ecrire $optRoot "[client]`nuser=root`npassword=`"$rootMdp`"`nhost=127.0.0.1`nport=$PortBdd`n"
function Sql($requete, $base = '') {
    $a = @("--defaults-extra-file=$optRoot", '--default-character-set=utf8mb4', '-N', '-e', $requete)
    if ($base) { $a += $base }
    $sortie = Natif $mariadb $a
    if ($LASTEXITCODE -ne 0) { throw "SQL : $sortie" }
    return $sortie
}
Attendre { try { Sql 'SELECT 1' | Out-Null; $true } catch { $false } } 60 'La base de données ne démarre pas'

$appMdp = if ($info) { $info.bdd } else { Secret 18 }
$adminMdp = $null
try {
    $existe = Sql "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='marouf'"
    if ([int]$existe -eq 0) {
        Etape 'Création de la base marouf'
        Sql "CREATE DATABASE marouf CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"
        Sql "CREATE USER IF NOT EXISTS 'marouf'@'127.0.0.1' IDENTIFIED BY '$appMdp'; CREATE USER IF NOT EXISTS 'marouf'@'localhost' IDENTIFIED BY '$appMdp'"
        Sql "GRANT ALL PRIVILEGES ON marouf.* TO 'marouf'@'127.0.0.1'; GRANT ALL PRIVILEGES ON marouf.* TO 'marouf'@'localhost'; GRANT PROCESS, RELOAD ON *.* TO 'marouf'@'127.0.0.1'; GRANT PROCESS, RELOAD ON *.* TO 'marouf'@'localhost'; FLUSH PRIVILEGES"
        # Import avec le compte de l'application : procédures, vues et déclencheurs lui appartiennent,
        # il peut donc les sauvegarder et les restaurer lui-même.
        Etape 'Import de la structure'
        $optApp = Join-Path $env:TEMP "mrf_$(Secret 6).cnf"
        Ecrire $optApp "[client]`nuser=marouf`npassword=`"$appMdp`"`nhost=127.0.0.1`nport=$PortBdd`n"
        try {
            $schema = Join-Path $release 'database_schema.sql'
            $p = Start-Process $mariadb -ArgumentList "--defaults-extra-file=`"$optApp`"", '--default-character-set=utf8mb4', 'marouf' `
                 -RedirectStandardInput $schema -RedirectStandardError (Join-Path $donnees 'journaux\import.err') -NoNewWindow -Wait -PassThru
            if ($p.ExitCode -ne 0) { throw "Import de la structure échoué : $(Get-Content (Join-Path $donnees 'journaux\import.err') -Raw)" }

            if ($client.demo -eq $true) {
                $demo = Join-Path $release 'database_demo.sql'
                if (-not (Test-Path $demo)) { throw "Fichier de démonstration introuvable : $demo" }
                Etape 'Import des données de démonstration'
                $p = Start-Process $mariadb -ArgumentList "--defaults-extra-file=`"$optApp`"", '--default-character-set=utf8mb4', 'marouf' `
                     -RedirectStandardInput $demo -RedirectStandardError (Join-Path $donnees 'journaux\demo.err') -NoNewWindow -Wait -PassThru
                if ($p.ExitCode -ne 0) { throw "Import des données de démonstration échoué : $(Get-Content (Join-Path $donnees 'journaux\demo.err') -Raw)" }
            }
        } finally { Remove-Item $optApp -ErrorAction SilentlyContinue }
        # Mot de passe administrateur propre à cette installation
        $adminMdp = 'Marouf-' + (Secret 3)
        $hash = & $phpExe -n -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' $adminMdp
        Sql "UPDATE tbladmin SET Password='$hash', login_attempts=0, account_locked_until=NULL WHERE ID=1" 'marouf' | Out-Null
    }
} finally { Remove-Item $optRoot -ErrorAction SilentlyContinue }

# ---------- Configuration de l'application ----------
Etape "Configuration de l'application"
$dbConfig = @"
<?php
// Écrit par l'installateur BAH - MAROUF. Ne pas mettre sur GitHub.
return array(
    'host' => '127.0.0.1',
    'port' => $PortBdd,
    'user' => 'marouf',
    'pass' => $(PhpChaine $appMdp),
    'name' => 'marouf',
    'lien_public' => $(PhpChaine $client.lien_public),
    'dossier_donnees' => $(PhpChaine ($donnees -replace '\\','/')),
    'lecture_seule' => false,
);
"@
Ecrire (Join-Path $release 'admin\includes\db_config.php') $dbConfig
$journaux = "array('$r/donnees/journaux/php_errors.log', '$r/donnees/journaux/apache_error.log', '$r/donnees/journaux/mariadb.err')"
$agentConfig = @"
<?php
// Écrit par l'installateur BAH - MAROUF. Ne pas mettre sur GitHub.
return array(
    'serveur' => $(PhpChaine $client.serveur),
    'cle' => $(PhpChaine $client.cle),
    'racine' => '$r',
    'app' => '$r/app',
    'mariadb_bin' => '$r/runtime/mariadb/bin',
    'cainfo' => '$r/runtime/cacert.pem',
    'url_locale' => 'http://127.0.0.1:$PortWeb',
    'db' => array('host' => '127.0.0.1', 'port' => $PortBdd, 'user' => 'marouf', 'pass' => $(PhpChaine $appMdp), 'name' => 'marouf'),
    'journaux' => $journaux,
);
"@
Ecrire (Join-Path $release 'sync\agent_config.php') $agentConfig
if ($client.sms -and $client.sms.service_id) {
    Ecrire (Join-Path $release 'admin\includes\sms_config.php') @"
<?php
return array('actif' => true, 'service_id' => $(PhpChaine $client.sms.service_id), 'secret_token' => $(PhpChaine $client.sms.secret_token), 'sender_name' => $(PhpChaine $client.sms.sender_name));
"@
}
# Mise à niveau : on garde les documents déjà générés
$appLien = Join-Path $Racine 'app'
if ((Test-Path $appLien) -and ((Get-Item $appLien).Target)) {
    $ancien = (Get-Item $appLien).Target | Select-Object -First 1
    if ($ancien -and (Test-Path "$ancien\admin\temp") -and ($ancien -ne $release)) {
        & robocopy "$ancien\admin\temp" "$release\admin\temp" *.html /NFL /NDL /NJH /NJS /NP | Out-Null
    }
    cmd /c rmdir "$appLien" | Out-Null
}
cmd /c mklink /J "$appLien" "$release" | Out-Null

# ---------- Serveur web ----------
$httpd = Join-Path $rt 'apache\bin\httpd.exe'
$httpdConf = Join-Path $rt 'apache\conf\httpd.conf'
$verif = Natif $httpd @('-t', '-f', $httpdConf)
if ($LASTEXITCODE -ne 0) { throw "Configuration Apache invalide : $verif" }
if ($Test) {
    Etape 'Démarrage du serveur web (mode essai)'
    Start-Process $httpd -ArgumentList "-f `"$httpdConf`"" -WindowStyle Hidden
} else {
    if (-not (Get-Service $svcWeb -ErrorAction SilentlyContinue)) {
        Etape 'Création du service web'
        Natif $httpd @('-k', 'install', '-n', $svcWeb, '-f', $httpdConf) | Out-Null
    }
    Set-Service $svcWeb -StartupType Automatic
    & sc.exe failure $svcWeb reset= 86400 actions= restart/5000/restart/10000/restart/30000 | Out-Null
    Start-Service $svcWeb

    Etape 'Pare-feu : accès des appareils du magasin'
    & netsh advfirewall firewall delete rule name="BAH-MAROUF" | Out-Null
    & netsh advfirewall firewall add rule name="BAH-MAROUF" dir=in action=allow protocol=TCP localport=$PortWeb profile=any | Out-Null

    Etape 'Synchronisation automatique toutes les 5 minutes'
    $action = New-ScheduledTaskAction -Execute $phpExe -Argument "-c `"$phpIni`" `"$Racine\app\sync\agent.php`"" -WorkingDirectory $Racine
    $declencheurs = @(
        (New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 5)),
        (New-ScheduledTaskTrigger -AtStartup)
    )
    $reglages = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable `
                -ExecutionTimeLimit (New-TimeSpan -Hours 2) -MultipleInstances IgnoreNew
    $principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
    Register-ScheduledTask -TaskName 'BAH-MAROUF Synchronisation' -Action $action -Trigger $declencheurs -Settings $reglages -Principal $principal -Force | Out-Null

    Etape 'Raccourcis'
    $edge = @("${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe", "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe") | Where-Object { Test-Path $_ } | Select-Object -First 1
    $url = "http://localhost:$PortWeb/admin/login.php"
    $shell = New-Object -ComObject WScript.Shell
    foreach ($dossierRaccourci in @([Environment]::GetFolderPath('CommonDesktopDirectory'), (Join-Path ([Environment]::GetFolderPath('CommonStartMenu')) 'Programs'))) {
        $lnk = $shell.CreateShortcut((Join-Path $dossierRaccourci 'BAH - MAROUF.lnk'))
        if ($edge) { $lnk.TargetPath = $edge; $lnk.Arguments = "--app=$url" } else { $lnk.TargetPath = $url }
        $ico = Join-Path $release 'favicon.ico'
        if (Test-Path $ico) { $lnk.IconLocation = $ico }
        $lnk.Description = 'BAH - MAROUF : ventes, stock et clients'
        $lnk.Save()
    }
}

# ---------- Contrôle ----------
Etape "Vérification de l'application"
Attendre {
    try { (Invoke-WebRequest "http://127.0.0.1:$PortWeb/admin/login.php" -UseBasicParsing -TimeoutSec 10).StatusCode -eq 200 } catch { $false }
} 60 "L'application ne répond pas sur le port $PortWeb (voir donnees\journaux\apache_error.log)"

# Informations d'installation (mots de passe techniques : lisibles seulement par les administrateurs)
$info = [ordered]@{ version = $version; installe = (Get-Date -Format s); port_web = $PortWeb; port_bdd = $PortBdd; root = $rootMdp; bdd = $appMdp }
Ecrire $infoFichier ($info | ConvertTo-Json)
if (-not $Test) {
    & icacls $infoFichier /inheritance:r /grant:r 'Administrators:F' 'SYSTEM:F' | Out-Null
}

if ($Restaurer) {
    Etape 'Récupération des données depuis le serveur'
    & $phpExe -c $phpIni (Join-Path $Racine 'app\sync\agent.php') restaurer
    if ($LASTEXITCODE -ne 0) { Write-Warning "Restauration impossible pour l'instant (pas d'internet ?). Relancez plus tard : agent.php restaurer" }
}

Etape 'Première synchronisation'
& $phpExe -c $phpIni (Join-Path $Racine 'app\sync\agent.php') | Out-Null

if ($adminMdp) {
    $f = Join-Path $donnees 'identifiants_admin.txt'
    $ligneDemo = if ($client.demo -eq $true) { "`r`nCompte de démonstration :`r`nIdentifiant : Demo`r`nMot de passe : Demo2026!`r`n" } else { '' }
    Ecrire $f "BAH - MAROUF`r`nAdresse : http://localhost:$PortWeb/admin/login.php`r`nIdentifiant : Admin`r`nMot de passe : $adminMdp`r`n(À changer après la première connexion : Paramètres.)$ligneDemo"
    Etape "Compte administrateur : Admin / $adminMdp  (aussi dans $f)"
    if ($client.demo -eq $true) { Etape 'Compte de démonstration : Demo / Demo2026!' }
}
Etape "Terminé : http://localhost:$PortWeb"
