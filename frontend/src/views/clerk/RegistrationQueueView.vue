<template>
  <div class="p-4 sm:p-6">
    <ClerkPropertiesTable
      title="Registration Queue"
      subtitle="In-progress, returned, and rejected filings. Approved active properties are shown exclusively in the Official Property Registry."
      :initial-status="initialStatus"
      :per-page="15"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import ClerkPropertiesTable from '@/components/tables/ClerkPropertiesTable.vue'

const route = useRoute()
const router = useRouter()

watch(
  () => route.query.status,
  (status) => {
    if (status === 'Active') {
      void router.replace({ path: '/clerk/property-registry', query: { record_status: 'Active' } })
    }
  },
  { immediate: true },
)

const initialStatus = computed(() => {
  const raw = typeof route.query.status === 'string' ? route.query.status : ''
  return raw === 'Active' ? '' : raw
})
</script>
