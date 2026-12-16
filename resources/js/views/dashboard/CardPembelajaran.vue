<script setup>
const props = defineProps({
  cardTitle: {
    type: String,
    required: false,
  },
  cardSubTitle: {
    type: Boolean,
    default: false,
  },
  cardUrl: {
    type: String,
    required: true,
  },
})
const cardTitleAlt = ref(props.cardTitle)
onMounted(async () => {
  await fetchData();
});
const loadingBody = ref(true)
const isDialogVisible = ref(false)
const titleDetilNilai = ref('')
const rombel = ref()
const status_penilaian = ref(false)
const rombel_pilihan = ref()
const pembelajaran = ref([])
const pembelajaran_pilihan = ref([])
const textDialog = ref('')
const confirmAction = ref('status')
const loadingBulkPkl = ref(false)
const loadingBulkSubMapel = ref(false)
const isConfirmDialogVisible = ref(false)
const isNotifVisible = ref(false)
const loadingBtn = ref([])
const hasPklPembelajaran = computed(() =>
  Array.isArray(pembelajaran.value) && pembelajaran.value.some(item => Number(item.mata_pelajaran_id) === 800001000)
)
const hasSubMapelPembelajaran = computed(() =>
  Array.isArray(pembelajaran.value) && pembelajaran.value.some(item => item.has_sub_mapel === true)
)
const notif = ref({
  color: '',
  title: '',
  text: '',
})
const fetchData = async () => {
  try {
    await $api(props.cardUrl, {
      method: 'POST',
      body: {
        guru_id: $user.guru_id,
        periode_aktif: $semester.nama,
        sekolah_id: $user.sekolah_id,
        semester_id: $semester.semester_id,
      },
      onResponse({ request, response, options }) {
        let getData = response._data
        rombel.value = getData.rombel
        if(getData.rombel){
          if(getData.rombel.jenis_rombel == 1){
            cardTitleAlt.value = `Anda adalah Wali Kelas Rombongan Belajar ${rombel.value.nama}`
          } else {
            cardTitleAlt.value = `Anda adalah Wali Kelas Rombongan Belajar (Matpel Pilihan) ${rombel.value.nama}`
          }
        } else {
          cardTitleAlt.value = cardTitleAlt.value
        }
        status_penilaian.value = rombel.value?.kunci_nilai ? false : true
        rombel_pilihan.value = getData.rombel_pilihan
        pembelajaran.value = getData.pembelajaran
        pembelajaran_pilihan.value = getData.pembelajaran_pilihan
      },
    })
  } catch (error) {
    console.error(error);
  } finally {
    loadingBody.value = false;
  }
}
const induk = ref()
const sub_mapel = ref()
const data_siswa = ref([])
const merdeka = ref(false)
const is_ppa = ref(false)
const itemData = ref({})
const detilPenilaian = async (params) => {
  loadingBtn.value[params.pembelajaran_id] = true
  await $api('/dashboard/detil-penilaian', {
    method: 'POST',
    body: {
      pembelajaran_id: params.pembelajaran_id,
      rombongan_belajar_id: params.rombongan_belajar_id,
    },
    onResponse({ request, response, options }) {
      let getData = response._data
      loadingBtn.value[params.pembelajaran_id] = false
      isDialogVisible.value = true
      itemData.value = getData.pembelajaran
      titleDetilNilai.value = `Detil Penilaian Mata Pelajaran ${getData.pembelajaran.nama_mata_pelajaran}`
      induk.value = getData.pembelajaran.induk
      if (getData.pembelajaran.mata_pelajaran_id == 800001000) {
        sub_mapel.value = 1
      } else {
        sub_mapel.value = getData.pembelajaran.tema_count
      }
      data_siswa.value = getData.data_siswa
      merdeka.value = getData.merdeka
      is_ppa.value = getData.is_ppa
    },
  })
}
const pembelajaranId = ref()
const rombonganBelajarId = ref()
const detil = async (item) => {
  pembelajaranId.value = item.pembelajaran_id
  rombonganBelajarId.value = item.rombongan_belajar_id
  detilPenilaian({
    pembelajaran_id: item.pembelajaran_id,
    rombongan_belajar_id: item.rombongan_belajar_id,
  })
}
const changeStatus = (val) => {
  confirmAction.value = 'status'
  if (val) {
    textDialog.value = 'Penilaian akan di aktifkan'
  } else {
    textDialog.value = 'Penilaian akan di nonaktifkan'
  }
  isConfirmDialogVisible.value = true
}
const askBulkGeneratePkl = () => {
  confirmAction.value = 'bulk-pkl'
  textDialog.value = 'Seluruh nilai PKL yang sudah diinput pembimbing di rombongan belajar ini akan di-generate'
  isConfirmDialogVisible.value = true
}
const askBulkGenerateSubMapel = () => {
  confirmAction.value = 'bulk-sub-mapel'
  textDialog.value = 'Seluruh nilai sub-mapel di rombongan belajar ini akan digenerate ke mata pelajaran induknya'
  isConfirmDialogVisible.value = true
}
const runBulkGenerate = async (endpoint, loadingRef, fallbackError) => {
  if (!rombel.value?.rombongan_belajar_id) {
    return
  }
  loadingRef.value = true
  try {
    await $api(endpoint, {
      method: 'POST',
      body: {
        rombongan_belajar_id: rombel.value.rombongan_belajar_id,
      },
      onResponse({ response }) {
        let getData = response._data
        isNotifVisible.value = true
        notif.value = {
          color: getData?.color || (response.ok ? 'success' : 'error'),
          title: getData?.title || (response.ok ? 'Berhasil!' : 'Gagal!'),
          text: getData?.text || getData?.message || 'Terjadi kesalahan saat memproses permintaan.',
        }
      },
    })
  } catch (error) {
    console.error(error)
    isNotifVisible.value = true
    notif.value = {
      color: 'error',
      title: 'Gagal!',
      text: fallbackError,
    }
  } finally {
    loadingRef.value = false
  }
}
const confirmDialog = async (val) => {
  if (confirmAction.value === 'bulk-pkl') {
    if (val) {
      await runBulkGenerate('/dashboard/generate-nilai-pkl-bulk', loadingBulkPkl, 'Terjadi kesalahan saat generate nilai PKL.')
    }
    return
  }
  if (confirmAction.value === 'bulk-sub-mapel') {
    if (val) {
      await runBulkGenerate('/dashboard/generate-nilai-sub-mapel-bulk', loadingBulkSubMapel, 'Terjadi kesalahan saat generate nilai sub-mapel.')
    }
    return
  }

  if (!val) {
    status_penilaian.value = !status_penilaian.value
  }
  await $api('/dashboard/status-penilaian', {
    method: 'POST',
    body: {
      status: status_penilaian.value,
      rombongan_belajar_id: rombel.value.rombongan_belajar_id,
    },
    onResponse({ request, response, options }) {
      let getData = response._data
      isNotifVisible.value = true
      notif.value = getData
    },
  })
}
const confirmClose = () => {
  isNotifVisible.value = false
  setTimeout(() => {
    notif.value = {
      color: '',
      title: '',
      text: '',
    }
  }, 300)
  fetchData()
}
const refreshNilai = () => {
  console.log('refreshNilai');
  detilPenilaian({
    pembelajaran_id: pembelajaranId.value,
    rombongan_belajar_id: rombonganBelajarId.value,
  })
}
</script>
<template>
  <div>
    <VRow>
      <VCol cols="12">
        <VCard class="text-center mb-10" v-if="loadingBody">
          <VProgressCircular :size="60" indeterminate color="error" class="my-10" />
        </VCard>
        <VCard v-else>
          <VCardItem class="pb-4">
            <VCardTitle>{{ cardTitleAlt }}</VCardTitle>
            <template #append v-if="cardSubTitle">
              <div class="d-flex flex-wrap align-center gap-4">
                <VBtn
                  v-if="rombel && hasPklPembelajaran"
                  size="small"
                  color="primary"
                  :loading="loadingBulkPkl"
                  :disabled="loadingBulkPkl"
                  @click="askBulkGeneratePkl"
                >
                  Generate Nilai PKL
                </VBtn>
                <VBtn
                  v-if="rombel && hasSubMapelPembelajaran"
                  size="small"
                  color="secondary"
                  :loading="loadingBulkSubMapel"
                  :disabled="loadingBulkSubMapel"
                  @click="askBulkGenerateSubMapel"
                >
                  Generate Nilai Sub-Mapel
                </VBtn>
                <div class="d-flex align-center text-disabled text-subtitle-2">Status Penilaian di Rombongan Belajar ini :
                  &nbsp;&nbsp;&nbsp;
                  <VSwitch v-model="status_penilaian" :label="`${status_penilaian ? 'Aktif' : 'Non Aktif'}`"
                    @update:model-value="changeStatus" />
                </div>
              </div>
            </template>
          </VCardItem>
          <VDivider />
          <VTable class="text-no-wrap">
            <thead>
              <tr>
                <th class="text-center">No</th>
                <th class="text-center">Mata Pelajaran</th>
                <template v-if="rombel">
                  <th class="text-center">Guru Mata Pelajaran</th>
                </template>
                <template v-else>
                  <th class="text-center">Rombel</th>
                  <th class="text-center">Wali Kelas</th>
                </template>
                <th class="text-center">Jml PD</th>
                <th class="text-center">Jml PD Dinilai</th>
                <th class="text-center">Detil</th>
              </tr>
            </thead>
            <tbody>
              <template v-if="pembelajaran.length">
                <tr v-for="(item, index) in pembelajaran" :class="{ 'bg-light-warning': item.induk_pembelajaran_id }">
                  <td class="text-center">{{ index + 1 }}</td>
                  <td>{{ item.nama_mata_pelajaran }}</td>
                  <template v-if="rombel">
                    <td>{{ item.guru }}</td>
                  </template>
                  <template v-else>
                    <td class="text-center">{{ item.rombel }}</td>
                    <td>{{ item.wali_kelas }}</td>
                  </template>
                  <template v-if="item.mata_pelajaran_id === 800001000">
                    <td class="text-center">{{ item.pd_pkl_count }}</td>
                    <td class="text-center">{{ item.pd_pkl_dinilai }}</td>
                  </template>
                  <template v-else>
                    <td class="text-center">{{ item.pd }}</td>
                    <td class="text-center">{{ item.pd_dinilai }}</td>
                  </template>
                  <td class="text-center">
                    <VBtn size="x-small" color="success" @click="detil(item)"
                      :loading="loadingBtn[item.pembelajaran_id]" :disabled="loadingBtn[item.pembelajaran_id]">
                      Detil
                    </VBtn>
                  </td>
                </tr>
              </template>
              <template v-else>
                <tr>
                  <td colspan="7" class="text-center">Tidak ada data untuk ditampilkan</td>
                </tr>
              </template>
            </tbody>
          </VTable>
        </VCard>
      </VCol>
      <DetilNilaiDialog v-model:isDialogVisible="isDialogVisible" :item-data="itemData"
        :title-detil-nilai="titleDetilNilai" :merdeka="merdeka" :is-ppa="is_ppa" :data-siswa="data_siswa"
        :sub-mapel="sub_mapel" @refresh="refreshNilai">
      </DetilNilaiDialog>
      <ConfirmDialog v-model:isDialogVisible="isConfirmDialogVisible" v-model:isNotifVisible="isNotifVisible"
        confirmation-question="Apakah Anda yakin?" :confirmation-text="textDialog" :confirm-color="notif.color"
        :confirm-title="notif.title" :confirm-msg="notif.text" @confirm="confirmDialog" @close="confirmClose" />
    </VRow>
  </div>
</template>
<style lang="scss">
.scrollable-dialog {
  overflow: visible !important;
}
</style>
