<script setup>
import { ref, onMounted } from 'vue'
import { $api } from '@/utils/api'

definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Audit & Perubahan Nilai',
  },
})

const tab = ref('snapshot')

// Tab 1: Snapshot Perubahan Nilai Pasca-Kirim Dapodik
const snapshots = ref([])
const loadingSnapshots = ref(false)
const snapshotTableReady = ref(true)
const snapshotError = ref('')
const semesterId = ref('')
const diffDialog = ref(false)
const diffLoading = ref(false)
const diffRombelName = ref('')
const diffRows = ref([])

// Tab 2: Audit Log Aktivitas Kritikal
const logs = ref([])
const loadingLogs = ref(false)
const logTableReady = ref(true)
const logCategory = ref('semua')
const logSearch = ref('')
const logPage = ref(1)
const logLastPage = ref(1)
const logTotal = ref(0)

const categoryOptions = [
  { title: 'Semua Kategori', value: 'semua' },
  { title: 'Kirim Nilai Dapodik', value: 'kirim_nilai' },
  { title: 'Pengaturan', value: 'pengaturan' },
  { title: 'Pengguna', value: 'pengguna' },
  { title: 'PKL', value: 'pkl' },
  { title: 'Audit Anomali', value: 'anomali' },
  { title: 'Restore DB', value: 'restore' },
]

const categoryColor = cat => {
  const map = {
    kirim_nilai: 'primary',
    pengaturan: 'info',
    pengguna: 'warning',
    pkl: 'secondary',
    anomali: 'error',
    restore: 'error',
  }

  return map[cat] || 'default'
}

const fetchSnapshots = async () => {
  loadingSnapshots.value = true
  snapshotError.value = ''
  try {
    const res = await $api('/audit-log/snapshots')
    snapshots.value = res.data || []
    semesterId.value = res.semester_id || ''
    snapshotTableReady.value = res.table_ready !== false
  } catch (err) {
    console.error(err)
    snapshots.value = []
    snapshotError.value = err?.data?.message || err?.message || 'Gagal memuat data snapshot pengiriman nilai.'
  } finally {
    loadingSnapshots.value = false
  }
}

const openDiff = async item => {
  diffRombelName.value = item.nama_rombel
  diffDialog.value = true
  diffLoading.value = true
  diffRows.value = []
  try {
    const res = await $api(`/audit-log/snapshots/${item.rombongan_belajar_id}`)
    diffRows.value = res.data || []
  } catch (err) {
    console.error(err)
    diffRows.value = []
  } finally {
    diffLoading.value = false
  }
}

const fetchLogs = async (page = 1) => {
  loadingLogs.value = true
  logPage.value = page
  try {
    const res = await $api('/audit-log/logs', {
      params: {
        category: logCategory.value,
        search: logSearch.value || undefined,
        page: logPage.value,
        per_page: 25,
      },
    })
    logs.value = res.data || []
    logTotal.value = res.total || 0
    logLastPage.value = res.last_page || 1
    logTableReady.value = res.table_ready !== false
  } catch (err) {
    console.error(err)
    logs.value = []
  } finally {
    loadingLogs.value = false
  }
}

onMounted(() => {
  fetchSnapshots()
  fetchLogs(1)
})
</script>

<template>
  <VCard>
    <VCardItem>
      <template #title>
        <div class="d-flex flex-wrap align-center justify-space-between gap-2">
          <span>Audit & Perubahan Nilai</span>
          <div class="d-flex flex-wrap gap-2">
            <VBtn
              size="small"
              :variant="tab === 'snapshot' ? 'flat' : 'tonal'"
              color="primary"
              @click="tab = 'snapshot'"
            >
              Perubahan Pasca-Kirim
            </VBtn>
            <VBtn
              size="small"
              :variant="tab === 'logs' ? 'flat' : 'tonal'"
              color="primary"
              @click="tab = 'logs'"
            >
              Log Aktivitas Kritikal
            </VBtn>
          </div>
        </div>
      </template>
      <template #subtitle>
        Pantau perubahan nilai setelah dikirim ke Dapodik dan riwayat aksi sensitif admin.
      </template>
    </VCardItem>

    <VDivider />

    <VCardText v-if="tab === 'snapshot'">
      <VAlert
        v-if="snapshotError"
        type="error"
        variant="tonal"
        class="mb-4"
      >
        {{ snapshotError }}
      </VAlert>

      <VAlert
        v-if="!snapshotTableReady"
        type="warning"
        variant="tonal"
        class="mb-4"
      >
        Tabel <code>dapodik_kirim_snapshot</code> belum tersedia. Jalankan <code>php artisan migrate</code> terlebih dahulu.
      </VAlert>

      <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-4">
        <div class="text-body-2 text-medium-emphasis">
          Semester aktif: <strong>{{ semesterId || '-' }}</strong>
        </div>
        <VBtn
          size="small"
          variant="tonal"
          prepend-icon="tabler-refresh"
          :loading="loadingSnapshots"
          @click="fetchSnapshots"
        >
          Muat Ulang
        </VBtn>
      </div>

      <VTable density="comfortable">
        <thead>
          <tr>
            <th>Rombel</th>
            <th class="text-center">Snapshot Tersimpan</th>
            <th class="text-center">Nilai Berubah</th>
            <th>Terakhir Kirim</th>
            <th>Pengirim</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="loadingSnapshots">
            <td colspan="6" class="text-center py-6 text-medium-emphasis">
              Memuat data snapshot...
            </td>
          </tr>
          <tr v-else-if="snapshotError">
            <td colspan="6" class="text-center py-6 text-error">
              Data snapshot tidak dapat ditampilkan. Silakan muat ulang atau periksa log server.
            </td>
          </tr>
          <tr v-else-if="snapshots.length === 0">
            <td colspan="6" class="text-center py-6 text-medium-emphasis">
              Belum ada snapshot pengiriman nilai ke Dapodik pada semester ini.
            </td>
          </tr>
          <tr v-for="item in snapshots" :key="item.rombongan_belajar_id">
            <td class="font-weight-medium">{{ item.nama_rombel }}</td>
            <td class="text-center">{{ item.total_snapshot }}</td>
            <td class="text-center">
              <VChip
                size="small"
                :color="item.jumlah_berubah > 0 ? 'warning' : 'success'"
                variant="tonal"
              >
                {{ item.jumlah_berubah > 0 ? `${item.jumlah_berubah} berubah` : 'Sinkron' }}
              </VChip>
            </td>
            <td>{{ item.last_sent_at || '-' }}</td>
            <td>{{ item.last_sent_by || '-' }}</td>
            <td class="text-end">
              <VBtn
                size="small"
                variant="tonal"
                color="primary"
                :disabled="item.jumlah_berubah === 0"
                @click="openDiff(item)"
              >
                Rincian
              </VBtn>
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCardText>

    <VCardText v-else>
      <VAlert
        v-if="!logTableReady"
        type="warning"
        variant="tonal"
        class="mb-4"
      >
        Tabel <code>audit_logs</code> belum tersedia. Jalankan <code>php artisan migrate</code> terlebih dahulu.
      </VAlert>

      <VRow class="mb-4" dense>
        <VCol cols="12" md="3">
          <VSelect
            v-model="logCategory"
            :items="categoryOptions"
            label="Kategori"
            density="compact"
            hide-details
            @update:model-value="fetchLogs(1)"
          />
        </VCol>
        <VCol cols="12" md="6">
          <VTextField
            v-model="logSearch"
            label="Cari deskripsi, aksi, atau email"
            density="compact"
            hide-details
            clearable
            @keyup.enter="fetchLogs(1)"
            @click:clear="logSearch = ''; fetchLogs(1)"
          />
        </VCol>
        <VCol cols="12" md="3" class="d-flex align-center gap-2">
          <VBtn
            color="primary"
            variant="flat"
            :loading="loadingLogs"
            @click="fetchLogs(1)"
          >
            Cari
          </VBtn>
          <VBtn
            variant="tonal"
            prepend-icon="tabler-refresh"
            :loading="loadingLogs"
            @click="fetchLogs(logPage)"
          >
            Segarkan
          </VBtn>
        </VCol>
      </VRow>

      <VTable density="comfortable">
        <thead>
          <tr>
            <th style="width: 170px;">Waktu</th>
            <th style="width: 130px;">Kategori</th>
            <th>Deskripsi</th>
            <th style="width: 190px;">Pengguna</th>
            <th style="width: 120px;">IP</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="loadingLogs">
            <td colspan="5" class="text-center py-6 text-medium-emphasis">
              Memuat log aktivitas...
            </td>
          </tr>
          <tr v-else-if="logs.length === 0">
            <td colspan="5" class="text-center py-6 text-medium-emphasis">
              Belum ada catatan aktivitas kritikal.
            </td>
          </tr>
          <tr v-for="log in logs" :key="log.id">
            <td class="text-no-wrap">{{ log.created_at || '-' }}</td>
            <td>
              <VChip size="small" variant="tonal" :color="categoryColor(log.category)">
                {{ log.category }}
              </VChip>
            </td>
            <td>{{ log.description }}</td>
            <td>{{ log.user_email || '-' }}</td>
            <td class="text-no-wrap">{{ log.ip_address || '-' }}</td>
          </tr>
        </tbody>
      </VTable>

      <div v-if="logLastPage > 1" class="d-flex justify-space-between align-center mt-4">
        <span class="text-body-2 text-medium-emphasis">Total: {{ logTotal }} catatan</span>
        <VPagination
          v-model="logPage"
          :length="logLastPage"
          :total-visible="5"
          density="compact"
          @update:model-value="fetchLogs"
        />
      </div>
    </VCardText>
  </VCard>

  <VDialog v-model="diffDialog" max-width="760">
    <VCard>
      <VCardItem>
        <template #title>
          Rincian Perubahan Nilai — {{ diffRombelName }}
        </template>
      </VCardItem>
      <VDivider />
      <VCardText>
        <VTable density="comfortable">
          <thead>
            <tr>
              <th>Mata Pelajaran</th>
              <th>Siswa</th>
              <th class="text-center">Lama (Terkirim)</th>
              <th class="text-center">Baru (Saat Ini)</th>
              <th>Waktu Kirim</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="diffLoading">
              <td colspan="5" class="text-center py-6 text-medium-emphasis">
                Memuat rincian...
              </td>
            </tr>
            <tr v-else-if="diffRows.length === 0">
              <td colspan="5" class="text-center py-6 text-medium-emphasis">
                Tidak ada perubahan nilai ditemukan.
              </td>
            </tr>
            <tr v-for="(row, idx) in diffRows" :key="idx">
              <td>{{ row.nama_mapel }}</td>
              <td>{{ row.nama_siswa }}</td>
              <td class="text-center">{{ row.nilai_lama ?? '-' }}</td>
              <td class="text-center font-weight-bold text-warning">{{ row.nilai_baru ?? '-' }}</td>
              <td class="text-no-wrap">{{ row.sent_at || '-' }}</td>
            </tr>
          </tbody>
        </VTable>
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn variant="tonal" @click="diffDialog = false">Tutup</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
