<script setup>
import { openSignedUrl } from '@/utils/signedUrl'

definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Kesehatan & Log Sistem',
  },
})

const loading = ref(false)
const loadingLogs = ref(false)
const downloadingLog = ref(false)

const diag = ref(null)
const logs = ref({ exists: false, size_bytes: 0, entries: [], total_returned: 0 })
const logFilter = ref({
  level: 'ALL',
  env: 'no_testing',
  lines: 300,
  q: '',
})

const envOptions = [
  { title: 'Sembunyikan testing (PHPUnit)', value: 'no_testing' },
  { title: 'Semua Lingkungan', value: 'all' },
  { title: 'local', value: 'local' },
  { title: 'production', value: 'production' },
  { title: 'testing', value: 'testing' },
]

const levelOptions = [
  { title: 'Semua Level', value: 'ALL' },
  { title: 'ERROR', value: 'ERROR' },
  { title: 'WARNING', value: 'WARNING' },
  { title: 'INFO', value: 'INFO' },
  { title: 'DEBUG', value: 'DEBUG' },
]

const lineOptions = [
  { title: '200 baris terakhir', value: 200 },
  { title: '300 baris terakhir', value: 300 },
  { title: '500 baris terakhir', value: 500 },
  { title: '1000 baris terakhir', value: 1000 },
]

const formatBytes = (bytes) => {
  if (!bytes || bytes <= 0) return '0 B'
  const units = ['B', 'KB', 'MB', 'GB', 'TB']
  let i = 0
  let val = bytes
  while (val >= 1024 && i < units.length - 1) {
    val /= 1024
    i++
  }
  return `${val.toFixed(i === 0 ? 0 : 1)} ${units[i]}`
}

const levelColor = (level) => {
  if (level === 'ERROR' || level === 'CRITICAL' || level === 'ALERT' || level === 'EMERGENCY') return 'error'
  if (level === 'WARNING') return 'warning'
  if (level === 'INFO' || level === 'NOTICE') return 'info'
  return 'secondary'
}

const fetchDiagnostics = async () => {
  loading.value = true
  try {
    diag.value = await $api('/system-health')
  } catch (err) {
    console.error(err)
  } finally {
    loading.value = false
  }
}

const fetchLogs = async () => {
  loadingLogs.value = true
  try {
    logs.value = await $api('/system-health/logs', {
      query: {
        lines: logFilter.value.lines,
        level: logFilter.value.level,
        env: logFilter.value.env,
        q: logFilter.value.q,
      },
    })
  } catch (err) {
    console.error(err)
  } finally {
    loadingLogs.value = false
  }
}

const onRefreshAll = async () => {
  await Promise.all([fetchDiagnostics(), fetchLogs()])
}

const onDownloadLog = async () => {
  downloadingLog.value = true
  try {
    await openSignedUrl('system-log-download', {}, '_blank')
  } finally {
    downloadingLog.value = false
  }
}

onMounted(onRefreshAll)
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardItem>
        <VCardTitle>Kesehatan Sistem</VCardTitle>
        <VCardSubtitle v-if="diag">Terakhir diperiksa: {{ diag.checked_at }}</VCardSubtitle>
        <template #append>
          <VBtn variant="tonal" color="primary" prepend-icon="tabler-refresh" :loading="loading" @click="onRefreshAll">
            Periksa Ulang
          </VBtn>
        </template>
      </VCardItem>

      <VDivider />
      <div v-if="loading && !diag" class="text-center py-10">
        <VProgressCircular :size="48" indeterminate color="primary" />
      </div>

      <VCardText v-else-if="diag">
        <VRow>
          <VCol cols="12" md="4">
            <VCard variant="tonal" :color="diag.database.ok ? 'success' : 'error'">
              <VCardText>
                <div class="d-flex justify-space-between align-center mb-1">
                  <span class="text-caption font-weight-bold">DATABASE ({{ diag.database.driver }})</span>
                  <VChip size="x-small" :color="diag.database.ok ? 'success' : 'error'">
                    {{ diag.database.ok ? `${diag.database.latency_ms} ms` : 'ERROR' }}
                  </VChip>
                </div>
                <div class="text-body-2">{{ diag.database.ok ? diag.database.version : diag.database.error }}</div>
              </VCardText>
            </VCard>
          </VCol>

          <VCol cols="12" md="4">
            <VCard variant="tonal" :color="diag.dapodik.ok ? 'success' : 'warning'">
              <VCardText>
                <div class="d-flex justify-space-between align-center mb-1">
                  <span class="text-caption font-weight-bold">KONEKSI DAPODIK (READ-ONLY)</span>
                  <VChip size="x-small" :color="diag.dapodik.ok ? 'success' : 'warning'">
                    {{ diag.dapodik.ok ? `${diag.dapodik.latency_ms} ms` : 'OFFLINE' }}
                  </VChip>
                </div>
                <div class="text-body-2">{{ diag.dapodik.message }}</div>
              </VCardText>
            </VCard>
          </VCol>

          <VCol cols="12" md="4">
            <VCard variant="tonal" :color="diag.disk.used_percent > 90 ? 'error' : 'info'">
              <VCardText>
                <div class="d-flex justify-space-between align-center mb-1">
                  <span class="text-caption font-weight-bold">RUANG DISK (STORAGE)</span>
                  <VChip size="x-small" :color="diag.disk.used_percent > 90 ? 'error' : 'info'">
                    {{ diag.disk.used_percent }}% terpakai
                  </VChip>
                </div>
                <div class="text-body-2">
                  Tersisa {{ formatBytes(diag.disk.free_bytes) }} dari {{ formatBytes(diag.disk.total_bytes) }}
                </div>
                <VProgressLinear :model-value="diag.disk.used_percent" class="mt-2" height="6" rounded />
              </VCardText>
            </VCard>
          </VCol>
        </VRow>

        <VRow class="mt-2">
          <VCol cols="12" md="6">
            <VTable density="compact">
              <tbody>
                <tr><td class="font-weight-medium">PHP Version</td><td>{{ diag.runtime.php_version }}</td></tr>
                <tr><td class="font-weight-medium">Laravel Version</td><td>{{ diag.runtime.laravel_version }}</td></tr>
                <tr><td class="font-weight-medium">Environment / Debug</td><td>{{ diag.runtime.app_env }} / {{ diag.runtime.app_debug ? 'ON' : 'OFF' }}</td></tr>
                <tr><td class="font-weight-medium">Memory Limit</td><td>{{ diag.runtime.memory_limit }}</td></tr>
                <tr><td class="font-weight-medium">Max Execution Time</td><td>{{ diag.runtime.max_execution_time }} detik</td></tr>
                <tr><td class="font-weight-medium">Upload / POST Max</td><td>{{ diag.runtime.upload_max_filesize }} / {{ diag.runtime.post_max_size }}</td></tr>
                <tr><td class="font-weight-medium">Timezone</td><td>{{ diag.runtime.timezone }}</td></tr>
              </tbody>
            </VTable>
          </VCol>

          <VCol cols="12" md="6">
            <div class="text-subtitle-2 mb-2">Backup Database</div>
            <VAlert v-if="diag.backup.latest" type="success" variant="tonal" density="compact" class="mb-3">
              <div><strong>Terbaru:</strong> {{ diag.backup.latest.name }}</div>
              <div class="text-caption">{{ diag.backup.latest.modified_at }} • {{ formatBytes(diag.backup.latest.size_bytes) }} • Total {{ diag.backup.total_files }} berkas</div>
            </VAlert>
            <VAlert v-else type="warning" variant="tonal" density="compact" class="mb-3">
              Belum ada berkas backup di folder <code>{{ diag.backup.directory }}</code>.
            </VAlert>

            <div class="text-subtitle-2 mb-2">Ekstensi PHP Penting</div>
            <div class="d-flex flex-wrap gap-2">
              <VChip
                v-for="ext in diag.extensions"
                :key="ext.name"
                size="small"
                :color="ext.loaded ? 'success' : 'error'"
                variant="tonal"
              >
                {{ ext.name }}: {{ ext.loaded ? 'OK' : 'MISSING' }}
              </VChip>
            </div>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <VCard>
      <VCardItem>
        <VCardTitle>Log Aplikasi (laravel.log)</VCardTitle>
        <VCardSubtitle v-if="logs.exists">Ukuran file: {{ formatBytes(logs.size_bytes) }} • Menampilkan {{ logs.total_returned }} entri</VCardSubtitle>
        <template #append>
          <VBtn
            variant="tonal"
            color="secondary"
            prepend-icon="tabler-download"
            :disabled="!logs.exists"
            :loading="downloadingLog"
            @click="onDownloadLog"
          >
            Unduh Log
          </VBtn>
        </template>
      </VCardItem>
      <VDivider />
      <VCardText>
        <VRow>
          <VCol cols="12" md="2">
            <AppSelect v-model="logFilter.level" :items="levelOptions" item-title="title" item-value="value" label="Level" @update:model-value="fetchLogs" />
          </VCol>
          <VCol cols="12" md="3">
            <AppSelect v-model="logFilter.env" :items="envOptions" item-title="title" item-value="value" label="Lingkungan" @update:model-value="fetchLogs" />
          </VCol>
          <VCol cols="12" md="2">
            <AppSelect v-model="logFilter.lines" :items="lineOptions" item-title="title" item-value="value" label="Jumlah Baris" @update:model-value="fetchLogs" />
          </VCol>
          <VCol cols="12" md="5">
            <AppTextField
              v-model="logFilter.q"
              label="Cari di Log"
              placeholder="Ketik kata kunci lalu tekan Enter..."
              clearable
              @keyup.enter="fetchLogs"
              @click:clear="fetchLogs"
            />
          </VCol>
        </VRow>
      </VCardText>

      <VDivider />
      <div v-if="loadingLogs" class="text-center py-8">
        <VProgressCircular :size="40" indeterminate color="primary" />
      </div>
      <VTable v-else-if="logs.entries.length" density="compact" height="460" fixed-header>
        <thead>
          <tr>
            <th style="width: 170px;">Waktu</th>
            <th style="width: 100px;">Level</th>
            <th>Pesan</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(entry, idx) in logs.entries" :key="idx">
            <td class="text-caption text-no-wrap">{{ entry.timestamp }}</td>
            <td>
              <div class="d-flex flex-column gap-1">
                <VChip size="x-small" :color="levelColor(entry.level)" variant="tonal">
                  {{ entry.level }}
                </VChip>
                <VChip v-if="entry.env" size="x-small" :color="entry.env === 'testing' ? 'secondary' : 'primary'" variant="outlined">
                  {{ entry.env }}
                </VChip>
              </div>
            </td>
            <td>
              <pre class="text-caption mb-0" style="white-space: pre-wrap; word-break: break-word; font-family: monospace;">{{ entry.message }}</pre>
            </td>
          </tr>
        </tbody>
      </VTable>
      <VCardText v-else class="text-center text-medium-emphasis py-8">
        Tidak ada entri log yang sesuai filter.
      </VCardText>
    </VCard>
  </div>
</template>
