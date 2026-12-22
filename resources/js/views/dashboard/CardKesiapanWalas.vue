<script setup>
const loading = ref(true)
const error = ref(false)
const data = ref({
  ringkasan: {
    total_rombel: 0,
    siap_cetak: 0,
    belum_siap: 0,
    rombel_pkl_belum_generate: 0,
    total_pkl_belum_generate: 0,
  },
  rombel: [],
})

const persen = (terisi, target) => {
  if (!target || target <= 0) return 0

  return Math.min(100, Math.round((terisi / target) * 100))
}

const muat = async () => {
  loading.value = true
  error.value = false
  try {
    const params = new URLSearchParams()
    if ($semester?.semester_id) params.set('semester_id', $semester.semester_id)
    data.value = await $api(`/kesiapan-rapor/walas?${params.toString()}`)
  } catch (e) {
    console.error(e)
    error.value = true
  } finally {
    loading.value = false
  }
}

onMounted(muat)
</script>

<template>
  <VCard v-if="loading || error || data.rombel.length">
    <VCardItem>
      <template #prepend>
        <VAvatar color="primary" variant="tonal" rounded size="38">
          <VIcon icon="tabler-checklist" size="22" />
        </VAvatar>
      </template>
      <VCardTitle>Checklist Pra-Cetak Rapor (Wali Kelas)</VCardTitle>
      <VCardSubtitle>
        Status kelengkapan kelas yang Anda ampu sebelum cetak rapor
      </VCardSubtitle>
      <template #append>
        <VBtn size="small" variant="tonal" color="primary" prepend-icon="tabler-refresh" :loading="loading" @click="muat">
          Muat Ulang
        </VBtn>
      </template>
    </VCardItem>

    <VDivider />

    <VCardText v-if="loading" class="text-center py-6">
      <VProgressCircular indeterminate color="primary" :size="36" />
      <div class="text-caption mt-2">Memeriksa kesiapan rapor...</div>
    </VCardText>

    <VCardText v-else-if="error">
      <VAlert type="error" variant="tonal">
        Gagal memuat checklist kesiapan rapor. Silakan klik <strong>Muat Ulang</strong>.
      </VAlert>
    </VCardText>

    <VCardText v-else>
      <VAlert v-if="data.ringkasan.total_pkl_belum_generate > 0" type="warning" variant="tonal" class="mb-4">
        Terdapat <strong>{{ data.ringkasan.total_pkl_belum_generate }} siswa</strong> yang sudah memiliki nilai PKL
        tetapi <strong>belum di-generate ke Nilai Akhir (Rapor)</strong>.
      </VAlert>

      <div v-for="(r, idx) in data.rombel" :key="r.rombongan_belajar_id" :class="{ 'mt-5 pt-5 border-t': idx > 0 }">
        <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-3">
          <div>
            <div class="text-subtitle-1 font-weight-semibold">
              {{ r.nama }}
              <span class="text-caption text-medium-emphasis ms-1">({{ r.jumlah_siswa }} siswa &bull; {{ r.jumlah_mapel }} mapel)</span>
            </div>
          </div>
          <VChip :color="r.siap_cetak ? 'success' : 'warning'" size="small" variant="tonal">
            <VIcon :icon="r.siap_cetak ? 'tabler-circle-check' : 'tabler-clock-hour-4'" start size="16" />
            {{ r.siap_cetak ? 'Siap Cetak' : 'Belum Siap' }}
          </VChip>
        </div>

        <VRow dense>
          <VCol cols="6" sm="3">
            <div class="text-caption text-medium-emphasis">Nilai Akhir</div>
            <div class="text-body-2 font-weight-semibold">{{ r.nilai_akhir.terisi }}/{{ r.nilai_akhir.target }}</div>
            <VProgressLinear :model-value="persen(r.nilai_akhir.terisi, r.nilai_akhir.target)" height="6" rounded color="primary" class="mt-1" />
          </VCol>
          <VCol cols="6" sm="3">
            <div class="text-caption text-medium-emphasis">Deskripsi</div>
            <div class="text-body-2 font-weight-semibold">{{ r.deskripsi.terisi }}/{{ r.deskripsi.target }}</div>
            <VProgressLinear :model-value="persen(r.deskripsi.terisi, r.deskripsi.target)" height="6" rounded color="info" class="mt-1" />
          </VCol>
          <VCol cols="6" sm="3">
            <div class="text-caption text-medium-emphasis">Catatan Wali</div>
            <div class="text-body-2 font-weight-semibold">{{ r.catatan_wali.terisi }}/{{ r.catatan_wali.target }}</div>
            <VProgressLinear :model-value="persen(r.catatan_wali.terisi, r.catatan_wali.target)" height="6" rounded color="warning" class="mt-1" />
          </VCol>
          <VCol cols="6" sm="3">
            <div class="text-caption text-medium-emphasis">Absensi</div>
            <div class="text-body-2 font-weight-semibold">{{ r.absensi.terisi }}/{{ r.absensi.target }}</div>
            <VProgressLinear :model-value="persen(r.absensi.terisi, r.absensi.target)" height="6" rounded color="success" class="mt-1" />
          </VCol>
        </VRow>

        <div v-if="r.kurang && r.kurang.length" class="d-flex flex-wrap align-center gap-2 mt-3">
          <span class="text-caption text-medium-emphasis">Belum lengkap:</span>
          <VChip v-for="k in r.kurang" :key="k" size="x-small" color="warning" variant="tonal">
            {{ k }}
          </VChip>
        </div>

        <div class="d-flex flex-wrap gap-2 mt-3">
          <VBtn size="x-small" variant="tonal" color="warning" :to="{ name: 'walas-catatan-walas' }" v-if="r.catatan_wali.terisi < r.catatan_wali.target">
            Isi Catatan Wali
          </VBtn>
          <VBtn size="x-small" variant="tonal" color="info" :to="{ name: 'walas-ketidakhadiran' }" v-if="r.absensi.terisi < r.absensi.target">
            Isi Absensi
          </VBtn>
          <VBtn size="x-small" :variant="r.siap_cetak ? 'flat' : 'tonal'" color="success" prepend-icon="tabler-printer" :to="{ name: 'walas-cetak-rapor' }">
            Cetak Rapor
          </VBtn>
        </div>
      </div>
    </VCardText>
  </VCard>
</template>
