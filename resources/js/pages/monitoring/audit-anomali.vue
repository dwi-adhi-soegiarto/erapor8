<script setup>
import AuditAnomaliPanel from '@/components/AuditAnomaliPanel.vue'

definePage({
  meta: {
    action: 'read',
    subject: 'Waka',
    title: 'Monitoring » Audit Anomali',
  },
})
</script>

<template>
  <AuditAnomaliPanel />
</template>
