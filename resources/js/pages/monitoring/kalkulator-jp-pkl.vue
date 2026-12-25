<script setup>
definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Kalkulator JP PKL',
  },
})

const jumlahRombel = ref(1)
const jpPerRombel = ref(46)
const jumlahSiswa = ref(10)

const siswaBimbingan = ref(5)
const targetJpHilang = ref(8)
const jumlahGuruKelas = ref(12)
const jumlahPembimbingPerSiswa = ref(2)

const totalJp = computed(() => Math.max(0, Number(jumlahRombel.value || 0) * Number(jpPerRombel.value || 0)))
const koefisien = computed(() => {
  const s = Number(jumlahSiswa.value || 0)
  if (s <= 0) return 0

  return totalJp.value / s
})

const skemaIaJp = computed(() => Number(siswaBimbingan.value || 0) * koefisien.value)
const skemaIbSiswa = computed(() => (koefisien.value > 0 ? Number(targetJpHilang.value || 0) / koefisien.value : 0))

const skemaIiMapping = computed(() => {
  const g = Math.max(0, Math.floor(Number(jumlahGuruKelas.value || 0)))
  const s = Math.max(0, Math.floor(Number(jumlahSiswa.value || 0)))
  if (g <= 0 || s <= 0) return []

  if (g <= s) {
    const siswaPerGuru = s / g

    return [
      {
        label: `Semua ${s} siswa`,
        jumlahSiswa: s,
        jumlahGuruPerSiswa: 1,
        jpPerGuru: koefisien.value * siswaPerGuru,
        catatan: `Rata-rata ${fmt(siswaPerGuru)} siswa / guru`,
      },
    ]
  }

  const base = Math.floor(g / s)
  const sisa = g % s
  const rows = []

  if (s - sisa > 0) {
    rows.push({
      label: `${s - sisa} siswa dibimbing ${base} guru`,
      jumlahSiswa: s - sisa,
      jumlahGuruPerSiswa: base,
      jpPerGuru: koefisien.value / base,
      catatan: `${(s - sisa) * base} guru`,
    })
  }
  if (sisa > 0) {
    rows.push({
      label: `${sisa} siswa dibimbing ${base + 1} guru`,
      jumlahSiswa: sisa,
      jumlahGuruPerSiswa: base + 1,
      jpPerGuru: koefisien.value / (base + 1),
      catatan: `${sisa * (base + 1)} guru`,
    })
  }

  return rows
})

const skemaIiRows = computed(() => {
  return [1, 2, 3, Number(jumlahPembimbingPerSiswa.value || 2)]
    .filter((v, i, arr) => v > 0 && arr.indexOf(v) === i)
    .sort((a, b) => a - b)
    .map(n => ({
      jumlahGuru: n,
      jpExact: koefisien.value / n,
      jpRounded: Math.round(koefisien.value / n),
    }))
})

const fmt = (val, digits = 2) => Number(val || 0).toLocaleString('id-ID', {
  minimumFractionDigits: digits,
  maximumFractionDigits: digits,
})
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardItem>
        <VCardTitle>Kalkulator Pembagian JP Guru Mapel PKL</VCardTitle>
        <VCardSubtitle>
          Mengacu pada Panduan PKL Edisi Revisi 2024 — Lampiran 8 (Skema I &amp; Skema II).
        </VCardSubtitle>
      </VCardItem>
      <VDivider />
      <VCardText>
        <VRow>
          <VCol cols="12" md="4">
            <VTextField
              v-model.number="jumlahRombel"
              type="number"
              min="1"
              label="Jumlah Rombel PKL"
              density="compact"
            />
          </VCol>
          <VCol cols="12" md="4">
            <VTextField
              v-model.number="jpPerRombel"
              type="number"
              min="1"
              label="JP PKL per Rombel (Standar: 46)"
              density="compact"
            />
          </VCol>
          <VCol cols="12" md="4">
            <VTextField
              v-model.number="jumlahSiswa"
              type="number"
              min="1"
              label="Jumlah Siswa PKL"
              density="compact"
            />
          </VCol>
        </VRow>

        <VAlert type="info" variant="tonal" class="mt-4">
          <div class="d-flex flex-wrap align-center justify-space-between gap-2">
            <div>
              <strong>Koefisien:</strong>
              ({{ jumlahRombel }} rombel × {{ jpPerRombel }} JP) ÷ {{ jumlahSiswa }} siswa
              = <strong>{{ fmt(koefisien) }}</strong>
            </div>
            <div>
              Total Beban: <strong>{{ totalJp }} JP</strong>
            </div>
          </div>
        </VAlert>
      </VCardText>
    </VCard>

    <VRow>
      <VCol cols="12" md="6">
        <VCard class="h-100">
          <VCardItem>
            <VCardTitle>Skema I — 1 Siswa Dibimbing 1 Guru</VCardTitle>
            <VCardSubtitle>Ilustrasi I.a &amp; I.b Lampiran 8</VCardSubtitle>
          </VCardItem>
          <VDivider />
          <VCardText>
            <div class="mb-5">
              <div class="text-subtitle-2 mb-2">I.a — Hitung JP dari Jumlah Siswa Bimbingan</div>
              <VTextField
                v-model.number="siswaBimbingan"
                type="number"
                min="0"
                label="Jumlah Siswa Bimbingan"
                density="compact"
                class="mb-2"
              />
              <div class="text-body-2">
                Estimasi JP Guru:
                <strong>{{ fmt(skemaIaJp) }} JP</strong>
                (≈ <strong>{{ Math.round(skemaIaJp) }} JP</strong>)
              </div>
            </div>

            <VDivider class="my-4" />

            <div>
              <div class="text-subtitle-2 mb-2">I.b — Hitung Siswa untuk Mengganti JP Hilang</div>
              <VTextField
                v-model.number="targetJpHilang"
                type="number"
                min="0"
                label="Target JP yang Hilang"
                density="compact"
                class="mb-2"
              />
              <div class="text-body-2">
                Siswa yang perlu diampu:
                <strong>{{ fmt(skemaIbSiswa) }} siswa</strong>
                (≈ <strong>{{ Math.round(skemaIbSiswa) }} siswa</strong>)
              </div>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <VCol cols="12" md="6">
        <VCard class="h-100">
          <VCardItem>
            <VCardTitle>Skema II — 1 Siswa Dibimbing &gt;1 Guru</VCardTitle>
            <VCardSubtitle>Saat jumlah siswa PKL lebih sedikit dari jumlah guru</VCardSubtitle>
          </VCardItem>
          <VDivider />
          <VCardText>
            <VTextField
              v-model.number="jumlahGuruKelas"
              type="number"
              min="1"
              label="Jumlah Guru yang Mengampu / Kehilangan JP"
              density="compact"
              class="mb-3"
            />
            <VAlert
              v-if="skemaIiMapping.length"
              type="success"
              variant="tonal"
              class="mb-4"
            >
              <div class="text-subtitle-2 mb-1">
                Pemetaan Otomatis ({{ jumlahGuruKelas }} guru untuk {{ jumlahSiswa }} siswa):
              </div>
              <div
                v-for="(m, idx) in skemaIiMapping"
                :key="idx"
                class="text-body-2"
              >
                • <strong>{{ m.label }}</strong> ({{ m.catatan }}) →
                <strong>{{ fmt(m.jpPerGuru) }} JP</strong>
                (≈ <strong>{{ Math.round(m.jpPerGuru) }} JP</strong>) per guru
              </div>
            </VAlert>

            <VTextField
              v-model.number="jumlahPembimbingPerSiswa"
              type="number"
              min="2"
              label="Jumlah Guru Pembimbing per Siswa (kustom)"
              density="compact"
              class="mb-4"
            />
            <VTable density="comfortable">
              <thead>
                <tr>
                  <th>Pembimbing / Siswa</th>
                  <th class="text-end">JP per Guru (Eksak)</th>
                  <th class="text-end">Pembulatan</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in skemaIiRows" :key="row.jumlahGuru">
                  <td>1 siswa : {{ row.jumlahGuru }} guru</td>
                  <td class="text-end">{{ fmt(row.jpExact) }} JP</td>
                  <td class="text-end font-weight-bold">{{ row.jpRounded }} JP</td>
                </tr>
              </tbody>
            </VTable>
            <div class="text-caption text-medium-emphasis mt-3">
              Catatan: Pembagian ini digunakan untuk administrasi beban JP sekolah. Pada e-Rapor, 1 pembelajaran PKL tetap menggunakan 1 guru utama Dapodik untuk cetak rapor &amp; kirim nilai ke Dapodik.
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
