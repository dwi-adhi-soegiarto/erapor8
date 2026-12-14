<script setup>
definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Backup Restore Database',
  },
})
onMounted(async () => {
  await fetchData();
});
const loadingBody = ref(true)
const btnLoading = ref(false)
const listBackup = ref([])
const basePath = ref()
const folder = ref()
const db = ref({})
const data = ref()
const savingSchedule = ref(false)
const scheduleForm = ref({
  supported: true,
  enabled: false,
  time: '22:00',
  retention: 7,
  next_run: null,
  last_run: null,
  error: null,
})
const applyScheduleState = (schedule) => {
  if (!schedule) return
  scheduleForm.value = {
    supported: schedule.supported !== false,
    enabled: !!schedule.enabled,
    time: schedule.time || '22:00',
    retention: Number(schedule.retention) || 7,
    next_run: schedule.next_run || null,
    last_run: schedule.last_run || null,
    error: schedule.error || null,
  }
}
const fetchData = async () => {
  try {
    const response = await useApi(createUrl('/setting', {
      query: {
        data: 'backup',
        semester_id: $semester.semester_id,
      },
    }))
    let getData = response.data.value
    listBackup.value = getData.files
    basePath.value = getData.path
    folder.value = getData.folder
    db.value = getData.db
    applyScheduleState(getData.schedule)
  } catch (error) {
    console.error(error);
  } finally {
    loadingBody.value = false;
  }
}
const saveSchedule = async () => {
  savingSchedule.value = true
  try {
    const res = await $api('/setting/backup-schedule', {
      method: 'POST',
      body: {
        enabled: !!scheduleForm.value.enabled,
        time: scheduleForm.value.time || '22:00',
        retention: Math.max(1, Number(scheduleForm.value.retention) || 7),
        semester_id: $semester.semester_id,
      },
    })
    applyScheduleState(res?.schedule)
    notif.value = {
      color: res?.color ?? 'success',
      title: res?.title ?? 'Berhasil!',
      text: res?.text ?? 'Jadwal backup harian diperbarui.',
    }
  } catch (error) {
    notif.value = {
      color: error?.data?.color ?? 'error',
      title: error?.data?.title ?? 'Gagal!',
      text: error?.data?.text ?? error?.data?.message ?? 'Gagal menyimpan jadwal backup harian.',
    }
  } finally {
    savingSchedule.value = false
    isNotifVisible.value = true
    isConfirmDialogVisible.value = true
  }
}
const prosesBackup = async () => {
  console.log('prosesBackup');
  btnLoading.value = true
  await $api('/setting/proses-backup', {
    method: 'POST',
    body: { semester_id: $semester.semester_id },
    onResponse({ response }) {
      let getData = response._data
      data.value = getData
      btnLoading.value = false
      fetchData()
    }
  })
}
const form = ref({
  zip_file: null,
})
const errors = ref({
  zip_file: null,
})
const uploading = ref(false);
const progress = ref(0);
const uploadFile = async () => {
  if (!form.value.zip_file) return;
  errors.value.zip_file = null;
  uploading.value = true;
  progress.value = 0;
  const formData = new FormData();
  formData.append("zip_file", form.value.zip_file);
  formData.append("semester_id", $semester.semester_id);
  try {
    await $api('/setting/upload-restore', {
      method: 'POST',
      body: formData,
      onUploadProgress: (progressEvent) => {
        progress.value = Math.round(
          (progressEvent.loaded * 100) / progressEvent.total
        );
      },
    })
  } catch (error) {
    errors.value.zip_file = error?.data?.errors?.zip_file ?? ['Gagal mengunggah berkas backup.'];
    console.error(error);
  } finally {
    form.value.zip_file = null
    uploading.value = false
    await fetchData();
  }
}
const isConfirmDialogVisible = ref(false)
const isNotifVisible = ref(false)
const notif = ref({
  color: '',
  title: '',
  text: '',
})
const loadings = ref([])
// Unduh lewat API (wajib login Admin) — dulu tautan langsung /downloads/backup/... terbuka tanpa login.
const loadingUnduh = ref([])
const unduhBackup = async (file) => {
  const nama = file.split('/').pop()
  loadingUnduh.value[file] = true
  try {
    const res = await $api.raw(`/setting/unduh-backup/${encodeURIComponent(nama)}`, {
      query: { semester_id: $semester.semester_id },
      responseType: 'blob',
    })
    const tautan = document.createElement('a')
    tautan.href = URL.createObjectURL(res._data)
    tautan.download = nama
    tautan.click()
    setTimeout(() => URL.revokeObjectURL(tautan.href), 10000)
  } catch (error) {
    notif.value = { color: 'error', title: 'Gagal!', text: 'Berkas backup gagal diunduh.' }
    isNotifVisible.value = true
    isConfirmDialogVisible.value = true
  } finally {
    loadingUnduh.value[file] = false
  }
}
const loadingRestore = ref([])
const fileToRestore = ref()
const isRestoreConfirmVisible = ref(false)
const restoreBackup = (file) => {
  fileToRestore.value = file
  isRestoreConfirmVisible.value = true
}
const confirmRestore = async () => {
  if (!fileToRestore.value) return
  const target = fileToRestore.value
  loadingRestore.value[target] = true
  try {
    const res = await $api('/setting/proses-restore', {
      method: 'POST',
      body: {
        zip_file: target,
        semester_id: $semester.semester_id,
      },
    })
    notif.value = {
      color: res?.color ?? 'success',
      title: res?.title ?? 'Berhasil!',
      text: res?.text ?? 'Database berhasil di-restore.',
    }
  } catch (error) {
    notif.value = {
      color: error?.data?.color ?? 'error',
      title: error?.data?.title ?? 'Gagal!',
      text: error?.data?.text ?? 'Proses restore database gagal.',
    }
  } finally {
    loadingRestore.value[target] = false
    isRestoreConfirmVisible.value = false
    isNotifVisible.value = true
    isConfirmDialogVisible.value = true
    await fetchData()
  }
}
const fileToDelete = ref()
const hapusFile = async (file) => {
  fileToDelete.value = file
  isConfirmDialogVisible.value = true
}
const confirmDialog = async () => {
  loadings.value[fileToDelete.value] = true
  await $api('/setting/hapus-file', {
    method: 'POST',
    body: {
      zip_file: fileToDelete.value,
      semester_id: $semester.semester_id,
    },
    onResponse({ request, response, options }) {
      let getData = response._data
      loadings.value[fileToDelete.value] = false
      notif.value = getData
      isNotifVisible.value = true
    }
  })
}
const confirmClose = async () => {
  isNotifVisible.value = false
  setTimeout(() => {
    notif.value = {
      color: '',
      title: '',
      text: '',
    }
  }, 300)
  await fetchData();
}
</script>
<template>
  <section>
    <VCard class="mb-6">
      <VCardItem class="pb-6">
        <VCardTitle>Backup Database</VCardTitle>
        <template #append>
          <VBtn prepend-icon="tabler-database" @click="prosesBackup('unduh')" :loading="btnLoading"
            :disabled="btnLoading">
            Proses Backup
          </VBtn>
        </template>
      </VCardItem>
      <template v-if="loadingBody">
        <VDivider />
        <VCardText class="text-center">
          <VProgressCircular :size="60" indeterminate color="error" />
        </VCardText>
      </template>
      <template v-else>
        <template v-if="data">
          <VCardText>
            <VAlert :color="data.exitCode ? 'error' : 'success'" variant="tonal">
              <h2 class="mt-4 mb-4">{{ data.message }}</h2>
              <ul>
                <li v-for="output in data.output">
                  {{ output }}
                </li>
              </ul>
            </VAlert>
          </VCardText>
        </template>
        <VTable class="text-no-wrap">
          <thead>
            <tr>
              <th>Waktu Backup</th>
              <th>Ukuran Berkas</th>
              <th class="text-center">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <template v-if="listBackup.length">
              <tr v-for="item in listBackup">
                <td>{{ item.fileDate }}</td>
                <td>{{ item.fileSize }} MB</td>
                <td class="text-center">
                  <VBtn size="small" color="warning" class="me-2" :loading="loadingRestore[item.fileName]"
                    :disabled="loadingRestore[item.fileName]" @click="restoreBackup(item.fileName)">
                    <VIcon start icon="tabler-restore" />
                    Restore
                  </VBtn>
                  <VBtn size="small" color="success" class="me-2" :loading="loadingUnduh[item.fileName]"
                    :disabled="loadingUnduh[item.fileName]" @click="unduhBackup(item.fileName)">
                    <VIcon start icon="tabler-download" />
                    Unduh
                  </VBtn>
                  <VBtn size="small" color="error" @click="hapusFile(item.fileName)" :loading="loadings[item.fileName]"
                    :disabled="loadings[item.fileName]">
                    <VIcon start icon="tabler-trash" />
                    Hapus
                  </VBtn>
                </td>
              </tr>
            </template>
            <template v-else>
              <tr>
                <td class="text-center" colspan="3">Tidak ada data untuk ditampilkan</td>
              </tr>
            </template>
          </tbody>
        </VTable>
      </template>
      <template v-if="listBackup.length">
        <VCardText>
          <p>Proses restore database</p>
          <ol style="margin: 0 20px 0px;">
            <li>Buka cmd/ssh</li>
            <li>Jalankan:
              <ul style="margin: 0 15px 0px;">
                <li><code>cd {{ basePath }}</code>[Enter]</li>
                <li><code>php artisan app:restore</code>[Enter]</li>
                <li>Jika ada notifikasi
                  <code>Proceed to restore "{{ folder }}/nama-file-database.zip" using the "{{ db.driver }}" database
                  connection. (Database: nama-database, Host: {{ db.host }}, username:
                  {{ db.username }}): (yes/no) [<span class="text-warning">yes</span>]</code>, tekan
                  tombol Enter
                </li>
                <li>Tunggu sampai proses restore database selesai.</li>
              </ul>
            </li>
          </ol>
        </VCardText>
      </template>
    </VCard>
    <VCard class="mb-6">
      <VCardItem>
        <VCardTitle>Backup Harian Otomatis</VCardTitle>
        <template #append>
          <VChip :color="scheduleForm.enabled ? 'success' : 'secondary'" size="small" variant="tonal">
            {{ scheduleForm.enabled ? 'Aktif' : 'Nonaktif' }}
          </VChip>
        </template>
      </VCardItem>
      <VCardText>
        <VAlert v-if="!scheduleForm.supported" type="info" variant="tonal" class="mb-4">
          {{ scheduleForm.error || 'Penjadwalan otomatis via UI hanya tersedia pada server Windows.' }}
        </VAlert>
        <VAlert v-else-if="scheduleForm.error" type="warning" variant="tonal" class="mb-4">
          {{ scheduleForm.error }}
        </VAlert>
        <p class="text-body-2 text-medium-emphasis mb-4">
          Menjalankan backup database otomatis setiap hari melalui Windows Task Scheduler. Jika PC/laptop mati saat
          jam jadwal, Windows otomatis menjalankan backup begitu perangkat dinyalakan kembali.
        </p>
        <VRow class="align-center">
          <VCol cols="12" md="4">
            <VSwitch v-model="scheduleForm.enabled" label="Aktifkan Backup Harian"
              :disabled="!scheduleForm.supported || savingSchedule" hide-details />
          </VCol>
          <VCol cols="12" sm="6" md="4">
            <AppTextField v-model="scheduleForm.time" type="time" label="Jam Backup"
              :disabled="!scheduleForm.supported || !scheduleForm.enabled || savingSchedule" />
          </VCol>
          <VCol cols="12" sm="6" md="4">
            <AppTextField v-model.number="scheduleForm.retention" type="number" min="1" max="365"
              label="Batas Simpan (berkas terbaru)"
              :disabled="!scheduleForm.supported || !scheduleForm.enabled || savingSchedule" />
          </VCol>
        </VRow>
        <div v-if="scheduleForm.next_run || scheduleForm.last_run" class="text-caption text-medium-emphasis mt-3">
          <span v-if="scheduleForm.next_run" class="me-4">Jadwal berikutnya: <strong>{{ scheduleForm.next_run }}</strong></span>
          <span v-if="scheduleForm.last_run">Terakhir berjalan: <strong>{{ scheduleForm.last_run }}</strong></span>
        </div>
        <div class="mt-4">
          <VBtn color="primary" prepend-icon="tabler-clock-check" :loading="savingSchedule"
            :disabled="!scheduleForm.supported || savingSchedule" @click="saveSchedule">
            Simpan Jadwal
          </VBtn>
        </div>
      </VCardText>
    </VCard>
    <VCard class="mb-6">
      <VCardItem class="pb-6">
        <VCardTitle>Restore Database</VCardTitle>
      </VCardItem>
      <VDivider />
      <template v-if="loadingBody">
        <VDivider />
        <VCardText class="text-center">
          <VProgressCircular :size="60" indeterminate color="error" />
        </VCardText>
      </template>
      <VCardText>
        <VFileInput v-model="form.zip_file" :error-messages="errors.zip_file" accept=".zip"
          label="Unggah Berkas Database (.zip)" @update:model-value="uploadFile" />
        <v-progress-linear v-if="uploading" :value="progress" color="primary" height="25" class="mt-4">
          {{ progress }}%
        </v-progress-linear>
      </VCardText>
    </VCard>
    <ConfirmDialog v-model:isDialogVisible="isConfirmDialogVisible" v-model:isNotifVisible="isNotifVisible"
      confirmation-question="Apakah Anda yakin?" confirmation-text="Tindakan ini tidak dapat dikembalikan!"
      :confirm-color="notif.color" :confirm-title="notif.title" :confirm-msg="notif.text" @confirm="confirmDialog"
      @close="confirmClose" />
    <ConfirmDialog v-model:isDialogVisible="isRestoreConfirmVisible"
      confirmation-question="Restore database dari berkas ini?"
      confirmation-text="Database saat ini akan diganti dengan isi berkas backup. Backup darurat pra-restore dibuat otomatis dan rollback dilakukan bila gagal."
      confirm-color="warning" @confirm="confirmRestore" />
  </section>
</template>
