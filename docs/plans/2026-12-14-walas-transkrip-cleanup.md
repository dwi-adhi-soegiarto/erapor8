# Wali Kelas Transkrip Nilai Cleanup Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Restore `TranskripNilaiHalaman.vue` from git history (`07f1623d`) so `/walas/transkrip-nilai` is not blank, remove the `Transkrip Nilai` menu item from Wali Kelas navigation (`vertical/walas.js` and `horizontal/walas.js`), and rebuild Vite assets.

**Architecture:** Restore the missing Vue component via `git checkout 07f1623d -- resources/js/components/TranskripNilaiHalaman.vue`, remove the `walas-transkrip-nilai` navigation entry from both vertical and horizontal Walas menus, and run `npm run build` in `c:\eRaporSMK\dataweb`.

**Tech Stack:** Vue 3, Vite, Git

---

### Task 1: Restore `TranskripNilaiHalaman.vue`

**Files:**
- Restore: `c:\eRaporSMK\dataweb\resources\js\components\TranskripNilaiHalaman.vue`

**Step 1: Restore the component from commit `07f1623d`**

Run: `git -C c:\eRaporSMK\dataweb checkout 07f1623d -- resources/js/components/TranskripNilaiHalaman.vue`
Expected: Command exits with code 0 and `resources/js/components/TranskripNilaiHalaman.vue` exists.

---

### Task 2: Remove `Transkrip Nilai` from Wali Kelas Navigation

**Files:**
- Modify: `c:\eRaporSMK\dataweb\resources\js\navigation\vertical\walas.js:69-76`
- Modify: `c:\eRaporSMK\dataweb\resources\js\navigation\horizontal\walas.js:69-76`

**Step 1: Remove the `Transkrip Nilai` menu object from `vertical/walas.js`**

Remove lines 69-76:
```js
      {
        // PDF transkrip Kelas X–XII siswa rombel wali kelas ini saja
        title: 'Transkrip Nilai',
        to: 'walas-transkrip-nilai',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Wali',
      },
```

**Step 2: Remove the `Transkrip Nilai` menu object from `horizontal/walas.js`**

Remove the identical `walas-transkrip-nilai` object from `horizontal/walas.js`.

---

### Task 3: Rebuild Vite Assets & Commit

**Step 1: Run Vite build**

Run: `npm --prefix c:\eRaporSMK\dataweb run build`
Expected: Build succeeds with `built in ...` and no errors.

**Step 2: Commit changes**

```bash
git -C c:\eRaporSMK\dataweb add resources/js/components/TranskripNilaiHalaman.vue resources/js/navigation/vertical/walas.js resources/js/navigation/horizontal/walas.js public/build/
git -C c:\eRaporSMK\dataweb commit -m "fix(walas): restore TranskripNilaiHalaman and remove Transkrip Nilai from walas menu"
```
