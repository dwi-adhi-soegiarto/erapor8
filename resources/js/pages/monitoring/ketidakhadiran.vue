<script setup>
import KetidakhadiranPanel from '@/components/KetidakhadiranPanel.vue'

definePage({
  meta: {
    action: 'read',
    subject: 'Waka',
    title: 'Ketidakhadiran (Excel)',
  },
})
</script>

<template>
  <KetidakhadiranPanel />
</template>
