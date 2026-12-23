<script setup>
import { openSignedUrl } from '@/utils/signedUrl'

const props = defineProps({
  canEdit: { type: Boolean, default: false },
})

const loading = ref(false)
const exporting = ref(false)
const savingRow = ref(null)

const summary = ref({
  total_ekskul: 0,
  total_anggota: 0,
  sudah_dinilai: 0,
  belum_dinilai: 0,
  persen: 0,
})
const ringkasanEkskul = ref([])
const filterOptions = ref({ ekskul: [], rombel: [] })
const items = ref([])
const pagination = ref({ page: 1, per_page: 25, total: 0, last_page: 1 })

const filters = ref({
  ekstrakurikuler_id: null,
  rombongan_belajar_id: null,
  status: 'semua',
  q: '',
})

const editDialog = ref(false)
const editItem = ref(null)
const editForm = ref({ nilai: null, deskripsi_ekskul: '' })

const selectedKeys = ref([])
const bulkDialog = ref(false)
const savingBulk = ref(false)
const bulkForm = ref({
  update_nilai: true,
  nilai: 1,
  update_deskripsi: false,
  deskripsi_ekskul: '',
})

const rowKey = (item) => `${item.ekstrakurikuler_id}::${item.anggota_rombel_id}`

const allPageSelected = computed(() => {
  if (!items.value.length) return false
  return items.value.every((it) => selectedKeys.value.includes(rowKey(it)))
})

const somePageSelected = computed(() => {
  return items.value.some((it) => selectedKeys.value.includes(rowKey(it))) && !allPageSelected.value
})

const toggleSelectAll = () => {
  if (allPageSelected.value) {
    const pageKeys = new Set(items.value.map(rowKey))
    selectedKeys.value = selectedKeys.value.filter((k) => !pageKeys.has(k))
  } else {
    const merged = new Set(selectedKeys.value)
    items.value.forEach((it) => merged.add(rowKey(it)))
    selectedKeys.value = Array.from(merged)
  }
}

const toggleRow = (item) => {
  const key = rowKey(item)
  if (selectedKeys.value.includes(key)) {
    selectedKeys.value = selectedKeys.value.filter((k) => k !== key)
  } else {
    selectedKeys.value = [...selectedKeys.value, key]
  }
}

const openBulkEdit = () => {
  if (!selectedKeys.value.length) return
  bulkForm.value = {
    update_nilai: true,
    nilai: 1,
    update_deskripsi: false,
    deskripsi_ekskul: '',
  }
  bulkDialog.value = true
}

const saveBulkEdit = async () => {
  if (!selectedKeys.value.length) return
  if (!bulkForm.value.update_nilai && !bulkForm.value.update_deskripsi) {
    snackbar.value = { show: true, color: 'warning', text: 'Pilih minimal satu field yang akan diubah.' }
    return
  }
  savingBulk.value = true
  try {
    const payloadItems = selectedKeys.value.map((key) => {
      const [ekstrakurikuler_id, anggota_rombel_id] = key.split('::')
      return { ekstrakurikuler_id, anggota_rombel_id }
    })
    const res = await $api('/pusat-ekskul/simpan-bulk', {
      method: 'POST',
      body: {
        sekolah_id: $user.sekolah_id,
        semester_id: $semester.semester_id,
        items: payloadItems,
        update_nilai: bulkForm.value.update_nilai,
        nilai: bulkForm.value.nilai,
        update_deskripsi: bulkForm.value.update_deskripsi,
        deskripsi_ekskul: bulkForm.value.deskripsi_ekskul,
      },
    })
    snackbar.value = { show: true, color: 'success', text: res?.message || 'Bulk update selesai.' }
    bulkDialog.value = false
    selectedKeys.value = []
    await fetchData()
  } catch (err) {
    snackbar.value = { show: true, color: 'error', text: err?.data?.message || 'Gagal melakukan bulk update.' }
  } finally {
    savingBulk.value = false
  }
}

const snackbar = ref({ show: false, color: 'success', text: '' })

const predikatOptions = [
  { title: '1 - Sangat Baik', value: 1 },
  { title: '2 - Baik', value: 2 },
  { title: '3 - Cukup', value: 3 },
  { title: '4 - Kurang', value: 4 },
  { title: 'Kosongkan (Hapus Nilai)', value: null },
]

const statusOptions = [
  { title: 'Semua', value: 'semua' },
  { title: 'Sudah Dinilai', value: 'sudah' },
  { title: 'Belum Dinilai', value: 'belum' },
]

const predikatLabel = (val) => {
  if (val === 1) return 'Sangat Baik'
  if (val === 2) return 'Baik'
  if (val === 3) return 'Cukup'
  if (val === 4) return 'Kurang'
  return 'Belum'
}

const predikatColor = (val) => {
  if (val === 1) return 'success'
  if (val === 2) return 'info'
  if (val === 3) return 'warning'
  if (val === 4) return 'error'
  return 'secondary'
}

const fetchData = async () => {
  loading.value = true
  try {
    const res = await $api('/pusat-ekskul', {
      query: {
        sekolah_id: $user.sekolah_id,
        semester_id: $semester.semester_id,
        ekstrakurikuler_id: filters.value.ekstrakurikuler_id || '',
        rombongan_belajar_id: filters.value.rombongan_belajar_id || '',
        status: filters.value.status,
        q: filters.value.q,
        page: pagination.value.page,
        per_page: pagination.value.per_page,
      },
    })
    summary.value = res.summary || summary.value
    ringkasanEkskul.value = res.ringkasan_ekskul || []
    filterOptions.value = res.filters || { ekskul: [], rombel: [] }
    items.value = res.items || []
    pagination.value = res.pagination || pagination.value
  } catch (err) {
    console.error(err)
    snackbar.value = { show: true, color: 'error', text: err?.data?.message || 'Gagal memuat data ekskul.' }
  } finally {
    loading.value = false
  }
}

const onFilterChange = () => {
  pagination.value.page = 1
  selectedKeys.value = []
  fetchData()
}

const onExportExcel = async () => {
  exporting.value = true
  try {
    await openSignedUrl('pusat-ekskul-excel', {
      sekolah_id: $user.sekolah_id,
      semester_id: $semester.semester_id,
    }, '_blank')
  } finally {
    exporting.value = false
  }
}

const openEdit = (item) => {
  editItem.value = item
  editForm.value = {
    nilai: item.nilai ?? null,
    deskripsi_ekskul: item.deskripsi_ekskul || '',
  }
  editDialog.value = true
}

const saveEdit = async () => {
  if (!editItem.value) return
  savingRow.value = true
  try {
    const res = await $api('/pusat-ekskul/simpan', {
      method: 'POST',
      body: {
        sekolah_id: $user.sekolah_id,
        semester_id: $semester.semester_id,
        ekstrakurikuler_id: editItem.value.ekstrakurikuler_id,
        anggota_rombel_id: editItem.value.anggota_rombel_id,
        nilai: editForm.value.nilai,
        deskripsi_ekskul: editForm.value.deskripsi_ekskul,
      },
    })
    snackbar.value = { show: true, color: 'success', text: res?.message || 'Nilai ekskul disimpan.' }
    editDialog.value = false
    await fetchData()
  } catch (err) {
    snackbar.value = { show: true, color: 'error', text: err?.data?.message || 'Gagal menyimpan nilai ekskul.' }
  } finally {
    savingRow.value = false
  }
}

onMounted(fetchData)
</script>

<template>
  <div>
    <VRow class="mb-4">
      <VCol cols="6" md="3">
        <VCard>
          <VCardText>
            <div class="text-caption text-medium-emphasis">Total Ekskul</div>
            <div class="text-h4 font-weight-bold">{{ summary.total_ekskul }}</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" md="3">
        <VCard>
          <VCardText>
            <div class="text-caption text-medium-emphasis">Total Anggota</div>
            <div class="text-h4 font-weight-bold">{{ summary.total_anggota }}</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" md="3">
        <VCard>
          <VCardText>
            <div class="text-caption text-medium-emphasis">Sudah Dinilai</div>
            <div class="text-h4 font-weight-bold text-success">{{ summary.sudah_dinilai }}</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" md="3">
        <VCard>
          <VCardText>
            <div class="text-caption text-medium-emphasis">Belum Dinilai</div>
            <div class="text-h4 font-weight-bold text-warning">{{ summary.belum_dinilai }}</div>
            <div class="text-caption text-medium-emphasis">{{ summary.persen }}% selesai</div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VCard class="mb-4">
      <VCardItem>
        <VCardTitle>Pusat Nilai Ekstrakurikuler</VCardTitle>
        <template #append>
          <div class="d-flex flex-wrap gap-2">
            <VBtn
              v-if="canEdit && selectedKeys.length"
              variant="flat"
              color="primary"
              prepend-icon="tabler-edit"
              @click="openBulkEdit"
            >
              Edit Terpilih ({{ selectedKeys.length }})
            </VBtn>
            <VBtn
              v-if="canEdit && selectedKeys.length"
              variant="tonal"
              color="secondary"
              @click="selectedKeys = []"
            >
              Batal Pilih
            </VBtn>
            <VBtn variant="tonal" color="success" prepend-icon="tabler-file-spreadsheet" :loading="exporting" @click="onExportExcel">
              Unduh Excel
            </VBtn>
            <VBtn variant="tonal" color="primary" prepend-icon="tabler-refresh" :loading="loading" @click="fetchData">
              Muat Ulang
            </VBtn>
          </div>
        </template>
      </VCardItem>
      <VDivider />
      <VCardText>
        <VRow>
          <VCol cols="12" md="3">
            <AppSelect
              v-model="filters.ekstrakurikuler_id"
              :items="filterOptions.ekskul"
              item-title="nama_ekskul"
              item-value="ekstrakurikuler_id"
              label="Filter Ekskul"
              clearable
              placeholder="Semua ekskul"
              @update:model-value="onFilterChange"
            />
          </VCol>
          <VCol cols="12" md="3">
            <AppSelect
              v-model="filters.rombongan_belajar_id"
              :items="filterOptions.rombel"
              item-title="nama"
              item-value="rombongan_belajar_id"
              label="Filter Kelas"
              clearable
              placeholder="Semua kelas"
              @update:model-value="onFilterChange"
            />
          </VCol>
          <VCol cols="12" md="2">
            <AppSelect
              v-model="filters.status"
              :items="statusOptions"
              item-title="title"
              item-value="value"
              label="Status"
              @update:model-value="onFilterChange"
            />
          </VCol>
          <VCol cols="12" md="4">
            <AppTextField
              v-model="filters.q"
              label="Cari Siswa / Ekskul / Kelas"
              placeholder="Ketik lalu tekan Enter..."
              clearable
              @keyup.enter="onFilterChange"
              @click:clear="onFilterChange"
            />
          </VCol>
        </VRow>
      </VCardText>

      <VDivider />
      <div v-if="loading" class="text-center py-10">
        <VProgressCircular :size="48" indeterminate color="primary" />
      </div>
      <VTable v-else density="comfortable">
        <thead>
          <tr>
            <th v-if="canEdit" style="width: 48px;">
              <VCheckboxBtn
                :model-value="allPageSelected"
                :indeterminate="somePageSelected"
                @update:model-value="toggleSelectAll"
              />
            </th>
            <th>Peserta Didik</th>
            <th>Kelas</th>
            <th>Ekstrakurikuler</th>
            <th>Pembina</th>
            <th class="text-center">Predikat</th>
            <th>Deskripsi</th>
            <th v-if="canEdit" class="text-center">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in items" :key="`${item.ekstrakurikuler_id}-${item.anggota_rombel_id}`">
            <td v-if="canEdit">
              <VCheckboxBtn
                :model-value="selectedKeys.includes(rowKey(item))"
                @update:model-value="toggleRow(item)"
              />
            </td>
            <td>
              <div class="font-weight-medium">{{ item.siswa_nama }}</div>
              <div class="text-caption text-medium-emphasis">{{ item.nisn || '-' }}</div>
            </td>
            <td>{{ item.kelas_nama }}</td>
            <td>{{ item.nama_ekskul }}</td>
            <td>{{ item.pembina_nama }}</td>
            <td class="text-center">
              <VChip size="small" :color="predikatColor(item.nilai)" variant="tonal">
                {{ item.nilai ? `${item.nilai} • ${predikatLabel(item.nilai)}` : 'Belum' }}
              </VChip>
            </td>
            <td class="text-body-2" style="max-width: 280px;">{{ item.deskripsi_ekskul || '-' }}</td>
            <td v-if="canEdit" class="text-center">
              <VBtn size="small" variant="tonal" color="primary" prepend-icon="tabler-edit" @click="openEdit(item)">
                Edit
              </VBtn>
            </td>
          </tr>
          <tr v-if="!items.length">
            <td :colspan="canEdit ? 8 : 6" class="text-center text-medium-emphasis py-8">
              Tidak ada data ekstrakurikuler yang sesuai filter.
            </td>
          </tr>
        </tbody>
      </VTable>

      <VDivider />
      <VCardText class="d-flex justify-space-between align-center flex-wrap gap-2">
        <div class="text-caption text-medium-emphasis">
          Menampilkan {{ items.length }} dari {{ pagination.total }} data
        </div>
        <VPagination
          v-model="pagination.page"
          :length="pagination.last_page"
          :total-visible="5"
          density="compact"
          @update:model-value="fetchData"
        />
      </VCardText>
    </VCard>

    <VDialog v-model="editDialog" max-width="560">
      <VCard v-if="editItem">
        <VCardItem>
          <VCardTitle>Edit Nilai Ekskul — {{ editItem.siswa_nama }}</VCardTitle>
          <VCardSubtitle>{{ editItem.nama_ekskul }} • {{ editItem.kelas_nama }}</VCardSubtitle>
        </VCardItem>
        <VDivider />
        <VCardText>
          <AppSelect
            v-model="editForm.nilai"
            :items="predikatOptions"
            item-title="title"
            item-value="value"
            label="Predikat Nilai"
            class="mb-4"
          />
          <AppTextarea
            v-model="editForm.deskripsi_ekskul"
            label="Deskripsi Capaian"
            rows="3"
            placeholder="Catatan perkembangan siswa di ekstrakurikuler..."
          />
        </VCardText>
        <VDivider />
        <VCardText class="d-flex justify-end gap-2">
          <VBtn variant="tonal" color="secondary" @click="editDialog = false">Batal</VBtn>
          <VBtn color="primary" :loading="savingRow" @click="saveEdit">Simpan</VBtn>
        </VCardText>
      </VCard>
    </VDialog>

    <VDialog v-model="bulkDialog" max-width="580">
      <VCard>
        <VCardItem>
          <VCardTitle>Edit Massal Nilai Ekskul</VCardTitle>
          <VCardSubtitle>{{ selectedKeys.length }} data terpilih</VCardSubtitle>
        </VCardItem>
        <VDivider />
        <VCardText>
          <VCheckbox
            v-model="bulkForm.update_nilai"
            label="Ubah Predikat Nilai"
            class="mb-1"
            hide-details
          />
          <AppSelect
            v-if="bulkForm.update_nilai"
            v-model="bulkForm.nilai"
            :items="predikatOptions"
            item-title="title"
            item-value="value"
            label="Predikat Nilai Baru"
            class="mb-4"
          />

          <VCheckbox
            v-model="bulkForm.update_deskripsi"
            label="Ubah Deskripsi Capaian"
            class="mb-1"
            hide-details
          />
          <AppTextarea
            v-if="bulkForm.update_deskripsi"
            v-model="bulkForm.deskripsi_ekskul"
            label="Deskripsi Capaian Baru"
            rows="3"
            placeholder="Catatan perkembangan siswa di ekstrakurikuler..."
          />
        </VCardText>
        <VDivider />
        <VCardText class="d-flex justify-end gap-2">
          <VBtn variant="tonal" color="secondary" @click="bulkDialog = false">Batal</VBtn>
          <VBtn
            color="primary"
            :loading="savingBulk"
            :disabled="!bulkForm.update_nilai && !bulkForm.update_deskripsi"
            @click="saveBulkEdit"
          >
            Simpan ke {{ selectedKeys.length }} Data
          </VBtn>
        </VCardText>
      </VCard>
    </VDialog>

    <VSnackbar v-model="snackbar.show" :color="snackbar.color" location="top end">
      {{ snackbar.text }}
    </VSnackbar>
  </div>
</template>
