<template>
  <div>
    <DataTable
      :title="title"
      :subtitle="subtitle"
      :columns="columns"
      :data="rows"
      :actions="clerkTableActions"
      :loading="propertyStore.loading"
      :error="propertyStore.error"
      :items-per-page="perPage"
      :server-side="true"
      :total-items="propertyStore.pagination.total"
      :current-page-prop="propertyStore.pagination.currentPage"
      :last-page-prop="propertyStore.pagination.lastPage"
      search-placeholder="Search Intake Ref, owner, PIN, ARP, title, barangay..."
      empty-title="No matching property registrations"
      empty-description="Start a new registration or clear active filters to view records."
      @action="handleTableAction"
      @retry="load(currentPage)"
      @update:search="onSearch"
      @update:page="load"
      @update:sort="onSort"
    >
      <template #toolbar-actions>
        <router-link
          v-if="!clerkActionable"
          to="/clerk/property-registry"
          class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-emerald-800 dark:text-emerald-200 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-300 dark:border-emerald-800 hover:bg-emerald-100 dark:hover:bg-emerald-900/50 rounded-lg transition"
        >
          Property Registry →
        </router-link>
        <router-link
          to="/clerk/new-registration"
          class="flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white bg-primary-700 hover:bg-primary-800 rounded-lg transition shadow-sm"
        >
          <PlusIcon class="w-4 h-4" />
          New Registration
        </router-link>
      </template>

      <template #filters>
        <select
          v-if="!lockStatus"
          v-model="filters.status"
          aria-label="Filter by status"
          class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-600"
          @change="load(1)"
        >
          <option value="">All Queue Statuses</option>
          <option value="Pending_Intake">For Clerk Encoding (Assessor Approved)</option>
          <option value="Pending_Assessor_Review">Pending Assessor Review (Docs)</option>
          <option value="Draft">Draft</option>
          <option value="Under_Review">Under Review</option>
          <option value="On_Hold">On Hold</option>
          <option value="Returned">Returned</option>
          <option value="Rejected">Rejected</option>
        </select>

        <select
          v-model="filters.barangay"
          aria-label="Filter by barangay"
          class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-600"
          @change="load(1)"
        >
          <option value="">All Barangays</option>
          <option v-for="b in magaraoBarangays" :key="b" :value="b">{{ b }}</option>
        </select>

        <select
          v-model="filters.propertyType"
          aria-label="Filter by property type"
          class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-600"
          @change="load(1)"
        >
          <option value="">All Property Types</option>
          <option v-for="pt in PROPERTY_TYPES" :key="pt" :value="pt">{{ pt }}</option>
        </select>
      </template>
    </DataTable>

    <ClerkActionOverlays />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { PlusIcon } from '@heroicons/vue/24/outline'
import { usePropertyStore } from '@/stores/property'
import DataTable, { type Column } from '@/components/tables/DataTable.vue'
import ClerkActionOverlays from '@/components/clerk/ClerkActionOverlays.vue'
import { useClerkPropertyActions } from '@/composables/useClerkPropertyActions'
import { magaraoBarangays } from '@/constants/assessment'
import { PROPERTY_TYPES } from '@/constants/documents'

interface Props {
  title?: string
  subtitle?: string
  initialStatus?: string
  clerkActionable?: boolean
  lockStatus?: boolean
  perPage?: number
}

const props = withDefaults(defineProps<Props>(), {
  title: 'Registration Queue',
  subtitle: 'In-progress, returned, and rejected filings — approved active properties are listed in the Property Registry',
  initialStatus: '',
  clerkActionable: false,
  lockStatus: false,
  perPage: 15,
})

const propertyStore = usePropertyStore()
const { clerkTableActions, handleTableAction, setRefreshCallback } = useClerkPropertyActions()

const currentPage = ref(1)
const filters = reactive({
  search: '',
  status: props.initialStatus === 'Active' ? '' : props.initialStatus,
  barangay: '',
  propertyType: '',
  sortBy: 'updatedAt',
  sortDir: 'desc' as 'asc' | 'desc',
})

watch(
  () => props.initialStatus,
  (val) => {
    filters.status = val === 'Active' ? '' : val
    void load(1)
  },
)

const columns: Column[] = [
  { key: 'intakeRef', label: 'Intake Ref', sortable: true },
  { key: 'taxpayerName', label: 'Declared Owner', sortable: true },
  { key: 'pinDisplay', label: 'PIN' },
  { key: 'propertyType', label: 'Classification', sortable: true },
  { key: 'barangay', label: 'Barangay', sortable: true },
  { key: 'submissionDate', label: 'Date Filed', type: 'date', sortable: true },
  { key: 'status', label: 'Status', type: 'status', sortable: true },
  { key: 'assessorSummary', label: 'Assessor Action / Remarks' },
]

const rows = computed(() =>
  propertyStore.registrations.map((app) => {
    const baseSummary = app.remarks
      ? `${app.lastAssessorAction ? `${app.lastAssessorAction}: ` : ''}${app.remarks}`
      : app.lastAssessorAction || ''
    const isOnline = app.submissionChannel === 'taxpayer_portal'
    const isWithTaxpayer = app.status === 'Returned' && app.returnTarget === 'taxpayer'
    const isStage1 = app.status === 'Pending_Assessor_Review'
    const assessorSummary = isStage1
      ? '[Online] Awaiting Municipal Assessor document review'
      : isWithTaxpayer
        ? `[With Taxpayer] ${baseSummary || 'Returned to taxpayer for document replacement'}`
        : isOnline
          ? baseSummary
            ? `[Online] ${baseSummary}`
            : 'Online Portal Submission'
          : baseSummary || '—'
    return {
      ...app,
      barangay: app.barangay || (isStage1 || app.status === 'Pending_Intake' ? 'Pending Encoding' : '—'),
      pinDisplay: isStage1 ? 'Pre-Encoding' : app.property?.pin || 'Pending PIN',
      assessorSummary,
    }
  }),
)

const load = async (page = 1) => {
  currentPage.value = page
  try {
    await propertyStore.fetchRegistrations({
      page,
      per_page: props.perPage,
      search: filters.search,
      status: props.clerkActionable ? undefined : filters.status,
      clerk_actionable: props.clerkActionable || undefined,
      exclude_active: props.clerkActionable ? undefined : true,
      barangay: filters.barangay,
      property_type: filters.propertyType,
      sort_by: filters.sortBy,
      sort_dir: filters.sortDir,
    })
  } catch {
    // error displayed cleanly inside DataTable banner
  }
}

const onSearch = (q: string) => {
  filters.search = q
  void load(1)
}

const onSort = ({ key, dir }: { key: string; dir: 'asc' | 'desc' }) => {
  filters.sortBy = key
  filters.sortDir = dir
  void load(1)
}

onMounted(() => {
  setRefreshCallback(() => load(currentPage.value))
  void load(1)
})

onUnmounted(() => {
  setRefreshCallback(null)
})
</script>
