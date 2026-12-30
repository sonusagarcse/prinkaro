; Inno Setup script for EazyPrynt Agent v1.1.4
[Setup]
AppName=EazyPrynt Agent
AppVersion=1.1.4
AppPublisher=EazyPrynt
DefaultDirName={localappdata}\Programs\EazyPrynt Agent
DefaultGroupName=EazyPrynt Agent
OutputDir=dist
OutputBaseFilename=EazyPrynt-Agent-Setup-v1.1.4
Compression=lzma
SolidCompression=yes
PrivilegesRequired=lowest
SetupIconFile=assets\printkaro.ico
UninstallDisplayIcon={app}\EazyPrynt-Agent.exe

[Files]
Source: "dist\EazyPrynt-Agent\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs

[Icons]
Name: "{group}\EazyPrynt Agent"; Filename: "{app}\EazyPrynt-Agent.exe"
Name: "{autodesktop}\EazyPrynt Agent"; Filename: "{app}\EazyPrynt-Agent.exe"
Name: "{userstartup}\EazyPrynt Agent"; Filename: "{app}\EazyPrynt-Agent.exe"; Parameters: "--tray"

[Run]
Filename: "{app}\EazyPrynt-Agent.exe"; Description: "Launch EazyPrynt Agent"; Flags: nowait postinstall skipifsilent
