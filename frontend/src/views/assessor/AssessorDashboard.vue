<template>
  <div class="p-4 sm:p-6 space-y-6">
    <!-- Stage 1 Taxpayer Document Pre-Review Alert Banner -->
    <div
      v-if="(summary.pendingAssessorReview ?? 0) > 0"
      class="p-4 rounded-xl bg-teal-50 dark:bg-teal-950/40 border border-teal-200 dark:border-teal-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
    >
      <div class="space-y-0.5">
        <p class="text-sm font-bold text-teal-950 dark:text-teal-200 flex items-center gap-2 flex-wrap">
          <span>
            {{ summary.pendingAssessorReview }} new taxpayer submission{{ summary.pendingAssessorReview === 1 ? '' : 's' }} awaiting Municipal Assessor document review
          </span>
          <span
            v-if="(summary.overduePendingAssessorReview ?? 0) > 0"
            class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-red-100 text-red-800 dark:bg-red-900/60 dark:text-red-200"
          >
            {{ summary.overduePendingAssessorReview }} Aging (&gt;3d)
          </span>
        </p>
        <p class="text-xs text-teal-800 dark:text-teal-300">
          Review submitted supporting documents to Approve for Assessment Clerk encoding, Return to the taxpayer for clearer scans, or Reject.
        </p>
      </div>
      <router-link
        :to="{ path: '/assessor/applications', query: { status: 'Pending_Assessor_Review' } }"
        class="px-3.5 py-2 rounded-lg text-xs font-semibold bg-teal-700 hover:bg-teal-800 text-white self-start sm:self-auto whitespace-nowrap transition"
      >
        Review Submitted Docs ({{ summary.pendingAssessorReview }})
      </router-link>
    </div>

    <!-- Accurate Server-Side KPI Cards (Asia/Manila daily totals) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
      <StatCard
        title="Doc Pre-Review"
        :value="summary.pendingAssessorReview ?? 0"
        subtitle="New taxpayer filings"
        icon="draft"
        color="blue"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="router.push({ path: '/assessor/applications', query: { status: 'Pending_Assessor_Review' } })"
      />
      <StatCard
        title="Final Packet Review"
        :value="summary.underReview"
        :subtitle="summary.onHold > 0 ? `${summary.onHold} placed on hold` : 'Clerk-encoded & appraised'"
        icon="clock"
        color="blue"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="router.push({ path: '/assessor/applications', query: { status: 'Under_Review' } })"
      />
      <StatCard
        title="Activated Today"
        :value="summary.activatedToday"
        subtitle="Approved (Manila time)"
        icon="check"
        color="green"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="router.push({ path: '/assessor/property-registry', query: { record_status: 'Active' } })"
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
        title="Active Properties"
        :value="summary.activeProperties || summary.active"
        :subtitle="`${queueTotal} in registration queue`"
        icon="check-circle"
        color="emerald"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="router.push({ path: '/assessor/property-registry', query: { record_status: 'Active' } })"
      />
    </div>

    <!-- Quick Navigation Strip & Barangay Distribution -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 space-y-3">
        <h2 class="text-base font-bold text-gray-900 dark:text-white">Assessor Workspace</h2>
        <p class="text-xs text-gray-500 dark:text-gray-400">
          Pre-review incoming taxpayer documents before Clerk encoding, and sign off on Clerk-encoded registration &amp; appraisal packets to issue official Tax Declarations.
        </p>
        <div class="space-y-2 pt-1">
          <router-link
            to="/assessor/applications"
            class="flex items-center justify-between p-3 rounded-xl bg-primary-700 hover:bg-primary-800 text-white text-sm font-semibold transition"
          >
            <span>Open Unified Review Queue ({{ (summary.pendingAssessorReview ?? 0) + summary.underReview + summary.onHold }})</span>
            <span aria-hidden="true">→</span>
          </router-link>
          <router-link
            :to="{ path: '/assessor/applications', query: { tab: 'all' } }"
            class="flex items-center justify-between p-3 rounded-xl border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 text-gray-900 dark:text-gray-100 text-sm font-medium transition"
          >
            <span>Browse Registration Queue ({{ queueTotal }})</span>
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
const queueTotal = computed(
  () => summary.value.queueTotal ?? Math.max(0, summary.value.total - summary.value.active),
)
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
