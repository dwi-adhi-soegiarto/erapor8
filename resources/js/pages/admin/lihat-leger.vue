<script setup>
definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Lihat Leger',
  },
})

const tingkatOptions = [
  { title: 'Kelas 10', value: 10 },
  { title: 'Kelas 11', value: 11 },
  { title: 'Kelas 12 (Kelas Akhir)', value: 12 },
]

const form = ref({
  tingkat: null,
  rombongan_belajar_id: null,
  semester_id: $semester?.semester_id ?? '',
  sekolah_id: $user?.sekolah_id ?? '',
  jenis: 'semester', // 'semester' | 'akhir'
  mode: 'fork', // 'fork' | 'breakdown'
})

const arrayData = ref({
  rombel: [],
  fork_semester: null,
  fork_akhir: null,
  breakdown: [],
  shared_mapel_warnings: [],
})

const loading = ref({
  rombel: false,
  body: false,
  summary: false,
  mapelSummary: false,
})

const viewTab = ref('detail') // 'detail' | 'summary' | 'mapel_summary'
const summaryFilter = ref({
  tingkat: null,
  status: 'all', // 'all' | 'issues' | 'missing' | 'down' | 'below_kkm'
  search: '',
})
const summaryData = ref({
  totals: {
    total_rombel: 0,
    rombel_bermasalah: 0,
    total_missing: 0,
    total_drop: 0,
    total_below_kkm: 0,
  },
  items: [],
})
const mapelSummaryFilter = ref({
  tingkat: null,
  status: 'all', // 'all' | 'issues' | 'missing' | 'down' | 'below_kkm'
  search: '',
})
const mapelSummaryData = ref({
  totals: {
    total_mapel: 0,
    mapel_bermasalah: 0,
    total_missing: 0,
    total_drop: 0,
    total_below_kkm: 0,
  },
  items: [],
})
const expandedMapelKeys = ref([])
const expandedBreakdown = ref([])

const errorMessage = ref('')
const urut = ref('nama')

const extractErrorMessage = (err, fallback) => {
  const data = err?.data ?? err?.response?._data
  if (data?.errors && typeof data.errors === 'object') {
    const firstKey = Object.keys(data.errors)[0]
    const firstMsg = Array.isArray(data.errors[firstKey]) ? data.errors[firstKey][0] : data.errors[firstKey]
    if (firstMsg) return String(firstMsg)
  }
  if (data?.message) return String(data.message)
  if (err?.message) return String(err.message)
  return fallback
}

const resetDataState = () => {
  arrayData.value.fork_semester = null
  arrayData.value.fork_akhir = null
  arrayData.value.breakdown = []
  arrayData.value.shared_mapel_warnings = []
}

const fetchRombel = async () => {
  errorMessage.value = ''
  form.value.rombongan_belajar_id = null
  arrayData.value.rombel = []
  resetDataState()

  if (!form.value.tingkat) return
  if (!form.value.sekolah_id || !form.value.semester_id) {
    errorMessage.value = 'Identitas sekolah atau semester aktif tidak tersedia. Silakan muat ulang halaman.'
    return
  }

  loading.value.rombel = true
  try {
    const res = await $api('/admin/lihat-leger/rombel', {
      method: 'POST',
      body: {
        tingkat: form.value.tingkat,
        sekolah_id: form.value.sekolah_id,
        semester_id: form.value.semester_id,
      },
    })
    if (res?.status === 'error') {
      errorMessage.value = res.message || 'Gagal memuat daftar rombongan belajar.'
      return
    }
    arrayData.value.rombel = Array.isArray(res?.data) ? res.data : []
  } catch (err) {
    errorMessage.value = extractErrorMessage(err, 'Gagal memuat daftar rombongan belajar. Periksa koneksi atau coba lagi.')
  } finally {
    loading.value.rombel = false
  }
}

const fetchLeger = async () => {
  errorMessage.value = ''
  resetDataState()

  if (!form.value.rombongan_belajar_id) return
  if (!form.value.sekolah_id || !form.value.semester_id) {
    errorMessage.value = 'Identitas sekolah atau semester aktif tidak tersedia. Silakan muat ulang halaman.'
    return
  }

  loading.value.body = true
  try {
    const res = await $api('/admin/lihat-leger/data', {
      method: 'POST',
      body: {
        rombongan_belajar_id: form.value.rombongan_belajar_id,
        sekolah_id: form.value.sekolah_id,
        semester_id: form.value.semester_id,
        jenis: form.value.jenis,
        mode: form.value.mode,
      },
    })

    if (res?.status === 'error') {
      errorMessage.value = res.message || 'Gagal memuat data leger.'
      return
    }

    const payload = res?.data ?? {}
    if (form.value.mode === 'breakdown') {
      arrayData.value.breakdown = Array.isArray(payload.mapel_breakdown) ? payload.mapel_breakdown : []
      arrayData.value.shared_mapel_warnings = Array.isArray(payload.shared_mapel_warnings) ? payload.shared_mapel_warnings : []
    } else if (form.value.jenis === 'akhir') {
      arrayData.value.fork_akhir = payload
    } else {
      arrayData.value.fork_semester = payload
    }
  } catch (err) {
    errorMessage.value = extractErrorMessage(err, 'Terjadi kesalahan saat memuat data leger.')
  } finally {
    loading.value.body = false
  }
}

const onTingkatChange = async (val) => {
  if (Number(val) !== 12 && form.value.jenis === 'akhir') {
    form.value.jenis = 'semester'
  }
  await fetchRombel()
}

const onJenisChange = async (jenis) => {
  if (form.value.jenis === jenis) return
  form.value.jenis = jenis
  if (form.value.rombongan_belajar_id) {
    await fetchLeger()
  }
}

const onModeChange = async (mode) => {
  if (form.value.mode === mode) return
  form.value.mode = mode
  if (form.value.rombongan_belajar_id) {
    await fetchLeger()
  }
}

const formatScore = (val) => {
  if (val === null || val === undefined || val === '') return '-'
  const num = Number(val)
  if (Number.isNaN(num)) return String(val)
  return form.value.jenis === 'akhir' ? num.toFixed(2) : num
}

// --- KKM Configuration (localStorage) ---
const KKM_STORAGE_KEY = 'lihat_leger_kkm_config_v1'
const loadKkmConfig = () => {
  try {
    const raw = localStorage.getItem(KKM_STORAGE_KEY)
    if (!raw) return { mode: 'global', globalKkm: 75, perMapelKkm: {} }
    const parsed = JSON.parse(raw)
    return {
      mode: parsed?.mode === 'per_mapel' ? 'per_mapel' : 'global',
      globalKkm: parsed?.globalKkm === '' || parsed?.globalKkm === null || parsed?.globalKkm === undefined
        ? null
        : Number(parsed.globalKkm),
      perMapelKkm: parsed?.perMapelKkm && typeof parsed.perMapelKkm === 'object' ? parsed.perMapelKkm : {},
    }
  } catch {
    return { mode: 'global', globalKkm: 75, perMapelKkm: {} }
  }
}

const kkmConfig = ref(loadKkmConfig())
const showPerMapelPanel = ref(false)
const quickFilter = ref('all') // 'all' | 'issues' | 'down' | 'missing' | 'below_kkm'
const studentSearch = ref('')

let summaryKkmTimer = null
watch(kkmConfig, (val) => {
  try {
    localStorage.setItem(KKM_STORAGE_KEY, JSON.stringify(val))
  } catch {
    // Ignore storage quota errors
  }
  if (viewTab.value === 'summary' || viewTab.value === 'mapel_summary') {
    if (summaryKkmTimer) clearTimeout(summaryKkmTimer)
    summaryKkmTimer = setTimeout(() => {
      if (viewTab.value === 'summary') fetchSummary()
      else if (viewTab.value === 'mapel_summary') fetchMapelSummary()
    }, 350)
  }
}, { deep: true })

const parseNullableNumber = (val) => {
  if (val === '' || val === null || val === undefined) return null
  const num = Number(val)
  return Number.isNaN(num) ? null : num
}

const onGlobalKkmInput = (val) => {
  kkmConfig.value.globalKkm = parseNullableNumber(val)
}

const onPerMapelKkmInput = (mapelKey, val) => {
  const num = parseNullableNumber(val)
  if (num === null) {
    const next = { ...kkmConfig.value.perMapelKkm }
    delete next[mapelKey]
    kkmConfig.value.perMapelKkm = next
  } else {
    kkmConfig.value.perMapelKkm = { ...kkmConfig.value.perMapelKkm, [mapelKey]: num }
  }
}

const resetPerMapelKkm = () => {
  kkmConfig.value.perMapelKkm = {}
}

const getMapelKey = (mapel) => {
  if (mapel?.mapel_key) return String(mapel.mapel_key)
  const jenisRombel = Number(mapel?.rombongan_belajar?.jenis_rombel ?? 1)
  if (jenisRombel === 16) {
    const norm = String(mapel?.nama_mata_pelajaran ?? '').trim().replace(/\s+/g, ' ').toLowerCase()
    return `pilihan:${norm}`
  }
  return `reguler:${String(mapel?.mata_pelajaran_id ?? mapel?.pembelajaran_id ?? '')}`
}

const getEffectiveKkm = (mapelKey) => {
  const globalVal = parseNullableNumber(kkmConfig.value.globalKkm)
  if (kkmConfig.value.mode === 'per_mapel') {
    const customVal = parseNullableNumber(kkmConfig.value.perMapelKkm?.[mapelKey])
    return customVal !== null ? customVal : globalVal
  }
  return globalVal
}

const activeMapelsForKkm = computed(() => {
  if (form.value.mode === 'breakdown') {
    return arrayData.value.breakdown.map((m) => ({
      key: getMapelKey(m),
      nama: m.nama_mata_pelajaran ?? '-',
    }))
  }
  if (form.value.jenis === 'akhir' && arrayData.value.fork_akhir?.mapel_list) {
    return arrayData.value.fork_akhir.mapel_list.map((m) => ({
      key: String(m.mata_pelajaran_id ?? ''),
      nama: m.nama_mata_pelajaran ?? '-',
    }))
  }
  if (form.value.jenis === 'semester' && arrayData.value.fork_semester?.pembelajaran) {
    return arrayData.value.fork_semester.pembelajaran.map((m) => ({
      key: getMapelKey(m),
      nama: m.nama_mata_pelajaran ?? '-',
    }))
  }
  return []
})

const hasLoadedData = computed(() => {
  if (!form.value.rombongan_belajar_id || loading.value.body || errorMessage.value) return false
  if (form.value.mode === 'breakdown') return arrayData.value.breakdown.length > 0
  if (form.value.jenis === 'akhir') return (arrayData.value.fork_akhir?.siswa_list?.length ?? 0) > 0
  return (arrayData.value.fork_semester?.data_siswa?.length ?? 0) > 0
})

const evaluateStudentFlags = (nilai, isDown, effectiveKkm) => {
  const isMissing = nilai === null || nilai === undefined || nilai === ''
  const numNilai = isMissing ? null : Number(nilai)
  const isBelowKkm = !isMissing && effectiveKkm !== null && !Number.isNaN(numNilai) && numNilai < effectiveKkm
  const hasIssue = isDown || isMissing || isBelowKkm
  return { isMissing, isDown, isBelowKkm, hasIssue }
}

const matchesQuickFilter = (flags) => {
  if (quickFilter.value === 'all') return true
  if (quickFilter.value === 'issues') return flags.hasIssue
  if (quickFilter.value === 'down') return flags.isDown
  if (quickFilter.value === 'missing') return flags.isMissing
  if (quickFilter.value === 'below_kkm') return flags.isBelowKkm
  return true
}

const matchesStudentSearch = (siswa) => {
  const q = String(studentSearch.value ?? '').trim().toLowerCase()
  if (!q) return true
  const hay = `${siswa?.nama ?? ''} ${siswa?.nisn ?? ''}`.toLowerCase()
  return hay.includes(q)
}

const resolveForkSemesterNilai = (siswa, mapel, merdeka, isPpa) => {
  const jenisRombel = Number(mapel?.rombongan_belajar?.jenis_rombel ?? 1)
  const reguler = jenisRombel === 1
  let anggota = null
  if (reguler) {
    anggota = siswa?.anggota_rombel ?? null
  } else {
    const targetRb = mapel?.rombongan_belajar_id
    anggota = (siswa?.all_anggota_pilihan ?? []).find((p) => p?.rombongan_belajar_id === targetRb)
      ?? siswa?.anggota_pilihan
      ?? null
  }
  const arId = anggota?.anggota_rombel_id ?? null
  if (!arId) return null

  const findNilai = (arr) => (arr ?? []).find((e) => e?.anggota_rombel_id === arId)?.nilai ?? null
  if (merdeka || !reguler) {
    return findNilai(mapel?.all_nilai_akhir_kurmer ?? mapel?.nilai_akhir_kurmer)
  }
  if (isPpa) {
    return findNilai(mapel?.all_nilai_akhir_pengetahuan)
  }
  const p = findNilai(mapel?.all_nilai_akhir_pengetahuan)
  const k = findNilai(mapel?.all_nilai_akhir_keterampilan)
  if (p !== null && k !== null && !Number.isNaN(Number(p)) && !Number.isNaN(Number(k))) {
    const rp = Number(mapel?.rasio_p ?? 50)
    const rk = Number(mapel?.rasio_k ?? 50)
    return Math.ceil(((Number(p) * rp) + (Number(k) * rk)) / 100)
  }
  return null
}

// Compute enriched breakdown & summary/findings for both modes
const enrichedBreakdown = computed(() => {
  if (form.value.mode !== 'breakdown') return []
  return arrayData.value.breakdown.map((mapel) => {
    const mapelKey = getMapelKey(mapel)
    const effectiveKkm = getEffectiveKkm(mapelKey)
    const allRows = (mapel.siswa ?? []).map((s) => {
      const isDown = form.value.jenis === 'akhir' ? Boolean(s.has_drop) : s.trend === 'down'
      const flags = evaluateStudentFlags(s.nilai, isDown, effectiveKkm)
      return {
        ...s,
        effective_kkm: effectiveKkm,
        ...flags,
      }
    })
    const issueCount = allRows.filter((r) => r.hasIssue).length
    const filteredRows = allRows.filter((r) => matchesQuickFilter(r) && matchesStudentSearch(r))
    return {
      ...mapel,
      mapel_key: mapelKey,
      effective_kkm: effectiveKkm,
      total_siswa: allRows.length,
      issue_count: issueCount,
      all_rows: allRows,
      filtered_siswa: filteredRows,
    }
  }).filter((m) => (quickFilter.value === 'all' && !studentSearch.value.trim()) || m.filtered_siswa.length > 0)
})

const forkFindings = computed(() => {
  const items = []
  if (form.value.mode !== 'fork') return items

  if (form.value.jenis === 'semester' && arrayData.value.fork_semester) {
    const fs = arrayData.value.fork_semester
    const merdeka = Boolean(fs.merdeka)
    const isPpa = Boolean(fs.is_ppa)
    const prevByPd = fs.quality_meta?.prev_scores_by_pd ?? {}
    const prevMetaByPd = fs.quality_meta?.prev_meta_by_pd ?? {}
    for (const mapel of fs.pembelajaran ?? []) {
      const mapelKey = getMapelKey(mapel)
      const effectiveKkm = getEffectiveKkm(mapelKey)
      for (const siswa of fs.data_siswa ?? []) {
        const nilai = resolveForkSemesterNilai(siswa, mapel, merdeka, isPpa)
        const prevNilai = prevByPd?.[siswa.peserta_didik_id]?.[mapel.pembelajaran_id] ?? null
        const prevMeta = prevMetaByPd?.[siswa.peserta_didik_id]?.[mapel.pembelajaran_id] ?? null
        const isDown = nilai !== null && prevNilai !== null && Number(nilai) < Number(prevNilai)
        const delta = isDown ? Number((Number(nilai) - Number(prevNilai)).toFixed(2)) : null
        const flags = evaluateStudentFlags(nilai, isDown, effectiveKkm)
        if (flags.hasIssue) {
          items.push({
            peserta_didik_id: siswa.peserta_didik_id,
            nama: siswa.nama ?? '-',
            nisn: siswa.nisn ?? '-',
            mapel: mapel.nama_mata_pelajaran ?? '-',
            nilai,
            prev_nilai: prevNilai,
            prev_semester_nama: prevMeta?.semester_nama ?? null,
            skipped_semesters: Boolean(prevMeta?.skipped_semesters),
            delta,
            effective_kkm: effectiveKkm,
            down_transitions: [],
            ...flags,
          })
        }
      }
    }
  } else if (form.value.jenis === 'akhir' && arrayData.value.fork_akhir) {
    const fa = arrayData.value.fork_akhir
    const semesters = fa.semesters ?? []
    for (const mapel of fa.mapel_list ?? []) {
      const mapelId = String(mapel.mata_pelajaran_id ?? '')
      const effectiveKkm = getEffectiveKkm(mapelId)
      for (const siswa of fa.siswa_list ?? []) {
        const entry = siswa.nilai_per_mapel?.[mapelId] ?? {}
        const nilai = entry.rata_rata ?? null
        const perSem = entry.per_semester ?? {}
        const seq = []
        for (const sem of semesters) {
          const val = perSem[String(sem.semester_id ?? '')]
          if (val !== null && val !== undefined && !Number.isNaN(Number(val))) {
            seq.push({ label: sem.label ?? sem.semester_id, nilai: Number(val) })
          }
        }
        const downTransitions = []
        for (let i = 1; i < seq.length; i++) {
          if (seq[i].nilai < seq[i - 1].nilai) {
            downTransitions.push({
              from_sem: seq[i - 1].label,
              to_sem: seq[i].label,
              from_nilai: seq[i - 1].nilai,
              to_nilai: seq[i].nilai,
              delta: Number((seq[i].nilai - seq[i - 1].nilai).toFixed(2)),
            })
          }
        }
        const flags = evaluateStudentFlags(nilai, downTransitions.length > 0, effectiveKkm)
        if (flags.hasIssue) {
          items.push({
            peserta_didik_id: siswa.peserta_didik_id,
            nama: siswa.nama ?? '-',
            nisn: siswa.nisn ?? '-',
            mapel: mapel.nama_mata_pelajaran ?? '-',
            nilai,
            prev_nilai: null,
            delta: null,
            effective_kkm: effectiveKkm,
            down_transitions: downTransitions,
            ...flags,
          })
        }
      }
    }
  }

  return items
})

const filteredForkFindings = computed(() => forkFindings.value.filter((i) => matchesQuickFilter(i) && matchesStudentSearch(i)))

const qualitySummary = computed(() => {
  let down = 0
  let missing = 0
  let belowKkm = 0

  if (form.value.mode === 'breakdown') {
    for (const mapel of arrayData.value.breakdown) {
      const effectiveKkm = getEffectiveKkm(getMapelKey(mapel))
      for (const s of mapel.siswa ?? []) {
        const isDown = form.value.jenis === 'akhir' ? Boolean(s.has_drop) : s.trend === 'down'
        const flags = evaluateStudentFlags(s.nilai, isDown, effectiveKkm)
        if (flags.isDown) down++
        if (flags.isMissing) missing++
        if (flags.isBelowKkm) belowKkm++
      }
    }
  } else {
    for (const item of forkFindings.value) {
      if (item.isDown) down++
      if (item.isMissing) missing++
      if (item.isBelowKkm) belowKkm++
    }
  }

  return { down, missing, belowKkm }
})

const buildKkmPerMapelPayload = () => {
  if (kkmConfig.value.mode !== 'per_mapel') return {}
  const map = {}
  for (const [key, val] of Object.entries(kkmConfig.value.perMapelKkm ?? {})) {
    if (!key.startsWith('reguler:')) continue
    const num = parseNullableNumber(val)
    if (num !== null) {
      map[key.slice('reguler:'.length)] = num
    }
  }
  return map
}

const fetchSummary = async () => {
  errorMessage.value = ''
  if (!form.value.sekolah_id || !form.value.semester_id) {
    errorMessage.value = 'Identitas sekolah atau semester aktif tidak tersedia. Silakan muat ulang halaman.'
    return
  }

  loading.value.summary = true
  try {
    const res = await $api('/admin/lihat-leger/summary', {
      method: 'POST',
      body: {
        sekolah_id: form.value.sekolah_id,
        semester_id: form.value.semester_id,
        tingkat: summaryFilter.value.tingkat,
        kkm_global: parseNullableNumber(kkmConfig.value.globalKkm),
        kkm_per_mapel: buildKkmPerMapelPayload(),
      },
    })
    if (res?.status === 'error') {
      errorMessage.value = res.message || 'Gagal memuat ringkasan kesehatan nilai rombel.'
      return
    }
    summaryData.value = {
      totals: res?.data?.totals ?? {
        total_rombel: 0,
        rombel_bermasalah: 0,
        total_missing: 0,
        total_drop: 0,
        total_below_kkm: 0,
      },
      items: Array.isArray(res?.data?.items) ? res.data.items : [],
    }
  } catch (err) {
    errorMessage.value = extractErrorMessage(err, 'Gagal memuat ringkasan kesehatan nilai rombel.')
  } finally {
    loading.value.summary = false
  }
}

const fetchMapelSummary = async () => {
  errorMessage.value = ''
  if (!form.value.sekolah_id || !form.value.semester_id) {
    errorMessage.value = 'Identitas sekolah atau semester aktif tidak tersedia. Silakan muat ulang halaman.'
    return
  }

  loading.value.mapelSummary = true
  try {
    const res = await $api('/admin/lihat-leger/mapel-summary', {
      method: 'POST',
      body: {
        sekolah_id: form.value.sekolah_id,
        semester_id: form.value.semester_id,
        tingkat: mapelSummaryFilter.value.tingkat,
        kkm_global: parseNullableNumber(kkmConfig.value.globalKkm),
        kkm_per_mapel: buildKkmPerMapelPayload(),
      },
    })
    if (res?.status === 'error') {
      errorMessage.value = res.message || 'Gagal memuat ringkasan kesehatan nilai per mata pelajaran.'
      return
    }
    mapelSummaryData.value = {
      totals: res?.data?.totals ?? {
        total_mapel: 0,
        mapel_bermasalah: 0,
        total_missing: 0,
        total_drop: 0,
        total_below_kkm: 0,
      },
      items: Array.isArray(res?.data?.items) ? res.data.items : [],
    }
  } catch (err) {
    errorMessage.value = extractErrorMessage(err, 'Gagal memuat ringkasan kesehatan nilai per mata pelajaran.')
  } finally {
    loading.value.mapelSummary = false
  }
}

const onSwitchTab = async (tab) => {
  if (viewTab.value === tab) return
  viewTab.value = tab
  errorMessage.value = ''
  if (tab === 'summary' && summaryData.value.items.length === 0) {
    await fetchSummary()
  } else if (tab === 'mapel_summary' && mapelSummaryData.value.items.length === 0) {
    await fetchMapelSummary()
  }
}

const filteredSummaryItems = computed(() => {
  const q = String(summaryFilter.value.search ?? '').trim().toLowerCase()
  const status = summaryFilter.value.status
  return (summaryData.value.items ?? []).filter((item) => {
    if (status === 'issues' && Number(item.issue_total ?? 0) === 0) return false
    if (status === 'missing' && Number(item.missing_count ?? 0) === 0) return false
    if (status === 'down' && Number(item.drop_count ?? 0) === 0) return false
    if (status === 'below_kkm' && Number(item.below_kkm_count ?? 0) === 0) return false
    if (q) {
      const hay = `${item.nama ?? ''} ${item.wali_kelas_nama ?? ''}`.toLowerCase()
      if (!hay.includes(q)) return false
    }
    return true
  })
})

const filteredMapelSummaryItems = computed(() => {
  const q = String(mapelSummaryFilter.value.search ?? '').trim().toLowerCase()
  const status = mapelSummaryFilter.value.status
  return (mapelSummaryData.value.items ?? []).filter((item) => {
    if (status === 'issues' && Number(item.issue_total ?? 0) === 0) return false
    if (status === 'missing' && Number(item.missing_count ?? 0) === 0) return false
    if (status === 'down' && Number(item.drop_count ?? 0) === 0) return false
    if (status === 'below_kkm' && Number(item.below_kkm_count ?? 0) === 0) return false
    if (q) {
      const rombelText = (item.rombels ?? []).map((r) => `${r.nama_rombel ?? ''} ${r.guru_nama ?? ''}`).join(' ')
      const hay = `${item.nama_mata_pelajaran ?? ''} ${rombelText}`.toLowerCase()
      if (!hay.includes(q)) return false
    }
    return true
  })
})

const toggleMapelExpand = (mapelKey) => {
  if (expandedMapelKeys.value.includes(mapelKey)) {
    expandedMapelKeys.value = expandedMapelKeys.value.filter((k) => k !== mapelKey)
  } else {
    expandedMapelKeys.value = [...expandedMapelKeys.value, mapelKey]
  }
}

const openRombelDetail = async (item) => {
  viewTab.value = 'detail'
  form.value.tingkat = item.tingkat
  form.value.jenis = 'semester'
  await fetchRombel()
  form.value.rombongan_belajar_id = item.rombongan_belajar_id
  await fetchLeger()
}

const openMapelRombelDetail = async (mapelItem, rombelItem) => {
  viewTab.value = 'detail'
  form.value.tingkat = rombelItem.tingkat
  form.value.jenis = 'semester'
  form.value.mode = 'breakdown'
  await fetchRombel()
  form.value.rombongan_belajar_id = rombelItem.rombongan_belajar_id
  await fetchLeger()
  expandedBreakdown.value = mapelItem?.mapel_key ? [mapelItem.mapel_key] : []
}
</script>

<template>
  <VCard class="mb-6">
    <VCardItem class="pb-4">
      <div class="d-flex flex-wrap align-center justify-space-between gap-3">
        <VCardTitle>Lihat Leger (Mode Baca)</VCardTitle>
        <div class="d-flex flex-wrap gap-2">
          <VBtn
            size="small"
            :variant="viewTab === 'detail' ? 'flat' : 'tonal'"
            color="primary"
            @click="onSwitchTab('detail')"
          >
            Detail per Rombel
          </VBtn>
          <VBtn
            size="small"
            :variant="viewTab === 'summary' ? 'flat' : 'tonal'"
            color="primary"
            @click="onSwitchTab('summary')"
          >
            Ringkasan per Rombel
          </VBtn>
          <VBtn
            size="small"
            :variant="viewTab === 'mapel_summary' ? 'flat' : 'tonal'"
            color="primary"
            @click="onSwitchTab('mapel_summary')"
          >
            Ringkasan per Mapel
          </VBtn>
        </div>
      </div>
    </VCardItem>
    <VDivider />
    <VCardText>
      <VAlert
        v-if="errorMessage"
        type="error"
        variant="tonal"
        closable
        class="mb-4"
        @click:close="errorMessage = ''"
      >
        {{ errorMessage }}
      </VAlert>

      <template v-if="viewTab === 'detail'">
      <VRow>
        <VCol cols="12">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis" for="semester_id">Tahun Pelajaran</label>
            </VCol>
            <VCol cols="12" md="9">
              <AppTextField id="semester_id" :value="$semester?.nama ?? '-'" disabled />
            </VCol>
          </VRow>
        </VCol>

        <VCol cols="12">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis" for="tingkat">Tingkat Kelas</label>
            </VCol>
            <VCol cols="12" md="9">
              <AppSelect
                id="tingkat"
                v-model="form.tingkat"
                placeholder="== Pilih Tingkat Kelas =="
                :items="tingkatOptions"
                item-title="title"
                item-value="value"
                clearable
                clear-icon="tabler-x"
                @update:model-value="onTingkatChange"
              />
            </VCol>
          </VRow>
        </VCol>

        <VCol cols="12">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis" for="rombonganBelajarId">Rombongan Belajar</label>
            </VCol>
            <VCol cols="12" md="9">
              <AppSelect
                id="rombonganBelajarId"
                v-model="form.rombongan_belajar_id"
                placeholder="== Pilih Rombongan Belajar =="
                :items="arrayData.rombel"
                item-value="rombongan_belajar_id"
                item-title="nama"
                clearable
                clear-icon="tabler-x"
                :loading="loading.rombel"
                :disabled="loading.rombel || !form.tingkat"
                @update:model-value="fetchLeger"
              />
            </VCol>
          </VRow>
        </VCol>

        <VCol v-if="form.tingkat === 12" cols="12">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis">Jenis Leger</label>
            </VCol>
            <VCol cols="12" md="9">
              <div class="d-flex flex-wrap gap-2">
                <VBtn
                  :variant="form.jenis === 'semester' ? 'flat' : 'tonal'"
                  color="primary"
                  @click="onJenisChange('semester')"
                >
                  Semester Berjalan
                </VBtn>
                <VBtn
                  :variant="form.jenis === 'akhir' ? 'flat' : 'tonal'"
                  color="primary"
                  @click="onJenisChange('akhir')"
                >
                  Leger Nilai Akhir (Kelas 10–12)
                </VBtn>
              </div>
            </VCol>
          </VRow>
        </VCol>

        <VCol cols="12">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis">Opsi Tampilan</label>
            </VCol>
            <VCol cols="12" md="9">
              <div class="d-flex flex-wrap gap-2">
                <VBtn
                  :variant="form.mode === 'fork' ? 'flat' : 'tonal'"
                  color="primary"
                  @click="onModeChange('fork')"
                >
                  Opsi 1: Format Fork
                </VBtn>
                <VBtn
                  :variant="form.mode === 'breakdown' ? 'flat' : 'tonal'"
                  color="primary"
                  @click="onModeChange('breakdown')"
                >
                  Opsi 2: Breakdown per Mapel
                </VBtn>
              </div>
            </VCol>
          </VRow>
        </VCol>
      </VRow>
      </template>

      <template v-else-if="viewTab === 'summary'">
        <VRow class="align-end">
          <VCol cols="12" md="3">
            <AppSelect
              v-model="summaryFilter.tingkat"
              label="Filter Tingkat"
              placeholder="Semua Tingkat"
              :items="tingkatOptions"
              item-title="title"
              item-value="value"
              clearable
              clear-icon="tabler-x"
              @update:model-value="fetchSummary"
            />
          </VCol>
          <VCol cols="12" md="3">
            <AppTextField
              :model-value="kkmConfig.globalKkm"
              type="number"
              min="0"
              max="100"
              step="1"
              clearable
              label="KKM Global"
              placeholder="Nonaktif"
              @update:model-value="onGlobalKkmInput"
            />
          </VCol>
          <VCol cols="12" md="4">
            <AppTextField
              v-model="summaryFilter.search"
              label="Cari Rombel / Wali Kelas"
              placeholder="Ketik nama rombel atau wali kelas..."
              clearable
            />
          </VCol>
          <VCol cols="12" md="2" class="d-flex justify-md-end">
            <VBtn
              color="primary"
              variant="flat"
              block
              :loading="loading.summary"
              @click="fetchSummary"
            >
              Muat Ulang
            </VBtn>
          </VCol>
        </VRow>

        <div class="d-flex flex-wrap align-center gap-2 mt-4">
          <VBtn
            size="small"
            :variant="summaryFilter.status === 'all' ? 'flat' : 'tonal'"
            color="primary"
            @click="summaryFilter.status = 'all'"
          >
            Semua ({{ summaryData.items.length }})
          </VBtn>
          <VBtn
            size="small"
            :variant="summaryFilter.status === 'issues' ? 'flat' : 'tonal'"
            color="secondary"
            @click="summaryFilter.status = 'issues'"
          >
            Perlu Cek ({{ summaryData.totals.rombel_bermasalah }})
          </VBtn>
          <VBtn
            size="small"
            :variant="summaryFilter.status === 'missing' ? 'flat' : 'tonal'"
            color="warning"
            @click="summaryFilter.status = 'missing'"
          >
            Ada Nilai Kosong
          </VBtn>
          <VBtn
            size="small"
            :variant="summaryFilter.status === 'down' ? 'flat' : 'tonal'"
            color="error"
            @click="summaryFilter.status = 'down'"
          >
            Ada Nilai Turun
          </VBtn>
          <VBtn
            size="small"
            :variant="summaryFilter.status === 'below_kkm' ? 'flat' : 'tonal'"
            color="deep-orange"
            @click="summaryFilter.status = 'below_kkm'"
          >
            Ada Di Bawah KKM
          </VBtn>
        </div>
      </template>

      <template v-else-if="viewTab === 'mapel_summary'">
        <VRow class="align-center">
          <VCol cols="12" md="3">
            <AppSelect
              v-model="mapelSummaryFilter.tingkat"
              label="Filter Tingkat"
              placeholder="Semua Tingkat"
              :items="tingkatOptions"
              item-title="title"
              item-value="value"
              clearable
              clear-icon="tabler-x"
              @update:model-value="fetchMapelSummary"
            />
          </VCol>
          <VCol cols="12" md="3">
            <AppTextField
              :model-value="kkmConfig.globalKkm"
              type="number"
              min="0"
              max="100"
              step="1"
              clearable
              label="KKM Global"
              placeholder="Nonaktif"
              @update:model-value="onGlobalKkmInput"
            />
          </VCol>
          <VCol cols="12" md="4">
            <AppTextField
              v-model="mapelSummaryFilter.search"
              label="Cari Mapel / Guru / Rombel"
              placeholder="Ketik nama mapel, guru, atau rombel..."
              clearable
            />
          </VCol>
          <VCol cols="12" md="2" class="d-flex justify-md-end">
            <VBtn
              color="primary"
              variant="flat"
              block
              :loading="loading.mapelSummary"
              @click="fetchMapelSummary"
            >
              Muat Ulang
            </VBtn>
          </VCol>
        </VRow>

        <div class="d-flex flex-wrap align-center gap-2 mt-4">
          <VBtn
            size="small"
            :variant="mapelSummaryFilter.status === 'all' ? 'flat' : 'tonal'"
            color="primary"
            @click="mapelSummaryFilter.status = 'all'"
          >
            Semua ({{ mapelSummaryData.items.length }})
          </VBtn>
          <VBtn
            size="small"
            :variant="mapelSummaryFilter.status === 'issues' ? 'flat' : 'tonal'"
            color="secondary"
            @click="mapelSummaryFilter.status = 'issues'"
          >
            Perlu Cek ({{ mapelSummaryData.totals.mapel_bermasalah }})
          </VBtn>
          <VBtn
            size="small"
            :variant="mapelSummaryFilter.status === 'missing' ? 'flat' : 'tonal'"
            color="warning"
            @click="mapelSummaryFilter.status = 'missing'"
          >
            Ada Nilai Kosong
          </VBtn>
          <VBtn
            size="small"
            :variant="mapelSummaryFilter.status === 'down' ? 'flat' : 'tonal'"
            color="error"
            @click="mapelSummaryFilter.status = 'down'"
          >
            Ada Nilai Turun
          </VBtn>
          <VBtn
            size="small"
            :variant="mapelSummaryFilter.status === 'below_kkm' ? 'flat' : 'tonal'"
            color="deep-orange"
            @click="mapelSummaryFilter.status = 'below_kkm'"
          >
            Ada Di Bawah KKM
          </VBtn>
        </div>
      </template>
    </VCardText>

    <template v-if="viewTab === 'summary'">
      <VDivider />
      <VCardText v-if="loading.summary" class="text-center">
        <VProgressCircular :size="60" indeterminate color="primary" class="my-10" />
      </VCardText>
      <VCardText v-else-if="summaryData.items.length === 0">
        <VAlert type="info" variant="tonal">
          Belum ada rombongan belajar reguler pada semester ini.
        </VAlert>
      </VCardText>
      <template v-else>
        <VCardText class="pb-2">
          <div class="d-flex flex-wrap gap-3">
            <VChip color="primary" variant="tonal" size="small">
              Total Rombel: {{ summaryData.totals.total_rombel }}
            </VChip>
            <VChip :color="summaryData.totals.rombel_bermasalah > 0 ? 'warning' : 'success'" variant="tonal" size="small">
              Rombel Perlu Cek: {{ summaryData.totals.rombel_bermasalah }}
            </VChip>
            <VChip :color="summaryData.totals.total_missing > 0 ? 'warning' : 'default'" variant="tonal" size="small">
              Total Nilai Kosong: {{ summaryData.totals.total_missing }}
            </VChip>
            <VChip :color="summaryData.totals.total_drop > 0 ? 'error' : 'default'" variant="tonal" size="small">
              Total Nilai Turun: {{ summaryData.totals.total_drop }}
            </VChip>
            <VChip :color="summaryData.totals.total_below_kkm > 0 ? 'deep-orange' : 'default'" variant="tonal" size="small">
              Total Di Bawah KKM: {{ summaryData.totals.total_below_kkm }}
            </VChip>
          </div>
        </VCardText>

        <VCardText v-if="filteredSummaryItems.length === 0">
          <VAlert type="success" variant="tonal">
            Tidak ada rombel yang cocok dengan filter saat ini.
          </VAlert>
        </VCardText>
        <VCardText v-else class="pt-2">
          <VTable density="compact" hover>
            <thead>
              <tr>
                <th style="width: 48px;">No</th>
                <th>Rombel</th>
                <th>Tingkat</th>
                <th>Wali Kelas</th>
                <th class="text-center">Siswa</th>
                <th class="text-center">Mapel</th>
                <th class="text-center">Nilai Kosong</th>
                <th class="text-center">Nilai Turun</th>
                <th class="text-center">Di Bawah KKM</th>
                <th class="text-center">Status</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(item, idx) in filteredSummaryItems"
                :key="item.rombongan_belajar_id"
                style="cursor: pointer;"
                @click="openRombelDetail(item)"
              >
                <td>{{ idx + 1 }}</td>
                <td class="font-weight-medium">{{ item.nama }}</td>
                <td>Kelas {{ item.tingkat }}</td>
                <td>{{ item.wali_kelas_nama || '-' }}</td>
                <td class="text-center">{{ item.total_siswa }}</td>
                <td class="text-center">{{ item.total_mapel }}</td>
                <td class="text-center">
                  <VChip v-if="item.missing_count > 0" size="x-small" color="warning" variant="tonal">
                    {{ item.missing_count }}
                  </VChip>
                  <span v-else class="text-medium-emphasis">0</span>
                </td>
                <td class="text-center">
                  <VChip v-if="item.drop_count > 0" size="x-small" color="error" variant="tonal">
                    {{ item.drop_count }}
                  </VChip>
                  <span v-else class="text-medium-emphasis">0</span>
                </td>
                <td class="text-center">
                  <VChip v-if="item.below_kkm_count > 0" size="x-small" color="deep-orange" variant="tonal">
                    {{ item.below_kkm_count }}
                  </VChip>
                  <span v-else class="text-medium-emphasis">0</span>
                </td>
                <td class="text-center">
                  <VChip
                    size="x-small"
                    :color="item.issue_total > 0 ? 'warning' : 'success'"
                    variant="tonal"
                  >
                    {{ item.issue_total > 0 ? 'Perlu Cek' : 'Siap' }}
                  </VChip>
                </td>
                <td class="text-end">
                  <VBtn
                    size="x-small"
                    variant="tonal"
                    color="primary"
                    @click.stop="openRombelDetail(item)"
                  >
                    Buka Detail
                  </VBtn>
                </td>
              </tr>
            </tbody>
          </VTable>
        </VCardText>
      </template>
    </template>

    <template v-else-if="viewTab === 'mapel_summary'">
      <VDivider />
      <VCardText v-if="loading.mapelSummary" class="text-center">
        <VProgressCircular :size="60" indeterminate color="primary" class="my-10" />
      </VCardText>
      <VCardText v-else-if="mapelSummaryData.items.length === 0">
        <VAlert type="info" variant="tonal">
          Belum ada mata pelajaran pada semester ini.
        </VAlert>
      </VCardText>
      <template v-else>
        <VCardText class="pb-2">
          <div class="d-flex flex-wrap gap-3">
            <VChip color="primary" variant="tonal" size="small">
              Total Mapel: {{ mapelSummaryData.totals.total_mapel }}
            </VChip>
            <VChip :color="mapelSummaryData.totals.mapel_bermasalah > 0 ? 'warning' : 'success'" variant="tonal" size="small">
              Mapel Perlu Cek: {{ mapelSummaryData.totals.mapel_bermasalah }}
            </VChip>
            <VChip :color="mapelSummaryData.totals.total_missing > 0 ? 'warning' : 'default'" variant="tonal" size="small">
              Total Nilai Kosong: {{ mapelSummaryData.totals.total_missing }}
            </VChip>
            <VChip :color="mapelSummaryData.totals.total_drop > 0 ? 'error' : 'default'" variant="tonal" size="small">
              Total Nilai Turun: {{ mapelSummaryData.totals.total_drop }}
            </VChip>
            <VChip :color="mapelSummaryData.totals.total_below_kkm > 0 ? 'deep-orange' : 'default'" variant="tonal" size="small">
              Total Di Bawah KKM: {{ mapelSummaryData.totals.total_below_kkm }}
            </VChip>
          </div>
        </VCardText>

        <VCardText v-if="filteredMapelSummaryItems.length === 0">
          <VAlert type="success" variant="tonal">
            Tidak ada mata pelajaran yang cocok dengan filter saat ini.
          </VAlert>
        </VCardText>
        <VCardText v-else class="pt-2">
          <VTable density="compact" hover>
            <thead>
              <tr>
                <th style="width: 48px;">No</th>
                <th>Mata Pelajaran</th>
                <th class="text-center">Rombel</th>
                <th class="text-center">Siswa</th>
                <th class="text-center">Nilai Kosong</th>
                <th class="text-center">Nilai Turun</th>
                <th class="text-center">Di Bawah KKM</th>
                <th class="text-center">Status</th>
                <th class="text-end">Rincian</th>
              </tr>
            </thead>
            <tbody>
              <template v-for="(item, idx) in filteredMapelSummaryItems" :key="item.mapel_key">
                <tr style="cursor: pointer;" @click="toggleMapelExpand(item.mapel_key)">
                  <td>{{ idx + 1 }}</td>
                  <td>
                    <span class="font-weight-medium">{{ item.nama_mata_pelajaran }}</span>
                    <VChip v-if="item.is_pilihan" size="x-small" color="info" variant="tonal" class="ms-2">
                      Mapel Pilihan
                    </VChip>
                  </td>
                  <td class="text-center">{{ item.total_rombel }}</td>
                  <td class="text-center">{{ item.total_siswa }}</td>
                  <td class="text-center">
                    <VChip v-if="item.missing_count > 0" size="x-small" color="warning" variant="tonal">
                      {{ item.missing_count }}
                    </VChip>
                    <span v-else class="text-medium-emphasis">0</span>
                  </td>
                  <td class="text-center">
                    <VChip v-if="item.drop_count > 0" size="x-small" color="error" variant="tonal">
                      {{ item.drop_count }}
                    </VChip>
                    <span v-else class="text-medium-emphasis">0</span>
                  </td>
                  <td class="text-center">
                    <VChip v-if="item.below_kkm_count > 0" size="x-small" color="deep-orange" variant="tonal">
                      {{ item.below_kkm_count }}
                    </VChip>
                    <span v-else class="text-medium-emphasis">0</span>
                  </td>
                  <td class="text-center">
                    <VChip size="x-small" :color="item.issue_total > 0 ? 'warning' : 'success'" variant="tonal">
                      {{ item.issue_total > 0 ? 'Perlu Cek' : 'Siap' }}
                    </VChip>
                  </td>
                  <td class="text-end">
                    <VBtn
                      size="x-small"
                      variant="tonal"
                      color="primary"
                      @click.stop="toggleMapelExpand(item.mapel_key)"
                    >
                      {{ expandedMapelKeys.includes(item.mapel_key) ? 'Tutup' : `Lihat (${item.rombels.length})` }}
                    </VBtn>
                  </td>
                </tr>
                <tr v-if="expandedMapelKeys.includes(item.mapel_key)">
                  <td colspan="9" class="pa-3 bg-var-theme-background">
                    <VTable density="compact" class="border rounded">
                      <thead>
                        <tr>
                          <th>Rombel</th>
                          <th>Tingkat</th>
                          <th>Guru Pengampu</th>
                          <th class="text-center">Siswa</th>
                          <th class="text-center">Kosong</th>
                          <th class="text-center">Turun</th>
                          <th class="text-center">&lt; KKM</th>
                          <th class="text-end">Aksi</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-for="(rb, rIdx) in item.rombels" :key="`${item.mapel_key}-${rb.rombongan_belajar_id}-${rIdx}`">
                          <td class="font-weight-medium">{{ rb.nama_rombel }}</td>
                          <td>Kelas {{ rb.tingkat }}</td>
                          <td>
                            {{ rb.guru_nama || '-' }}
                            <span
                              v-if="rb.guru_dapodik_nama && rb.guru_dapodik_nama !== '-' && rb.guru_dapodik_nama !== rb.guru_nama"
                              class="text-caption text-medium-emphasis ms-1"
                            >
                              (Dapodik: {{ rb.guru_dapodik_nama }})
                            </span>
                          </td>
                          <td class="text-center">{{ rb.total_siswa }}</td>
                          <td class="text-center">{{ rb.missing_count }}</td>
                          <td class="text-center">{{ rb.drop_count }}</td>
                          <td class="text-center">{{ rb.below_kkm_count }}</td>
                          <td class="text-end">
                            <VBtn
                              size="x-small"
                              variant="tonal"
                              color="primary"
                              @click="openMapelRombelDetail(item, rb)"
                            >
                              Buka Detail
                            </VBtn>
                          </td>
                        </tr>
                      </tbody>
                    </VTable>
                  </td>
                </tr>
              </template>
            </tbody>
          </VTable>
        </VCardText>
      </template>
    </template>

    <template v-else-if="loading.body">
      <VDivider />
      <VCardText class="text-center">
        <VProgressCircular :size="60" indeterminate color="primary" class="my-10" />
      </VCardText>
    </template>

    <template v-else-if="form.rombongan_belajar_id && !errorMessage">
      <VDivider />
      <VCardText v-if="hasLoadedData" class="pb-3">
        <!-- Pengaturan KKM & Filter Cepat -->
        <VCard variant="outlined" class="mb-4">
          <VCardText class="pa-4">
            <VRow class="align-center">
              <VCol cols="12" md="4">
                <div class="text-caption text-medium-emphasis mb-1">Mode KKM</div>
                <div class="d-flex flex-wrap gap-2">
                  <VBtn
                    size="small"
                    :variant="kkmConfig.mode === 'global' ? 'flat' : 'tonal'"
                    color="primary"
                    @click="kkmConfig.mode = 'global'"
                  >
                    Global
                  </VBtn>
                  <VBtn
                    size="small"
                    :variant="kkmConfig.mode === 'per_mapel' ? 'flat' : 'tonal'"
                    color="primary"
                    @click="kkmConfig.mode = 'per_mapel'"
                  >
                    Per Mapel
                  </VBtn>
                </div>
              </VCol>

              <VCol cols="12" md="4">
                <AppTextField
                  :model-value="kkmConfig.globalKkm"
                  type="number"
                  min="0"
                  max="100"
                  step="1"
                  clearable
                  label="KKM Global (Fallback)"
                  placeholder="Kosongkan untuk nonaktifkan"
                  density="compact"
                  @update:model-value="onGlobalKkmInput"
                />
              </VCol>

              <VCol cols="12" md="4" class="d-flex align-center justify-md-end gap-2">
                <VBtn
                  v-if="kkmConfig.mode === 'per_mapel'"
                  size="small"
                  variant="tonal"
                  color="secondary"
                  @click="showPerMapelPanel = !showPerMapelPanel"
                >
                  {{ showPerMapelPanel ? 'Tutup KKM Mapel' : `Atur KKM Mapel (${Object.keys(kkmConfig.perMapelKkm).length})` }}
                </VBtn>
                <VBtn
                  v-if="kkmConfig.mode === 'per_mapel' && Object.keys(kkmConfig.perMapelKkm).length"
                  size="small"
                  variant="text"
                  color="error"
                  @click="resetPerMapelKkm"
                >
                  Reset
                </VBtn>
              </VCol>
            </VRow>

            <VExpandTransition>
              <div v-if="kkmConfig.mode === 'per_mapel' && showPerMapelPanel" class="mt-4 pt-3 border-t">
                <div class="text-caption text-medium-emphasis mb-2">
                  Isi KKM khusus per mata pelajaran. Mapel yang dikosongkan otomatis mengikuti <strong>KKM Global ({{ kkmConfig.globalKkm ?? 'Nonaktif' }})</strong>.
                </div>
                <VRow dense>
                  <VCol
                    v-for="m in activeMapelsForKkm"
                    :key="m.key"
                    cols="12"
                    sm="6"
                    md="4"
                  >
                    <AppTextField
                      :model-value="kkmConfig.perMapelKkm[m.key] ?? null"
                      type="number"
                      min="0"
                      max="100"
                      step="1"
                      clearable
                      density="compact"
                      :label="m.nama"
                      :placeholder="`Ikut Global (${kkmConfig.globalKkm ?? '-'})`"
                      @update:model-value="(v) => onPerMapelKkmInput(m.key, v)"
                    />
                  </VCol>
                </VRow>
              </div>
            </VExpandTransition>
          </VCardText>
        </VCard>

        <!-- Ringkasan Deteksi & Filter Cepat -->
        <div class="d-flex flex-wrap align-center justify-space-between gap-3">
          <div class="d-flex flex-wrap align-center gap-2">
            <VChip color="error" variant="tonal" size="small">
              Nilai Turun: <strong class="ms-1">{{ qualitySummary.down }}</strong>
            </VChip>
            <VChip color="warning" variant="tonal" size="small">
              Nilai Kosong: <strong class="ms-1">{{ qualitySummary.missing }}</strong>
            </VChip>
            <VChip color="deep-orange" variant="tonal" size="small">
              Di Bawah KKM: <strong class="ms-1">{{ qualitySummary.belowKkm }}</strong>
            </VChip>
          </div>

          <div class="d-flex flex-wrap gap-2">
            <VBtn
              size="x-small"
              :variant="quickFilter === 'all' ? 'flat' : 'tonal'"
              color="primary"
              @click="quickFilter = 'all'"
            >
              Semua
            </VBtn>
            <VBtn
              size="x-small"
              :variant="quickFilter === 'issues' ? 'flat' : 'tonal'"
              color="error"
              @click="quickFilter = 'issues'"
            >
              Bermasalah Saja
            </VBtn>
            <VBtn
              size="x-small"
              :variant="quickFilter === 'down' ? 'flat' : 'tonal'"
              color="error"
              @click="quickFilter = 'down'"
            >
              Nilai Turun
            </VBtn>
            <VBtn
              size="x-small"
              :variant="quickFilter === 'missing' ? 'flat' : 'tonal'"
              color="warning"
              @click="quickFilter = 'missing'"
            >
              Nilai Kosong
            </VBtn>
            <VBtn
              size="x-small"
              :variant="quickFilter === 'below_kkm' ? 'flat' : 'tonal'"
              color="deep-orange"
              @click="quickFilter = 'below_kkm'"
            >
              Di Bawah KKM
            </VBtn>
          </div>
        </div>

        <div class="mt-3" style="max-width: 340px;">
          <AppTextField
            v-model="studentSearch"
            density="compact"
            label="Cari Siswa (Nama / NISN)"
            placeholder="Ketik nama siswa atau NISN..."
            clearable
          />
        </div>
      </VCardText>

      <template v-if="form.mode === 'fork'">
        <VCardText v-if="hasLoadedData && filteredForkFindings.length" class="pt-0 pb-3">
          <VExpansionPanels variant="accordion">
            <VExpansionPanel>
              <VExpansionPanelTitle>
                <span class="font-weight-medium text-error">
                  Daftar Temuan Nilai ({{ filteredForkFindings.length }})
                </span>
              </VExpansionPanelTitle>
              <VExpansionPanelText>
                <VTable density="compact" class="text-no-wrap">
                  <thead>
                    <tr>
                      <th class="text-center">No</th>
                      <th>Nama Peserta Didik</th>
                      <th>Mata Pelajaran</th>
                      <th class="text-center">Nilai</th>
                      <th>Keterangan</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(item, fIdx) in filteredForkFindings" :key="`${item.peserta_didik_id}-${item.mapel}-${fIdx}`">
                      <td class="text-center">{{ fIdx + 1 }}</td>
                      <td>{{ item.nama }}</td>
                      <td>{{ item.mapel }}</td>
                      <td class="text-center font-weight-medium">{{ formatScore(item.nilai) }}</td>
                      <td>
                        <div class="d-flex flex-wrap gap-1">
                          <VChip v-if="item.isMissing" size="x-small" color="warning" variant="tonal">
                            Nilai Kosong
                          </VChip>
                          <VChip v-if="item.isBelowKkm" size="x-small" color="deep-orange" variant="tonal">
                            Di Bawah KKM (&lt; {{ item.effective_kkm }})
                          </VChip>
                          <VChip v-if="item.isDown && item.prev_nilai !== null" size="x-small" color="error" variant="tonal">
                            Turun {{ item.delta }} (dari {{ item.prev_nilai }}{{ item.skipped_semesters && item.prev_semester_nama ? ` · ${item.prev_semester_nama}` : '' }})
                          </VChip>
                          <VChip
                            v-for="(tr, tIdx) in item.down_transitions"
                            :key="tIdx"
                            size="x-small"
                            color="error"
                            variant="tonal"
                          >
                            {{ tr.from_sem }}→{{ tr.to_sem }}: {{ tr.from_nilai }}→{{ tr.to_nilai }} ({{ tr.delta }})
                          </VChip>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </VTable>
              </VExpansionPanelText>
            </VExpansionPanel>
          </VExpansionPanels>
        </VCardText>

        <LeggerAkhirTable
          v-if="form.jenis === 'akhir' && arrayData.fork_akhir?.siswa_list?.length"
          :data="arrayData.fork_akhir"
        />
        <LeggerTabel
          v-else-if="form.jenis === 'semester' && arrayData.fork_semester?.data_siswa?.length"
          v-model:urut="urut"
          :siswa="arrayData.fork_semester.data_siswa"
          :pembelajaran="arrayData.fork_semester.pembelajaran"
          :mapel-terlewati="arrayData.fork_semester.mapel_terlewati ?? []"
          :mapel-duplikat="arrayData.fork_semester.mapel_duplikat ?? []"
          :merdeka="!!arrayData.fork_semester.merdeka"
          :is-ppa="!!arrayData.fork_semester.is_ppa"
        />
        <template v-else>
          <VCardText>
            <VAlert type="info" variant="tonal">
              Belum ada data leger yang tersedia untuk rombongan belajar ini.
            </VAlert>
          </VCardText>
        </template>
      </template>

      <template v-else>
        <VCardText v-if="arrayData.shared_mapel_warnings.length" class="pb-0">
          <VAlert type="warning" variant="tonal">
            <div class="font-weight-medium mb-1">
              Terdeteksi mata pelajaran induk Dapodik yang dipakai bersama oleh mapel pilihan berbeda:
            </div>
            <ul class="ps-4 mb-0 text-body-2">
              <li v-for="warn in arrayData.shared_mapel_warnings" :key="warn.mata_pelajaran_id">
                Kode Mapel <strong>{{ warn.mata_pelajaran_id }}</strong>: {{ (warn.nama_mapel || []).join(', ') }} (otomatis dipisahkan per nama mapel pilihan).
              </li>
            </ul>
          </VAlert>
        </VCardText>
        <VCardText v-if="enrichedBreakdown.length">
          <VExpansionPanels v-model="expandedBreakdown" variant="accordion">
            <VExpansionPanel
              v-for="(mapel, idx) in enrichedBreakdown"
              :key="mapel.pembelajaran_id ?? mapel.mata_pelajaran_id ?? idx"
              :value="mapel.mapel_key"
            >
              <VExpansionPanelTitle>
                <span class="font-weight-medium">{{ idx + 1 }}. {{ mapel.nama_mata_pelajaran }}</span>
                <VChip size="x-small" color="primary" variant="tonal" class="ms-3">
                  {{ mapel.filtered_siswa.length }} / {{ mapel.total_siswa }} Siswa
                </VChip>
                <VChip v-if="mapel.effective_kkm !== null" size="x-small" color="secondary" variant="tonal" class="ms-2">
                  KKM {{ mapel.effective_kkm }}
                </VChip>
                <VChip v-if="mapel.issue_count > 0" size="x-small" color="error" variant="tonal" class="ms-2">
                  {{ mapel.issue_count }} Temuan
                </VChip>
              </VExpansionPanelTitle>
              <VExpansionPanelText>
                <VTable density="compact" class="text-no-wrap">
                  <thead>
                    <tr>
                      <th class="text-center">No</th>
                      <th>Nama Peserta Didik</th>
                      <th class="text-center">NISN</th>
                      <th class="text-center">Nilai</th>
                      <th class="text-center">Tren Antar Semester</th>
                      <th>Status / Peringatan</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(siswa, sIdx) in mapel.filtered_siswa" :key="siswa.peserta_didik_id ?? sIdx">
                      <td class="text-center">{{ sIdx + 1 }}</td>
                      <td>{{ siswa.nama }}</td>
                      <td class="text-center">{{ siswa.nisn ?? '-' }}</td>
                      <td
                        class="text-center font-weight-medium"
                        :class="{
                          'text-warning': siswa.isMissing,
                          'text-error': siswa.isBelowKkm,
                        }"
                      >
                        {{ formatScore(siswa.nilai) }}
                      </td>
                      <td class="text-center">
                        <template v-if="form.jenis === 'semester'">
                          <VChip v-if="siswa.trend === 'down'" size="x-small" color="error" variant="tonal">
                            ↓ {{ siswa.delta }} (dari {{ siswa.prev_nilai }}{{ siswa.skipped_semesters && siswa.prev_semester_nama ? ` · ${siswa.prev_semester_nama}` : '' }})
                          </VChip>
                          <VChip v-else-if="siswa.trend === 'up'" size="x-small" color="success" variant="tonal">
                            ↑ +{{ siswa.delta }} (dari {{ siswa.prev_nilai }}{{ siswa.skipped_semesters && siswa.prev_semester_nama ? ` · ${siswa.prev_semester_nama}` : '' }})
                          </VChip>
                          <span v-else-if="siswa.trend === 'same'" class="text-caption text-medium-emphasis">
                            = ({{ siswa.prev_nilai }}{{ siswa.skipped_semesters && siswa.prev_semester_nama ? ` · ${siswa.prev_semester_nama}` : '' }})
                          </span>
                          <span v-else class="text-caption text-disabled">-</span>
                        </template>
                        <template v-else>
                          <div v-if="siswa.down_transitions?.length" class="d-flex flex-wrap justify-center gap-1">
                            <VChip
                              v-for="(tr, tIdx) in siswa.down_transitions"
                              :key="tIdx"
                              size="x-small"
                              color="error"
                              variant="tonal"
                            >
                              {{ tr.from_sem }}→{{ tr.to_sem }}: {{ tr.from_nilai }}→{{ tr.to_nilai }} ({{ tr.delta }})
                            </VChip>
                          </div>
                          <VChip v-else-if="siswa.latest_trend === 'up'" size="x-small" color="success" variant="tonal">
                            ↑ +{{ siswa.delta }} (Sem. terakhir)
                          </VChip>
                          <span v-else-if="siswa.latest_trend === 'same'" class="text-caption text-medium-emphasis">
                            = (Stabil)
                          </span>
                          <span v-else class="text-caption text-disabled">-</span>
                        </template>
                      </td>
                      <td>
                        <div class="d-flex flex-wrap gap-1">
                          <VChip v-if="siswa.isMissing" size="x-small" color="warning" variant="tonal">
                            Nilai Kosong
                          </VChip>
                          <VChip v-if="siswa.isBelowKkm" size="x-small" color="deep-orange" variant="tonal">
                            Di Bawah KKM (&lt; {{ siswa.effective_kkm }})
                          </VChip>
                          <VChip v-if="siswa.isDown" size="x-small" color="error" variant="tonal">
                            Nilai Turun
                          </VChip>
                          <span v-if="!siswa.hasIssue" class="text-caption text-success">Aman</span>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </VTable>
              </VExpansionPanelText>
            </VExpansionPanel>
          </VExpansionPanels>
        </VCardText>
        <VCardText v-else-if="arrayData.breakdown.length">
          <VAlert type="success" variant="tonal">
            Tidak ada siswa yang cocok dengan filter temuan saat ini.
          </VAlert>
        </VCardText>
        <VCardText v-else>
          <VAlert type="info" variant="tonal">
            Belum ada data mata pelajaran atau nilai untuk rombongan belajar ini.
          </VAlert>
        </VCardText>
      </template>
    </template>
  </VCard>
</template>
