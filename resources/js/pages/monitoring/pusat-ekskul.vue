<script setup>
import PusatEkskulPanel from '@/components/PusatEkskulPanel.vue'

definePage({
  meta: {
    action: 'read',
    subject: 'Waka',
    title: 'Pusat Nilai Ekskul',
  },
})
</script>

<template>
  <PusatEkskulPanel :can-edit="false" />
</template>
