<script setup>
const props = defineProps({
  isDialogVisible: { type: Boolean, default: false },
  rombonganBelajarId: { type: String, default: '' },
  rombelNama: { type: String, default: '' },
  sekolahId: { type: String, default: '' },
  semesterId: { type: String, default: '' },
})

const emit = defineEmits(['update:isDialogVisible', 'imported'])

const fileInput = ref(null)
const loading = ref(false)
const importing = ref(false)
const result = ref(null)
const errorMessage = ref('')

const closeDialog = () => {
  emit('update:isDialogVisible', false)
  result.value = null
  errorMessage.value = ''
  fileInput.value = null
}

const buildFormData = (previewFlag) => {
  const fd = new FormData()
  const file = Array.isArray(fileInput.value) ? fileInput.value[0] : fileInput.value
  fd.append('file', file)
  fd.append('rombongan_belajar_id', props.rombonganBelajarId)
  fd.append('sekolah_id', props.sekolahId)
  fd.append('semester_id', props.semesterId)
  fd.append('preview', previewFlag ? '1' : '0')
  return fd
}

const onPreview = async () => {
  const file = Array.isArray(fileInput.value) ? fileInput.value[0] : fileInput.value
  if (!file) {
    errorMessage.value = 'Pilih berkas Excel (.xlsx / .xls) terlebih dahulu.'
    return
  }
  loading.value = true
  errorMessage.value = ''
  result.value = null
  try {
    const res = await $api('/ketidakhadiran/import', {
      method: 'POST',
      body: buildFormData(true),
    })
    result.value = res
  } catch (err) {
    const data = err?.data || err?.response?._data
    if (data?.errors && Array.isArray(data.errors)) {
      result.value = data
    } else {
      errorMessage.value = data?.message || 'Gagal membaca berkas Excel.'
    }
  } finally {
    loading.value = false
  }
}

const onCommit = async () => {
  const file = Array.isArray(fileInput.value) ? fileInput.value[0] : fileInput.value
  if (!file) return
  importing.value = true
  errorMessage.value = ''
  try {
    const res = await $api('/ketidakhadiran/import', {
      method: 'POST',
      body: buildFormData(false),
    })
    result.value = res
    emit('imported', res)
    closeDialog()
  } catch (err) {
    const data = err?.data || err?.response?._data
    errorMessage.value = data?.message || 'Gagal menyimpan data ketidakhadiran.'
    if (data?.errors && Array.isArray(data.errors)) {
      result.value = data
    }
  } finally {
    importing.value = false
  }
}
</script>

<template>
  <VDialog :model-value="isDialogVisible" max-width="760" @update:model-value="val => !val && closeDialog()">
    <VCard>
      <VCardItem>
        <VCardTitle>Import Excel Ketidakhadiran {{ rombelNama ? `— ${rombelNama}` : '' }}</VCardTitle>
        <template #append>
          <IconBtn icon="tabler-x" @click="closeDialog" />
        </template>
      </VCardItem>
      <VDivider />
      <VCardText>
        <VAlert type="info" variant="tonal" class="mb-4">
          Gunakan berkas dari tombol <strong>Unduh Template Excel</strong>. Ubah hanya kolom <code>SAKIT</code>, <code>IZIN</code>, <code>ALPA</code>, dan <code>TERLAMBAT</code> (angka bulat 0–366). Template lama tanpa kolom <code>TERLAMBAT</code> tetap dapat diimpor.
        </VAlert>

        <VFileInput
          v-model="fileInput"
          label="Pilih berkas Excel (.xlsx / .xls)"
          accept=".xlsx,.xls"
          prepend-icon="tabler-file-spreadsheet"
          show-size
          @update:model-value="() => { result = null; errorMessage = '' }"
        />

        <VAlert v-if="errorMessage" type="error" variant="tonal" class="mt-4">
          {{ errorMessage }}
        </VAlert>

        <div v-if="result" class="mt-4">
          <VAlert :type="result.ok ? 'success' : 'error'" variant="tonal" class="mb-3">
            {{ result.message }}
          </VAlert>

          <VTable v-if="result.errors?.length" density="compact" class="mb-3">
            <thead>
              <tr>
                <th>Baris</th>
                <th>Nama</th>
                <th>Kesalahan</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(err, i) in result.errors" :key="i">
                <td>{{ err.row || '-' }}</td>
                <td>{{ err.nama || '-' }}</td>
                <td class="text-error">{{ err.message }}</td>
              </tr>
            </tbody>
          </VTable>

          <VTable v-else-if="result.rows?.length" density="compact" height="240" fixed-header>
            <thead>
              <tr>
                <th>Nama</th>
                <th class="text-center">Sakit</th>
                <th class="text-center">Izin</th>
                <th class="text-center">Alpa</th>
                <th class="text-center">Terlambat</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in result.rows" :key="row.anggota_rombel_id">
                <td>{{ row.nama }}</td>
                <td class="text-center">{{ row.sakit }}</td>
                <td class="text-center">{{ row.izin }}</td>
                <td class="text-center">{{ row.alpa }}</td>
                <td class="text-center">{{ row.terlambat ?? '-' }}</td>
              </tr>
            </tbody>
          </VTable>
        </div>
      </VCardText>
      <VDivider />
      <VCardText class="d-flex justify-end gap-2">
        <VBtn variant="tonal" color="secondary" @click="closeDialog">Batal</VBtn>
        <VBtn variant="tonal" color="info" :loading="loading" :disabled="importing" @click="onPreview">
          Pratinjau
        </VBtn>
        <VBtn color="primary" :loading="importing" :disabled="loading || !result?.ok" @click="onCommit">
          Simpan Import
        </VBtn>
      </VCardText>
    </VCard>
  </VDialog>
</template>
