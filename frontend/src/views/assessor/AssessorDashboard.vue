<template>
  <div class="p-4 sm:p-6 space-y-6">
    <!-- Accurate Server-Side KPI Cards (Asia/Manila daily totals) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
      <StatCard
        title="Pending Review"
        :value="summary.underReview"
        :subtitle="summary.onHold > 0 ? `${summary.onHold} placed on hold` : 'Awaiting your decision'"
        icon="clock"
        color="blue"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="router.push('/assessor/applications')"
      />
      <StatCard
        title="Activated Today"
        :value="summary.activatedToday"
        subtitle="Approved (Manila time)"
        icon="check"
        color="green"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="router.push({ path: '/assessor/applications', query: { tab: 'all', status: 'Active' } })"
      />
      <StatCard
        title="Returned Today"
        :value="summary.returnedToday"
        :subtitle="`${summary.returned} total returned`"
        icon="alert"
        color="yellow"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="router.push({ path: '/assessor/applications', query: { tab: 'all', status: 'Returned' } })"
      />
      <StatCard
        title="Rejected Today"
        :value="summary.rejectedToday"
        :subtitle="`${summary.rejected} total rejected`"
        icon="x"
        color="red"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="router.push({ path: '/assessor/applications', query: { tab: 'all', status: 'Rejected' } })"
      />
      <StatCard
        title="Active Properties"
        :value="summary.active"
        :subtitle="`${summary.total} total filings`"
        icon="check-circle"
        color="emerald"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="router.push({ path: '/assessor/applications', query: { tab: 'all', status: 'Active' } })"
      />
    </div>

    <!-- Quick Navigation Strip & Barangay Distribution -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 space-y-3">
        <h2 class="text-base font-bold text-gray-900 dark:text-white">Assessor Workspace</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400">
          Review Clerk-verified registration &amp; appraisal packets and issue official Tax Declarations in one step.
        </p>
        <div class="space-y-2 pt-1">
          <router-link
            to="/assessor/applications"
            class="flex items-center justify-between p-3 rounded-xl bg-primary-700 hover:bg-primary-800 text-white text-sm font-semibold transition"
          >
            <span>Open Unified Review Queue ({{ summary.underReview }})</span>
            <span aria-hidden="true">→</span>
          </router-link>
          <router-link
            :to="{ path: '/assessor/applications', query: { tab: 'all' } }"
            class="flex items-center justify-between p-3 rounded-xl border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 text-gray-900 dark:text-gray-100 text-sm font-medium transition"
          >
            <span>Browse All Registrations ({{ summary.total }})</span>
            <span class="text-gray-400" aria-hidden="true">→</span>
          </router-link>
          <router-link
            to="/assessor/property-registry"
            class="flex items-center justify-between p-3 rounded-xl border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 text-gray-900 dark:text-gray-100 text-sm font-medium transition"
          >
            <span>Official Property Registry ({{ summary.activeProperties || summary.active }})</span>
            <span class="text-gray-400" aria-hidden="true">→</span>
          </router-link>
          <router-link
            to="/assessor/assessments"
            class="flex items-center justify-between p-3 rounded-xl border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 text-gray-900 dark:text-gray-100 text-sm font-medium transition"
          >
            <span>Go to Assessment Reviews</span>
            <span class="text-gray-400" aria-hidden="true">→</span>
          </router-link>
        </div>
      </div>

      <div class="lg:col-span-2 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 space-y-3">
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-base font-bold text-gray-900 dark:text-white">Registrations by Barangay</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400">Distribution across Magarao barangays</p>
          </div>
          <span class="text-xs font-medium text-gray-500 dark:text-gray-400">
            {{ summary.timezone }}
          </span>
        </div>

        <div v-if="summary.byBarangay.length === 0" class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
          No barangay statistics available yet.
        </div>
        <div v-else class="space-y-2.5">
          <div v-for="item in summary.byBarangay.slice(0, 5)" :key="item.barangay" class="space-y-1">
            <div class="flex justify-between text-xs">
              <span class="font-medium text-gray-800 dark:text-gray-200">{{ item.barangay }}</span>
              <span class="font-semibold text-gray-600 dark:text-gray-400 tabular-nums">{{ item.count }}</span>
            </div>
            <div class="w-full h-2 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
              <div
                class="h-full rounded-full bg-primary-600 dark:bg-primary-500"
                :style="{ width: `${Math.max(6, Math.round((item.count / maxBarangayCount) * 100))}%` }"
              />
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Pending Review Queue Preview -->
    <AssessorApplicationsTable mode="pending" :per-page="10" />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { usePropertyStore } from '@/stores/property'
import StatCard from '@/components/dashboard/StatCard.vue'
import AssessorApplicationsTable from '@/components/tables/AssessorApplicationsTable.vue'

const router = useRouter()
const propertyStore = usePropertyStore()

const summary = computed(() => propertyStore.summary)
const maxBarangayCount = computed(() =>
  Math.max(1, ...summary.value.byBarangay.map((b) => b.count)),
)

onMounted(async () => {
  try {
    await propertyStore.fetchSummary()
  } catch {
    // summary defaults safely
  }
})
</script>
