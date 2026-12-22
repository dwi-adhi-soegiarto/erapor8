<script setup>
import KesiapanRaporPanel from '@/components/KesiapanRaporPanel.vue'

definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Kesiapan Rapor',
  },
})
</script>

<template>
  <KesiapanRaporPanel />
</template>
