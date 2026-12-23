<script setup>
import { ref, onMounted } from 'vue'
import { $api } from '@/utils/api'

definePage({
  meta: {
    action: 'read',
    subject: 'Waka',
    title: 'Analisis Ketuntasan & Sebaran Nilai',
  },
})

const loading = ref(false)
const semesterId = ref('')
const batas = ref(75)
const tingkat = ref(null)
const search = ref('')
const summary = ref({
  total_pembelajaran: 0,
  total_nilai: 0,
  rata_rata_sekolah: 0,
  total_tuntas: 0,
  total_belum_tuntas: 0,
  persen_tuntas: 0,
})
const rows = ref([])

const tingkatOptions = [
  { title: 'Semua Tingkat', value: null },
  { title: 'Kelas 10', value: 10 },
  { title: 'Kelas 11', value: 11 },
  { title: 'Kelas 12', value: 12 },
  { title: 'Kelas 13', value: 13 },
]

const fetchData = async () => {
  loading.value = true
  try {
    const res = await $api('/analisis-ketuntasan', {
      params: {
        batas: batas.value ?? 75,
        tingkat: tingkat.value || undefined,
        search: search.value || undefined,
      },
    })
    semesterId.value = res.semester_id || ''
    summary.value = res.summary || summary.value
    rows.value = res.data || []
  } catch (err) {
    console.error(err)
    rows.value = []
  } finally {
    loading.value = false
  }
}

const persenColor = val => {
  if (val >= 85) return 'success'
  if (val >= 70) return 'warning'

  return 'error'
}

onMounted(() => {
  fetchData()
})
</script>

<template>
  <div>
    <VRow class="mb-4" dense>
      <VCol cols="12" sm="6" md="3">
        <VCard>
          <VCardText>
            <div class="text-caption text-medium-emphasis">Total Mapel / Kelas</div>
            <div class="text-h5 font-weight-bold mt-1">{{ summary.total_pembelajaran }}</div>
            <div class="text-caption text-medium-emphasis">Semester {{ semesterId || '-' }}</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard>
          <VCardText>
            <div class="text-caption text-medium-emphasis">Rata-rata Sekolah</div>
            <div class="text-h5 font-weight-bold mt-1">{{ summary.rata_rata_sekolah }}</div>
            <div class="text-caption text-medium-emphasis">{{ summary.total_nilai }} nilai tercatat</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard>
          <VCardText>
            <div class="text-caption text-medium-emphasis">Ketuntasan (≥ {{ batas }})</div>
            <div class="text-h5 font-weight-bold mt-1">{{ summary.persen_tuntas }}%</div>
            <div class="text-caption text-success">{{ summary.total_tuntas }} tuntas</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="12" sm="6" md="3">
        <VCard>
          <VCardText>
            <div class="text-caption text-medium-emphasis">Belum Tuntas (&lt; {{ batas }})</div>
            <div class="text-h5 font-weight-bold mt-1 text-error">{{ summary.total_belum_tuntas }}</div>
            <div class="text-caption text-medium-emphasis">perlu tindak lanjut</div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VCard>
      <VCardItem>
        <template #title>Analisis Ketuntasan & Sebaran Nilai per Guru / Mapel</template>
        <template #subtitle>
          Diurutkan dari persentase ketuntasan terendah untuk memudahkan evaluasi akhir semester.
        </template>
      </VCardItem>

      <VDivider />

      <VCardText>
        <VRow class="mb-4" dense>
          <VCol cols="12" md="2">
            <VTextField
              v-model.number="batas"
              type="number"
              min="0"
              max="100"
              label="Batas Tuntas"
              density="compact"
              hide-details
              @keyup.enter="fetchData"
            />
          </VCol>
          <VCol cols="12" md="3">
            <VSelect
              v-model="tingkat"
              :items="tingkatOptions"
              label="Tingkat"
              density="compact"
              hide-details
              @update:model-value="fetchData"
            />
          </VCol>
          <VCol cols="12" md="5">
            <VTextField
              v-model="search"
              label="Cari mapel, guru, atau rombel"
              density="compact"
              hide-details
              clearable
              @keyup.enter="fetchData"
              @click:clear="search = ''; fetchData()"
            />
          </VCol>
          <VCol cols="12" md="2" class="d-flex align-center">
            <VBtn
              color="primary"
              variant="flat"
              block
              :loading="loading"
              @click="fetchData"
            >
              Terapkan
            </VBtn>
          </VCol>
        </VRow>

        <VTable density="comfortable">
          <thead>
            <tr>
              <th>Mapel</th>
              <th>Rombel</th>
              <th>Guru Pengampu</th>
              <th class="text-center">Rata-rata</th>
              <th class="text-center">Min / Max</th>
              <th class="text-center" style="min-width: 140px;">% Tuntas (≥ {{ batas }})</th>
              <th class="text-center">Sebaran (&lt;70 | 70–79 | 80–89 | 90–100)</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="loading">
              <td colspan="7" class="text-center py-6 text-medium-emphasis">
                Menghitung analisis ketuntasan...
              </td>
            </tr>
            <tr v-else-if="rows.length === 0">
              <td colspan="7" class="text-center py-6 text-medium-emphasis">
                Tidak ada data nilai ditemukan.
              </td>
            </tr>
            <tr v-for="row in rows" :key="row.pembelajaran_id">
              <td>
                <div class="font-weight-medium">{{ row.nama_mapel }}</div>
                <VChip v-if="row.is_pilihan" size="x-small" color="info" variant="tonal" class="mt-1">
                  Pilihan
                </VChip>
              </td>
              <td class="text-no-wrap">{{ row.nama_rombel }}</td>
              <td>{{ row.nama_guru }}</td>
              <td class="text-center font-weight-medium">{{ row.rata_rata }}</td>
              <td class="text-center text-no-wrap">{{ row.terendah }} / {{ row.tertinggi }}</td>
              <td class="text-center">
                <div class="d-flex flex-column align-center gap-1">
                  <span class="text-caption font-weight-bold">
                    {{ row.persen_tuntas }}% ({{ row.tuntas }}/{{ row.jumlah_siswa }})
                  </span>
                  <VProgressLinear
                    :model-value="row.persen_tuntas"
                    :color="persenColor(row.persen_tuntas)"
                    height="6"
                    rounded
                    style="width: 110px;"
                  />
                </div>
              </td>
              <td class="text-center text-no-wrap">
                <div class="d-flex justify-center gap-1">
                  <VChip size="x-small" color="error" variant="tonal">{{ row.bucket_lt_70 }}</VChip>
                  <VChip size="x-small" color="warning" variant="tonal">{{ row.bucket_70_79 }}</VChip>
                  <VChip size="x-small" color="info" variant="tonal">{{ row.bucket_80_89 }}</VChip>
                  <VChip size="x-small" color="success" variant="tonal">{{ row.bucket_90_100 }}</VChip>
                </div>
              </td>
            </tr>
          </tbody>
        </VTable>
      </VCardText>
    </VCard>
  </div>
</template>
