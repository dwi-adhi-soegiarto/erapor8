<script setup>
import KetidakhadiranImportDialog from '@/components/KetidakhadiranImportDialog.vue'
import { openSignedUrl } from '@/utils/signedUrl'

const loadingRombel = ref(false)
const loadingList = ref(false)
const saving = ref(false)
const exporting = ref(false)

const rombelOptions = ref([])
const selectedRombelId = ref(null)
const siswaList = ref([])
const selectedRombel = ref(null)

const form = ref({
  sakit: {},
  izin: {},
  alpa: {},
  terlambat: {},
})

const isImportDialogVisible = ref(false)
const isConfirmDialogVisible = ref(false)
const isNotifVisible = ref(false)
const notif = ref({ color: null, title: null, text: null })

const loadRombel = async () => {
  loadingRombel.value = true
  try {
    const res = await $api('/ketidakhadiran/rombel', {
      query: {
        sekolah_id: $user.sekolah_id,
        semester_id: $semester.semester_id,
      },
    })
    rombelOptions.value = res?.data || []
    if (!selectedRombelId.value && rombelOptions.value.length) {
      selectedRombelId.value = rombelOptions.value[0].rombongan_belajar_id
    }
  } catch (err) {
    console.error(err)
  } finally {
    loadingRombel.value = false
  }
}

const loadSiswa = async () => {
  if (!selectedRombelId.value) {
    siswaList.value = []
    selectedRombel.value = null
    return
  }
  loadingList.value = true
  try {
    const res = await $api('/ketidakhadiran/list', {
      query: {
        rombongan_belajar_id: selectedRombelId.value,
        sekolah_id: $user.sekolah_id,
        semester_id: $semester.semester_id,
      },
    })
    selectedRombel.value = res?.rombel || null
    siswaList.value = res?.siswa || []
    form.value = { sakit: {}, izin: {}, alpa: {}, terlambat: {} }
    siswaList.value.forEach((s) => {
      form.value.sakit[s.anggota_rombel_id] = s.sakit ?? 0
      form.value.izin[s.anggota_rombel_id] = s.izin ?? 0
      form.value.alpa[s.anggota_rombel_id] = s.alpa ?? 0
      form.value.terlambat[s.anggota_rombel_id] = s.terlambat ?? 0
    })
  } catch (err) {
    console.error(err)
  } finally {
    loadingList.value = false
  }
}

const onExportTemplate = async () => {
  if (!selectedRombelId.value) return
  exporting.value = true
  try {
    await openSignedUrl('ketidakhadiran-template', {
      rombongan_belajar_id: selectedRombelId.value,
      semester_id: $semester.semester_id,
    }, '_blank')
  } finally {
    exporting.value = false
  }
}

const onImported = async (res) => {
  notif.value = {
    color: 'success',
    title: 'Berhasil!',
    text: res?.message || 'Data ketidakhadiran berhasil diimpor.',
  }
  isNotifVisible.value = true
  await loadSiswa()
}

const onSaveManual = async () => {
  saving.value = true
  try {
    const res = await $api('/walas/save', {
      method: 'POST',
      body: {
        user_id: $user.user_id,
        guru_id: selectedRombel.value?.guru_id || $user.guru_id,
        sekolah_id: $user.sekolah_id,
        semester_id: $semester.semester_id,
        periode_aktif: $semester.nama,
        aksi: 'ketidakhadiran',
        ...form.value,
      },
    })
    notif.value = res
    isNotifVisible.value = true
  } catch (err) {
    notif.value = {
      color: 'error',
      title: 'Gagal!',
      text: err?.data?.message || 'Gagal menyimpan data ketidakhadiran.',
    }
    isNotifVisible.value = true
  } finally {
    saving.value = false
  }
}

watch(selectedRombelId, () => {
  loadSiswa()
})

onMounted(async () => {
  await loadRombel()
})
</script>

<template>
  <VCard>
    <VCardItem class="pb-4">
      <VCardTitle>Kelola Ketidakhadiran (Import/Export Excel)</VCardTitle>
      <template #append>
        <div class="d-flex flex-wrap gap-2">
          <VBtn
            variant="tonal"
            color="success"
            prepend-icon="tabler-file-download"
            :disabled="!selectedRombelId"
            :loading="exporting"
            @click="onExportTemplate"
          >
            Unduh Template Excel
          </VBtn>
          <VBtn
            variant="tonal"
            color="primary"
            prepend-icon="tabler-file-upload"
            :disabled="!selectedRombelId"
            @click="isImportDialogVisible = true"
          >
            Import Excel
          </VBtn>
        </div>
      </template>
    </VCardItem>
    <VDivider />
    <VCardText>
      <VRow>
        <VCol cols="12" md="5">
          <AppSelect
            v-model="selectedRombelId"
            :items="rombelOptions"
            item-title="nama"
            item-value="rombongan_belajar_id"
            label="Pilih Rombongan Belajar"
            :loading="loadingRombel"
            placeholder="Pilih rombel..."
          >
            <template #item="{ props: itemProps, item }">
              <VListItem v-bind="itemProps" :subtitle="`${item.raw.jumlah_siswa} siswa • Wali: ${item.raw.wali_kelas}`" />
            </template>
          </AppSelect>
        </VCol>
      </VRow>
    </VCardText>

    <template v-if="loadingList">
      <VDivider />
      <VCardText class="text-center py-10">
        <VProgressCircular :size="50" indeterminate color="primary" />
      </VCardText>
    </template>

    <template v-else-if="siswaList.length">
      <VDivider />
      <VForm @submit.prevent="onSaveManual">
        <VTable>
          <thead>
            <tr>
              <th>Nama Peserta Didik</th>
              <th class="text-center" style="width: 140px;">Sakit</th>
              <th class="text-center" style="width: 140px;">Izin</th>
              <th class="text-center" style="width: 140px;">Tanpa Keterangan</th>
              <th class="text-center" style="width: 140px;">Terlambat</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in siswaList" :key="item.anggota_rombel_id">
              <td>
                <div class="font-weight-medium">{{ item.nama }}</div>
                <div class="text-caption text-medium-emphasis">{{ item.nisn || '-' }}</div>
              </td>
              <td>
                <AppTextField v-model="form.sakit[item.anggota_rombel_id]" type="number" min="0" max="366" />
              </td>
              <td>
                <AppTextField v-model="form.izin[item.anggota_rombel_id]" type="number" min="0" max="366" />
              </td>
              <td>
                <AppTextField v-model="form.alpa[item.anggota_rombel_id]" type="number" min="0" max="366" />
              </td>
              <td>
                <AppTextField v-model="form.terlambat[item.anggota_rombel_id]" type="number" min="0" max="366" />
              </td>
            </tr>
          </tbody>
        </VTable>
        <VCardText class="d-flex justify-end gap-2">
          <VBtn type="submit" color="primary" :loading="saving" :disabled="saving">
            Simpan Perubahan
          </VBtn>
        </VCardText>
      </VForm>
    </template>

    <VCardText v-else-if="selectedRombelId" class="text-center text-medium-emphasis py-8">
      Belum ada peserta didik aktif di rombel ini.
    </VCardText>

    <KetidakhadiranImportDialog
      v-model:is-dialog-visible="isImportDialogVisible"
      :rombongan-belajar-id="selectedRombelId || ''"
      :rombel-nama="selectedRombel?.nama || ''"
      :sekolah-id="$user.sekolah_id"
      :semester-id="$semester.semester_id"
      @imported="onImported"
    />

    <ConfirmDialog
      v-model:isDialogVisible="isConfirmDialogVisible"
      v-model:isNotifVisible="isNotifVisible"
      confirmation-question="Apakah Anda yakin?"
      confirmation-text="Tindakan ini tidak dapat dikembalikan!"
      :confirm-color="notif.color"
      :confirm-title="notif.title"
      :confirm-msg="notif.text"
    />
  </VCard>
</template>
