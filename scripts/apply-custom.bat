@echo off
setlocal enabledelayedexpansion

echo ============================================================
echo   e-Rapor SMK Custom Carry-Over Installer
echo   Branch: lokal/erapor-sekolah
echo ============================================================
echo.

set "DEFAULT_REPO=C:\eRaporSMK\dataweb"
set /p "REPO_PATH=Lokasi folder dataweb [%DEFAULT_REPO%]: "
if "%REPO_PATH%"=="" set "REPO_PATH=%DEFAULT_REPO%"

if not exist "%REPO_PATH%" (
    echo [ERROR] Folder tidak ditemukan: "%REPO_PATH%"
    echo Pastikan e-Rapor SMK 8.0.0 sudah di-install terlebih dahulu.
    pause
    exit /b 1
)

echo.
echo Pilih mode instalasi:
echo   [1] Offline Mode (Default - tanpa Git/Node/Composer)
echo   [2] Git Hybrid Mode (Checkout lokal/erapor-sekolah dari fork_pribadi)
echo.
set /p "MODE_CHOICE=Pilihan Anda [1]: "
if "%MODE_CHOICE%"=="" set "MODE_CHOICE=1"

set "SCRIPT_DIR=%~dp0"
set "PS_SCRIPT=%SCRIPT_DIR%restore-custom.ps1"
set "PATCH_ZIP=%SCRIPT_DIR%erapor-custom-patch.zip"
set "VENDOR_ZIP=%SCRIPT_DIR%vendor.zip"

if not exist "%PS_SCRIPT%" (
    echo [ERROR] restore-custom.ps1 tidak ditemukan di "%SCRIPT_DIR%"
    pause
    exit /b 1
)

set "EXTRA_ARGS="
if exist "%PATCH_ZIP%" set "EXTRA_ARGS=%EXTRA_ARGS% -PatchZip "%PATCH_ZIP%""
if exist "%VENDOR_ZIP%" set "EXTRA_ARGS=%EXTRA_ARGS% -VendorZip "%VENDOR_ZIP%""

if "%MODE_CHOICE%"=="1" (
    echo.
    echo [INFO] Menjalankan Offline Mode...
    powershell -NoProfile -ExecutionPolicy Bypass -File "%PS_SCRIPT%" -RepoPath "%REPO_PATH%" -OfflinePatchOnly %EXTRA_ARGS%
) else if "%MODE_CHOICE%"=="2" (
    echo.
    echo [INFO] Menjalankan Git Hybrid Mode...
    powershell -NoProfile -ExecutionPolicy Bypass -File "%PS_SCRIPT%" -RepoPath "%REPO_PATH%" %EXTRA_ARGS%
) else (
    echo [ERROR] Pilihan tidak valid: "%MODE_CHOICE%"
    pause
    exit /b 1
)

if errorlevel 1 (
    echo.
    echo [ERROR] Proses carry-over gagal. Periksa pesan error di atas.
    pause
    exit /b 1
)

echo.
echo ============================================================
echo   CARRY-OVER SELESAI!
echo ============================================================
echo   CATATAN PENTING:
echo   1. JANGAN menimpa dengan patch_erapor.zip standar dari
echo      Synchronizer karena patch tersebut sudah terintegrasi
echo      di dalam paket custom ini.
echo   2. Silakan restore database sekolah Anda melalui menu
echo      Pengaturan -^> Backup/Restore di e-Rapor SMK.
echo   3. Lakukan hard-refresh browser (Ctrl + Shift + R).
echo ============================================================
echo.
pause
exit /b 0
