<script setup>
import { hitungSimulasi } from '@/utils/simulasiEligible'

const loadingInit = ref(true)
const loadingData = ref(false)
const snackbar = ref({ show: false, color: 'error', text: '' })
const tampilNotif = (text, color = 'error') => {
  snackbar.value = { show: true, color, text }
}

const daftarSemester = ref([])
const semesterId = ref(null)
const daftarTingkat = ref([])
const jurusanPerTingkat = ref({})
const tingkat = ref(null)
const jurusanSpId = ref(null)

// Baseline parameter (Sebelum)
const persenAwal = ref(40)
const pembulatanAwal = ref('atas')
const wajibLengkap = ref(false)
const hasilAsli = ref({
  ringkasan: { total_siswa: 0, kuota: 0, jumlah_eligible: 0 },
  siswa: [],
  kolom: [],
})

// Simulasi parameter (Sesudah / What-If)
const akreditasiSim = ref('A')
const bonusEraporSim = ref(false)
const persenBaru = ref(40)
const pembulatanBaru = ref('atas')
const modeSimulasi = ref('semester_baru') // 'semester_baru' | 'langsung'
const deltaGlobal = ref(0)
const overrides = ref({})
const filterTransisi = ref('semua')
const cari = ref('')

const opsiAkreditasi = [
  { title: 'Akreditasi A (40%)', value: 'A', dasar: 40 },
  { title: 'Akreditasi B (30%)', value: 'B', dasar: 30 },
  { title: 'Akreditasi C / Lainnya (20%)', value: 'C', dasar: 20 },
  { title: 'Kustom (%)', value: 'custom', dasar: null },
]

const opsiPembulatan = [
  { title: 'Bulat ke Atas', value: 'atas' },
  { title: 'Bulat ke Bawah', value: 'bawah' },
]

const opsiFilterTransisi = [
  { title: 'Semua Siswa', value: 'semua' },
  { title: 'Berubah Status Saja', value: 'berubah' },
  { title: 'Naik ke Eligible', value: 'naik' },
  { title: 'Tergeser Keluar', value: 'turun' },
  { title: 'Borderline (±1 poin)', value: 'borderline' },
]

const opsiJurusan = computed(() => {
  if (!tingkat.value) return []

  return jurusanPerTingkat.value[tingkat.value] || []
})

const terapkanPresetAkreditasi = () => {
  const item = opsiAkreditasi.find(a => a.value === akreditasiSim.value)
  if (!item || item.dasar === null) return
  persenBaru.value = item.dasar + (bonusEraporSim.value ? 5 : 0)
}

const onUbahPersenManual = () => {
  const matched = opsiAkreditasi.find(a => a.dasar !== null && (a.dasar + (bonusEraporSim.value ? 5 : 0)) === Number(persenBaru.value))
  akreditasiSim.value = matched ? matched.value : 'custom'
}

const simulasi = computed(() => hitungSimulasi(hasilAsli.value.siswa || [], {
  persenBaru: persenBaru.value,
  pembulatanBaru: pembulatanBaru.value,
  deltaGlobal: deltaGlobal.value,
  pakaiSemesterBaru: modeSimulasi.value === 'semester_baru',
  overrides: overrides.value,
  wajibLengkap: wajibLengkap.value,
}))

const siswaTampil = computed(() => {
  const q = cari.value.trim().toLowerCase()
  let list = simulasi.value.siswa || []

  if (filterTransisi.value === 'berubah') {
    list = list.filter(s => s.transisi === 'naik' || s.transisi === 'turun')
  } else if (filterTransisi.value === 'naik') {
    list = list.filter(s => s.transisi === 'naik')
  } else if (filterTransisi.value === 'turun') {
    list = list.filter(s => s.transisi === 'turun')
  } else if (filterTransisi.value === 'borderline') {
    list = list.filter(s => s.is_borderline)
  }

  if (q) {
    list = list.filter(s =>
      String(s.nama || '').toLowerCase().includes(q)
      || String(s.nisn || '').toLowerCase().includes(q)
      || String(s.rombel || '').toLowerCase().includes(q),
    )
  }

  return list
})

const resetSimulasi = () => {
  akreditasiSim.value = 'A'
  bonusEraporSim.value = false
  persenBaru.value = persenAwal.value
  pembulatanBaru.value = pembulatanAwal.value
  modeSimulasi.value = 'semester_baru'
  deltaGlobal.value = 0
  overrides.value = {}
  filterTransisi.value = 'semua'
}

const setOverride = (pdId, val) => {
  const next = { ...overrides.value }
  if (val === '' || val === null || val === undefined) {
    delete next[pdId]
  } else {
    next[pdId] = val
  }
  overrides.value = next
}

const muatOpsi = async () => {
  if (!semesterId.value) return
  try {
    const res = await $api(`/rekap-eligible/opsi?semester_id=${semesterId.value}`)
    daftarTingkat.value = (res.tingkat || []).map(t => ({ title: `Kelas ${t}`, value: t }))
    jurusanPerTingkat.value = res.jurusan_per_tingkat || {}

    if (daftarTingkat.value.length) {
      const has12 = daftarTingkat.value.find(t => t.value === 12)
      tingkat.value = has12 ? 12 : daftarTingkat.value[0].value
      jurusanSpId.value = opsiJurusan.value[0]?.jurusan_sp_id || null
    } else {
      tingkat.value = null
      jurusanSpId.value = null
    }
    if (jurusanSpId.value) {
      await muatData()
    }
  } catch (e) {
    console.error(e)
    tampilNotif('Gagal memuat opsi tingkat dan jurusan.')
  }
}

const onUbahTingkat = async () => {
  jurusanSpId.value = opsiJurusan.value[0]?.jurusan_sp_id || null
  if (jurusanSpId.value) {
    await muatData()
  } else {
    hasilAsli.value = { ringkasan: { total_siswa: 0, kuota: 0, jumlah_eligible: 0 }, siswa: [], kolom: [] }
  }
}

const muatData = async () => {
  if (!semesterId.value || !tingkat.value || !jurusanSpId.value) return
  loadingData.value = true
  try {
    const kolom = tingkat.value >= 12
      ? '10-1,10-2,11-1,11-2,12-1'
      : tingkat.value === 11
        ? '10-1,10-2,11-1,11-2'
        : '10-1,10-2'
    const params = new URLSearchParams({
      semester_id: semesterId.value,
      tingkat: String(tingkat.value),
      jurusan_sp_id: jurusanSpId.value,
      kolom,
      persen: String(persenAwal.value),
      pembulatan: pembulatanAwal.value,
      wajib_lengkap: wajibLengkap.value ? '1' : '0',
    })
    hasilAsli.value = await $api(`/rekap-eligible/data?${params.toString()}`)
    overrides.value = {}
  } catch (e) {
    console.error(e)
    tampilNotif(e?.data?.text || 'Gagal memuat data siswa.')
  } finally {
    loadingData.value = false
  }
}

const init = async () => {
  loadingInit.value = true
  try {
    const res = await $api('/rekap-eligible')
    daftarSemester.value = (res.semester || []).map(s => ({ title: s.nama, value: s.semester_id }))
    const aktif = res.semester?.find(s => s.semester_id === $semester?.semester_id)
    semesterId.value = aktif?.semester_id || res.semester?.[0]?.semester_id || null
    await muatOpsi()
  } catch (e) {
    console.error(e)
    tampilNotif('Gagal memuat halaman Simulasi Eligible.')
  } finally {
    loadingInit.value = false
  }
}

const badgeTransisi = transisi => {
  if (transisi === 'naik') return { color: 'success', text: 'Naik ke Eligible', icon: 'tabler-arrow-up-right' }
  if (transisi === 'turun') return { color: 'error', text: 'Tergeser Keluar', icon: 'tabler-arrow-down-right' }
  if (transisi === 'tetap_eligible') return { color: 'primary', text: 'Tetap Eligible', icon: 'tabler-check' }

  return { color: 'secondary', text: 'Tetap Tidak', icon: 'tabler-minus' }
}

onMounted(init)
</script>

<template>
  <div>
    <!-- Filter Utama & Baseline -->
    <VCard class="mb-6">
      <VCardItem>
        <VCardTitle>Simulasi Eligible per Angkatan (What-If)</VCardTitle>
        <VCardSubtitle>
          Bandingkan peringkat &amp; status eligible <strong>Sebelum vs Sesudah</strong> secara instan. 100% simulasi — tidak mengubah data database.
        </VCardSubtitle>
        <template #append>
          <VBtn variant="tonal" color="secondary" prepend-icon="tabler-rotate-clockwise" @click="resetSimulasi">
            Reset Simulasi
          </VBtn>
        </template>
      </VCardItem>
      <VDivider />
      <VCardText>
        <VRow>
          <VCol cols="12" sm="4" md="3">
            <AppSelect
              v-model="semesterId"
              label="Semester Acuan"
              :items="daftarSemester"
              :loading="loadingInit"
              @update:model-value="muatOpsi"
            />
          </VCol>
          <VCol cols="12" sm="4" md="2">
            <AppSelect
              v-model="tingkat"
              label="Tingkat"
              :items="daftarTingkat"
              @update:model-value="onUbahTingkat"
            />
          </VCol>
          <VCol cols="12" sm="4" md="4">
            <AppSelect
              v-model="jurusanSpId"
              label="Jurusan / Konsentrasi Keahlian"
              :items="opsiJurusan"
              item-title="nama"
              item-value="jurusan_sp_id"
              @update:model-value="muatData"
            />
          </VCol>
          <VCol cols="12" md="3" class="d-flex align-end">
            <VSwitch
              v-model="wajibLengkap"
              label="Wajib semester lengkap"
              color="primary"
              hide-details
              @update:model-value="muatData"
            />
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <!-- Kontrol Skenario What-If -->
    <VCard class="mb-6">
      <VCardItem>
        <VCardTitle class="text-subtitle-1">Parameter Skenario (Sesudah)</VCardTitle>
      </VCardItem>
      <VDivider />
      <VCardText>
        <VRow>
          <VCol cols="12" sm="4" md="3">
            <AppSelect
              v-model="akreditasiSim"
              label="Preset Kuota Akreditasi"
              :items="opsiAkreditasi"
              @update:model-value="terapkanPresetAkreditasi"
            />
          </VCol>
          <VCol cols="6" sm="4" md="2">
            <AppTextField
              v-model.number="persenBaru"
              label="Kuota (%)"
              type="number"
              min="1"
              max="100"
              @update:model-value="onUbahPersenManual"
            />
          </VCol>
          <VCol cols="6" sm="4" md="2">
            <AppSelect
              v-model="pembulatanBaru"
              label="Pembulatan"
              :items="opsiPembulatan"
            />
          </VCol>
          <VCol cols="12" sm="6" md="2" class="d-flex align-end">
            <VCheckbox
              v-model="bonusEraporSim"
              label="+5% e-Rapor"
              hide-details
              :disabled="akreditasiSim === 'custom'"
              @update:model-value="terapkanPresetAkreditasi"
            />
          </VCol>
          <VCol cols="12" sm="6" md="3">
            <AppSelect
              v-model="modeSimulasi"
              label="Mode Prediksi Nilai"
              :items="[
                { title: 'Tambah 1 Semester Baru', value: 'semester_baru' },
                { title: 'Geser Rata-Rata Langsung', value: 'langsung' },
              ]"
            />
          </VCol>
          <VCol cols="12">
            <div class="d-flex align-center justify-space-between mb-1">
              <span class="text-body-2 font-weight-medium">
                Prediksi Kenaikan / Penurunan Nilai Global:
                <strong :class="deltaGlobal > 0 ? 'text-success' : deltaGlobal < 0 ? 'text-error' : ''">
                  {{ deltaGlobal > 0 ? `+${deltaGlobal}` : deltaGlobal }} poin
                </strong>
              </span>
              <div class="d-flex gap-1">
                <VBtn size="x-small" variant="tonal" @click="deltaGlobal = -2">-2</VBtn>
                <VBtn size="x-small" variant="tonal" @click="deltaGlobal = 0">0</VBtn>
                <VBtn size="x-small" variant="tonal" @click="deltaGlobal = 2">+2</VBtn>
                <VBtn size="x-small" variant="tonal" @click="deltaGlobal = 5">+5</VBtn>
              </div>
            </div>
            <VSlider
              v-model="deltaGlobal"
              :min="-5"
              :max="5"
              :step="0.5"
              thumb-label
              color="primary"
              hide-details
            />
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <!-- Ringkasan Perbandingan -->
    <VRow class="mb-6">
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText>
            <div class="text-caption text-medium-emphasis">Total Kandidat</div>
            <div class="text-h4 font-weight-bold mt-1">{{ simulasi.ringkasan.total_siswa }}</div>
            <div class="text-caption text-medium-emphasis">
              Batas baru: {{ simulasi.ringkasan.nilai_batas_baru !== null ? simulasi.ringkasan.nilai_batas_baru.toFixed(2) : '-' }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText>
            <div class="text-caption text-medium-emphasis">Kuota (Sebelum → Sesudah)</div>
            <div class="text-h4 font-weight-bold text-primary mt-1">
              {{ hasilAsli.ringkasan.kuota }} → {{ simulasi.ringkasan.kuota_baru }}
            </div>
            <div class="text-caption text-medium-emphasis">
              {{ persenAwal }}% → {{ persenBaru }}%
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText>
            <div class="text-caption text-medium-emphasis">Masuk Eligible Baru</div>
            <div class="text-h4 font-weight-bold text-success mt-1">+{{ simulasi.ringkasan.naik }}</div>
            <div class="text-caption text-medium-emphasis">
              Tetap eligible: {{ simulasi.ringkasan.tetap_eligible }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText>
            <div class="text-caption text-medium-emphasis">Tergeser Keluar</div>
            <div class="text-h4 font-weight-bold text-error mt-1">-{{ simulasi.ringkasan.turun }}</div>
            <div class="text-caption text-medium-emphasis">
              Borderline (±1 poin): {{ simulasi.ringkasan.borderline }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Tabel Perbandingan Sebelum vs Sesudah -->
    <VCard>
      <VCardText class="d-flex flex-wrap align-center justify-space-between gap-3">
        <AppTextField
          v-model="cari"
          placeholder="Cari nama, NISN, atau rombel..."
          prepend-inner-icon="tabler-search"
          clearable
          style="max-width: 300px;"
        />
        <AppSelect
          v-model="filterTransisi"
          :items="opsiFilterTransisi"
          style="max-width: 240px;"
        />
      </VCardText>
      <VDivider />

      <VCardText v-if="loadingData || loadingInit" class="text-center py-10">
        <VProgressCircular indeterminate color="primary" :size="48" />
        <div class="text-body-2 mt-3">Memuat data simulasi...</div>
      </VCardText>

      <VTable v-else-if="siswaTampil.length" class="text-body-2">
        <thead>
          <tr>
            <th class="text-center">Peringkat</th>
            <th>Peserta Didik</th>
            <th>Rombel</th>
            <th class="text-center">Rata-Rata Lama</th>
            <th class="text-center" style="width: 140px;">
              {{ modeSimulasi === 'semester_baru' ? 'Prediksi Smt Baru' : 'Override Nilai' }}
            </th>
            <th class="text-center">Rata-Rata Simulasi</th>
            <th class="text-center">Selisih Batas</th>
            <th class="text-center">Status (Sebelum → Sesudah)</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="s in siswaTampil" :key="s.peserta_didik_id">
            <td class="text-center">
              <div class="font-weight-semibold">
                {{ s.peringkat_asli ?? '-' }} → {{ s.peringkat_baru ?? '-' }}
              </div>
              <div v-if="s.delta_peringkat !== 0" class="text-caption" :class="s.delta_peringkat > 0 ? 'text-success' : 'text-error'">
                {{ s.delta_peringkat > 0 ? `▲ +${s.delta_peringkat}` : `▼ ${s.delta_peringkat}` }}
              </div>
            </td>
            <td>
              <div class="font-weight-medium">{{ s.nama }}</div>
              <div class="text-caption text-medium-emphasis">{{ s.nisn }}</div>
            </td>
            <td>{{ s.rombel }}</td>
            <td class="text-center">
              {{ s.rata_asli !== null ? s.rata_asli.toFixed(2) : '-' }}
            </td>
            <td class="text-center">
              <AppTextField
                v-if="s.rata_asli !== null"
                :model-value="overrides[s.peserta_didik_id] ?? ''"
                type="number"
                min="0"
                max="100"
                step="0.5"
                density="compact"
                :placeholder="s.nilai_prediksi_sem_baru !== null ? s.nilai_prediksi_sem_baru.toFixed(1) : 'auto'"
                hide-details
                @update:model-value="val => setOverride(s.peserta_didik_id, val)"
              />
              <span v-else class="text-disabled">-</span>
            </td>
            <td class="text-center font-weight-bold">
              {{ s.rata_simulasi !== null ? s.rata_simulasi.toFixed(2) : '-' }}
            </td>
            <td class="text-center">
              <span
                v-if="s.selisih_batas !== null"
                :class="s.selisih_batas >= 0 ? 'text-success' : 'text-error'"
              >
                {{ s.selisih_batas >= 0 ? `+${s.selisih_batas.toFixed(2)}` : s.selisih_batas.toFixed(2) }}
              </span>
              <span v-else class="text-disabled">-</span>
            </td>
            <td class="text-center">
              <VChip
                :color="badgeTransisi(s.transisi).color"
                size="small"
                variant="tonal"
              >
                <VIcon :icon="badgeTransisi(s.transisi).icon" start size="14" />
                {{ badgeTransisi(s.transisi).text }}
              </VChip>
            </td>
          </tr>
        </tbody>
      </VTable>

      <VCardText v-else class="text-center py-10 text-medium-emphasis">
        Tidak ada siswa yang cocok dengan filter simulasi.
      </VCardText>
    </VCard>

    <VSnackbar v-model="snackbar.show" :color="snackbar.color" location="top end">
      {{ snackbar.text }}
    </VSnackbar>
  </div>
</template>
