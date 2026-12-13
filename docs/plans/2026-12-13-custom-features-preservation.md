# Custom Features Preservation Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Ensure custom e-Rapor SMK features on `lokal/erapor-sekolah` survive official `.exe` reinstalls, new PC setups, and upstream `git pull` updates without overwriting `.env`, `storage/`, or local databases.

**Architecture:** Maintain `fork_pribadi` (`lokal/erapor-sekolah`) as the Git source of truth while providing three PowerShell scripts (`sync-upstream.ps1`, `export-patch.ps1`, `restore-custom.ps1`) backed by a shared helper (`scripts/lib/Common.ps1`). A copy of these scripts is installed to `C:\eRaporSMK\custom-tools\` outside `dataweb` so they survive `.exe` installer overwrites, and `app/Console/Commands/Version.php` is guarded against raw `git pull origin main`.

**Tech Stack:** PowerShell 5.1+, Git, `tar` (Windows 10/11 built-in), PHP 8.2 / Laravel Artisan, PHPUnit.

---

### Task 1: Guard `app/Console/Commands/Version.php` Against Raw `git pull`

**Files:**
- Modify: `app/Console/Commands/Version.php:81-91`
- Test: `tests/Feature/VersionCommandGuardTest.php`

**Step 1: Write the failing test**

Create `tests/Feature/VersionCommandGuardTest.php`:

```php
<?php

namespace Tests\Feature;

use Tests\TestCase;

class VersionCommandGuardTest extends TestCase
{
    public function test_version_command_source_has_no_active_git_pull_or_stash(): void
    {
        $source = file_get_contents(app_path('Console/Commands/Version.php'));
        $this->assertIsString($source);

        $lines = preg_split('/\R/', $source);
        $activeDangerousCalls = [];

        foreach ($lines as $index => $line) {
            $trimmed = ltrim($line);
            if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*')) {
                continue;
            }
            if (preg_match('/exec\s*\(\s*["\']git\s+(pull|stash|clean)\b/i', $trimmed)) {
                $activeDangerousCalls[] = ($index + 1) . ': ' . $trimmed;
            }
        }

        $this->assertSame([], $activeDangerousCalls, 'Version.php must not contain active exec("git pull/stash/clean") calls.');
    }
}
```

**Step 2: Run test to verify it fails**

Run: `C:\eRaporSMK\php\php.exe artisan test tests/Feature/VersionCommandGuardTest.php`  
Expected: FAIL asserting that `85: exec("git stash");` and `87: exec("git pull origin main");` are present.

**Step 3: Write minimal implementation**

Edit `app/Console/Commands/Version.php:81-91`:

```php
    private function prosesUpdate(){
        $this->error('Update otomatis via "git pull origin main" dinonaktifkan pada branch custom.');
        $this->warn('Gunakan scripts/sync-upstream.ps1 (atau C:\eRaporSMK\custom-tools\sync-upstream.ps1) agar fitur custom tidak tertimpa.');
        return self::FAILURE;
    }
```

**Step 4: Run test to verify it passes**

Run: `C:\eRaporSMK\php\php.exe -l app/Console/Commands/Version.php; C:\eRaporSMK\php\php.exe artisan test tests/Feature/VersionCommandGuardTest.php`  
Expected: `No syntax errors detected` and `PASS (1 test, 2 assertions)`.

**Step 5: Commit**

```powershell
git add app/Console/Commands/Version.php tests/Feature/VersionCommandGuardTest.php
git commit -m "fix(update): guard Version::prosesUpdate against raw git pull/stash"
```

---

### Task 2: Shared Helper (`scripts/lib/Common.ps1`) & `scripts/sync-upstream.ps1`

**Files:**
- Create: `scripts/lib/Common.ps1`
- Create: `scripts/sync-upstream.ps1`
- Test: `scripts/tests/Test-SyncUpstream.ps1`

**Step 1: Write the failing test**

Create `scripts/tests/Test-SyncUpstream.ps1` that spins up temporary bare `origin` and `fork_pribadi` repos + a working clone in `$env:TEMP\erapor_test_sync_*`, and asserts:
1. Dirty working tree causes `sync-upstream.ps1` to exit non-zero without merging.
2. Clean `lokal/erapor-sekolah` merges new `origin/main` commit and pushes to `fork_pribadi` while preserving custom commits.
3. If `origin/main` introduces an active `exec("git pull origin main")` in `app/Console/Commands/Version.php`, `sync-upstream.ps1` exits non-zero with a warning before pushing.
4. Merge conflict stops cleanly without pushing.

**Step 2: Run test to verify it fails**

Run: `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/tests/Test-SyncUpstream.ps1`  
Expected: FAIL because `scripts/sync-upstream.ps1` does not exist.

**Step 3: Write minimal implementation**

Create `scripts/lib/Common.ps1` with:
- `Resolve-PhpBinary`: checks `php` in `PATH`, falls back to `C:\eRaporSMK\php\php.exe`.
- `Test-GitWorkingTreeClean`: runs `git -C $RepoPath status --porcelain`.
- `Test-VersionPhpSafe`: scans `app/Console/Commands/Version.php` for uncommented `exec(...git pull/stash/clean...)`.

Create `scripts/sync-upstream.ps1` with parameters `-RepoPath` (default `C:\eRaporSMK\dataweb`), `-TargetBranch` (`lokal/erapor-sekolah`), `-UpstreamRemote` (`origin`), `-ForkRemote` (`fork_pribadi`), `-SkipBuild` (switch, used in unit tests/dry-runs), `-SkipPush` (switch):
1. Verify clean working tree and active branch == `$TargetBranch`.
2. `git fetch $UpstreamRemote` and `git fetch $ForkRemote`.
3. `git merge "$UpstreamRemote/main" --no-edit`; on non-zero exit, print conflicted files via `git diff --name-only --diff-filter=U` and exit `1`.
4. Run `Test-VersionPhpSafe`; if unsafe, print `[WARNING]` and exit `2` before build/push.
5. Unless `-SkipBuild`: run `composer install --no-dev --optimize-autoloader` (when `composer` exists and `composer.lock` changed in merge), `npm run build` (when `npm` exists and `resources/` or `package.json` changed), and `& $php artisan app:update`.
6. Unless `-SkipPush`: `git push $ForkRemote $TargetBranch`.

**Step 4: Run test to verify it passes**

Run: `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/tests/Test-SyncUpstream.ps1`  
Expected: `PASS: All sync-upstream tests passed.`

**Step 5: Commit**

```powershell
git add scripts/lib/Common.ps1 scripts/sync-upstream.ps1 scripts/tests/Test-SyncUpstream.ps1
git commit -m "feat(scripts): add sync-upstream.ps1 with Version.php post-merge guard"
```

---

### Task 3: Patch Bundle Exporter (`scripts/export-patch.ps1`)

**Files:**
- Create: `scripts/export-patch.ps1`
- Test: `scripts/tests/Test-ExportPatch.ps1`

**Step 1: Write the failing test**

Create `scripts/tests/Test-ExportPatch.ps1` that sets up a temp repo with `origin/main`, a custom commit touching `app/Custom/Feature.php` and `resources/js/custom.js`, a dummy `public/build/manifest.json`, plus `.env`, `storage/logs/laravel.log`, and `database/test.sqlite`, then runs `export-patch.ps1 -SkipBuild` and verifies via `tar -tf`:
1. `app/Custom/Feature.php`, `resources/js/custom.js`, `public/build/manifest.json`, and `custom-patch-info.txt` are present with full paths.
2. `.env`, `storage/logs/laravel.log`, `database/test.sqlite`, and `docs/` are NOT in the archive.

**Step 2: Run test to verify it fails**

Run: `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/tests/Test-ExportPatch.ps1`  
Expected: FAIL because `scripts/export-patch.ps1` does not exist.

**Step 3: Write minimal implementation**

Create `scripts/export-patch.ps1` with parameters `-RepoPath`, `-OutputZip` (default `C:\eRaporSMK\custom-tools\erapor-custom-patch.zip`), `-UpstreamRef` (`origin/main`), `-SkipBuild`:
1. Verify clean working tree (unless `-AllowDirty`).
2. Unless `-SkipBuild`, run `npm run build` in `$RepoPath`.
3. Collect `git -C $RepoPath diff --name-only --diff-filter=ACMR "$UpstreamRef...HEAD"`, excluding `^\.env`, `^storage/`, `\.sqlite$`, `^docs/`, `^\.git`.
4. Also collect deleted files (`--diff-filter=D`) and write `custom-patch-info.txt` into a staging list or temp manifest inside `$RepoPath` (removed after `tar`).
5. Include `public/build` if present, then package using `tar -a -c -f $OutputZip -C $RepoPath ...` (never `Compress-Archive`).

**Step 4: Run test to verify it passes**

Run: `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/tests/Test-ExportPatch.ps1`  
Expected: `PASS: All export-patch tests passed.`

**Step 5: Commit**

```powershell
git add scripts/export-patch.ps1 scripts/tests/Test-ExportPatch.ps1
git commit -m "feat(scripts): add export-patch.ps1 for offline/no-node custom bundle"
```

---

### Task 4: Post-Reinstall Recovery (`scripts/restore-custom.ps1`)

**Files:**
- Create: `scripts/restore-custom.ps1`
- Test: `scripts/tests/Test-RestoreCustom.ps1`

**Step 1: Write the failing test**

Create `scripts/tests/Test-RestoreCustom.ps1` testing both modes on isolated temp directories:
1. **Git Mode (simulated `.exe` reinstall):** target folder has NO `.git`, has `.env` (`APP_KEY=local-secret`), and has a conflicting untracked `app/Custom/Feature.php` (`installer-version`). Run `restore-custom.ps1 -RepoPath $target -ForkUrl $bareFork -OriginUrl $bareOrigin -SkipArtisan -SkipBuild`. Assert `.env` is unchanged, `app/Custom/Feature.php` matches `lokal/erapor-sekolah`, and the old untracked file was backed up under `$BackupRoot`.
2. **Offline `-PatchZip` Mode:** target folder has NO `.git` and has `.env` (`APP_KEY=local-secret`). Run `restore-custom.ps1 -RepoPath $target -PatchZip $zipPath -OfflinePatchOnly -SkipArtisan`. Assert `.env` is unchanged and `app/Custom/Feature.php` + `public/build/manifest.json` are restored.

**Step 2: Run test to verify it fails**

Run: `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/tests/Test-RestoreCustom.ps1`  
Expected: FAIL because `scripts/restore-custom.ps1` does not exist.

**Step 3: Write minimal implementation**

Create `scripts/restore-custom.ps1` with parameters `-RepoPath`, `-ForkUrl` (`https://github.com/dwi-adhi-soegiarto/erapor8.git`), `-OriginUrl` (`https://github.com/eraporsmk/erapor8.git`), `-TargetBranch` (`lokal/erapor-sekolah`), `-PatchZip`, `-OfflinePatchOnly`, `-BackupRoot` (`C:\eRaporSMK\custom-tools`), `-SkipBuild`, `-SkipArtisan`:
1. Back up `.env` (if present) to `$BackupRoot\backup_<timestamp>\.env.bak`.
2. If `-OfflinePatchOnly`: extract `-PatchZip` via `tar -xf $PatchZip -C $RepoPath` (excluding `.env` safety), then unless `-SkipArtisan` run `& $php artisan app:update`.
3. Otherwise (Git Mode):
   - If `.git` missing, run `git -C $RepoPath init`, `git config --global --add safe.directory $RepoPath`, and configure `origin` / `fork_pribadi` remotes.
   - `git -C $RepoPath fetch fork_pribadi` and `git -C $RepoPath fetch origin`.
   - Detect any untracked files in `$RepoPath` that exist in `fork_pribadi/$TargetBranch`; move them to `$BackupRoot\backup_<timestamp>\` before checkout.
   - `git -C $RepoPath checkout -B $TargetBranch "fork_pribadi/$TargetBranch"`.
   - If `npm` is available and not `-SkipBuild`, run `composer install --no-dev` (if `composer` exists) and `npm run build`. Else if `-PatchZip` is provided, extract only `public/build` from `-PatchZip`. Else warn user to provide `-PatchZip` or run `npm run build`.
   - Unless `-SkipArtisan`, run `& $php artisan app:update`.

**Step 4: Run test to verify it passes**

Run: `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/tests/Test-RestoreCustom.ps1`  
Expected: `PASS: All restore-custom tests passed.`

**Step 5: Commit**

```powershell
git add scripts/restore-custom.ps1 scripts/tests/Test-RestoreCustom.ps1
git commit -m "feat(scripts): add restore-custom.ps1 for post-reinstall and new-PC recovery"
```

---

### Task 5: External Tools Installer (`scripts/install-tools.ps1`) & Full Verification

**Files:**
- Create: `scripts/install-tools.ps1`

**Step 1: Write `scripts/install-tools.ps1`**

Copies `scripts/lib/Common.ps1`, `scripts/sync-upstream.ps1`, `scripts/export-patch.ps1`, and `scripts/restore-custom.ps1` to `C:\eRaporSMK\custom-tools\` (preserving `lib/` subfolder) so they survive `dataweb` overwrites by `.exe` installers.

**Step 2: Run full verification suite**

Run:
1. PowerShell AST syntax check on all `scripts/*.ps1`, `scripts/lib/*.ps1`, and `scripts/tests/*.ps1`.
2. `C:\eRaporSMK\php\php.exe artisan test tests/Feature/VersionCommandGuardTest.php`
3. `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/tests/Test-SyncUpstream.ps1`
4. `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/tests/Test-ExportPatch.ps1`
5. `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/tests/Test-RestoreCustom.ps1`
6. `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/install-tools.ps1`

Expected: All syntax checks, PHPUnit test, and all 3 PowerShell test suites pass; `C:\eRaporSMK\custom-tools\` populated.

**Step 3: Commit & Push to `fork_pribadi`**

```powershell
git add scripts/install-tools.ps1
git commit -m "feat(scripts): add install-tools.ps1 to deploy external custom-tools"
git push fork_pribadi lokal/erapor-sekolah
```
