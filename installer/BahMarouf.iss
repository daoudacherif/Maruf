; Installateur BAH - MAROUF (Inno Setup 6). Compilé par installer\build.ps1 :
;   ISCC /DSource=<paquet> /DVersion=<x.y.z> /DSortie=<dossier> /DNomClient=<nom> BahMarouf.iss

#ifndef Source
  #error "Lancez installer\build.ps1 (il définit Source, Version, Sortie)"
#endif

[Setup]
AppId={{6F2B7C1E-4B8E-4E0B-9C51-BA4A0A1F7E21}
AppName=BAH - MAROUF
AppVersion={#Version}
AppPublisher=BAH - MAROUF
DefaultDirName=C:\BahMarouf
DisableDirPage=yes
DisableProgramGroupPage=yes
OutputDir={#Sortie}
OutputBaseFilename=BAH-MAROUF-Setup-{#Version}
Compression=lzma2/ultra64
SolidCompression=yes
ArchitecturesAllowed=x64compatible
ArchitecturesInstallIn64BitMode=x64compatible
MinVersion=10.0
PrivilegesRequired=admin
WizardStyle=modern
SetupIconFile={#Source}\app\{#Version}\favicon.ico
UninstallDisplayIcon={app}\app\favicon.ico
; Les données ne sont jamais supprimées par la désinstallation
UninstallFilesDir={app}\installer\desinstallation

[Languages]
Name: "fr"; MessagesFile: "compiler:Languages\French.isl"

[Tasks]
Name: "restaurer"; Description: "PC de remplacement : récupérer les données du magasin depuis le serveur (internet nécessaire)"; Flags: unchecked

[Files]
; Copie dans un dossier temporaire : installer.ps1 place ensuite chaque élément (et garde les données existantes)
Source: "{#Source}\*"; DestDir: "{tmp}\paquet"; Flags: recursesubdirs createallsubdirs ignoreversion

[Run]
Filename: "powershell.exe"; \
  Parameters: "-NoProfile -ExecutionPolicy Bypass -File ""{tmp}\paquet\installer\installer.ps1"" -Racine ""{app}"" {code:OptionRestaurer}"; \
  StatusMsg: "Installation de la base de données et du serveur (1 à 3 minutes)..."; Flags: runhidden waituntilterminated
Filename: "{app}\donnees\identifiants_admin.txt"; Description: "Afficher l'identifiant et le mot de passe administrateur"; \
  Flags: postinstall shellexec skipifsilent skipifdoesntexist
Filename: "{commondesktop}\BAH - MAROUF.lnk"; Description: "Ouvrir BAH - MAROUF"; Flags: postinstall shellexec skipifsilent nowait

[UninstallRun]
Filename: "powershell.exe"; Parameters: "-NoProfile -ExecutionPolicy Bypass -File ""{app}\installer\desinstaller.ps1"" -Racine ""{app}"""; \
  Flags: runhidden waituntilterminated; RunOnceId: "DesinstallerMarouf"

[Code]
function OptionRestaurer(Param: String): String;
begin
  if WizardIsTaskSelected('restaurer') then Result := '-Restaurer' else Result := '';
end;

function PrepareToInstall(var NeedsRestart: Boolean): String;
begin
  Result := '';
  if not IsWin64 then Result := 'BAH - MAROUF nécessite Windows 10 ou 11 en 64 bits.';
end;
