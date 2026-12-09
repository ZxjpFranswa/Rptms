<template>
  <div class="p-4 sm:p-6 max-w-6xl mx-auto space-y-6">
    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-primary-800 to-primary-900 rounded-2xl shadow-md p-5 sm:p-6 text-white flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div class="space-y-1">
        <span class="inline-block px-2.5 py-0.5 bg-white/15 text-primary-100 text-xs font-semibold rounded-full uppercase tracking-wide">
          Online Document Submission &amp; Tracking
        </span>
        <h1 class="text-2xl sm:text-3xl font-bold tracking-tight">
          My Declarations &amp; Documents
        </h1>
        <p class="text-xs sm:text-sm text-primary-100">
          Submit new property declarations, upload required supporting documents, and track office review progress.
        </p>
      </div>

      <router-link
        to="/taxpayer/declarations/new"
        class="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-white text-primary-900 hover:bg-primary-50 font-semibold text-sm rounded-xl shadow-sm transition self-start sm:self-center whitespace-nowrap"
      >
        <PlusIcon class="w-4 h-4" />
        <span>New Property Declaration</span>
      </router-link>
    </div>

    <!-- Action Required Alert Banner (Returned items) -->
    <div
      v-if="summary.returned > 0"
      role="alert"
      class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
    >
      <div class="flex items-start gap-3">
        <ExclamationTriangleIcon class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5" />
        <div>
          <p class="text-sm font-bold text-amber-950 dark:text-amber-200">
            {{ summary.returned }} submission{{ summary.returned === 1 ? '' : 's' }} need{{ summary.returned === 1 ? 's' : '' }} your attention
          </p>
          <p class="text-xs text-amber-800 dark:text-amber-300 mt-0.5">
            The Assessor's Office requested corrections or clearer replacement documents. Review the remarks and resubmit online.
          </p>
        </div>
      </div>
      <button
        type="button"
        class="px-3.5 py-2 rounded-lg text-xs font-semibold bg-amber-600 hover:bg-amber-700 text-white self-start sm:self-auto whitespace-nowrap transition"
        @click="setFilter('action')"
      >
        View Action Required ({{ summary.actionRequired }})
      </button>
    </div>

    <!-- Status Summary Filter Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <button
        type="button"
        class="text-left p-4 rounded-xl border transition shadow-sm"
        :class="
          activeFilter === 'action'
            ? 'bg-amber-50 dark:bg-amber-950/30 border-amber-400 ring-2 ring-amber-200 dark:ring-amber-900/50'
            : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 hover:border-amber-300'
        "
        @click="setFilter(activeFilter === 'action' ? 'all' : 'action')"
      >
        <div class="flex items-center justify-between">
          <span class="text-xs font-bold uppercase tracking-wider text-amber-800 dark:text-amber-300">
            Action Required
          </span>
          <span class="text-2xl font-extrabold text-gray-900 dark:text-white">{{ summary.actionRequired }}</span>
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
          {{ summary.draft }} Draft · {{ summary.returned }} Returned for Correction
        </p>
      </button>

      <button
        type="button"
        class="text-left p-4 rounded-xl border transition shadow-sm"
        :class="
          activeFilter === 'review'
            ? 'bg-blue-50 dark:bg-blue-950/30 border-blue-400 ring-2 ring-blue-200 dark:ring-blue-900/50'
            : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 hover:border-blue-300'
        "
        @click="setFilter(activeFilter === 'review' ? 'all' : 'review')"
      >
        <div class="flex items-center justify-between">
          <span class="text-xs font-bold uppercase tracking-wider text-blue-800 dark:text-blue-300">
            Awaiting Office Review
          </span>
          <span class="text-2xl font-extrabold text-gray-900 dark:text-white">{{ summary.awaitingReview }}</span>
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
          {{ summary.pendingAssessorReview ?? 0 }} Assessor Doc Review · {{ summary.pendingIntake }} Clerk Encoding · {{ summary.underReview + summary.onHold }} Final Review
        </p>
      </button>

      <button
        type="button"
        class="text-left p-4 rounded-xl border transition shadow-sm"
        :class="
          activeFilter === 'completed'
            ? 'bg-emerald-50 dark:bg-emerald-950/30 border-emerald-400 ring-2 ring-emerald-200 dark:ring-emerald-900/50'
            : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 hover:border-emerald-300'
        "
        @click="setFilter(activeFilter === 'completed' ? 'all' : 'completed')"
      >
        <div class="flex items-center justify-between">
          <span class="text-xs font-bold uppercase tracking-wider text-emerald-800 dark:text-emerald-300">
            Completed
          </span>
          <span class="text-2xl font-extrabold text-gray-900 dark:text-white">{{ summary.completed }}</span>
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
          {{ summary.active }} Approved · {{ summary.rejected }} Closed / Rejected
        </p>
      </button>
    </div>

    <!-- Search & Filter Bar -->
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div class="flex items-center gap-1.5 flex-wrap">
        <button
          v-for="tab in filterButtons"
          :key="tab.key"
          type="button"
          class="px-3 py-1.5 rounded-lg text-xs font-semibold transition"
          :class="
            activeFilter === tab.key
              ? 'bg-primary-800 text-white'
              : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'
          "
          @click="setFilter(tab.key)"
        >
          {{ tab.label }}
        </button>
      </div>

      <div class="relative w-full sm:w-72">
        <MagnifyingGlassIcon class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
        <input
          v-model="searchQuery"
          type="search"
          placeholder="Search Ref No., Barangay, Title No..."
          class="w-full pl-9 pr-3 py-1.5 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
        />
      </div>
    </div>

    <!-- Error State -->
    <div
      v-if="loadError"
      role="alert"
      class="p-4 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 flex items-center justify-between gap-3 text-sm text-red-800 dark:text-red-200"
    >
      <span>{{ loadError }}</span>
      <button type="button" class="text-xs font-semibold underline" @click="loadDeclarations(currentPage)">
        Retry
      </button>
    </div>

    <!-- Loading Skeleton -->
    <div v-if="loading" class="space-y-3">
      <div
        v-for="n in 3"
        :key="n"
        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 animate-pulse space-y-3"
      >
        <div class="h-5 w-48 bg-gray-200 dark:bg-gray-700 rounded" />
        <div class="h-4 w-2/3 bg-gray-100 dark:bg-gray-700/60 rounded" />
      </div>
    </div>

    <!-- Empty State -->
    <div
      v-else-if="declarations.length === 0"
      class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-10 text-center space-y-3"
    >
      <FolderOpenIcon class="w-12 h-12 mx-auto text-gray-300 dark:text-gray-600" />
      <h2 class="text-base font-bold text-gray-900 dark:text-white">
        {{ activeFilter === 'all' && !searchQuery.trim() ? 'No Property Declarations Yet' : 'No Matching Declarations' }}
      </h2>
      <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 max-w-md mx-auto">
        {{
          activeFilter === 'all' && !searchQuery.trim()
            ? 'Start an online property declaration to upload your title, survey plan, or building documents directly to the Municipal Assessor’s Office.'
            : 'Try clearing your filter or search terms to see all of your submissions.'
        }}
      </p>
      <div class="pt-2">
        <router-link
          v-if="activeFilter === 'all' && !searchQuery.trim()"
          to="/taxpayer/declarations/new"
          class="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-primary-800 hover:bg-primary-900 rounded-lg transition"
        >
          <PlusIcon class="w-4 h-4" />
          <span>Start New Declaration</span>
        </router-link>
        <button
          v-else
          type="button"
          class="px-4 py-2 text-sm font-semibold text-primary-800 dark:text-primary-300 bg-primary-50 dark:bg-primary-900/40 rounded-lg"
          @click="resetFilters"
        >
          Show All Declarations
        </button>
      </div>
    </div>

    <!-- Declarations List -->
    <div v-else class="space-y-3.5">
      <article
        v-for="app in declarations"
        :key="app.id"
        class="bg-white dark:bg-gray-800 rounded-xl border shadow-sm p-5 space-y-3.5 transition hover:shadow-md"
        :class="
          app.status === 'Returned' && app.returnTarget !== 'clerk'
            ? 'border-amber-300 dark:border-amber-700'
            : 'border-gray-200 dark:border-gray-700'
        "
      >
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
          <div class="space-y-1 min-w-0">
            <div class="flex items-center gap-2 flex-wrap">
              <span class="font-mono font-bold text-sm sm:text-base text-primary-900 dark:text-white">
                {{ app.intakeRef }}
              </span>
              <StatusBadge :status="app.status" :label="friendlyStatusLabel(app.status, app.returnTarget)" />
              <span
                v-if="app.status === 'Draft' || (app.status === 'Returned' && app.returnTarget !== 'clerk')"
                class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-900 dark:bg-amber-900/50 dark:text-amber-200"
              >
                Action Required
              </span>
              <span
                v-else-if="app.status === 'Pending_Assessor_Review' || app.status === 'Pending_Intake' || app.status === 'Under_Review' || app.status === 'On_Hold' || (app.status === 'Returned' && app.returnTarget === 'clerk')"
                class="px-2 py-0.5 rounded-full text-[11px] font-medium bg-blue-50 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200"
              >
                In Office Processing
              </span>
            </div>

            <p class="text-sm font-semibold text-gray-900 dark:text-white">
              {{ app.property?.titleType || 'Land' }}
              <span v-if="app.property?.titleNumber" class="font-mono text-gray-600 dark:text-gray-300">
                ({{ app.property.titleNumber }})
              </span>
              · {{ app.property?.propertyKind || 'Land' }}
              · {{ app.propertyType || 'Pending Classification' }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400">
              <span>Brgy. {{ app.barangay || 'Not set' }}, Magarao</span>
              <template v-if="app.property?.totalArea && Number(app.property.totalArea) > 0">
                <span> · {{ formatAreaDisplay(app.property.totalArea, app.property.areaUnit) }}</span>
              </template>
              <template v-if="app.taxpayerSubmittedAt || app.submissionDate">
                <span> · {{ app.status === 'Draft' ? 'Created' : 'Submitted' }} {{ formatDate(app.taxpayerSubmittedAt || app.submissionDate) }}</span>
              </template>
            </p>
          </div>

          <!-- Document Progress Pill -->
          <div class="flex flex-col sm:items-end gap-1 flex-shrink-0">
            <span class="text-xs font-semibold text-gray-700 dark:text-gray-300">
              Documents: {{ docStatsFor(app).requiredSatisfied }}/{{ docStatsFor(app).totalRequired }} Required
            </span>
            <span
              v-if="docStatsFor(app).returnedCount > 0"
              class="text-xs font-semibold text-red-700 dark:text-red-400"
            >
              {{ docStatsFor(app).returnedCount }} document(s) flagged for replacement
            </span>
            <span
              v-else-if="app.propertyRecord?.pin"
              class="text-xs font-mono font-semibold text-emerald-700 dark:text-emerald-400"
            >
              PIN: {{ app.propertyRecord.pin }}
            </span>
          </div>
        </div>

        <!-- Latest Remarks Callout -->
        <div
          v-if="app.remarks && ((app.status === 'Returned' && app.returnTarget !== 'clerk') || app.status === 'Rejected' || app.status === 'On_Hold')"
          class="p-3 rounded-lg text-xs border"
          :class="
            app.status === 'Returned'
              ? 'bg-amber-50 dark:bg-amber-950/40 border-amber-200 dark:border-amber-800 text-amber-950 dark:text-amber-200'
              : app.status === 'Rejected'
                ? 'bg-red-50 dark:bg-red-950/40 border-red-200 dark:border-red-800 text-red-900 dark:text-red-200'
                : 'bg-purple-50 dark:bg-purple-950/40 border-purple-200 dark:border-purple-800 text-purple-900 dark:text-purple-200'
          "
        >
          <span class="font-bold">Office Remarks:</span> {{ app.remarks }}
        </div>

        <!-- Action Buttons -->
        <div class="flex items-center justify-between gap-2 flex-wrap pt-2 border-t border-gray-100 dark:border-gray-700">
          <span class="text-[11px] text-gray-500 dark:text-gray-400">
            Last activity: {{ app.lastAction || app.status }}
          </span>

          <div class="flex items-center gap-2 flex-wrap">
            <router-link
              v-if="app.status === 'Draft'"
              :to="{ path: '/taxpayer/declarations/new', query: { edit: app.id } }"
              class="px-3.5 py-1.5 text-xs font-semibold text-white bg-primary-800 hover:bg-primary-900 rounded-lg transition"
            >
              Continue Draft &amp; Upload Docs
            </router-link>

            <router-link
              v-if="app.status === 'Returned' && app.returnTarget !== 'clerk'"
              :to="{ path: '/taxpayer/declarations/new', query: { edit: app.id, step: '3' } }"
              class="px-3.5 py-1.5 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-lg transition"
            >
              Fix &amp; Replace Documents
            </router-link>

            <router-link
              :to="{ name: 'TaxpayerDeclarationDetail', params: { id: app.id } }"
              class="px-3.5 py-1.5 text-xs font-semibold text-primary-800 dark:text-primary-300 border border-primary-200 dark:border-primary-800 hover:bg-primary-50 dark:hover:bg-primary-900/30 rounded-lg transition"
            >
              {{ app.status === 'Draft' ? 'View Summary' : 'Track Status' }}
            </router-link>

            <button
              v-if="app.status === 'Draft' && app.submissionChannel === 'taxpayer_portal'"
              type="button"
              class="px-3 py-1.5 text-xs font-medium text-red-700 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/30 rounded-lg transition"
              @click="discardTarget = app"
            >
              Discard
            </button>
          </div>
        </div>
      </article>

      <!-- Pagination -->
      <div
        v-if="meta.lastPage > 1"
        class="flex items-center justify-between pt-2 text-xs text-gray-600 dark:text-gray-400"
      >
        <span>Page {{ meta.currentPage }} of {{ meta.lastPage }} ({{ meta.total }} total)</span>
        <div class="flex gap-2">
          <button
            type="button"
            :disabled="meta.currentPage <= 1"
            class="px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 disabled:opacity-40"
            @click="loadDeclarations(meta.currentPage - 1)"
          >
            Previous
          </button>
          <button
            type="button"
            :disabled="meta.currentPage >= meta.lastPage"
            class="px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 disabled:opacity-40"
            @click="loadDeclarations(meta.currentPage + 1)"
          >
            Next
          </button>
        </div>
      </div>
    </div>

    <ConfirmDialog
      :open="!!discardTarget"
      title="Discard Draft Declaration?"
      :message="`Are you sure you want to permanently discard draft ${discardTarget?.intakeRef || ''}?`"
      confirm-label="Discard Draft"
      confirm-variant="danger"
      :loading="discarding"
      @confirm="confirmDiscard"
      @cancel="discardTarget = null"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, watch, onMounted } from 'vue'
import {
  ExclamationTriangleIcon,
  FolderOpenIcon,
  MagnifyingGlassIcon,
  PlusIcon,
} from '@heroicons/vue/24/outline'
import type { PaginationMeta, PropertyApplication } from '@/stores/property'
import {
  discardMyDeclarationDraftApi,
  fetchMyDeclarationsApi,
  type TaxpayerDeclarationSummary,
} from '@/services/taxpayerDeclarationsApi'
import { formatAreaDisplay } from '@/constants/documents'
import { computeDocumentSummary } from '@/utils/documents'
import { parseApiError } from '@/services/apiError'
import { useToast } from '@/composables/useToast'
import StatusBadge from '@/components/common/StatusBadge.vue'
import ConfirmDialog from '@/components/clerk/ConfirmDialog.vue'

const toast = useToast()

type FilterMode = 'all' | 'action' | 'review' | 'completed'

const activeFilter = ref<FilterMode>('all')
const searchQuery = ref('')
const currentPage = ref(1)
const loading = ref(true)
const loadError = ref('')
const declarations = ref<PropertyApplication[]>([])
const discardTarget = ref<PropertyApplication | null>(null)
const discarding = ref(false)

const meta = ref<PaginationMeta>({
  currentPage: 1,
  lastPage: 1,
  perPage: 15,
  total: 0,
})

const summary = ref<TaxpayerDeclarationSummary>({
  total: 0,
  actionRequired: 0,
  awaitingReview: 0,
  completed: 0,
  draft: 0,
  returned: 0,
  pendingAssessorReview: 0,
  pendingIntake: 0,
  underReview: 0,
  onHold: 0,
  active: 0,
  rejected: 0,
})

const filterButtons: { key: FilterMode; label: string }[] = [
  { key: 'all', label: 'All' },
  { key: 'action', label: 'Action Required' },
  { key: 'review', label: 'Awaiting Review' },
  { key: 'completed', label: 'Completed' },
]

const loadDeclarations = async (page = 1) => {
  loading.value = true
  loadError.value = ''
  currentPage.value = page
  try {
    const res = await fetchMyDeclarationsApi({
      page,
      per_page: 15,
      bucket: activeFilter.value === 'all' ? undefined : activeFilter.value,
      search: searchQuery.value.trim() || undefined,
    })
    declarations.value = res.data
    meta.value = res.meta
    summary.value = res.summary
  } catch (e) {
    loadError.value = parseApiError(e).message || 'Unable to load your property declarations.'
  } finally {
    loading.value = false
  }
}

const setFilter = (mode: FilterMode) => {
  activeFilter.value = mode
  void loadDeclarations(1)
}

const resetFilters = () => {
  activeFilter.value = 'all'
  searchQuery.value = ''
  void loadDeclarations(1)
}

let searchTimer: ReturnType<typeof setTimeout> | null = null
watch(searchQuery, () => {
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(() => void loadDeclarations(1), 350)
})

const confirmDiscard = async () => {
  if (!discardTarget.value) return
  discarding.value = true
  try {
    const refNo = discardTarget.value.intakeRef
    await discardMyDeclarationDraftApi(discardTarget.value.id)
    discardTarget.value = null
    toast.success(`Draft ${refNo} discarded.`)
    await loadDeclarations(currentPage.value)
  } catch (e) {
    toast.error(parseApiError(e).message, 'Could not discard draft')
  } finally {
    discarding.value = false
  }
}

const docStatsFor = (app: PropertyApplication) =>
  computeDocumentSummary(app.documents ?? [], {
    titleType: app.property?.titleType,
    propertyKind: app.property?.propertyKind ?? 'Land',
    taxExempt: !!app.taxExempt,
    isOwnerDeclarant: app.isOwnerDeclarant ?? true,
    checklistVersion: app.checklistVersion ?? 2,
    requiredOverride: app.requiredDocuments,
  })

const friendlyStatusLabel = (status: string, returnTarget?: string | null): string => {
  switch (status) {
    case 'Pending_Assessor_Review':
      return 'Under Assessor Document Review'
    case 'Pending_Intake':
      return 'Documents Approved — For Clerk Encoding'
    case 'Under_Review':
      return 'Final Assessor Review'
    case 'On_Hold':
      return 'On Hold (Verification)'
    case 'Returned':
      return returnTarget === 'clerk' ? 'Office Updating Encoded Details' : 'Returned for Correction'
    case 'Active':
      return 'Approved & Active'
    default:
      return status.replace(/_/g, ' ')
  }
}

const formatDate = (iso?: string | null) => {
  if (!iso) return '—'
  return new Date(iso).toLocaleDateString('en-PH', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
}

onMounted(() => {
  void loadDeclarations(1)
})
</script>
