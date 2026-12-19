<script setup>
import { openSignedUrl } from '@/utils/signedUrl'
definePage({
  meta: {
    action: 'read',
    subject: 'Wali',
    title: 'Unduh Legger'
  },
})
onMounted(async () => {
  await fetchData();
});
const isSemesterGenap = computed(() => {
  return String($semester.semester_id ?? '').endsWith('2') || Number($semester.semester) === 2
})
const loading = ref({
  body: false,
})
const defaultForm = ref({
  user_id: $user.user_id,
  guru_id: $user.guru_id,
  sekolah_id: $user.sekolah_id,
  semester_id: $semester.semester_id,
  periode_aktif: $semester.nama,
  aksi: 'unduh-legger',
  rapor_pts: false,
  merdeka: false,
  is_ppa: false,
  rombongan_belajar_id: null,
  tingkat: null,
  mode_legger: 'semester',
})
const arrayData = ref({
  siswa: [],
  pembelajaran: [],
  mapel_terlewati: [],
  mapel_duplikat: [],
  legger_akhir: null,
})
const fetchData = async () => {
  loading.value.body = true;
  try {
    const response = await useApi(createUrl('/walas', {
      query: {
        user_id: defaultForm.value.user_id,
        guru_id: defaultForm.value.guru_id,
        sekolah_id: defaultForm.value.sekolah_id,
        semester_id: defaultForm.value.semester_id,
        periode_aktif: defaultForm.value.nama,
        aksi: defaultForm.value.aksi,
        pilihan: 0,
      },
    }));
    let getData = response.data.value
    defaultForm.value.rombongan_belajar_id = getData.rombel.rombongan_belajar_id
    defaultForm.value.tingkat = getData.rombel.tingkat
    defaultForm.value.merdeka = getData.merdeka
    defaultForm.value.is_ppa = getData.is_ppa
    arrayData.value.siswa = getData.data_siswa
    arrayData.value.pembelajaran = getData.pembelajaran
    arrayData.value.mapel_terlewati = getData.mapel_terlewati ?? []
    arrayData.value.mapel_duplikat = getData.mapel_duplikat ?? []
  } catch (error) {
    console.error(error);
  } finally {
    loading.value.body = false;
  }
}
const urut = ref("nama") // filter urutan tabel & Excel: nama | peringkat
const changeModeLegger = async (val) => {
  if (val === 'akhir' && !arrayData.value.legger_akhir) {
    loading.value.body = true;
    try {
      const response = await useApi(createUrl('/walas', {
        query: {
          user_id: defaultForm.value.user_id,
          guru_id: defaultForm.value.guru_id,
          sekolah_id: defaultForm.value.sekolah_id,
          semester_id: defaultForm.value.semester_id,
          aksi: 'unduh-legger-akhir',
        },
      }));
      arrayData.value.legger_akhir = response.data.value;
    } catch (error) {
      console.error(error);
    } finally {
      loading.value.body = false;
    }
  }
}
const unduhLegger = async () => {
  if (defaultForm.value.rombongan_belajar_id) {
    if (defaultForm.value.mode_legger === 'akhir') {
      await openSignedUrl('unduh-leger-nilai-akhir', {
        rombongan_belajar_id: defaultForm.value.rombongan_belajar_id,
        sekolah_id: defaultForm.value.sekolah_id,
        semester_id: defaultForm.value.semester_id,
      })
    } else if (defaultForm.value.merdeka || defaultForm.value.is_ppa) {
      await openSignedUrl('unduh-leger-nilai-kurmer', {
        rombongan_belajar_id: defaultForm.value.rombongan_belajar_id,
        sekolah_id: defaultForm.value.sekolah_id,
        semester_id: defaultForm.value.semester_id,
        urut: urut.value,
      })
    } else {
      window.open(`/downloads/leger-nilai-rapor/${defaultForm.value.rombongan_belajar_id}`, "_blank").focus();
    }
  }
}
</script>
<template>
  <VCard class="mb-6">
    <VCardItem class="pb-4">
      <VCardTitle>Unduh Leger</VCardTitle>
      <template #append>
        <div class="d-flex flex-wrap align-center gap-2">
          <template v-if="isSemesterGenap && defaultForm.tingkat == 12">
            <VBtn
              size="small"
              :variant="defaultForm.mode_legger === 'semester' ? 'flat' : 'tonal'"
              color="primary"
              @click="defaultForm.mode_legger = 'semester'; changeModeLegger('semester')"
            >
              Semester Berjalan
            </VBtn>
            <VBtn
              size="small"
              :variant="defaultForm.mode_legger === 'akhir' ? 'flat' : 'tonal'"
              color="primary"
              @click="defaultForm.mode_legger = 'akhir'; changeModeLegger('akhir')"
            >
              Nilai Akhir (Kelas 10–12)
            </VBtn>
          </template>
          <VBtn prepend-icon="tabler-file-type-xls" color="success" @click="unduhLegger">
            {{ defaultForm.mode_legger === 'akhir' ? 'Unduh Leger Akhir' : 'Unduh Leger' }}
          </VBtn>
        </div>
      </template>
    </VCardItem>
    <template v-if="loading.body">
      <VDivider />
      <VCardText class="text-center">
        <VProgressCircular :size="60" indeterminate color="error" class="my-10" />
      </VCardText>
    </template>
    <template v-else-if="defaultForm.mode_legger === 'akhir' && arrayData.legger_akhir">
      <LeggerAkhirTable :data="arrayData.legger_akhir" />
    </template>
    <template v-else>
      <LeggerTabel v-if="arrayData.siswa.length" :siswa="arrayData.siswa" :pembelajaran="arrayData.pembelajaran"
        :mapel-terlewati="arrayData.mapel_terlewati" :mapel-duplikat="arrayData.mapel_duplikat" :merdeka="!!defaultForm.merdeka" :is-ppa="!!defaultForm.is_ppa" v-model:urut="urut" />
    </template>
  </VCard>
</template>
