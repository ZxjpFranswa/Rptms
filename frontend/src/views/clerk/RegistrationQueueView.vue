<template>
  <div class="p-4 sm:p-6">
    <ClerkPropertiesTable
      title="All Property Registrations"
      subtitle="Complete searchable, server-paginated registry of property registration filings"
      :initial-status="initialStatus"
      :per-page="15"
    />
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import ClerkPropertiesTable from '@/components/tables/ClerkPropertiesTable.vue'

const route = useRoute()
const initialStatus = computed(() => (typeof route.query.status === 'string' ? route.query.status : ''))
</script>
