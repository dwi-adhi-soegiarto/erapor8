<script setup>
import { openSignedUrl } from '@/utils/signedUrl'

const loading = ref(true)
const fixing = ref(false)
const dialogFix = ref({ show: false, kategori: null, label: '', jumlah: 0, ids: [] })
const snackbar = ref({ show: false, color: 'success', text: '' })
const tampilNotif = (text, color = 'error') => {
  snackbar.value = { show: true, color, text }
}

const data = ref({
  semester_id: '',
  can_fix: false,
  ringkasan: {
    total_anomali: 0,
    tinggi: 0,
    sedang: 0,
    info: 0,
    fixable: 0,
  },
  kategori: [],
})

const levelColor = level => {
  if (level === 'tinggi') return 'error'
  if (level === 'sedang') return 'warning'

  return 'info'
}

const levelLabel = level => {
  if (level === 'tinggi') return 'Tinggi'
  if (level === 'sedang') return 'Sedang'

  return 'Info'
}

const muatData = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if ($semester?.semester_id) params.set('semester_id', $semester.semester_id)
    data.value = await $api(`/audit-anomali?${params.toString()}`)
  } catch (e) {
    console.error(e)
    tampilNotif(e?.data?.text || 'Gagal memuat laporan Audit Anomali.')
  } finally {
    loading.value = false
  }
}

const unduhExcel = async () => {
  const semesterId = data.value.semester_id || $semester?.semester_id
  if (!$user?.sekolah_id || !semesterId) return
  try {
    await openSignedUrl('audit-anomali-excel', {
      sekolah_id: $user.sekolah_id,
      semester_id: semesterId,
    }, '_blank')
  } catch (e) {
    console.error(e)
    tampilNotif(e?.data?.message || 'Gagal membuka tautan unduhan Excel.')
  }
}

const konfirmasiFix = (kategori, ids = []) => {
  dialogFix.value = {
    show: true,
    kategori: kategori.kode,
    label: kategori.label,
    jumlah: ids.length || kategori.jumlah,
    ids,
  }
}

const jalankanFix = async () => {
  if (!dialogFix.value.kategori) return
  fixing.value = true
  try {
    const res = await $api('/audit-anomali/fix', {
      method: 'POST',
      body: {
        kategori: dialogFix.value.kategori,
        semester_id: data.value.semester_id || $semester?.semester_id,
        ids: dialogFix.value.ids,
      },
    })
    dialogFix.value.show = false
    tampilNotif(res?.text || 'Perbaikan selesai dijalankan.', 'success')
    await muatData()
  } catch (e) {
    console.error(e)
    tampilNotif(e?.data?.text || 'Gagal menjalankan auto-fix.')
  } finally {
    fixing.value = false
  }
}

onMounted(muatData)
</script>

<template>
  <div>
    <!-- Header -->
    <VCard class="mb-6">
      <VCardItem>
        <VCardTitle>Audit Anomali Nilai &amp; Mapel Lintas Semester</VCardTitle>
        <VCardSubtitle>
          Periksa kebersihan data nilai dan mapping mata pelajaran sebelum cetak rapor &amp; pengisian PDSS/SNBP.
        </VCardSubtitle>
        <template #append>
          <div class="d-flex flex-wrap gap-2">
            <VBtn color="primary" variant="tonal" prepend-icon="tabler-refresh" :loading="loading" @click="muatData">
              Pindai Ulang
            </VBtn>
            <VBtn color="success" prepend-icon="tabler-file-spreadsheet" :disabled="loading" @click="unduhExcel">
              Unduh Excel
            </VBtn>
          </div>
        </template>
      </VCardItem>
    </VCard>

    <!-- Ringkasan -->
    <VRow class="mb-6">
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">Total Temuan</div>
              <div class="text-h4 font-weight-bold mt-1">{{ data.ringkasan.total_anomali }}</div>
            </div>
            <VAvatar color="primary" variant="tonal" rounded size="42">
              <VIcon icon="tabler-report-search" size="24" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">Prioritas Tinggi</div>
              <div class="text-h4 font-weight-bold mt-1" :class="data.ringkasan.tinggi ? 'text-error' : 'text-success'">
                {{ data.ringkasan.tinggi }}
              </div>
            </div>
            <VAvatar :color="data.ringkasan.tinggi ? 'error' : 'success'" variant="tonal" rounded size="42">
              <VIcon icon="tabler-alert-octagon" size="24" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">Sedang</div>
              <div class="text-h4 font-weight-bold mt-1" :class="data.ringkasan.sedang ? 'text-warning' : ''">
                {{ data.ringkasan.sedang }}
              </div>
            </div>
            <VAvatar color="warning" variant="tonal" rounded size="42">
              <VIcon icon="tabler-alert-triangle" size="24" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">Bisa Auto-Fix</div>
              <div class="text-h4 font-weight-bold mt-1" :class="data.ringkasan.fixable ? 'text-info' : ''">
                {{ data.ringkasan.fixable }}
              </div>
            </div>
            <VAvatar color="info" variant="tonal" rounded size="42">
              <VIcon icon="tabler-tool" size="24" />
            </VAvatar>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VCard v-if="loading">
      <VCardText class="text-center py-10">
        <VProgressCircular :size="52" indeterminate color="primary" />
        <div class="text-body-2 mt-3">Memindai anomali data nilai dan mata pelajaran...</div>
      </VCardText>
    </VCard>

    <VExpansionPanels v-else multiple variant="accordion">
      <VExpansionPanel v-for="k in data.kategori" :key="k.kode">
        <VExpansionPanelTitle>
          <div class="d-flex flex-wrap align-center justify-space-between w-100 pe-4 gap-2">
            <div class="d-flex align-center gap-2">
              <VChip :color="k.jumlah > 0 ? levelColor(k.level) : 'success'" size="small" variant="tonal">
                {{ k.jumlah > 0 ? levelLabel(k.level) : 'Bersih' }}
              </VChip>
              <span class="font-weight-semibold">{{ k.label }}</span>
            </div>
            <div class="d-flex align-center gap-2">
              <VChip size="small" :color="k.jumlah > 0 ? levelColor(k.level) : 'secondary'" variant="tonal">
                {{ k.jumlah }} temuan
              </VChip>
              <VBtn
                v-if="k.fixable && k.jumlah > 0 && data.can_fix"
                size="x-small"
                color="error"
                variant="flat"
                prepend-icon="tabler-tool"
                @click.stop="konfirmasiFix(k)"
              >
                Auto-Fix Semua
              </VBtn>
            </div>
          </div>
        </VExpansionPanelTitle>

        <VExpansionPanelText>
          <div class="text-body-2 text-medium-emphasis mb-3">
            {{ k.deskripsi }}
          </div>

          <VAlert v-if="k.fixable && k.jumlah > 0 && !data.can_fix" type="info" variant="tonal" class="mb-3">
            Auto-Fix hanya dapat dijalankan oleh <strong>Administrator</strong>.
          </VAlert>

          <VTable v-if="k.items && k.items.length" density="compact" class="text-body-2">
            <thead>
              <tr>
                <th style="width: 90px;">Semester</th>
                <th style="width: 110px;">Rombel</th>
                <th>Subjek</th>
                <th>Keterangan</th>
                <th v-if="k.fixable && data.can_fix" class="text-center" style="width: 110px;">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in k.items" :key="item.id">
                <td>{{ item.semester_id }}</td>
                <td>{{ item.rombel }}</td>
                <td class="font-weight-medium">{{ item.subjek }}</td>
                <td>{{ item.keterangan }}</td>
                <td v-if="k.fixable && data.can_fix" class="text-center">
                  <VBtn size="x-small" color="error" variant="tonal" @click="konfirmasiFix(k, [item.id])">
                    Bersihkan
                  </VBtn>
                </td>
              </tr>
            </tbody>
          </VTable>

          <div v-else class="text-body-2 text-success py-2">
            Tidak ada anomali pada kategori ini.
          </div>
        </VExpansionPanelText>
      </VExpansionPanel>
    </VExpansionPanels>

    <!-- Dialog Konfirmasi Auto-Fix -->
    <VDialog v-model="dialogFix.show" max-width="480">
      <VCard>
        <VCardTitle class="pt-4">Konfirmasi Auto-Fix Aman</VCardTitle>
        <VCardText>
          Anda akan membersihkan <strong>{{ dialogFix.jumlah }} baris</strong> pada kategori
          <strong>{{ dialogFix.label }}</strong>.
          <div class="text-caption text-medium-emphasis mt-2">
            Tindakan dijalankan dalam transaksi database dan snapshot lengkap baris yang dihapus akan dicatat di log server.
          </div>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="tonal" color="secondary" :disabled="fixing" @click="dialogFix.show = false">Batal</VBtn>
          <VBtn color="error" :loading="fixing" @click="jalankanFix">Jalankan Auto-Fix</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VSnackbar v-model="snackbar.show" :color="snackbar.color" location="top end">
      {{ snackbar.text }}
    </VSnackbar>
  </div>
</template>
