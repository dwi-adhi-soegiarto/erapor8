<script setup>
import SimulasiEligiblePanel from '@/components/SimulasiEligiblePanel.vue'

definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Simulasi Eligible',
  },
})
</script>

<template>
  <SimulasiEligiblePanel />
</template>
