<script setup>
const props = defineProps({
  isTabActive: {
    type: String,
    required: true,
  },
  urlDapodik: {
    type: String,
    default: '',
  },
  tokenDapodik: {
    type: String,
    default: '',
  },
  semesterId: {
    type: String,
    default: '',
  },
  isBackwardConfirmed: {
    type: Boolean,
    default: true,
  },
})
const headers = [
  {
    title: 'Kelas',
    key: 'nama',
    sortable: true,
  },
  {
    title: 'Wali Kelas',
    key: 'wali_kelas',
    sortable: false,
  },
  {
    title: 'Mata Evaluasi',
    key: 'matev',
    align: 'center',
    sortable: false,
  },
  {
    title: 'Mata Evaluasi Terkirim',
    key: 'matev_terkirim',
    align: 'center',
    sortable: false,
  },
  {
    title: 'Generate Matev',
    key: 'generate_matev',
    align: 'center',
    sortable: false,
  },
  {
    title: 'Kirim Nilai',
    key: 'nilai',
    align: 'center',
    sortable: false,
  },
]
const options = ref({
  page: 1,
  itemsPerPage: 10,
  searchQuery: '',
  selectedRole: null,
  sortby: 'nama',
  sortbydesc: 'ASC',
});
const loadingTable = ref(false)
const fcgidStatus = ref(null)
const fcgidLoading = ref(false)
const fetchFcgidStatus = async () => {
  try {
    const res = await $api('/sinkronisasi/fcgid-timeout')
    fcgidStatus.value = res
  } catch (e) {
    fcgidStatus.value = null
  }
}
const optimizeFcgidTimeout = async () => {
  fcgidLoading.value = true
  try {
    const res = await $api('/sinkronisasi/fcgid-timeout', {
      method: 'POST',
      body: { restore: false },
    })
    notif.value = {
      color: res?.color || 'info',
      title: res?.title || 'Informasi',
      text: res?.text || '',
    }
    if (res?.status) {
      fcgidStatus.value = res.status
    }
    isAlertDialogVisible.value = true
  } catch (e) {
    notif.value = {
      color: 'warning',
      title: 'Perlu Akses Administrator',
      text: 'Gagal memperbarui timeout secara otomatis. Silakan klik kanan lalu Run as administrator pada C:\\eRaporSMK\\custom-tools\\optimize-fcgid-timeout.bat.',
    }
    isAlertDialogVisible.value = true
  } finally {
    fcgidLoading.value = false
  }
}
const items = ref([])
const total = ref(0)
const url_dapodik = ref()
const token_dapodik = ref()
const updateSortBy = (val) => {
  options.value.sortby = val[0]?.key
  options.value.sortbydesc = val[0]?.order
}
const fetchData = async () => {
  loadingTable.value = true;
  try {
    const response = await useApi(createUrl('/sinkronisasi/rombongan-belajar', {
      query: {
        sekolah_id: $user.sekolah_id,
        semester_id: props.semesterId || $semester.semester_id,
        q: options.value.searchQuery,
        page: options.value.page,
        per_page: options.value.itemsPerPage,
        sortby: options.value.sortby,
        sortbydesc: options.value.sortbydesc,
      },
    }));
    let getData = response.data.value
    items.value = getData.data.data
    total.value = getData.data.total
    url_dapodik.value = getData.url_dapodik
    token_dapodik.value = getData.token_dapodik
  } catch (error) {
    console.error(error);
  } finally {
    loadingTable.value = false;
  }
}
const isAlertDialogVisible = ref(false)
const isLoadingDialogVisible = ref(false)
const notif = ref({
  color: '',
  title: '',
  text: '',
})
const aksi = ref()
const handleMatev = (rombongan_belajar_id, nama_kelas) => {
  isLoadingDialogVisible.value = true
  matevRapor(rombongan_belajar_id, nama_kelas)
}
const handleKirim = (rombongan_belajar_id, nama_kelas) => {
  if (!props.isBackwardConfirmed) return
  isLoadingDialogVisible.value = true
  kirimNilai(rombongan_belajar_id, nama_kelas)
}
const matevRapor = async (rombongan_belajar_id, nama_kelas) => {
  await $api('/sinkronisasi/matev-rapor', {
    method: 'POST',
    body: {
      rombongan_belajar_id: rombongan_belajar_id,
      nama_kelas: nama_kelas,
    },
    onResponse({ request, response, options }) {
      let getData = response._data
      notif.value = getData
      isLoadingDialogVisible.value = false
      isAlertDialogVisible.value = true
    }
  })
}
const kirimNilai = async (rombongan_belajar_id, nama_kelas) => {
  await $api('/sinkronisasi/kirim-nilai', {
    method: 'POST',
    body: {
      rombongan_belajar_id: rombongan_belajar_id,
      nama_kelas: nama_kelas,
      npsn: $sekolah.npsn,
      semester_id: props.semesterId || $semester.semester_id,
      url_dapodik: props.urlDapodik,
      token_dapodik: props.tokenDapodik,
    },
    onResponse({ request, response, options }) {
      let getData = response._data
      notif.value = getData
      isLoadingDialogVisible.value = false
      isAlertDialogVisible.value = true
    }
  })
}
const confirmDialog = async () => {
  await fetchData()
}

// ── Kirim Semua Rombel + Progress & ETA ──
const bulkProgress = ref({
  show: false,
  selesai: 0,
  total: 0,
  sekarang: '',
  nilaiSuccess: 0,
  nilaiFailed: 0,
  gagalKelas: [],
  etaText: 'Menghitung...',
})

const formatEta = detik => {
  const d = Math.max(0, Math.round(detik))
  if (d < 60) return `~${d} dtk`
  const m = Math.floor(d / 60)
  const s = d % 60

  return s > 0 ? `~${m} mnt ${s} dtk` : `~${m} mnt`
}

const rombelSiapKirim = computed(() => (items.value || []).filter(i => i.matev))

const handleKirimSemua = async () => {
  if (!props.isBackwardConfirmed || bulkProgress.value.show) return
  const target = rombelSiapKirim.value
  if (!target.length) return

  bulkProgress.value = {
    show: true,
    selesai: 0,
    total: target.length,
    sekarang: '',
    nilaiSuccess: 0,
    nilaiFailed: 0,
    gagalKelas: [],
    etaText: 'Menghitung...',
  }

  let totalMs = 0
  for (let i = 0; i < target.length; i++) {
    const item = target[i]
    bulkProgress.value.sekarang = item.nama
    const started = performance.now()
    try {
      const res = await $api('/sinkronisasi/kirim-nilai', {
        method: 'POST',
        body: {
          rombongan_belajar_id: item.rombongan_belajar_id,
          nama_kelas: item.nama,
          npsn: $sekolah.npsn,
          semester_id: props.semesterId || $semester.semester_id,
          url_dapodik: props.urlDapodik,
          token_dapodik: props.tokenDapodik,
        },
      })
      bulkProgress.value.nilaiSuccess += Number(res?.nilai_success || 0)
      bulkProgress.value.nilaiFailed += Number(res?.nilai_failed || 0)
      if (res?.color === 'error' || Number(res?.matev_failed || 0) > 0 || Number(res?.nilai_failed || 0) > 0) {
        bulkProgress.value.gagalKelas.push(item.nama)
      }
    } catch (e) {
      console.error(e)
      bulkProgress.value.gagalKelas.push(item.nama)
    } finally {
      totalMs += performance.now() - started
      bulkProgress.value.selesai = i + 1
      const sisa = target.length - bulkProgress.value.selesai
      if (sisa > 0) {
        const avgDetik = (totalMs / bulkProgress.value.selesai) / 1000
        bulkProgress.value.etaText = formatEta(avgDetik * sisa)
      } else {
        bulkProgress.value.etaText = 'Selesai'
      }
    }
  }

  const { nilaiSuccess, nilaiFailed, gagalKelas, total: totalRombel } = bulkProgress.value
  bulkProgress.value.show = false

  notif.value = {
    color: gagalKelas.length === 0 ? 'success' : (nilaiSuccess > 0 ? 'warning' : 'error'),
    title: gagalKelas.length === 0 ? 'Berhasil!' : 'Selesai dengan Catatan',
    text: `${totalRombel} rombel diproses. Nilai terkirim: ${nilaiSuccess}, gagal: ${nilaiFailed}.`
      + (gagalKelas.length ? ` Rombel bermasalah: ${gagalKelas.join(', ')}.` : ''),
  }
  isAlertDialogVisible.value = true
}
onMounted(async () => {
  if (props.isTabActive == 'Rombongan Belajar') {
    await fetchData();
    await fetchFcgidStatus();
  }
});
watch(options, async () => {
  await fetchData();
}, { deep: true });
watch(
  () => options.value.searchQuery,
  () => {
    options.value.page = 1
  }
)
watch(
  () => props.semesterId,
  () => {
    options.value.page = 1
  }
)
watch(props, async () => {
  if (props.isTabActive == 'Rombongan Belajar') {
    await fetchData()
  }
}, { deep: true })
</script>
<template>
  <div>
    <VCardText v-if="fcgidStatus && fcgidStatus.config_exists && !fcgidStatus.is_optimal" class="pb-0">
      <VAlert type="warning" variant="tonal" density="comfortable" class="d-flex flex-wrap align-center justify-space-between gap-2">
        <span>
          Timeout Apache saat ini masih <strong>{{ fcgidStatus.io_timeout }} detik</strong> (berisiko gagal kirim nilai pada rombel besar).
        </span>
        <VBtn
          color="warning"
          variant="flat"
          size="small"
          :loading="fcgidLoading"
          @click="optimizeFcgidTimeout"
        >
          Optimalkan Timeout (300 dtk)
        </VBtn>
      </VAlert>
    </VCardText>
    <VCardText class="d-flex flex-wrap gap-4">
      <div class="d-flex gap-2 align-center">
        <AppSelect v-model="options.itemsPerPage" :items="[
          { value: 10, title: '10' },
          { value: 25, title: '25' },
          { value: 50, title: '50' },
          { value: 100, title: '100' },
        ]" style="inline-size: 15.5rem;" />
      </div>
      <VSpacer />
      <div class="d-flex align-center flex-wrap gap-4">
        <VBtn
          color="primary"
          prepend-icon="tabler-database-export"
          :disabled="!props.isBackwardConfirmed || !rombelSiapKirim.length || bulkProgress.show"
          @click="handleKirimSemua"
        >
          Kirim Semua ({{ rombelSiapKirim.length }})
        </VBtn>
        <!-- 👉 Search  -->
        <AppTextField v-model="options.searchQuery" placeholder="Cari data" style="inline-size: 15.625rem;" />
      </div>
    </VCardText>
    <VDivider />
    <VDataTableServer v-model:page="options.page" v-model:items-per-page="options.itemsPerPage" :items-per-page-options="[
      { value: 10, title: '10' },
      { value: 20, title: '20' },
      { value: 50, title: '50' },
      { value: 100, title: '100' },
    ]" :items="items" :server-items-length="total" :items-length="total" :headers="headers" items-per-page-text="Item"
      class="text-no-wrap" :options="options" :loading="loadingTable" loading-text="Loading..."
      @update:sortBy="updateSortBy">
      <template #item.wali_kelas="{ item }">
        {{ item.wali_kelas.nama_lengkap }}
      </template>
      <template #item.generate_matev="{ item }">
        <template v-if="item.pembelajaran_count">
          <VBtn color="warning" size="small" @click="handleMatev(item.rombongan_belajar_id, item.nama)">
            <VIcon start icon="tabler-bolt" />Generate
          </VBtn>
        </template>
        <template v-else>
          <VTooltip location="top">
            <template #activator="{ props }">
              <VIcon v-bind="props" size="30" icon="tabler-help" />
            </template>
            <span>Kelas {{ item.nama }} belum memiliki Pembelajaran termapping!</span>
          </VTooltip>
        </template>
      </template>
      <template #item.nilai="{ item }">
        <template v-if="item.matev">
          <VBtn
            color="primary"
            size="small"
            :disabled="!props.isBackwardConfirmed"
            @click="handleKirim(item.rombongan_belajar_id, item.nama)"
          >
            <VIcon start icon="tabler-database" />Kirim Data
          </VBtn>
        </template>
        <template v-else>
          <VTooltip location="top">
            <template #activator="{ props }">
              <VIcon v-bind="props" size="30" icon="tabler-help" />
            </template>
            <span>Kelas {{ item.nama }} belum memiliki Mata Evaluasi!</span>
          </VTooltip>
        </template>
      </template>
    </VDataTableServer>
    <VDialog v-model="isLoadingDialogVisible" width="300" persistent>
      <VCard color="primary" width="300">
        <VCardText class="pt-3">
          Mohon menunggu...
          <VProgressLinear indeterminate bg-color="rgba(var(--v-theme-surface), 0.1)" :height="8" class="mb-0 mt-4" />
        </VCardText>
      </VCard>
    </VDialog>
    <VDialog v-model="bulkProgress.show" width="420" persistent>
      <VCard>
        <VCardTitle class="pt-4">Mengirim Nilai ke Dapodik</VCardTitle>
        <VCardText>
          <div class="d-flex justify-space-between text-body-2 mb-1">
            <span>Kelas: <strong>{{ bulkProgress.sekarang || '-' }}</strong></span>
            <span>{{ bulkProgress.selesai }} / {{ bulkProgress.total }}</span>
          </div>
          <VProgressLinear
            :model-value="bulkProgress.total ? (bulkProgress.selesai / bulkProgress.total) * 100 : 0"
            color="primary"
            height="10"
            rounded
            class="mb-3"
          />
          <div class="d-flex justify-space-between text-caption text-medium-emphasis">
            <span>ETA: <strong>{{ bulkProgress.etaText }}</strong></span>
            <span>Terkirim: {{ bulkProgress.nilaiSuccess }} &bull; Gagal: {{ bulkProgress.nilaiFailed }}</span>
          </div>
        </VCardText>
      </VCard>
    </VDialog>
    <AlertDialog v-model:isDialogVisible="isAlertDialogVisible" :confirm-color="notif.color"
      :confirm-title="notif.title" :confirm-msg="notif.text" @confirm="confirmDialog" />
  </div>
</template>
