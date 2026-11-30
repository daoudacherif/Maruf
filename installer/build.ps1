<#
.SYNOPSIS
  Fabrique le paquet d'installation BAH - MAROUF pour Windows 10/11 (sur VOTRE PC de développement).

.DESCRIPTION
  Assemble dans build\BahMarouf :
    runtime\php      PHP 8.2 (thread-safe, avec le module Apache)
    runtime\apache   Apache 2.4
    runtime\mariadb  MariaDB 11.5 (uniquement les fichiers nécessaires)
    runtime\cacert.pem  certificats pour les connexions HTTPS (SMS, synchronisation)
    app              l'application (dernier commit Git : jamais de mot de passe)
    installer        scripts d'installation + configuration du client
  puis compile BAH-MAROUF-Setup.exe avec Inno Setup s'il est installé.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File installer\build.ps1 -Client marouf
  (lit installer\clients\marouf.json, hors GitHub)
#>
param(
    [Parameter(Mandatory = $true)][string]$Client,
    [string]$Wamp = 'C:\wamp64',
    [string]$Sortie = ''
)
$ErrorActionPreference = 'Stop'
$repo = Split-Path $PSScriptRoot -Parent
if (-not $Sortie) { $Sortie = Join-Path $repo '..\build' }

$cfgClient = Join-Path $PSScriptRoot "clients\$Client.json"
if (-not (Test-Path $cfgClient)) { throw "Configuration client introuvable : $cfgClient (voir installer\clients\exemple.json)" }
$infoClient = Get-Content $cfgClient -Raw -Encoding UTF8 | ConvertFrom-Json
foreach ($champ in 'nom', 'serveur', 'cle', 'lien_public') {
    if (-not $infoClient.$champ) { throw "Champ '$champ' manquant dans $cfgClient" }
}

$php = Get-ChildItem "$Wamp\bin\php" -Directory | Where-Object Name -like 'php8.2*' | Sort-Object Name | Select-Object -Last 1
$apache = Get-ChildItem "$Wamp\bin\apache" -Directory -Filter 'apache*' | Sort-Object Name | Select-Object -Last 1
$maria = Get-ChildItem "$Wamp\bin\mariadb" -Directory | Sort-Object Name | Select-Object -Last 1
if (-not $php -or -not $apache -or -not $maria) { throw "PHP 8.2, Apache ou MariaDB introuvable dans $Wamp" }
Write-Host "PHP $($php.Name) / Apache $($apache.Name) / MariaDB $($maria.Name)"

$Sortie = [IO.Path]::GetFullPath($Sortie)
$paquet = Join-Path $Sortie 'BahMarouf'
if (Test-Path $paquet) { Remove-Item $paquet -Recurse -Force }
New-Item -ItemType Directory -Force $paquet | Out-Null

function Copier($source, $dest, [string[]]$exclure = @()) {
    New-Item -ItemType Directory -Force $dest | Out-Null
    $args = @($source, $dest, '/E', '/NFL', '/NDL', '/NJH', '/NJS', '/NP', '/R:1', '/W:1')
    if ($exclure.Count) { $args += '/XD'; $args += $exclure }
    & robocopy @args | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "Copie échouée : $source" }
}

# ---------- PHP ----------
$rt = Join-Path $paquet 'runtime'
Copier $php.FullName "$rt\php" @('dev', 'extras', 'lib')
Remove-Item "$rt\php\*.pdb", "$rt\php\php.ini*", "$rt\php\phpForApache.ini", "$rt\php\wampserver.conf", "$rt\php\phpdbg.exe", "$rt\php\php8phpdbg.dll" -ErrorAction SilentlyContinue

# ---------- Apache ----------
Copier $apache.FullName "$rt\apache" @('manual', 'htdocs', 'cgi-bin', 'include', 'lib', 'icons')
Get-ChildItem "$rt\apache\conf" | Where-Object Name -ne 'mime.types' | Remove-Item -Recurse -Force
Remove-Item "$rt\apache\wamp*.conf", "$rt\apache\logs\*" -ErrorAction SilentlyContinue

# ---------- MariaDB (fichiers utiles uniquement) ----------
$m = "$rt\mariadb"
New-Item -ItemType Directory -Force "$m\bin" | Out-Null
foreach ($f in 'mariadbd.exe', 'mysqld.exe', 'server.dll', 'mariadb.exe', 'mariadb-dump.exe', 'mariadb-install-db.exe', 'mariadb-admin.exe', 'mariadb-upgrade.exe') {
    Copy-Item (Join-Path $maria.FullName "bin\$f") "$m\bin\"
}
Copier (Join-Path $maria.FullName 'share') "$m\share"
Copy-Item (Join-Path $maria.FullName 'COPYING') "$m\" -ErrorAction SilentlyContinue

# ---------- Bibliothèques Visual C++ (déploiement local, aucune installation séparée) ----------
foreach ($d in 'vcruntime140.dll', 'vcruntime140_1.dll', 'msvcp140.dll') {
    foreach ($dest in "$rt\php", "$rt\apache\bin", "$m\bin") { Copy-Item "$env:WINDIR\System32\$d" $dest -Force }
}

# ---------- Certificats HTTPS ----------
$ca = @(
    (Get-ChildItem "$Wamp\apps" -Recurse -Filter cacert.pem -ErrorAction SilentlyContinue | Sort-Object LastWriteTime | Select-Object -Last 1)
) | Where-Object { $_ }
if (-not $ca) { throw 'Aucun fichier cacert.pem trouvé (certificats HTTPS)' }
Copy-Item $ca[0].FullName "$rt\cacert.pem"

# ---------- Application : dernier commit (git archive = uniquement les fichiers suivis) ----------
Push-Location $repo
try {
    $etat = git status --porcelain
    if ($etat) { Write-Warning "Des modifications ne sont pas commitées : elles ne seront PAS dans le paquet." }
    $version = (Get-Content VERSION -Raw).Trim()
    $zip = Join-Path $env:TEMP "marouf-app-$version.zip"
    git archive --format=zip -o $zip HEAD
    Expand-Archive $zip -DestinationPath "$paquet\app\$version" -Force
    Remove-Item $zip
} finally { Pop-Location }

# ---------- Scripts d'installation + configuration du client ----------
New-Item -ItemType Directory -Force "$paquet\installer" | Out-Null
Copy-Item "$PSScriptRoot\installer.ps1", "$PSScriptRoot\desinstaller.ps1", "$PSScriptRoot\httpd.conf.modele", "$PSScriptRoot\php.ini.modele", "$PSScriptRoot\marouf.ico" "$paquet\installer\"
$infoClient | ConvertTo-Json | Set-Content "$paquet\installer\client.json" -Encoding UTF8
Set-Content "$paquet\installer\version.txt" $version -Encoding ASCII

$taille = [math]::Round(((Get-ChildItem $paquet -Recurse -File | Measure-Object Length -Sum).Sum) / 1MB)
Write-Host "Paquet prêt : $paquet ($taille Mo, version $version)"

# ---------- Installateur .exe (Inno Setup) ----------
$iscc = @("${env:ProgramFiles(x86)}\Inno Setup 6\ISCC.exe", "$env:ProgramFiles\Inno Setup 6\ISCC.exe", "$env:LOCALAPPDATA\Programs\Inno Setup 6\ISCC.exe") |
        Where-Object { Test-Path $_ } | Select-Object -First 1
if ($iscc) {
    & $iscc "/DSource=$paquet" "/DVersion=$version" "/DSortie=$Sortie" "/DNomClient=$($infoClient.nom)" "$PSScriptRoot\BahMarouf.iss"
    if ($LASTEXITCODE -ne 0) { throw 'Compilation Inno Setup échouée' }
    Write-Host "Installateur : $Sortie\BAH-MAROUF-Setup-$version.exe"
} else {
    Write-Warning "Inno Setup 6 n'est pas installé : seul le dossier du paquet a été créé. (winget install JRSoftware.InnoSetup)"
}
