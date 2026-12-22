<script setup>
import PusatEkskulPanel from '@/components/PusatEkskulPanel.vue'

definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Pusat Nilai Ekskul',
  },
})
</script>

<template>
  <PusatEkskulPanel :can-edit="true" />
</template>
