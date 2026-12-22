/**
 * Engine murni Simulasi / Prediksi Eligible (What-If) — 100% read-only client-side.
 */

export function hitungKuota(totalSiswa, persen, pembulatan = 'atas') {
  const n = Number(totalSiswa) || 0
  const p = Number(persen) || 0
  if (n <= 0 || p <= 0) return { mentah: 0, kuota: 0 }

  const mentah = (n * p) / 100
  const kuota = pembulatan === 'bawah'
    ? Math.floor(mentah + 1e-9)
    : Math.ceil(mentah - 1e-9)

  return {
    mentah: Math.round(mentah * 100) / 100,
    kuota: Math.max(0, Math.min(n, kuota)),
  }
}

/**
 * Hitung perbandingan Sebelum vs Sesudah.
 *
 * @param {Array} siswaAsli - hasil.siswa dari GET /api/rekap-eligible/data
 * @param {Object} opsi
 *   - persenAwal: number
 *   - pembulatanAwal: 'atas'|'bawah'
 *   - persenBaru: number
 *   - pembulatanBaru: 'atas'|'bawah'
 *   - deltaGlobal: number (-10..+10) diterapkan ke prediksi nilai semester berikutnya
 *   - pakaiSemesterBaru: boolean (jika true, menambah 1 semester simulasi dengan bobot 1)
 *   - overrides: Record<string, number|string|null> (override nilai semester berikutnya per peserta_didik_id)
 *   - wajibLengkap: boolean
 */
export function hitungSimulasi(siswaAsli = [], opsi = {}) {
  const {
    persenBaru = 40,
    pembulatanBaru = 'atas',
    deltaGlobal = 0,
    pakaiSemesterBaru = true,
    overrides = {},
    wajibLengkap = false,
  } = opsi

  const totalSiswa = siswaAsli.length
  const { mentah: kuotaMentahBaru, kuota: kuotaBaru } = hitungKuota(totalSiswa, persenBaru, pembulatanBaru)

  const rows = siswaAsli.map(s => {
    const rataAsli = s.rata_rata !== null && s.rata_rata !== undefined ? Number(s.rata_rata) : null
    const jmlSem = Number(s.banyak_nilai) > 0
      ? Object.values(s.per_semester || {}).filter(v => v && v.rata_rata !== null && v.rata_rata !== undefined).length
      : 0

    const overrideRaw = overrides[s.peserta_didik_id]
    const hasOverride = overrideRaw !== undefined && overrideRaw !== null && String(overrideRaw).trim() !== ''
    const overrideVal = hasOverride ? Number(overrideRaw) : null

    let rataSimulasi = rataAsli
    let nilaiPrediksiSemBaru = null

    if (rataAsli !== null) {
      if (pakaiSemesterBaru) {
        const basePrediksi = hasOverride && Number.isFinite(overrideVal)
          ? overrideVal
          : rataAsli + Number(deltaGlobal || 0)
        nilaiPrediksiSemBaru = Math.max(0, Math.min(100, Math.round(basePrediksi * 100) / 100))
        const pembagi = Math.max(1, jmlSem)
        rataSimulasi = Math.round((((rataAsli * pembagi) + nilaiPrediksiSemBaru) / (pembagi + 1)) * 100) / 100
      } else {
        const adjusted = hasOverride && Number.isFinite(overrideVal)
          ? overrideVal
          : rataAsli + Number(deltaGlobal || 0)
        rataSimulasi = Math.max(0, Math.min(100, Math.round(adjusted * 100) / 100))
      }
    }

    const statusAsli = s.status || 'tidak_eligible'
    const isEligibleAsli = statusAsli === 'eligible'
    const eligibleKandidat = rataSimulasi !== null && (!wajibLengkap || Boolean(s.lengkap))

    return {
      ...s,
      rata_asli: rataAsli,
      peringkat_asli: s.peringkat ?? null,
      status_asli: statusAsli,
      is_eligible_asli: isEligibleAsli,
      nilai_prediksi_sem_baru: nilaiPrediksiSemBaru,
      has_override: hasOverride,
      rata_simulasi: rataSimulasi,
      eligible_kandidat: eligibleKandidat,
    }
  })

  // Urutkan kandidat untuk peringkat simulasi
  const kandidat = rows.filter(r => r.eligible_kandidat)
  const nonKandidat = rows.filter(r => !r.eligible_kandidat)

  kandidat.sort((a, b) => {
    const cmp = (b.rata_simulasi ?? -1) - (a.rata_simulasi ?? -1)
    if (cmp !== 0) return cmp

    return String(a.nama || '').localeCompare(String(b.nama || ''))
  })

  // Nilai batas kuota baru (rata_simulasi siswa peringkat terakhir yang masuk kuota)
  const idxBatas = kuotaBaru > 0 && kandidat.length > 0 ? Math.min(kuotaBaru, kandidat.length) - 1 : -1
  const nilaiBatasBaru = idxBatas >= 0 ? kandidat[idxBatas].rata_simulasi : null

  kandidat.forEach((r, idx) => {
    r.peringkat_baru = idx + 1
    r.is_eligible_baru = idx < kuotaBaru
    r.status_baru = r.is_eligible_baru ? 'eligible' : 'tidak_eligible'
  })

  nonKandidat.forEach(r => {
    r.peringkat_baru = null
    r.is_eligible_baru = false
    r.status_baru = r.rata_simulasi === null ? 'belum_ada_nilai' : 'belum_lengkap'
  })

  let naik = 0
  let turun = 0
  let tetapEligible = 0
  let tetapTidak = 0
  let borderline = 0

  const hasil = [...kandidat, ...nonKandidat].map(r => {
    let transisi = 'tetap_tidak'
    if (!r.is_eligible_asli && r.is_eligible_baru) {
      transisi = 'naik'
      naik++
    } else if (r.is_eligible_asli && !r.is_eligible_baru) {
      transisi = 'turun'
      turun++
    } else if (r.is_eligible_asli && r.is_eligible_baru) {
      transisi = 'tetap_eligible'
      tetapEligible++
    } else {
      tetapTidak++
    }

    const deltaPeringkat = (r.peringkat_asli !== null && r.peringkat_baru !== null)
      ? r.peringkat_asli - r.peringkat_baru
      : 0

    const selisihBatas = (r.rata_simulasi !== null && nilaiBatasBaru !== null)
      ? Math.round((r.rata_simulasi - nilaiBatasBaru) * 100) / 100
      : null

    const isBorderline = selisihBatas !== null && Math.abs(selisihBatas) <= 1.0
    if (isBorderline) borderline++

    return {
      ...r,
      transisi,
      delta_peringkat: deltaPeringkat,
      selisih_batas: selisihBatas,
      is_borderline: isBorderline,
    }
  })

  return {
    ringkasan: {
      total_siswa: totalSiswa,
      kuota_mentah_baru: kuotaMentahBaru,
      kuota_baru: kuotaBaru,
      nilai_batas_baru: nilaiBatasBaru,
      naik,
      turun,
      tetap_eligible: tetapEligible,
      tetap_tidak: tetapTidak,
      borderline,
    },
    siswa: hasil,
  }
}
