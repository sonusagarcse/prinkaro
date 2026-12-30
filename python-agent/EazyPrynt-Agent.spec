# -*- mode: python ; coding: utf-8 -*-


a = Analysis(
    ['c:/xampp/htdocs/print_project/python-agent/main.py'],
    pathex=[],
    binaries=[('C:/WINDOWS/System32/mfc140u.dll', '.'), ('C:/WINDOWS/System32/mfc140u.dll', 'pythonwin'), ('C:/WINDOWS/System32/mfc140.dll', '.'), ('C:/WINDOWS/System32/mfc140.dll', 'pythonwin'), ('C:/WINDOWS/System32/mfc140enu.dll', '.'), ('C:/WINDOWS/System32/mfc140enu.dll', 'pythonwin'), ('C:/WINDOWS/System32/vcruntime140.dll', '.'), ('C:/WINDOWS/System32/vcruntime140_1.dll', '.'), ('C:/WINDOWS/System32/msvcp140.dll', '.')],
    datas=[('c:/xampp/htdocs/print_project/python-agent/assets', 'assets')],
    hiddenimports=[],
    hookspath=[],
    hooksconfig={},
    runtime_hooks=[],
    excludes=['numpy', 'pandas', 'matplotlib', 'scipy', 'tkinter', 'PySide6.QtQml', 'PySide6.QtQuick', 'PySide6.QtWebEngineCore', 'PySide6.QtWebEngineWidgets', 'PySide6.QtMultimedia', 'PySide6.Qt3DCore', 'PySide6.QtSql'],
    noarchive=False,
    optimize=0,
)
pyz = PYZ(a.pure)

exe = EXE(
    pyz,
    a.scripts,
    [],
    exclude_binaries=True,
    name='EazyPrynt-Agent',
    debug=False,
    bootloader_ignore_signals=False,
    strip=False,
    upx=True,
    console=False,
    disable_windowed_traceback=False,
    argv_emulation=False,
    target_arch=None,
    codesign_identity=None,
    entitlements_file=None,
    icon=['c:/xampp/htdocs/print_project/python-agent/assets/printkaro.ico'],
)
coll = COLLECT(
    exe,
    a.binaries,
    a.datas,
    strip=False,
    upx=True,
    upx_exclude=[],
    name='EazyPrynt-Agent',
)
