<template>
  <DataTable
    :title="tableTitle"
    :subtitle="tableSubtitle"
    :columns="columns"
    :data="rows"
    :actions="actions"
    :loading="propertyStore.loading"
    :error="propertyStore.error"
    :items-per-page="perPage"
    :server-side="true"
    :total-items="propertyStore.pagination.total"
    :current-page-prop="propertyStore.pagination.currentPage"
    :last-page-prop="propertyStore.pagination.lastPage"
    search-placeholder="Search Intake Ref, owner, PIN, ARP, title, barangay..."
    :empty-title="mode === 'pending' ? 'No registrations awaiting review' : 'No matching registrations'"
    :empty-description="
      mode === 'pending'
        ? 'All submitted registrations have been processed.'
        : 'Try adjusting your search or status filter.'
    "
    @action="onAction"
    @retry="load(currentPage)"
    @update:search="onSearch"
    @update:page="load"
    @update:sort="onSort"
  >
    <template #toolbar-actions>
      <router-link
        to="/assessor/property-registry"
        class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-emerald-800 dark:text-emerald-200 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-300 dark:border-emerald-800 hover:bg-emerald-100 dark:hover:bg-emerald-900/50 rounded-lg transition"
      >
        Property Registry →
      </router-link>
    </template>

    <template #filters>
      <select
        v-if="mode === 'all'"
        v-model="filters.status"
        aria-label="Filter by status"
        class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-600"
        @change="load(1)"
      >
        <option value="">All Queue Statuses</option>
        <option value="Pending_Assessor_Review">Pending Assessor Review (Docs)</option>
        <option value="Pending_Intake">For Clerk Encoding</option>
        <option value="Under_Review">Under Review (Final Packet)</option>
        <option value="On_Hold">On Hold</option>
        <option value="Returned">Returned</option>
        <option value="Rejected">Rejected</option>
        <option value="Draft">Draft</option>
      </select>
      <select
        v-else
        v-model="filters.status"
        aria-label="Filter pending queue status"
        class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-600"
        @change="load(1)"
      >
        <option value="">All Pending (Docs &amp; Final Review)</option>
        <option value="Pending_Assessor_Review">Document Pre-Review Only</option>
        <option value="Under_Review">Final Packet Review Only</option>
        <option value="On_Hold">On Hold Only</option>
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
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { usePropertyStore, type PropertyApplication } from '@/stores/property'
import DataTable, { type Column, type Action } from '@/components/tables/DataTable.vue'
import { magaraoBarangays } from '@/constants/assessment'
import { PROPERTY_TYPES } from '@/constants/documents'

interface Props {
  mode?: 'pending' | 'all'
  initialStatus?: string
  perPage?: number
}

const props = withDefaults(defineProps<Props>(), {
  mode: 'pending',
  initialStatus: '',
  perPage: 15,
})

const router = useRouter()
const propertyStore = usePropertyStore()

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
  () => [props.mode, props.initialStatus] as const,
  ([, nextStatus]) => {
    filters.status = nextStatus === 'Active' ? '' : nextStatus
    void load(1)
  },
)

const tableTitle = computed(() =>
  props.mode === 'pending' ? 'Applications Awaiting Assessor Review' : 'Registration Queue (In-Progress & Closed)',
)

const tableSubtitle = computed(() =>
  props.mode === 'pending'
    ? 'Pre-review taxpayer documents (Approve for Clerk Encoding, Return, or Reject) and sign off on Clerk-encoded packets'
    : 'In-progress, returned, and rejected filings — approved active properties are listed exclusively in the Property Registry',
)

const columns: Column[] = [
  { key: 'intakeRef', label: 'Intake Ref', sortable: true },
  { key: 'taxpayerName', label: 'Declared Owner', sortable: true },
  { key: 'barangay', label: 'Barangay', sortable: true },
  { key: 'pinDisplay', label: 'PIN' },
  { key: 'propertyType', label: 'Classification', sortable: true },
  { key: 'submissionDate', label: 'Date Filed', type: 'date', sortable: true },
  { key: 'verificationStatus', label: 'Doc Verification', type: 'status', sortable: true },
  { key: 'status', label: 'Status', type: 'status', sortable: true },
]

const actions: Action[] = [
  {
    label: 'Review Docs',
    primary: true,
    when: (row) => row.status === 'Pending_Assessor_Review',
  },
  {
    label: 'Open Review',
    primary: true,
    when: (row) => row.status === 'Under_Review' || row.status === 'On_Hold',
  },
  {
    label: 'View Record',
    primary: true,
    when: (row) =>
      row.status !== 'Pending_Assessor_Review' &&
      row.status !== 'Under_Review' &&
      row.status !== 'On_Hold',
  },
]

const rows = computed(() =>
  propertyStore.registrations.map((app) => ({
    ...app,
    barangay: app.barangay || (app.status === 'Pending_Assessor_Review' ? 'Pre-Encoding' : '—'),
    pinDisplay:
      app.status === 'Pending_Assessor_Review'
        ? 'Pre-Encoding'
        : app.property?.pin || 'Pending PIN',
    verificationStatus: app.verificationStatus || 'Unverified',
  })),
)

const load = async (page = 1) => {
  currentPage.value = page
  try {
    if (props.mode === 'pending') {
      await propertyStore.fetchReviewQueue({
        page,
        per_page: props.perPage,
        status: filters.status || undefined,
        search: filters.search,
        barangay: filters.barangay,
        property_type: filters.propertyType,
        sort_by: filters.sortBy,
        sort_dir: filters.sortDir,
      })
    } else {
      await propertyStore.fetchRegistrations({
        page,
        per_page: props.perPage,
        search: filters.search,
        status: filters.status,
        exclude_active: true,
        barangay: filters.barangay,
        property_type: filters.propertyType,
        sort_by: filters.sortBy,
        sort_dir: filters.sortDir,
      })
    }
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

const onAction = (_action: Action, row: Record<string, unknown>) => {
  const app = row as unknown as PropertyApplication
  router.push({ name: 'PropertyReview', params: { id: app.id } })
}

onMounted(() => {
  void load(1)
})
</script>
