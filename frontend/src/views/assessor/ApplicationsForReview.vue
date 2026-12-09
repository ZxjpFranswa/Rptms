<template>
  <div class="p-4 sm:p-6 space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h2 class="text-xl font-bold text-gray-900 dark:text-white">Registration Queue</h2>
        <p class="text-sm text-gray-600 dark:text-gray-400 mt-0.5">
          {{ summary.pendingAssessorReview ?? 0 }} doc pre-review · {{ summary.underReview }} final packet review · {{ summary.onHold }} on hold · {{ summary.pendingIntake ?? 0 }} with clerk · {{ summary.returned }} returned<template v-if="summary.rejected > 0"> · {{ summary.rejected }} rejected</template>
        </p>
      </div>

      <!-- View Mode Tabs (Pending Review vs All Registrations) -->
      <div
        role="tablist"
        aria-label="Registration queue view"
        class="inline-flex rounded-xl bg-gray-200/70 dark:bg-gray-800 p-1 border border-gray-200 dark:border-gray-700 self-start sm:self-auto"
      >
        <button
          type="button"
          role="tab"
          :aria-selected="activeTab === 'pending'"
          :class="[
            'px-4 py-1.5 rounded-lg text-sm font-semibold transition',
            activeTab === 'pending'
              ? 'bg-white dark:bg-gray-700 text-primary-700 dark:text-primary-300 shadow-sm'
              : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white',
          ]"
          @click="switchTab('pending')"
        >
          Pending Review ({{ (summary.pendingAssessorReview ?? 0) + summary.underReview + summary.onHold }})
        </button>
        <button
          type="button"
          role="tab"
          :aria-selected="activeTab === 'all'"
          :class="[
            'px-4 py-1.5 rounded-lg text-sm font-semibold transition',
            activeTab === 'all'
              ? 'bg-white dark:bg-gray-700 text-primary-700 dark:text-primary-300 shadow-sm'
              : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white',
          ]"
          @click="switchTab('all')"
        >
          All Queue Filings ({{ queueTotal }})
        </button>
      </div>
    </div>

    <AssessorApplicationsTable
      :mode="activeTab"
      :initial-status="initialStatus"
      :per-page="15"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { usePropertyStore } from '@/stores/property'
import AssessorApplicationsTable from '@/components/tables/AssessorApplicationsTable.vue'

const route = useRoute()
const router = useRouter()
const propertyStore = usePropertyStore()

const activeTab = ref<'pending' | 'all'>(route.query.tab === 'all' ? 'all' : 'pending')
const initialStatus = computed(() => {
  const raw = typeof route.query.status === 'string' ? route.query.status : ''
  return raw === 'Active' ? '' : raw
})
const summary = computed(() => propertyStore.summary)
const queueTotal = computed(
  () => summary.value.queueTotal ?? Math.max(0, summary.value.total - summary.value.active),
)

watch(
  () => route.query.status,
  (status) => {
    if (status === 'Active') {
      void router.replace({ path: '/assessor/property-registry', query: { record_status: 'Active' } })
    }
  },
  { immediate: true },
)

watch(
  () => route.query.tab,
  (tab) => {
    activeTab.value = tab === 'all' ? 'all' : 'pending'
  },
)

const switchTab = (tab: 'pending' | 'all') => {
  activeTab.value = tab
  router.replace({
    path: '/assessor/applications',
    query: tab === 'all' ? { tab: 'all' } : {},
  })
}

onMounted(() => {
  void propertyStore.fetchSummary()
})
</script>
