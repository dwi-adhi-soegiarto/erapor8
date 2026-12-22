<script setup>
import SimulasiEligiblePanel from '@/components/SimulasiEligiblePanel.vue'

definePage({
  meta: {
    action: 'read',
    subject: 'Waka',
    title: 'Monitoring » Simulasi Eligible',
  },
})
</script>

<template>
  <SimulasiEligiblePanel />
</template>
