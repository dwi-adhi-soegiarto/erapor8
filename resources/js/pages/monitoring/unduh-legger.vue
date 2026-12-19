<script setup>
import { openSignedUrl } from '@/utils/signedUrl'
definePage({
  meta: {
    action: 'read',
    subject: 'Waka',
    title: 'Monitoring \u00bb Unduh Legger',
  },
})
const form = ref({
  tingkat: null,
  rombongan_belajar_id: null,
  semester_id: $semester.semester_id,
  user_id: $user.user_id,
  guru_id: $user.guru_id,
  sekolah_id: $user.sekolah_id,
  merdeka: false,
  is_ppa: false,
  mode_legger: 'semester',
})
const arrayData = ref({
  rombel: [],
  siswa: [],
  pembelajaran: [],
  mapel_terlewati: [],
  mapel_duplikat: [],
  legger_akhir: null,
})
const isSemesterGenap = computed(() => {
  return String($semester.semester_id ?? '').endsWith('2') || Number($semester.semester) === 2
})
const loading = ref({
  rombel: false,
  body: false,
})
const getData = async (postData) => {
  const mergedForm = { ...postData, ...form.value };
  await $api("/monitoring/get-data", {
    method: "POST",
    body: mergedForm,
    onResponse({ response }) {
      let getData = response._data;
      if (postData.data == "rombel") {
        arrayData.value.rombel = getData;
      }
      if (postData.data == "legger") {
        arrayData.value.siswa = getData.data_siswa
        arrayData.value.pembelajaran = getData.pembelajaran
        arrayData.value.mapel_terlewati = getData.mapel_terlewati ?? []
        arrayData.value.mapel_duplikat = getData.mapel_duplikat ?? []
        form.value.merdeka = getData.merdeka
        form.value.is_ppa = getData.is_ppa
      }
      if (postData.data == "legger-akhir") {
        arrayData.value.legger_akhir = getData
      }
    },
  });
}
const changeTingkat = async (val) => {
  form.value.rombongan_belajar_id = null;
  form.value.mode_legger = 'semester';
  arrayData.value.rombel = []
  arrayData.value.siswa = []
  arrayData.value.mapel_terlewati = []
  arrayData.value.mapel_duplikat = []
  arrayData.value.legger_akhir = null
  if (val) {
    loading.value.rombel = true;
    try {
      await getData({ data: "rombel" });
    } finally {
      loading.value.rombel = false;
    }
  }
}
const changeRombel = async (val) => {
  arrayData.value.siswa = []
  arrayData.value.legger_akhir = null
  if (val) {
    loading.value.body = true;
    try {
      await getData({
        data: form.value.mode_legger === 'akhir' ? "legger-akhir" : "legger",
      });
    } finally {
      loading.value.body = false;
    }
  }
}
const changeModeLegger = async (val) => {
  if (!form.value.rombongan_belajar_id) return;
  loading.value.body = true;
  try {
    await getData({
      data: val === 'akhir' ? "legger-akhir" : "legger",
    });
  } finally {
    loading.value.body = false;
  }
}
const urut = ref("nama") // filter urutan tabel & Excel: nama | peringkat
const unduhLegger = async () => {
  if (form.value.rombongan_belajar_id) {
    if (form.value.mode_legger === 'akhir') {
      await openSignedUrl('unduh-leger-nilai-akhir', {
        rombongan_belajar_id: form.value.rombongan_belajar_id,
        sekolah_id: form.value.sekolah_id,
        semester_id: form.value.semester_id,
      })
    } else if (form.value.merdeka || form.value.is_ppa) {
      await openSignedUrl('unduh-leger-nilai-kurmer', {
        rombongan_belajar_id: form.value.rombongan_belajar_id,
        sekolah_id: form.value.sekolah_id,
        semester_id: form.value.semester_id,
        urut: urut.value,
      })
    } else {
      window.open(`/downloads/leger-nilai-rapor/${form.value.rombongan_belajar_id}`, "_blank").focus();
    }
  }
}
const unduhSemuaLegger = async () => {
  await openSignedUrl('unduh-leger-nilai-bulk-semua', {
    sekolah_id: form.value.sekolah_id,
    semester_id: form.value.semester_id,
  })
}
const unduhSemuaLeggerAkhir = async () => {
  await openSignedUrl('unduh-leger-nilai-akhir-bulk', {
    sekolah_id: form.value.sekolah_id,
    semester_id: form.value.semester_id,
  })
}
const getNilai = (nilai, anggota_rombel_id) => {
  const nilai_akhir = nilai.find(item => item.anggota_rombel_id === anggota_rombel_id)
  return nilai_akhir?.nilai ?? '-'
}
const getNilaiPilihan = (arr, anggota_pilihan) => {
  const nilai_akhir = arr.find(item => item.anggota_rombel_id === anggota_pilihan.anggota_rombel_id)
  return nilai_akhir?.nilai ?? '-'
}
const getRerata = (nilai_p, nilai_k, rasio_p, rasio_k) => {
  nilai_p = nilai_p * getRasio(rasio_p);
  nilai_k = nilai_k * getRasio(rasio_k);
  var nilai_akhir = (nilai_p + nilai_k) / 100;
  if (isNaN(nilai_akhir)) {
    nilai_akhir = '-'
  } else {
    nilai_akhir = Math.ceil(nilai_akhir);
  }
  return nilai_akhir
}
const getRasio = (rasio) => {
  return rasio ?? 50
}
</script>
<template>
  <VCard class="mb-6">
    <VCardItem class="pb-4">
      <VCardTitle>Monitoring &raquo; Unduh Leger</VCardTitle>
      <template #append>
        <div class="d-flex flex-wrap gap-2">
          <VBtn
            v-if="isSemesterGenap"
            prepend-icon="tabler-file-type-xls"
            color="primary"
            @click="unduhSemuaLeggerAkhir"
          >
            Unduh Semua Leger Akhir Kelas 12
          </VBtn>
          <VBtn prepend-icon="tabler-file-type-xls" color="success" @click="unduhSemuaLegger">
            Unduh Semua Kelas
          </VBtn>
        </div>
      </template>
    </VCardItem>
    <VDivider />
    <VCardText>
      <VRow>
        <VCol cols="12">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis" for="semester_id">Tahun Pelajaran</label>
            </VCol>
            <VCol cols="12" md="9">
              <AppTextField id="semester_id" :value="$semester.nama" disabled />
            </VCol>
          </VRow>
        </VCol>
        <VCol cols="12">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis" for="tingkat">Tingkat Kelas</label>
            </VCol>
            <VCol cols="12" md="9">
              <AppSelect v-model="form.tingkat" placeholder="== Pilih Tingkat kelas ==" :items="tingkatKelas" clearable
                clear-icon="tabler-x" @update:model-value="changeTingkat" />
            </VCol>
          </VRow>
        </VCol>
        <VCol cols="12">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis" for="rombonganBelajarId">Rombongan
                Belajar</label>
            </VCol>
            <VCol cols="12" md="9">
              <AppSelect v-model="form.rombongan_belajar_id" placeholder="== Pilih Rombongan Belajar == "
                :items="arrayData.rombel" clearable clear-icon="tabler-x" @update:model-value="changeRombel"
                item-value="rombongan_belajar_id" item-title="nama" :loading="loading.rombel"
                :disabled="loading.rombel" />
            </VCol>
          </VRow>
        </VCol>
        <VCol cols="12" v-if="isSemesterGenap && form.tingkat == 12 && form.rombongan_belajar_id">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis">Jenis Leger</label>
            </VCol>
            <VCol cols="12" md="9">
              <div class="d-flex flex-wrap gap-2">
                <VBtn
                  :variant="form.mode_legger === 'semester' ? 'flat' : 'tonal'"
                  color="primary"
                  @click="form.mode_legger = 'semester'; changeModeLegger('semester')"
                >
                  Semester Berjalan
                </VBtn>
                <VBtn
                  :variant="form.mode_legger === 'akhir' ? 'flat' : 'tonal'"
                  color="primary"
                  @click="form.mode_legger = 'akhir'; changeModeLegger('akhir')"
                >
                  Nilai Akhir (Kelas 10–12)
                </VBtn>
              </div>
            </VCol>
          </VRow>
        </VCol>
        <VCol cols="12" v-if="arrayData.siswa.length || arrayData.legger_akhir?.siswa_list?.length">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis">Unduh Leger</label>
            </VCol>
            <VCol cols="12" md="9">
              <VBtn prepend-icon="tabler-file-type-xls" @click="unduhLegger">
                {{ form.mode_legger === 'akhir' ? 'Unduh Leger Nilai Akhir (Kelas 10–12)' : 'Unduh Leger' }}
              </VBtn>
            </VCol>
          </VRow>
        </VCol>
      </VRow>
    </VCardText>
    <template v-if="loading.body">
      <VDivider />
      <VCardText class="text-center">
        <VProgressCircular :size="60" indeterminate color="error" class="my-10" />
      </VCardText>
    </template>
    <template v-else-if="form.mode_legger === 'akhir' && arrayData.legger_akhir">
      <LeggerAkhirTable :data="arrayData.legger_akhir" />
    </template>
    <template v-else>
      <LeggerTabel v-if="arrayData.siswa.length" :siswa="arrayData.siswa" :pembelajaran="arrayData.pembelajaran"
        :mapel-terlewati="arrayData.mapel_terlewati" :mapel-duplikat="arrayData.mapel_duplikat" :merdeka="!!form.merdeka" :is-ppa="!!form.is_ppa" v-model:urut="urut" />
    </template>
  </VCard>
</template>
