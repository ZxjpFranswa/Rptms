<template>
  <div class="p-4 sm:p-6 space-y-6">
    <!-- Assessor-Approved Online Declarations Ready for Clerk Encoding Alert Banner -->
    <div
      v-if="(summary.pendingIntake ?? 0) > 0"
      class="p-4 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
    >
      <div class="flex items-start gap-3">
        <ExclamationTriangleIcon class="w-5 h-5 text-indigo-600 dark:text-indigo-400 flex-shrink-0 mt-0.5" />
        <div>
          <p class="text-sm font-bold text-indigo-950 dark:text-indigo-200 flex items-center gap-2 flex-wrap">
            <span>
              {{ summary.pendingIntake }} Assessor-approved online declaration{{ summary.pendingIntake === 1 ? '' : 's' }} ready for Clerk encoding
            </span>
            <span
              v-if="(summary.readyForFastTrack ?? 0) > 0"
              class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-200"
            >
              ✓ {{ summary.readyForFastTrack }} Ready to Submit
            </span>
            <span
              v-if="(summary.overduePendingIntake ?? 0) > 0"
              class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-red-100 text-red-800 dark:bg-red-900/60 dark:text-red-200"
            >
              {{ summary.overduePendingIntake }} Aging (&gt;3d)
            </span>
          </p>
          <p class="text-xs text-indigo-800 dark:text-indigo-300 mt-0.5">
            Supporting documents were pre-approved by the Municipal Assessor. Open each filing in the Registration &amp; Appraisal Wizard to encode property details, assign the BLGF PIN, and compute valuation.
          </p>
        </div>
      </div>
      <router-link
        :to="{ path: '/clerk/registrations', query: { status: 'Pending_Intake' } }"
        class="px-3.5 py-2 rounded-lg text-xs font-semibold bg-indigo-700 hover:bg-indigo-800 text-white self-start sm:self-auto whitespace-nowrap transition"
      >
        Start Encoding ({{ summary.pendingIntake }})
      </router-link>
    </div>

    <!-- Returned Action Alert Banner (Clerk-targeted only) -->
    <div
      v-if="clerkReturnedCount > 0"
      class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
    >
      <div class="flex items-start gap-3">
        <ExclamationTriangleIcon class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" />
        <div>
          <p class="text-sm font-bold text-amber-950 dark:text-amber-200 flex items-center gap-2 flex-wrap">
            <span>{{ clerkReturnedCount }} returned registration{{ clerkReturnedCount === 1 ? '' : 's' }} require clerk correction</span>
            <span
              v-if="(summary.overdueReturned ?? 0) > 0"
              class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-red-100 text-red-800 dark:bg-red-900/60 dark:text-red-200"
            >
              {{ summary.overdueReturned }} Aging (&gt;5d)
            </span>
          </p>
          <p class="text-xs text-amber-800 dark:text-amber-300 mt-0.5">
            Review Assessor remarks, update encoded details or appraisal, and resubmit with a correction note.
          </p>
        </div>
      </div>
      <router-link
        :to="{ path: '/clerk/registrations', query: { status: 'Returned' } }"
        class="px-3.5 py-2 rounded-lg text-xs font-semibold bg-amber-600 hover:bg-amber-700 text-white self-start sm:self-auto whitespace-nowrap transition"
      >
        View Returned ({{ clerkReturnedCount }})
      </router-link>
    </div>

    <!-- Server-Side KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
      <StatCard
        title="Drafts"
        :value="summary.draft"
        subtitle="In progress"
        icon="draft"
        color="gray"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="goToQueue('Draft')"
      />
      <StatCard
        title="Under Review"
        :value="summary.underReview"
        :subtitle="summary.onHold > 0 ? `${summary.onHold} on hold` : 'At Municipal Assessor'"
        icon="clock"
        color="blue"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="goToQueue('Under_Review')"
      />
      <StatCard
        title="Returned"
        :value="clerkReturnedCount"
        subtitle="Needs clerk correction"
        icon="alert"
        color="yellow"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="goToQueue('Returned')"
      />
      <StatCard
        title="Active Properties"
        :value="summary.activeProperties || summary.active"
        :subtitle="`${summary.activatedToday} activated today`"
        icon="check"
        color="emerald"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="router.push({ path: '/clerk/property-registry', query: { record_status: 'Active' } })"
      />
      <StatCard
        title="Rejected"
        :value="summary.rejected"
        subtitle="Closed filings"
        icon="x"
        color="red"
        clickable
        :loading="propertyStore.summaryLoading"
        @click="goToQueue('Rejected')"
      />
    </div>

    <!-- Quick Actions & Top Barangays Summary -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 space-y-4">
        <div>
          <h2 class="text-base font-bold text-gray-900 dark:text-white">Quick Actions</h2>
          <p class="text-xs text-gray-500 dark:text-gray-400">Common daily Assessment Clerk operations</p>
        </div>
        <div class="space-y-2.5">
          <router-link
            to="/clerk/new-registration"
            class="flex items-center justify-between p-3 rounded-xl bg-primary-700 hover:bg-primary-800 text-white transition"
          >
            <span class="text-sm font-semibold">+ New Registration &amp; Appraisal</span>
            <span aria-hidden="true">→</span>
          </router-link>
          <router-link
            to="/clerk/registrations"
            class="flex items-center justify-between p-3 rounded-xl border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 text-gray-900 dark:text-gray-100 transition"
          >
            <span class="text-sm font-medium">Browse Registration Queue ({{ queueTotal }})</span>
            <span class="text-gray-400" aria-hidden="true">→</span>
          </router-link>
          <router-link
            to="/clerk/property-registry"
            class="flex items-center justify-between p-3 rounded-xl border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 text-gray-900 dark:text-gray-100 transition"
          >
            <span class="text-sm font-medium">Official Property Registry ({{ summary.activeProperties || summary.active }})</span>
            <span class="text-gray-400" aria-hidden="true">→</span>
          </router-link>
          <router-link
            to="/clerk/account-verifications"
            class="flex items-center justify-between p-3 rounded-xl border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 text-gray-900 dark:text-gray-100 transition"
          >
            <span class="text-sm font-medium flex items-center gap-2">
              <span>Verify Taxpayer Accounts</span>
              <span
                v-if="pendingVerifications > 0"
                class="px-2 py-0.5 rounded-full text-xs font-bold bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-200"
              >
                {{ pendingVerifications }}
              </span>
            </span>
            <span class="text-gray-400" aria-hidden="true">→</span>
          </router-link>
          <router-link
            to="/clerk/assessments"
            class="flex items-center justify-between p-3 rounded-xl border border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 text-gray-900 dark:text-gray-100 transition"
          >
            <span class="text-sm font-medium">Proceed to Appraisals &amp; Assessments</span>
            <span class="text-gray-400" aria-hidden="true">→</span>
          </router-link>
        </div>
      </div>

      <div class="lg:col-span-2 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 space-y-4">
        <div class="flex items-center justify-between gap-2">
          <div>
            <h2 class="text-base font-bold text-gray-900 dark:text-white">Registrations by Barangay</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400">
              Top barangays across all {{ summary.total }} registered &amp; in-progress filings
            </p>
          </div>
          <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-primary-50 dark:bg-primary-900/40 text-primary-700 dark:text-primary-300">
            {{ summary.submittedToday }} filed today
          </span>
        </div>

        <div v-if="summary.byBarangay.length === 0" class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
          No barangay distribution data yet.
        </div>
        <div v-else class="space-y-2.5">
          <div
            v-for="item in summary.byBarangay.slice(0, 5)"
            :key="item.barangay"
            class="space-y-1"
          >
            <div class="flex items-center justify-between text-xs">
              <span class="font-medium text-gray-800 dark:text-gray-200">{{ item.barangay }}</span>
              <span class="font-semibold text-gray-600 dark:text-gray-400 tabular-nums">{{ item.count }}</span>
            </div>
            <div class="w-full h-2 rounded-full bg-gray-100 dark:bg-gray-700 overflow-hidden">
              <div
                class="h-full rounded-full bg-primary-600 dark:bg-primary-500 transition-all"
                :style="{ width: `${Math.max(6, Math.round((item.count / maxBarangayCount) * 100))}%` }"
              />
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Priority Worklist (Distinct from full RegistrationQueueView) -->
    <ClerkPropertiesTable
      title="Priority Worklist (Assessor-Approved Encoding, Drafts & Returned)"
      subtitle="Assessor-approved online declarations ready for Clerk encoding & appraisal, counter drafts, and Clerk-targeted returned packets"
      clerk-actionable
      lock-status
      :per-page="10"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ExclamationTriangleIcon } from '@heroicons/vue/24/outline'
import { usePropertyStore } from '@/stores/property'
import { fetchVerificationSummaryApi } from '@/services/taxpayerVerificationApi'
import StatCard from '@/components/dashboard/StatCard.vue'
import ClerkPropertiesTable from '@/components/tables/ClerkPropertiesTable.vue'

const router = useRouter()
const propertyStore = usePropertyStore()
const pendingVerifications = ref(0)

const summary = computed(() => propertyStore.summary)
const queueTotal = computed(() => summary.value.queueTotal ?? Math.max(0, summary.value.total - summary.value.active))
const clerkReturnedCount = computed(() => summary.value.returnedToClerk ?? summary.value.returned)
const maxBarangayCount = computed(() =>
  Math.max(1, ...summary.value.byBarangay.map((b) => b.count)),
)

const goToQueue = (status: string) => {
  router.push({ path: '/clerk/registrations', query: { status } })
}

onMounted(async () => {
  try {
    await propertyStore.fetchSummary()
  } catch {
    // summary stays safe at zero defaults
  }
  try {
    const vSummary = await fetchVerificationSummaryApi()
    pendingVerifications.value = vSummary.pending
  } catch {
    // non-fatal
  }
})
</script>
