[Setup]
AppName=PrintKaro Agent
AppVersion=1.1.0
AppPublisher=PrintKaro
DefaultDirName={localappdata}\Programs\PrintKaro Agent
PrivilegesRequired=lowest
DefaultGroupName=PrintKaro Agent
OutputDir=dist
OutputBaseFilename=PrintKaro-Agent-Setup
Compression=lzma
SolidCompression=yes
ArchitecturesInstallIn64BitMode=x64compatible
UninstallDisplayIcon={app}\PrintKaro-Agent.exe

[Tasks]
Name: "desktopicon"; Description: "Create a &desktop shortcut"; GroupDescription: "Additional shortcuts:"
Name: "autostart"; Description: "Start PrintKaro Agent automatically with Windows"; GroupDescription: "Startup:"

[Files]
Source: "dist\PrintKaro-Agent.exe"; DestDir: "{app}"; Flags: ignoreversion

[Icons]
Name: "{group}\PrintKaro Agent"; Filename: "{app}\PrintKaro-Agent.exe"
Name: "{group}\Uninstall PrintKaro Agent"; Filename: "{uninstallexe}"
Name: "{autodesktop}\PrintKaro Agent"; Filename: "{app}\PrintKaro-Agent.exe"; Tasks: desktopicon

[Registry]
Root: HKCU; Subkey: "Software\Microsoft\Windows\CurrentVersion\Run"; ValueType: string; ValueName: "PrintKaroAgent"; ValueData: """{app}\PrintKaro-Agent.exe"""; Flags: uninsdeletevalue; Tasks: autostart

[Run]
Filename: "{app}\PrintKaro-Agent.exe"; Description: "Launch PrintKaro Agent"; Flags: nowait postinstall skipifsilent
