<script setup>
import AnalisisKetuntasanView from './monitoring/analisis-ketuntasan.vue'

definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Analisis Ketuntasan & Sebaran Nilai',
  },
})
</script>

<template>
  <AnalisisKetuntasanView />
</template>
