<script setup>
definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Monitoring » Usia Peserta Didik',
  },
})

const todayIso = () => {
  const now = new Date()
  const y = now.getFullYear()
  const m = String(now.getMonth() + 1).padStart(2, '0')
  const d = String(now.getDate()).padStart(2, '0')

  return `${y}-${m}-${d}`
}

const loading = ref(false)
const errorMsg = ref('')
const items = ref([])
const rombelList = ref([])
const summary = ref({
  total_siswa: 0,
  total_over_20: 0,
  total_missing_dob: 0,
  total_normal: 0,
  batas_usia: 20,
  ref_date: todayIso(),
  cutoff_date: '',
})
const meta = ref({
  current_page: 1,
  per_page: 25,
  total: 0,
  last_page: 1,
  from: 0,
  to: 0,
})

const filterSearch = ref('')
const filterStatus = ref('all')
const filterTingkat = ref('')
const filterRombel = ref('')
const filterRefDate = ref(todayIso())
const filterSort = ref('usia_desc')
const perPage = ref(25)
const page = ref(1)

let searchTimer = null

const tingkatOptions = [
  { title: 'Semua Tingkat', value: '' },
  { title: 'Kelas 10', value: '10' },
  { title: 'Kelas 11', value: '11' },
  { title: 'Kelas 12', value: '12' },
]

const sortOptions = [
  { title: 'Usia Tertua', value: 'usia_desc' },
  { title: 'Nama (A–Z)', value: 'nama_asc' },
  { title: 'Kelas / Rombel', value: 'kelas_asc' },
]

const perPageOptions = [25, 50, 100]

const rombelOptions = computed(() => {
  const filtered = filterTingkat.value
    ? rombelList.value.filter(r => String(r.tingkat) === String(filterTingkat.value))
    : rombelList.value

  return [
    { title: 'Semua Kelas', value: '' },
    ...filtered.map(r => ({
      title: r.nama,
      value: r.rombongan_belajar_id,
    })),
  ]
})

const buildParams = (override = {}) => {
  const params = new URLSearchParams()
  if ($semester?.semester_id) params.set('semester_id', $semester.semester_id)
  if (filterRefDate.value) params.set('ref_date', filterRefDate.value)
  params.set('status', override.status ?? filterStatus.value)
  if (filterTingkat.value) params.set('tingkat', filterTingkat.value)
  if (filterRombel.value) params.set('rombongan_belajar_id', filterRombel.value)
  if (filterSearch.value.trim()) params.set('q', filterSearch.value.trim())
  params.set('sort', filterSort.value)
  params.set('per_page', String(override.per_page ?? perPage.value))
  params.set('page', String(override.page ?? page.value))

  return params
}

const muatData = async () => {
  loading.value = true
  errorMsg.value = ''
  try {
    const res = await $api(`/monitoring/usia-siswa?${buildParams().toString()}`)
    items.value = Array.isArray(res?.data) ? res.data : []
    rombelList.value = Array.isArray(res?.rombel) ? res.rombel : []
    if (res?.summary) summary.value = res.summary
    if (res?.meta) meta.value = res.meta

    window.dispatchEvent(new CustomEvent('usia-siswa-count-updated', {
      detail: { count: Number(res?.summary?.total_over_20 || 0) },
    }))
  } catch (e) {
    errorMsg.value = e?.data?.message || 'Gagal memuat data usia peserta didik.'
    items.value = []
  } finally {
    loading.value = false
  }
}

const pilihStatus = status => {
  filterStatus.value = filterStatus.value === status && status !== 'all' ? 'all' : status
  page.value = 1
  muatData()
}

const resetFilter = () => {
  filterSearch.value = ''
  filterStatus.value = 'all'
  filterTingkat.value = ''
  filterRombel.value = ''
  filterRefDate.value = todayIso()
  filterSort.value = 'usia_desc'
  page.value = 1
  muatData()
}

const exportCsv = () => {
  const esc = v => {
    const s = String(v ?? '')

    return `"${s.replaceAll('"', '""')}"`
  }

  const header = ['Nama', 'NISN', 'NIS', 'JK', 'Tempat Tanggal Lahir', 'Usia', 'Kelas', 'Tingkat', 'Status']
  const rows = items.value.map(item => [
    item.nama,
    item.nisn,
    item.no_induk,
    item.jenis_kelamin,
    item.ttl,
    item.usia_label,
    item.kelas,
    item.tingkat ?? '-',
    item.is_over_20 ? '> 20 Tahun' : (item.status === 'missing_dob' ? 'Tgl Lahir Kosong' : 'Normal'),
  ])

  const csv = [header, ...rows].map(line => line.map(esc).join(',')).join('\r\n')
  const blob = new Blob([`\uFEFF${csv}`], { type: 'text/csv;charset=utf-8;' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `monitoring-usia-siswa-${filterRefDate.value || todayIso()}.csv`
  link.click()
  URL.revokeObjectURL(url)
}

watch(filterSearch, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    page.value = 1
    muatData()
  }, 300)
})

watch(filterTingkat, () => {
  filterRombel.value = ''
  page.value = 1
  muatData()
})

watch([filterRombel, filterRefDate, filterSort, perPage], () => {
  page.value = 1
  muatData()
})

watch(page, () => {
  muatData()
})

onMounted(() => {
  muatData()
})

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
})
</script>

<template>
  <div class="usia-siswa-page">
    <div class="d-flex flex-wrap align-center justify-space-between gap-4 mb-5">
      <div>
        <h4 class="text-h4 font-weight-medium mb-1">
          Usia Peserta Didik
        </h4>
        <p class="text-body-2 text-medium-emphasis mb-0">
          Pemantauan usia siswa aktif per {{ summary.ref_date }}. Notifikasi aktif untuk usia lebih dari {{ summary.batas_usia }} tahun.
        </p>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <VBtn
          variant="tonal"
          color="secondary"
          prepend-icon="tabler-refresh"
          :loading="loading"
          @click="muatData"
        >
          Muat Ulang
        </VBtn>
        <VBtn
          variant="flat"
          color="primary"
          prepend-icon="tabler-download"
          :disabled="items.length === 0"
          @click="exportCsv"
        >
          Export CSV
        </VBtn>
      </div>
    </div>

    <VAlert
      v-if="summary.total_over_20 > 0"
      type="error"
      variant="tonal"
      border="start"
      class="mb-5"
    >
      <div class="d-flex flex-wrap align-center justify-space-between gap-3">
        <div>
          <strong>Perhatian: {{ summary.total_over_20 }} peserta didik</strong>
          berusia lebih dari {{ summary.batas_usia }} tahun per {{ summary.ref_date }} (tanggal lahir sebelum {{ summary.cutoff_date }}).
        </div>
        <VBtn
          size="small"
          color="error"
          :variant="filterStatus === 'over20' ? 'flat' : 'outlined'"
          @click="pilihStatus('over20')"
        >
          {{ filterStatus === 'over20' ? 'Menampilkan > 20 Tahun' : 'Tampilkan Hanya > 20 Tahun' }}
        </VBtn>
      </div>
    </VAlert>

    <VAlert
      v-if="errorMsg"
      type="error"
      variant="tonal"
      class="mb-5"
    >
      {{ errorMsg }}
    </VAlert>

    <VRow class="mb-5">
      <VCol
        cols="12"
        sm="4"
      >
        <VCard
          class="cursor-pointer h-100"
          :class="{ 'kpi-active-neutral': filterStatus === 'all' }"
          @click="pilihStatus('all')"
        >
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-body-2 text-medium-emphasis mb-1">
                Total Siswa Aktif
              </div>
              <div class="text-h4 font-weight-semibold tabular-nums">
                {{ summary.total_siswa }}
              </div>
            </div>
            <VAvatar
              color="primary"
              variant="tonal"
              size="44"
            >
              <VIcon icon="tabler-users" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>

      <VCol
        cols="12"
        sm="4"
      >
        <VCard
          class="cursor-pointer h-100"
          :class="{ 'kpi-active-error': filterStatus === 'over20' }"
          @click="pilihStatus('over20')"
        >
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-body-2 text-medium-emphasis mb-1">
                Usia &gt; {{ summary.batas_usia }} Tahun
              </div>
              <div class="text-h4 font-weight-semibold text-error tabular-nums">
                {{ summary.total_over_20 }}
              </div>
            </div>
            <VAvatar
              color="error"
              variant="tonal"
              size="44"
            >
              <VIcon icon="tabler-alert-triangle" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>

      <VCol
        cols="12"
        sm="4"
      >
        <VCard
          class="cursor-pointer h-100"
          :class="{ 'kpi-active-warning': filterStatus === 'missing_dob' }"
          @click="pilihStatus('missing_dob')"
        >
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-body-2 text-medium-emphasis mb-1">
                Tanggal Lahir Kosong
              </div>
              <div class="text-h4 font-weight-semibold text-warning tabular-nums">
                {{ summary.total_missing_dob }}
              </div>
            </div>
            <VAvatar
              color="warning"
              variant="tonal"
              size="44"
            >
              <VIcon icon="tabler-calendar-off" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VCard>
      <VCardText>
        <VRow dense>
          <VCol
            cols="12"
            md="3"
          >
            <AppTextField
              v-model="filterSearch"
              label="Cari Siswa"
              placeholder="Nama, NISN, NIS, atau kelas"
              prepend-inner-icon="tabler-search"
              clearable
            />
          </VCol>
          <VCol
            cols="6"
            md="2"
          >
            <AppSelect
              v-model="filterTingkat"
              label="Tingkat"
              :items="tingkatOptions"
            />
          </VCol>
          <VCol
            cols="6"
            md="2"
          >
            <AppSelect
              v-model="filterRombel"
              label="Kelas / Rombel"
              :items="rombelOptions"
            />
          </VCol>
          <VCol
            cols="6"
            md="2"
          >
            <AppTextField
              v-model="filterRefDate"
              label="Tanggal Acuan"
              type="date"
            />
          </VCol>
          <VCol
            cols="6"
            md="2"
          >
            <AppSelect
              v-model="filterSort"
              label="Urutkan"
              :items="sortOptions"
            />
          </VCol>
          <VCol
            cols="12"
            md="1"
            class="d-flex align-end"
          >
            <VBtn
              variant="tonal"
              color="secondary"
              block
              @click="resetFilter"
            >
              Reset
            </VBtn>
          </VCol>
        </VRow>
      </VCardText>

      <VDivider />

      <VTable class="text-no-wrap">
        <thead>
          <tr>
            <th>Peserta Didik</th>
            <th>Tempat, Tanggal Lahir</th>
            <th>Usia</th>
            <th>Kelas</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="loading">
            <td
              colspan="5"
              class="text-center py-8 text-medium-emphasis"
            >
              <VProgressCircular
                indeterminate
                color="primary"
                size="28"
                class="me-2"
              />
              Memuat data usia peserta didik...
            </td>
          </tr>
          <tr v-else-if="items.length === 0">
            <td
              colspan="5"
              class="text-center py-8 text-medium-emphasis"
            >
              Tidak ada data peserta didik yang sesuai filter.
            </td>
          </tr>
          <tr
            v-for="item in items"
            v-else
            :key="item.peserta_didik_id"
            :class="{ 'row-over-20': item.is_over_20 }"
          >
            <td>
              <div class="font-weight-medium">
                {{ item.nama }}
              </div>
              <div class="text-caption text-medium-emphasis tabular-nums">
                NISN: {{ item.nisn }} · NIS: {{ item.no_induk }} · {{ item.jenis_kelamin_str }}
              </div>
            </td>
            <td class="tabular-nums">
              {{ item.ttl }}
            </td>
            <td>
              <span
                class="font-weight-semibold tabular-nums"
                :class="item.is_over_20 ? 'text-error' : ''"
              >
                {{ item.usia_label }}
              </span>
            </td>
            <td>
              <div class="font-weight-medium">
                {{ item.kelas }}
              </div>
              <div
                v-if="item.tingkat"
                class="text-caption text-medium-emphasis"
              >
                Tingkat {{ item.tingkat }}
              </div>
            </td>
            <td>
              <VChip
                v-if="item.is_over_20"
                color="error"
                size="small"
                variant="tonal"
              >
                &gt; 20 Tahun
              </VChip>
              <VChip
                v-else-if="item.status === 'missing_dob'"
                color="warning"
                size="small"
                variant="tonal"
              >
                Tgl Lahir Kosong
              </VChip>
              <VChip
                v-else
                color="success"
                size="small"
                variant="tonal"
              >
                Normal
              </VChip>
            </td>
          </tr>
        </tbody>
      </VTable>

      <VDivider />

      <VCardText class="d-flex flex-wrap align-center justify-space-between gap-4">
        <div class="d-flex align-center gap-3">
          <span class="text-body-2 text-medium-emphasis tabular-nums">
            Menampilkan {{ meta.from }}–{{ meta.to }} dari {{ meta.total }} siswa
          </span>
          <AppSelect
            v-model="perPage"
            :items="perPageOptions"
            density="compact"
            style="inline-size: 92px;"
          />
        </div>
        <VPagination
          v-model="page"
          :length="meta.last_page"
          :total-visible="5"
          density="compact"
        />
      </VCardText>
    </VCard>
  </div>
</template>

<style scoped>
.tabular-nums {
  font-variant-numeric: tabular-nums;
}

.row-over-20 {
  background-color: rgba(var(--v-theme-error), 0.08);
}

.kpi-active-neutral {
  outline: 2px solid rgba(var(--v-theme-primary), 0.45);
}

.kpi-active-error {
  outline: 2px solid rgba(var(--v-theme-error), 0.65);
}

.kpi-active-warning {
  outline: 2px solid rgba(var(--v-theme-warning), 0.65);
}
</style>
