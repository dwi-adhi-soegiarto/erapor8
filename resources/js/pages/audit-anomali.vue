<script setup>
import AuditAnomaliPanel from '@/components/AuditAnomaliPanel.vue'

definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Audit Anomali',
  },
})
</script>

<template>
  <AuditAnomaliPanel />
</template>
