<template>
  <div class="p-4 sm:p-6 space-y-6">
    <div>
      <h2 class="text-xl sm:text-2xl font-bold text-gray-900 dark:text-white">System Audit Logs</h2>
      <p class="text-sm text-gray-600 dark:text-gray-400 mt-0.5">
        Server-paginated, immutable audit trail of registration edits, document actions, assessor decisions, and property master record changes.
      </p>
    </div>

    <!-- Server-Side Filters -->
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 space-y-4">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
        <div>
          <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Date From</label>
          <input
            v-model="filters.dateFrom"
            type="date"
            class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
            @change="load(1)"
          />
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Date To</label>
          <input
            v-model="filters.dateTo"
            type="date"
            class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
            @change="load(1)"
          />
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">User / Role</label>
          <input
            v-model="filters.user"
            type="text"
            placeholder="Name or role..."
            class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
            @input="debouncedLoad"
          />
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Entity Type</label>
          <select
            v-model="filters.entityType"
            class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
            @change="load(1)"
          >
            <option value="">All Entities</option>
            <option value="Application">Application</option>
            <option value="Property">Property</option>
            <option value="Taxpayer">Taxpayer</option>
            <option value="User">User</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Reference (Intake / PIN)</label>
          <input
            v-model="filters.entityRef"
            type="text"
            placeholder="e.g. INT-2026-0001"
            class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
            @input="debouncedLoad"
          />
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">Action</label>
          <select
            v-model="filters.action"
            class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
            @change="load(1)"
          >
            <option value="">All Actions</option>
            <option v-for="act in commonActions" :key="act" :value="act">{{ act }}</option>
          </select>
        </div>
      </div>

      <div class="flex items-center justify-between text-xs text-gray-500 dark:text-gray-400">
        <span>{{ auditStore.pagination.total }} matching audit entries</span>
        <button
          type="button"
          class="text-primary-700 dark:text-primary-400 font-semibold hover:underline"
          @click="resetFilters"
        >
          Reset Filters
        </button>
      </div>
    </div>

    <!-- Audit Table -->
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
      <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
          <thead class="bg-gray-50 dark:bg-gray-700/50 text-left text-xs uppercase tracking-wide text-gray-600 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">
            <tr>
              <th class="px-4 py-3">Date &amp; Time</th>
              <th class="px-4 py-3">User &amp; Role</th>
              <th class="px-4 py-3">Entity / Ref</th>
              <th class="px-4 py-3">Action</th>
              <th class="px-4 py-3">Details</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3 text-right">Diff</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
            <tr v-if="auditStore.loading">
              <td colspan="7" class="px-4 py-10 text-center text-gray-500">Loading audit logs…</td>
            </tr>
            <tr v-else-if="auditStore.logs.length === 0">
              <td colspan="7" class="px-4 py-10 text-center text-gray-500">No audit logs match the selected filters.</td>
            </tr>
            <tr
              v-for="entry in auditStore.logs"
              :key="entry.id"
              class="hover:bg-gray-50 dark:hover:bg-gray-700/40"
            >
              <td class="px-4 py-3 text-xs text-gray-600 dark:text-gray-400 whitespace-nowrap">
                {{ formatDateTime(entry.timestamp) }}
              </td>
              <td class="px-4 py-3">
                <p class="font-semibold text-gray-900 dark:text-white text-xs">{{ entry.user }}</p>
                <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ entry.userRole || '—' }}</p>
              </td>
              <td class="px-4 py-3 text-xs">
                <p class="font-mono font-semibold text-gray-900 dark:text-white">{{ entry.entityRef || '—' }}</p>
                <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ entry.entityType || 'General' }}</p>
              </td>
              <td class="px-4 py-3 text-xs font-semibold text-gray-800 dark:text-gray-200">
                {{ entry.action }}
              </td>
              <td class="px-4 py-3 text-xs text-gray-600 dark:text-gray-300 max-w-xs truncate" :title="entry.newValue">
                {{ entry.newValue }}
              </td>
              <td class="px-4 py-3">
                <StatusBadge :status="entry.status" />
              </td>
              <td class="px-4 py-3 text-right">
                <button
                  v-if="entry.oldValues || entry.newValues"
                  type="button"
                  class="px-2.5 py-1 text-xs font-semibold text-primary-700 dark:text-primary-300 bg-primary-50 dark:bg-primary-900/40 hover:bg-primary-100 rounded-lg"
                  @click="diffTarget = entry"
                >
                  View Diff
                </button>
                <span v-else class="text-xs text-gray-400">—</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="flex items-center justify-between px-4 py-3 border-t border-gray-200 dark:border-gray-700 text-xs sm:text-sm text-gray-600 dark:text-gray-400">
        <span>
          Page {{ auditStore.pagination.currentPage }} of {{ auditStore.pagination.lastPage }}
        </span>
        <div class="flex items-center gap-2">
          <button
            type="button"
            class="px-3 py-1 border border-gray-300 dark:border-gray-600 rounded-lg disabled:opacity-40"
            :disabled="auditStore.pagination.currentPage <= 1"
            @click="load(auditStore.pagination.currentPage - 1)"
          >
            Prev
          </button>
          <button
            type="button"
            class="px-3 py-1 border border-gray-300 dark:border-gray-600 rounded-lg disabled:opacity-40"
            :disabled="auditStore.pagination.currentPage >= auditStore.pagination.lastPage"
            @click="load(auditStore.pagination.currentPage + 1)"
          >
            Next
          </button>
        </div>
      </div>
    </div>

    <!-- Before / After Diff Modal -->
    <div
      v-if="diffTarget"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm"
      @click.self="diffTarget = null"
    >
      <div class="w-full max-w-3xl rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-2xl overflow-hidden max-h-[85vh] flex flex-col">
        <div class="px-5 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
          <div>
            <h3 class="font-bold text-gray-900 dark:text-white">{{ diffTarget.action }}</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400">
              {{ diffTarget.entityType }} · {{ diffTarget.entityRef || '—' }} · {{ diffTarget.user }} ({{ diffTarget.userRole || 'Staff' }}) · {{ formatDateTime(diffTarget.timestamp) }}
            </p>
          </div>
          <button type="button" class="text-gray-400 hover:text-gray-700 text-lg" @click="diffTarget = null">✕</button>
        </div>
        <div class="p-5 overflow-y-auto grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
          <div>
            <p class="font-bold text-red-700 dark:text-red-300 uppercase mb-1.5">Before (Old Values)</p>
            <pre class="p-3 rounded-lg bg-red-50/60 dark:bg-red-950/30 border border-red-200 dark:border-red-900 text-red-950 dark:text-red-100 overflow-x-auto">{{ diffTarget.oldValues ? JSON.stringify(diffTarget.oldValues, null, 2) : '— (New creation / No prior values)' }}</pre>
          </div>
          <div>
            <p class="font-bold text-emerald-700 dark:text-emerald-300 uppercase mb-1.5">After (New Values)</p>
            <pre class="p-3 rounded-lg bg-emerald-50/60 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-900 text-emerald-950 dark:text-emerald-100 overflow-x-auto">{{ diffTarget.newValues ? JSON.stringify(diffTarget.newValues, null, 2) : '—' }}</pre>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useAuditStore, type AuditLog } from '@/stores/audit'
import StatusBadge from '@/components/common/StatusBadge.vue'

const auditStore = useAuditStore()
const diffTarget = ref<AuditLog | null>(null)

const filters = reactive({
  dateFrom: '',
  dateTo: '',
  user: '',
  entityType: '',
  entityRef: '',
  action: '',
})

const commonActions = [
  'Created Registration Draft',
  'Updated Registration',
  'Submitted for Review',
  'Resubmitted for Review',
  'Placed On Hold',
  'Resumed Review',
  'Approved & Activated',
  'Established Property Master Record',
  'Returned for Correction',
  'Rejected',
  'Discarded Registration Draft',
  'Uploaded Document',
  'Updated Document Metadata',
  'Removed Document',
  'Verified Document',
  'Rejected Document',
  'Uploaded Land Photo',
  'Deleted Land Photo',
  'Created Taxpayer Record',
]

const load = async (page = 1) => {
  await auditStore.fetchLogs({
    page,
    per_page: 25,
    date_from: filters.dateFrom || undefined,
    date_to: filters.dateTo || undefined,
    user: filters.user.trim() || undefined,
    entity_type: filters.entityType || undefined,
    entity_ref: filters.entityRef.trim() || undefined,
    action: filters.action || undefined,
  })
}

let timer: ReturnType<typeof setTimeout> | undefined
const debouncedLoad = () => {
  clearTimeout(timer)
  timer = setTimeout(() => void load(1), 300)
}

const resetFilters = () => {
  filters.dateFrom = ''
  filters.dateTo = ''
  filters.user = ''
  filters.entityType = ''
  filters.entityRef = ''
  filters.action = ''
  void load(1)
}

const formatDateTime = (iso?: string) => {
  if (!iso) return '—'
  return new Date(iso).toLocaleString('en-PH', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  })
}

onMounted(() => void load(1))
</script>
