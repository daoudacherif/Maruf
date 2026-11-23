<#
.SYNOPSIS
  Retire les services, la tâche planifiée, le pare-feu et les raccourcis de BAH - MAROUF.
  Les DONNÉES (C:\BahMarouf\donnees : base, sauvegardes) ne sont jamais effacées.
#>
param([string]$Racine = 'C:\BahMarouf')
$ErrorActionPreference = 'Continue'

# Dernière sauvegarde avant de tout arrêter
$php = Join-Path $Racine 'runtime\php\php.exe'
$agent = Join-Path $Racine 'app\sync\agent.php'
if ((Test-Path $php) -and (Test-Path $agent)) {
    & $php -c (Join-Path $Racine 'runtime\php\php.ini') $agent 2>$null | Out-Null
}

Unregister-ScheduledTask -TaskName 'BAH-MAROUF Synchronisation' -Confirm:$false -ErrorAction SilentlyContinue
foreach ($s in 'BahMaroufWeb', 'BahMaroufBDD') {
    if (Get-Service $s -ErrorAction SilentlyContinue) {
        Stop-Service $s -Force -ErrorAction SilentlyContinue
        & sc.exe delete $s | Out-Null
    }
}
& netsh advfirewall firewall delete rule name="BAH-MAROUF" | Out-Null
foreach ($d in @([Environment]::GetFolderPath('CommonDesktopDirectory'), (Join-Path ([Environment]::GetFolderPath('CommonStartMenu')) 'Programs'))) {
    Remove-Item (Join-Path $d 'BAH - MAROUF.lnk') -ErrorAction SilentlyContinue
}
$app = Join-Path $Racine 'app'
if (Test-Path $app) { cmd /c rmdir "$app" | Out-Null }
Write-Host "BAH - MAROUF désinstallé. Les données sont conservées dans $Racine\donnees."
