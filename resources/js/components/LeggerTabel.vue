<script setup>
/**
 * Tabel leger nilai (dipakai /walas/unduh-legger & /monitoring/unduh-legger).
 *
 * Total & peringkat dihitung sama persis dengan Excel (App\Exports\LeggerNilaiKurmerExport):
 * total = jumlah nilai akhir (Kurikulum Merdeka: kompetensi 4, selain itu: pengetahuan),
 * peringkat urutan kompetisi (total sama = peringkat sama: 1, 1, 3), siswa tanpa nilai = "-".
 */
const props = defineProps({
  siswa: { type: Array, required: true },
  pembelajaran: { type: Array, required: true },
  mapelTerlewati: { type: Array, default: () => [] },
  mapelDuplikat: { type: Array, default: () => [] },
  merdeka: { type: Boolean, default: false },
  isPpa: { type: Boolean, default: false },
})
// Urutan tabel (v-model:urut di halaman, dipakai juga untuk ?urut= saat unduh Excel): 'nama' | 'peringkat'
const urut = defineModel('urut', { type: String, default: 'nama' })

// Warna peringkat 1–3: hijau, biru, kuning (transparan agar terbaca di tema terang & gelap).
const WARNA = {
  1: { chip: '#28C76F', baris: 'rgba(40, 199, 111, 0.16)' },
  2: { chip: '#2196F3', baris: 'rgba(33, 150, 243, 0.16)' },
  3: { chip: '#FFB400', baris: 'rgba(255, 180, 0, 0.22)' },
}

const cariNilai = (daftar, anggota) => {
  if (!anggota || !daftar) return '-'
  return daftar.find(item => item.anggota_rombel_id === anggota.anggota_rombel_id)?.nilai ?? '-'
}
const getRasio = rasio => rasio ?? 50
const getRerata = (nilai_p, nilai_k, rasio_p, rasio_k) => {
  const nilai_akhir = (nilai_p * getRasio(rasio_p) + nilai_k * getRasio(rasio_k)) / 100
  return isNaN(nilai_akhir) ? '-' : Math.ceil(nilai_akhir)
}
const angka = nilai => (nilai === '-' || nilai === null || nilai === '' || isNaN(Number(nilai))) ? null : Number(nilai)

const cariAnggota = (siswa, pembelajaran) => {
  if (pembelajaran.rombongan_belajar?.jenis_rombel == '1') return siswa.anggota_rombel
  return siswa.all_anggota_pilihan?.find(item => item.rombongan_belajar_id === pembelajaran.rombongan_belajar_id) ?? siswa.anggota_pilihan
}

// Kolom nilai yang tampil per siswa (bentuk sama dengan tabel lama).
const kolomNilai = siswa => {
  const kolom = []
  props.pembelajaran.forEach(pembelajaran => {
    const reguler = pembelajaran.rombongan_belajar.jenis_rombel == '1'
    const anggota = cariAnggota(siswa, pembelajaran)
    if (props.merdeka || !reguler) {
      kolom.push(cariNilai(pembelajaran.all_nilai_akhir_kurmer, anggota))
    } else if (props.isPpa) {
      kolom.push(cariNilai(pembelajaran.all_nilai_akhir_pengetahuan, anggota))
    } else {
      const p = cariNilai(pembelajaran.all_nilai_akhir_pengetahuan, anggota)
      const k = cariNilai(pembelajaran.all_nilai_akhir_keterampilan, anggota)
      kolom.push(p, k, getRerata(p, k, pembelajaran.rasio_p, pembelajaran.rasio_k))
    }
  })
  return kolom
}

// Nilai yang dijumlahkan untuk total = nilai yang dipakai Excel.
const totalNilai = siswa => {
  let total = 0
  let ada = false
  props.pembelajaran.forEach(pembelajaran => {
    const anggota = cariAnggota(siswa, pembelajaran)
    const daftar = props.merdeka ? pembelajaran.all_nilai_akhir_kurmer : pembelajaran.all_nilai_akhir_pengetahuan
    const nilai = angka(cariNilai(daftar, anggota))
    if (nilai !== null) {
      total += nilai
      ada = true
    }
  })
  return ada ? Math.round(total * 100) / 100 : null
}

const baris = computed(() => {
  const data = props.siswa.map(siswa => ({ siswa, kolom: kolomNilai(siswa), total: totalNilai(siswa), peringkat: null }))
  const totalUrut = data.map(item => item.total).filter(total => total !== null).sort((a, b) => b - a)
  data.forEach(item => {
    if (item.total !== null) item.peringkat = totalUrut.findIndex(total => total <= item.total) + 1
  })
  if (urut.value === 'peringkat') {
    // Stabil: peringkat sama tetap urut nama (data dari server sudah urut nama).
    return [...data].sort((a, b) => (a.peringkat ?? Infinity) - (b.peringkat ?? Infinity))
  }
  return data
})

const gayaBaris = peringkat => WARNA[peringkat] ? { backgroundColor: WARNA[peringkat].baris } : {}
</script>

<template>
  <VDivider />
  <VCardText v-if="mapelTerlewati.length" class="pb-0">
    <VAlert type="warning" variant="tonal" density="compact">
      <div class="font-weight-medium mb-1">
        {{ mapelTerlewati.length }} mata pelajaran tidak masuk leger karena belum di-mapping di menu Referensi &rarr; Rombongan Belajar &rarr; Pembelajaran:
      </div>
      <ul class="ps-4 mb-0 text-body-2">
        <li v-for="item in mapelTerlewati" :key="item.pembelajaran_id">
          <strong>{{ item.nama_mata_pelajaran }}</strong> ({{ item.nama_rombel }}) &mdash; {{ item.alasan }}
        </li>
      </ul>
    </VAlert>
  </VCardText>
  <VCardText v-if="mapelDuplikat.length" class="pb-0">
    <VAlert type="error" variant="tonal" density="compact">
      <div class="font-weight-medium mb-1">
        Terdeteksi {{ mapelDuplikat.length }} keanggotaan Mapel Pilihan ganda untuk mata pelajaran yang sama (periksa di Dapodik / menu Rombongan Belajar):
      </div>
      <ul class="ps-4 mb-0 text-body-2">
        <li v-for="item in mapelDuplikat" :key="`${item.peserta_didik_id}-${item.mata_pelajaran_id ?? item.nama_mata_pelajaran}`">
          <strong>{{ item.nama_siswa }}</strong> &mdash; {{ item.nama_mata_pelajaran }} ({{ (item.rombongan_belajar ?? []).join(', ') }})
        </li>
      </ul>
    </VAlert>
  </VCardText>
  <VCardText class="d-flex flex-wrap align-center gap-x-6 gap-y-3 py-4">
    <div class="d-flex align-center gap-2">
      <span class="text-body-2 text-medium-emphasis me-1">Urutkan:</span>
      <VBtn size="small" color="primary" :variant="urut === 'nama' ? 'flat' : 'tonal'" prepend-icon="tabler-sort-a-z"
        @click="urut = 'nama'">
        Nama
      </VBtn>
      <VBtn size="small" color="primary" :variant="urut === 'peringkat' ? 'flat' : 'tonal'" prepend-icon="tabler-trophy"
        @click="urut = 'peringkat'">
        Peringkat
      </VBtn>
    </div>
    <div class="d-flex flex-wrap align-center gap-3 text-body-2">
      <span v-for="(warna, peringkat) in WARNA" :key="peringkat" class="d-flex align-center gap-1">
        <span class="legger-titik" :style="{ backgroundColor: warna.chip }" />
        Peringkat {{ peringkat }}
      </span>
    </div>
  </VCardText>
  <VTable class="text-no-wrap">
    <thead>
      <tr>
        <th class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">Peserta Didik</th>
        <th class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">Peringkat</th>
        <th class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">Total</th>
        <th v-for="pembelajaran in pembelajaran" :key="pembelajaran.pembelajaran_id" class="text-center"
          :colspan="merdeka || isPpa || pembelajaran.rombongan_belajar.jenis_rombel != '1' ? 1 : 3">
          {{ pembelajaran.nama_mata_pelajaran }}
        </th>
        <th class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">S</th>
        <th class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">I</th>
        <th class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">A</th>
        <th class="text-center align-middle" :rowspan="merdeka || isPpa ? 1 : 2">T</th>
      </tr>
      <tr v-if="!merdeka && !isPpa">
        <template v-for="pembelajaran in pembelajaran" :key="pembelajaran.pembelajaran_id">
          <template v-if="pembelajaran.rombongan_belajar.jenis_rombel == '1'">
            <th class="text-center">P</th>
            <th class="text-center">K</th>
            <th class="text-center">R</th>
          </template>
          <th v-else class="text-center">NA</th>
        </template>
      </tr>
    </thead>
    <tbody>
      <tr v-for="item in baris" :key="item.siswa.peserta_didik_id" :style="gayaBaris(item.peringkat)">
        <td>
          <ProfileSiswa :item="item.siswa" />
        </td>
        <td class="text-center">
          <VChip v-if="WARNA[item.peringkat]" :color="WARNA[item.peringkat].chip" variant="elevated" size="small"
            class="font-weight-bold">
            {{ item.peringkat }}
          </VChip>
          <span v-else>{{ item.peringkat ?? '-' }}</span>
        </td>
        <td class="text-center font-weight-medium">{{ item.total ?? '-' }}</td>
        <td v-for="(nilai, index) in item.kolom" :key="index" class="text-center">{{ nilai }}</td>
        <td class="text-center">{{ item.siswa.anggota_rombel?.absensi?.sakit ?? '-' }}</td>
        <td class="text-center">{{ item.siswa.anggota_rombel?.absensi?.izin ?? '-' }}</td>
        <td class="text-center">{{ item.siswa.anggota_rombel?.absensi?.alpa ?? '-' }}</td>
        <td class="text-center">{{ item.siswa.anggota_rombel?.absensi?.terlambat ?? '-' }}</td>
      </tr>
    </tbody>
  </VTable>
</template>

<style scoped>
.legger-titik {
  display: inline-block;
  width: 12px;
  height: 12px;
  border-radius: 50%;
}
</style>