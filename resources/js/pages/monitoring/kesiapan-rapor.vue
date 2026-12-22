<script setup>
import KesiapanRaporPanel from '@/components/KesiapanRaporPanel.vue'

definePage({
  meta: {
    action: 'read',
    subject: 'Waka',
    title: 'Monitoring » Kesiapan Rapor',
  },
})
</script>

<template>
  <KesiapanRaporPanel />
</template>
