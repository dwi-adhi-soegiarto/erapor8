<script setup>
const loading = ref(true)
const tingkat = ref(null)
const statusFilter = ref(null)
const cari = ref('')
const data = ref({
  semester_id: '',
  ringkasan: {
    total_rombel: 0,
    siap_cetak: 0,
    belum_siap: 0,
    rombel_pkl_belum_generate: 0,
    total_pkl_belum_generate: 0,
  },
  rombel: [],
})

const snackbar = ref({ show: false, color: 'success', text: '' })
const tampilNotif = (text, color = 'error') => {
  snackbar.value = { show: true, color, text }
}

const modalDetail = ref({
  show: false,
  loading: false,
  rombel: null,
  jumlah_siswa: 0,
  mapel: [],
  tampilkanSemua: false,
})

const komponenWaliModal = computed(() => {
  const r = modalDetail.value.rombel
  if (!r) return []

  const items = []
  if (r.pkl_total > 0) {
    items.push({
      key: 'pkl',
      label: 'Generate Nilai PKL',
      keterangan: r.pkl_belum_generate > 0
        ? `${r.pkl_belum_generate} dari ${r.pkl_total} siswa belum di-generate`
        : `${r.pkl_total}/${r.pkl_total} siswa sudah di-generate`,
      selesai: r.pkl_belum_generate <= 0,
      statusText: r.pkl_belum_generate > 0 ? `-${r.pkl_belum_generate} blm gen` : 'Lengkap',
      color: r.pkl_belum_generate > 0 ? 'error' : 'success',
    })
  }
  if (r.catatan_wali) {
    const selesai = r.catatan_wali.target <= 0 || r.catatan_wali.terisi >= r.catatan_wali.target
    items.push({
      key: 'catatan_wali',
      label: 'Catatan Wali Kelas',
      keterangan: `${r.catatan_wali.terisi}/${r.catatan_wali.target} siswa`,
      selesai,
      statusText: selesai ? 'Selesai' : 'Belum Lengkap',
      color: selesai ? 'success' : 'warning',
    })
  }
  if (r.absensi) {
    const selesai = r.absensi.target <= 0 || r.absensi.terisi >= r.absensi.target
    items.push({
      key: 'absensi',
      label: 'Absensi / Ketidakhadiran',
      keterangan: `${r.absensi.terisi}/${r.absensi.target} siswa`,
      selesai,
      statusText: selesai ? 'Selesai' : 'Belum Lengkap',
      color: selesai ? 'success' : 'warning',
    })
  }

  return items
})

const komponenWaliTampil = computed(() =>
  modalDetail.value.tampilkanSemua
    ? komponenWaliModal.value
    : komponenWaliModal.value.filter(i => !i.selesai),
)

const mapelTampil = computed(() =>
  modalDetail.value.tampilkanSemua
    ? modalDetail.value.mapel
    : modalDetail.value.mapel.filter(m => !m.selesai),
)

const adaItemSelesaiTersembunyi = computed(() =>
  !modalDetail.value.tampilkanSemua
  && (komponenWaliModal.value.some(i => i.selesai) || modalDetail.value.mapel.some(m => m.selesai)),
)

const opsiTingkat = [
  { title: 'Semua Tingkat', value: null },
  { title: 'Kelas 10', value: 10 },
  { title: 'Kelas 11', value: 11 },
  { title: 'Kelas 12', value: 12 },
  { title: 'Kelas 13', value: 13 },
]

const opsiStatus = [
  { title: 'Semua Status', value: null },
  { title: 'Siap Cetak', value: 'siap' },
  { title: 'Belum Siap', value: 'belum_siap' },
  { title: 'PKL Belum Generate', value: 'pkl_belum_generate' },
]

const rombelTersaring = computed(() => {
  const q = cari.value.trim().toLowerCase()
  const list = data.value.rombel || []
  if (!q) return list

  return list.filter(r =>
    r.nama.toLowerCase().includes(q)
    || String(r.nama_walas || '').toLowerCase().includes(q)
    || String(r.nama_jurusan || '').toLowerCase().includes(q),
  )
})

const persen = (terisi, target) => {
  if (!target || target <= 0) return 0

  return Math.min(100, Math.round((terisi / target) * 100))
}

const muatData = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if ($semester?.semester_id) params.set('semester_id', $semester.semester_id)
    if (tingkat.value) params.set('tingkat', String(tingkat.value))
    if (statusFilter.value) params.set('status', statusFilter.value)
    data.value = await $api(`/kesiapan-rapor?${params.toString()}`)
  } catch (e) {
    console.error(e)
    tampilNotif('Gagal memuat data Kesiapan Rapor.')
  } finally {
    loading.value = false
  }
}

const bukaDetail = async rombel => {
  modalDetail.value = { show: true, loading: true, rombel, jumlah_siswa: 0, mapel: [], tampilkanSemua: false }
  try {
    const res = await $api(`/kesiapan-rapor/detail?rombongan_belajar_id=${rombel.rombongan_belajar_id}`)
    modalDetail.value.rombel = { ...rombel, ...res.rombel }
    modalDetail.value.jumlah_siswa = res.jumlah_siswa
    modalDetail.value.mapel = res.mapel || []
  } catch (e) {
    console.error(e)
    tampilNotif('Gagal memuat rincian mapel rombel.')
    modalDetail.value.show = false
  } finally {
    modalDetail.value.loading = false
  }
}

onMounted(muatData)
</script>

<template>
  <div>
    <!-- Header & Filter -->
    <VCard class="mb-6">
      <VCardItem>
        <VCardTitle>Dashboard Kesiapan Rapor &amp; Checklist Pra-Cetak</VCardTitle>
        <VCardSubtitle>
          Pantau kelengkapan Nilai Akhir, Deskripsi/Capaian, PKL, Catatan Wali Kelas, dan Absensi setiap rombel sebelum cetak rapor.
        </VCardSubtitle>
      </VCardItem>
      <VDivider />
      <VCardText>
        <VRow>
          <VCol cols="12" sm="4" md="3">
            <AppSelect
              v-model="tingkat"
              label="Filter Tingkat"
              :items="opsiTingkat"
              @update:model-value="muatData"
            />
          </VCol>
          <VCol cols="12" sm="4" md="3">
            <AppSelect
              v-model="statusFilter"
              label="Filter Status"
              :items="opsiStatus"
              @update:model-value="muatData"
            />
          </VCol>
          <VCol cols="12" sm="4" md="4">
            <AppTextField
              v-model="cari"
              label="Cari Rombel / Wali Kelas / Jurusan"
              prepend-inner-icon="tabler-search"
              clearable
            />
          </VCol>
          <VCol cols="12" md="2" class="d-flex align-end">
            <VBtn block color="primary" variant="tonal" prepend-icon="tabler-refresh" :loading="loading" @click="muatData">
              Muat Ulang
            </VBtn>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <!-- Ringkasan -->
    <VRow class="mb-6">
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">Total Rombel</div>
              <div class="text-h4 font-weight-bold mt-1">{{ data.ringkasan.total_rombel }}</div>
            </div>
            <VAvatar color="primary" variant="tonal" rounded size="42">
              <VIcon icon="tabler-school" size="24" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">Siap Cetak</div>
              <div class="text-h4 font-weight-bold text-success mt-1">{{ data.ringkasan.siap_cetak }}</div>
            </div>
            <VAvatar color="success" variant="tonal" rounded size="42">
              <VIcon icon="tabler-circle-check" size="24" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">Belum Siap</div>
              <div class="text-h4 font-weight-bold mt-1" :class="data.ringkasan.belum_siap ? 'text-warning' : ''">
                {{ data.ringkasan.belum_siap }}
              </div>
            </div>
            <VAvatar color="warning" variant="tonal" rounded size="42">
              <VIcon icon="tabler-clock-hour-4" size="24" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">PKL Belum Generate</div>
              <div class="text-h4 font-weight-bold mt-1" :class="data.ringkasan.total_pkl_belum_generate ? 'text-error' : ''">
                {{ data.ringkasan.total_pkl_belum_generate }}
              </div>
              <div class="text-caption text-medium-emphasis">
                {{ data.ringkasan.rombel_pkl_belum_generate }} rombel terdampak
              </div>
            </div>
            <VAvatar color="error" variant="tonal" rounded size="42">
              <VIcon icon="tabler-alert-triangle" size="24" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Alert PKL -->
    <VAlert v-if="data.ringkasan.total_pkl_belum_generate > 0" type="warning" variant="tonal" class="mb-4">
      Terdapat <strong>{{ data.ringkasan.total_pkl_belum_generate }} siswa</strong> di
      <strong>{{ data.ringkasan.rombel_pkl_belum_generate }} rombel</strong> yang sudah memiliki <code>nilai_pkl</code> tetapi
      <strong>belum di-generate ke Nilai Akhir (Rapor)</strong>. Mohon ingatkan Wali Kelas terkait.
    </VAlert>

    <!-- Tabel Rombel -->
    <VCard>
      <VCardText v-if="loading" class="text-center py-10">
        <VProgressCircular :size="52" indeterminate color="primary" />
        <div class="text-body-2 mt-3">Memeriksa kesiapan rapor...</div>
      </VCardText>

      <VTable v-else-if="rombelTersaring.length" class="text-body-2">
        <thead>
          <tr>
            <th>Rombel</th>
            <th>Wali Kelas</th>
            <th class="text-center">Nilai Akhir</th>
            <th class="text-center">Deskripsi</th>
            <th class="text-center">PKL</th>
            <th class="text-center">Catatan Wali</th>
            <th class="text-center">Absensi</th>
            <th class="text-center">Status</th>
            <th class="text-center">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in rombelTersaring" :key="r.rombongan_belajar_id">
            <td>
              <div class="font-weight-semibold">{{ r.nama }}</div>
              <div class="text-caption text-medium-emphasis">{{ r.jumlah_siswa }} siswa &bull; {{ r.jumlah_mapel }} mapel</div>
            </td>
            <td>{{ r.nama_walas }}</td>
            <td class="text-center" style="min-width: 110px;">
              <div>{{ r.nilai_akhir.terisi }}/{{ r.nilai_akhir.target }}</div>
              <VProgressLinear :model-value="persen(r.nilai_akhir.terisi, r.nilai_akhir.target)" height="6" rounded color="primary" class="mt-1" />
            </td>
            <td class="text-center" style="min-width: 110px;">
              <div>{{ r.deskripsi.terisi }}/{{ r.deskripsi.target }}</div>
              <VProgressLinear :model-value="persen(r.deskripsi.terisi, r.deskripsi.target)" height="6" rounded color="info" class="mt-1" />
            </td>
            <td class="text-center">
              <VChip v-if="r.pkl_belum_generate > 0" size="x-small" color="error" variant="tonal">
                -{{ r.pkl_belum_generate }} blm gen
              </VChip>
              <VChip v-else-if="r.pkl_total > 0" size="x-small" color="success" variant="tonal">
                Lengkap
              </VChip>
              <span v-else class="text-disabled">-</span>
            </td>
            <td class="text-center">{{ r.catatan_wali.terisi }}/{{ r.catatan_wali.target }}</td>
            <td class="text-center">{{ r.absensi.terisi }}/{{ r.absensi.target }}</td>
            <td class="text-center">
              <VChip :color="r.siap_cetak ? 'success' : 'warning'" size="small" variant="tonal">
                {{ r.siap_cetak ? 'Siap Cetak' : 'Belum Siap' }}
              </VChip>
            </td>
            <td class="text-center">
              <VBtn size="small" variant="tonal" color="primary" prepend-icon="tabler-eye" @click="bukaDetail(r)">
                Rincian
              </VBtn>
            </td>
          </tr>
        </tbody>
      </VTable>

      <VCardText v-else class="text-center py-10 text-medium-emphasis">
        Tidak ada rombel yang cocok dengan filter.
      </VCardText>
    </VCard>

    <!-- Modal Rincian Mapel & Guru -->
    <VDialog v-model="modalDetail.show" max-width="860">
      <VCard>
        <VCardItem>
          <VCardTitle>Rincian Kesiapan — {{ modalDetail.rombel?.nama }}</VCardTitle>
          <VCardSubtitle>Wali Kelas: {{ modalDetail.rombel?.nama_walas || '-' }} &bull; {{ modalDetail.jumlah_siswa }} siswa</VCardSubtitle>
          <template #append>
            <IconBtn @click="modalDetail.show = false">
              <VIcon icon="tabler-x" />
            </IconBtn>
          </template>
        </VCardItem>
        <VDivider />
        <VCardText v-if="modalDetail.loading" class="text-center py-8">
          <VProgressCircular indeterminate color="primary" />
        </VCardText>
        <template v-else>
          <VCardText class="d-flex flex-wrap align-center justify-space-between gap-2 py-3">
            <div class="text-body-2 text-medium-emphasis">
              {{ modalDetail.tampilkanSemua ? 'Menampilkan semua komponen' : 'Menampilkan komponen yang belum selesai' }}
            </div>
            <VSwitch
              v-model="modalDetail.tampilkanSemua"
              label="Tampilkan semua"
              density="compact"
              hide-details
              color="primary"
            />
          </VCardText>
          <VDivider />

          <template v-if="komponenWaliTampil.length">
            <div class="px-5 pt-4 pb-2 text-overline text-medium-emphasis">
              Kelengkapan Wali Kelas &amp; PKL
            </div>
            <VTable class="text-body-2">
              <thead>
                <tr>
                  <th>Komponen</th>
                  <th class="text-center">Capaian</th>
                  <th class="text-center">Status</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in komponenWaliTampil" :key="item.key">
                  <td class="font-weight-medium">{{ item.label }}</td>
                  <td class="text-center">{{ item.keterangan }}</td>
                  <td class="text-center">
                    <VChip :color="item.color" size="x-small" variant="tonal">
                      {{ item.statusText }}
                    </VChip>
                  </td>
                </tr>
              </tbody>
            </VTable>
            <VDivider v-if="mapelTampil.length" />
          </template>

          <template v-if="mapelTampil.length">
            <div class="px-5 pt-4 pb-2 text-overline text-medium-emphasis">
              Mata Pelajaran
            </div>
            <VTable class="text-body-2">
              <thead>
                <tr>
                  <th>Mata Pelajaran</th>
                  <th>Guru Pengampu</th>
                  <th class="text-center">Nilai Akhir</th>
                  <th class="text-center">Deskripsi</th>
                  <th class="text-center">Status</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="m in mapelTampil" :key="m.pembelajaran_id">
                  <td class="font-weight-medium">{{ m.nama_mata_pelajaran }}</td>
                  <td>{{ m.guru }}</td>
                  <td class="text-center">{{ m.nilai_terisi }}/{{ m.target_siswa }}</td>
                  <td class="text-center">{{ m.deskripsi_terisi }}/{{ m.target_siswa }}</td>
                  <td class="text-center">
                    <VChip :color="m.selesai ? 'success' : 'warning'" size="x-small" variant="tonal">
                      {{ m.selesai ? 'Selesai' : 'Belum Lengkap' }}
                    </VChip>
                  </td>
                </tr>
              </tbody>
            </VTable>
          </template>

          <VCardText v-if="!komponenWaliTampil.length && !mapelTampil.length" class="text-center py-8 text-medium-emphasis">
            <VIcon icon="tabler-circle-check" size="32" color="success" class="mb-2" />
            <div>Semua komponen rapor sudah selesai.</div>
            <VBtn
              v-if="adaItemSelesaiTersembunyi"
              size="small"
              variant="text"
              color="primary"
              class="mt-2"
              @click="modalDetail.tampilkanSemua = true"
            >
              Tampilkan semua
            </VBtn>
          </VCardText>
        </template>
      </VCard>
    </VDialog>

    <VSnackbar v-model="snackbar.show" :color="snackbar.color" location="top end">
      {{ snackbar.text }}
    </VSnackbar>
  </div>
</template>
