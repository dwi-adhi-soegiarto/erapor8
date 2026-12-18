# e-Rapor SMK Custom Carry-Over Package Design

**Date:** 2026-12-18  
**Branch:** `lokal/erapor-sekolah`  
**Status:** Approved

## Goal
Create a self-contained, hybrid portable carry-over package (`erapor-custom-carryover.zip`) that upgrades a fresh SourceForge e-Rapor SMK 8.0.0 installation on a new computer to our custom `lokal/erapor-sekolah` build—working offline without Git/Node/Composer while also supporting Git Hybrid mode, preserving `.env`/database, and avoiding `patch_erapor.zip` conflicts.

## Key Findings & Compatibility
- **Synchronizer `patch_erapor` Overlap:** All 5 files in `c:\synchronizer\patch_erapor\` (`UpdateSmt.php`, `functions.php`, `AuthController.php`, `SettingController.php`, `SinkronisasiController.php`) are already customized and merged in `lokal/erapor-sekolah`. On the new PC, users **must not** overwrite with upstream `patch_erapor.zip` after applying the carry-over bundle.
- **Composer Dependency Delta:** `lokal/erapor-sekolah` adds `laravel/socialite` in `composer.json`/`composer.lock`. A fresh 8.0.0 installer lacks this in `vendor/`, so the carry-over bundle must include a `--no-dev` `vendor.zip` snapshot.
- **Database Restore Safety:** `lokal/erapor-sekolah` includes `PostgresRestoreService` and atomic selective per-semester restore, so applying the carry-over package *before* restoring the school database ensures the fixed restore engine is used.

## Architecture & Bundle Layout
`export-patch.ps1` produces `C:\eRaporSMK\custom-tools\erapor-custom-carryover.zip` (when `-CarryOverZip` is specified or by default alongside `erapor-custom-patch.zip`) containing:
```text
erapor-custom-carryover.zip
├── apply-custom.bat              # Interactive Windows launcher (Offline / Git Hybrid)
├── restore-custom.ps1            # Enhanced restore engine
├── lib/
│   └── Common.ps1                # Shared PowerShell helpers
├── erapor-custom-patch.zip       # Git diff (origin/main...HEAD) + public/build + custom-patch-info.txt
└── vendor.zip                    # Full --no-dev vendor/ snapshot matching composer.lock
```

## Execution Flow on New PC
1. Install e-Rapor SMK 8.0.0 from SourceForge.
2. Extract `erapor-custom-carryover.zip` and run `apply-custom.bat`.
3. `apply-custom.bat` detects `C:\eRaporSMK\dataweb` (or prompts for custom path) and lets the user choose:
   - `[1] Offline Mode (Default)`: Extracts `erapor-custom-patch.zip` (excluding `.env*`, `storage/*`, `*.sqlite`, `.git*`), deletes any files listed under `DeletedFiles` in `custom-patch-info.txt`, and extracts `vendor.zip` if `vendor.zip` exists.
   - `[2] Git Hybrid Mode`: Initializes/fetches `fork_pribadi` + `origin`, checks out `lokal/erapor-sekolah`, runs `composer install --no-dev` (falling back to `vendor.zip` if `composer` is missing) and `npm run build` (falling back to `public/build` from `erapor-custom-patch.zip` if `npm` is missing).
4. Both modes back up `.env` beforehand, then run post-update Artisan commands using `Resolve-PhpBinary`:
   - `php artisan optimize:clear`
   - `php artisan app:update`
   - `php artisan app:update-smt`
   - `php artisan config:cache`
   - `php artisan route:cache`
5. Final reminder warns not to apply upstream `patch_erapor.zip` and to restore the school database via **Pengaturan → Backup/Restore**, then hard-refresh (`Ctrl + Shift + R`).
