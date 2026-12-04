<template>
  <div class="p-4 sm:p-6 space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h2 class="text-2xl sm:text-3xl font-bold text-gray-900">Penalty Review & Approval Queue</h2>
        <p class="text-gray-600 mt-1">Review statutory 2%/month late penalties submitted by Revenue Clerks</p>
      </div>
      <div class="flex items-center gap-2">
        <span class="px-3 py-1 bg-amber-100 text-amber-800 text-xs font-semibold rounded-full">
          {{ pendingCount }} Statements Awaiting Decision
        </span>
      </div>
    </div>

    <BillingRoleProcess
      title="Treasurer process"
      :steps="[
        'Review the SOA and property details',
        'Verify the penalty calculation and supporting breakdown',
        'Approve the SOA or return it to the clerk with remarks',
        'Send approved statements to the Cashier for collection',
      ]"
    />

    <!-- Filter Tabs -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
      <div class="flex flex-wrap gap-2">
        <button
          v-for="tab in filterTabs"
          :key="tab.value"
          @click="selectedStatus = tab.value; currentPage = 1; loadApprovals()"
          :class="[
            'px-4 py-2 text-sm font-medium rounded-lg transition-colors',
            selectedStatus === tab.value
              ? 'bg-primary-50 text-primary-700 font-semibold border border-primary-200'
              : 'text-gray-600 hover:bg-gray-50'
          ]"
        >
          {{ tab.label }}
        </button>
      </div>
    </div>

    <!-- Approvals List -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
      <div v-if="loading" class="p-8 text-center text-gray-500">
        <svg class="animate-spin h-8 w-8 mx-auto text-primary-600 mb-2" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
        </svg>
        Loading Statements for review...
      </div>

      <div v-else-if="soas.length === 0" class="p-12 text-center text-gray-500">
        <svg class="w-12 h-12 mx-auto text-emerald-500 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <p class="text-base font-semibold text-gray-800">No Statements of Account in this Queue</p>
        <p class="text-sm text-gray-500 mt-1">There are no statements matching your current status filter.</p>
      </div>

      <div v-else class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead class="bg-gray-50 text-gray-600 font-semibold border-b border-gray-200">
            <tr>
              <th class="px-4 py-3">SOA / Taxpayer</th>
              <th class="px-4 py-3">Status / Validity</th>
              <th class="px-4 py-3 text-right">Principal</th>
              <th class="px-4 py-3 text-right">Penalty</th>
              <th class="px-4 py-3 text-right">Total Due</th>
              <th class="px-4 py-3 text-right">Details</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-200">
            <template v-for="soa in soas" :key="soa.id">
              <tr class="hover:bg-gray-50/70">
                <td class="px-4 py-3">
                  <strong class="font-mono text-primary-800">{{ soa.soa_no }}</strong>
                  <span class="block mt-1 font-semibold text-gray-900">{{ soa.owner_name }}</span>
                  <span class="text-gray-500">TD {{ soa.td_number }} · Brgy. {{ soa.barangay }}</span>
                </td>
                <td class="px-4 py-3">
                  <span :class="['px-2 py-0.5 rounded-full font-semibold', getStatusBadgeClass(soa.status)]">
                    {{ formatStatus(soa.status) }}
                  </span>
                  <span class="block mt-1 text-gray-500">Valid until {{ formatDate(soa.valid_until) }}</span>
                  <BillingWorkflowProgress class="mt-2" :status="soa.status" />
                </td>
                <td class="px-4 py-3 text-right font-medium">₱{{ formatCurrency(soa.total_principal) }}</td>
                <td class="px-4 py-3 text-right font-semibold text-amber-700">₱{{ formatCurrency(soa.total_penalty) }}</td>
                <td class="px-4 py-3 text-right font-bold text-primary-800">₱{{ formatCurrency(soa.total_amount_due) }}</td>
                <td class="px-4 py-3 text-right">
                  <button
                    type="button"
                    @click="toggleDetails(soa.id)"
                    class="px-3 py-1.5 font-semibold text-primary-700 hover:bg-primary-50 rounded-lg"
                  >
                    {{ expandedSoaId === soa.id ? 'Hide' : 'View' }} breakdown
                  </button>
                </td>
              </tr>
              <tr v-if="expandedSoaId === soa.id">
                <td colspan="6" class="p-4 bg-gray-50">
                  <p class="mb-2 text-[11px] text-gray-500">
                    Prepared by {{ soa.preparer?.full_name || 'Revenue Clerk' }}
                  </p>
                  <div v-if="soa.items?.length" class="overflow-x-auto bg-white rounded-lg border border-gray-200">
                    <table class="w-full text-left text-xs">
                      <thead class="bg-gray-50 text-gray-600 font-semibold border-b border-gray-200">
                        <tr>
                          <th class="py-2 px-3">Tax Year / Quarter</th>
                          <th class="py-2 px-3">Due Date</th>
                          <th class="py-2 px-3 text-right">Principal</th>
                          <th class="py-2 px-3 text-center">Months Late</th>
                          <th class="py-2 px-3 text-center">Penalty Rate</th>
                          <th class="py-2 px-3 text-right">Penalty</th>
                          <th class="py-2 px-3 text-right">Subtotal</th>
                        </tr>
                      </thead>
                      <tbody class="divide-y divide-gray-100">
                        <tr v-for="item in soa.items" :key="item.id">
                          <td class="py-2 px-3 font-semibold">{{ item.taxable_year }} - Q{{ item.quarter }}</td>
                          <td class="py-2 px-3">{{ formatDate(item.due_date) }}</td>
                          <td class="py-2 px-3 text-right">₱{{ formatCurrency(item.principal_balance) }}</td>
                          <td class="py-2 px-3 text-center">{{ item.months_late }}</td>
                          <td class="py-2 px-3 text-center font-mono">{{ item.penalty_rate_pct }}%</td>
                          <td class="py-2 px-3 text-right font-semibold text-amber-700">₱{{ formatCurrency(item.penalty_amount) }}</td>
                          <td class="py-2 px-3 text-right font-bold">₱{{ formatCurrency(Number(item.principal_balance) + Number(item.penalty_amount)) }}</td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                  <p v-if="soa.remarks" class="mt-3 p-2.5 rounded-lg bg-amber-50 text-amber-800">
                    <strong>Clerk remarks:</strong> {{ soa.remarks }}
                  </p>
                  <p v-if="soa.review_remarks" class="mt-2 p-2.5 rounded-lg bg-white text-gray-700">
                    <strong>Treasurer decision:</strong> {{ soa.review_remarks }}
                    <span class="block text-[11px] text-gray-500">By {{ soa.reviewer?.full_name || 'Municipal Treasurer' }}</span>
                  </p>
                  <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                    <button
                      @click="viewSoaDocument(soa.id)"
                      class="px-3 py-1.5 font-semibold text-gray-700 bg-white hover:bg-gray-100 border border-gray-200 rounded-lg"
                    >
                      View printable statement
                    </button>
                    <div v-if="soa.status === 'PendingApproval'" class="flex items-center gap-2">
                      <button
                        @click="openDenyModal(soa)"
                        class="px-4 py-2 font-bold text-red-700 bg-red-50 hover:bg-red-100 border border-red-200 rounded-lg"
                      >
                        Deny & Return to Clerk
                      </button>
                      <button
                        @click="openApproveModal(soa)"
                        class="px-5 py-2 font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg shadow-sm"
                      >
                        Approve Penalties
                      </button>
                    </div>
                  </div>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div class="p-4 border-t border-gray-200 flex items-center justify-between bg-white rounded-b-xl">
        <p class="text-xs text-gray-500">
          Showing page {{ currentPage }} of {{ totalPages }} ({{ totalSoas }} total records, 10 per page)
        </p>
        <div class="flex items-center gap-2">
          <button
            :disabled="currentPage <= 1"
            @click="changePage(currentPage - 1)"
            class="px-3 py-1.5 text-xs font-semibold border border-gray-300 rounded-lg disabled:opacity-40 disabled:cursor-not-allowed hover:bg-gray-50 transition"
          >
            &larr; Previous Page
          </button>
          <button
            :disabled="currentPage >= totalPages"
            @click="changePage(currentPage + 1)"
            class="px-3 py-1.5 text-xs font-semibold border border-gray-300 rounded-lg disabled:opacity-40 disabled:cursor-not-allowed hover:bg-gray-50 transition"
          >
            Next Page &rarr;
          </button>
        </div>
      </div>
    </div>

    <!-- Approve Modal -->
    <div
      v-if="showApproveModal && targetSoa"
      class="fixed inset-0 z-50 overflow-y-auto bg-black bg-opacity-50 flex items-center justify-center p-4"
    >
      <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden animate-fadeIn">
        <div class="bg-emerald-600 text-white px-6 py-4 flex items-center justify-between">
          <h3 class="text-base font-bold">Approve Statement of Account</h3>
          <button @click="showApproveModal = false" class="text-emerald-200 hover:text-white">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <form @submit.prevent="handleApproveSoa" class="p-6 space-y-4">
          <p class="text-sm text-gray-700">
            You are officially approving the penalty computation for Statement
            <strong class="font-mono text-gray-900">{{ targetSoa.soa_no }}</strong> for taxpayer
            <strong>{{ targetSoa.owner_name }}</strong>.
          </p>

          <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-3 text-xs space-y-1">
            <div class="flex justify-between">
              <span class="text-emerald-800">Approved Penalty:</span>
              <strong class="text-emerald-900 font-mono">₱{{ formatCurrency(targetSoa.total_penalty) }}</strong>
            </div>
            <div class="flex justify-between">
              <span class="text-emerald-800">Total Authorized Due:</span>
              <strong class="text-emerald-900 font-mono">₱{{ formatCurrency(targetSoa.total_amount_due) }}</strong>
            </div>
          </div>

          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Approval Remarks (Optional)</label>
            <textarea
              v-model="actionRemarks"
              rows="2"
              placeholder="e.g. Penalty calculation audited and verified compliant with Sec. 255 LGC."
              class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none"
            ></textarea>
          </div>

          <div class="flex justify-end gap-3 pt-2">
            <button
              type="button"
              @click="showApproveModal = false"
              class="px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 rounded-lg font-medium transition"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="submitting"
              class="px-5 py-2 text-sm text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 font-bold rounded-lg shadow-sm transition"
            >
              {{ submitting ? 'Approving...' : 'Confirm Approval' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Deny Modal -->
    <div
      v-if="showDenyModal && targetSoa"
      class="fixed inset-0 z-50 overflow-y-auto bg-black bg-opacity-50 flex items-center justify-center p-4"
    >
      <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden animate-fadeIn">
        <div class="bg-red-600 text-white px-6 py-4 flex items-center justify-between">
          <h3 class="text-base font-bold">Deny Statement & Return to Clerk</h3>
          <button @click="showDenyModal = false" class="text-red-200 hover:text-white">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <form @submit.prevent="handleDenySoa" class="p-6 space-y-4">
          <p class="text-sm text-gray-700">
            Please specify the reason for denying Statement
            <strong class="font-mono text-gray-900">{{ targetSoa.soa_no }}</strong>. The Revenue Clerk will be notified to revise the computation.
          </p>

          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Reason for Denial *</label>
            <textarea
              v-model="actionRemarks"
              required
              rows="3"
              placeholder="e.g. Penalty calculation month count error; please verify if prior payment receipt exists for Q1..."
              class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:outline-none"
            ></textarea>
          </div>

          <div class="flex justify-end gap-3 pt-2">
            <button
              type="button"
              @click="showDenyModal = false"
              class="px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 rounded-lg font-medium transition"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="submitting || !actionRemarks.trim()"
              class="px-5 py-2 text-sm text-white bg-red-600 hover:bg-red-700 disabled:opacity-50 font-bold rounded-lg shadow-sm transition"
            >
              {{ submitting ? 'Denying...' : 'Deny Statement' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Official SOA Document Modal -->
    <SoaDocumentModal
      :visible="showDocumentModal"
      :soa-id="viewingSoaId"
      @close="showDocumentModal = false"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue'
import {
  fetchSoas,
  approveSoaApi,
  denySoaApi,
  type StatementOfAccountData,
} from '@/services/billingApi'
import BillingWorkflowProgress from '@/components/billing/BillingWorkflowProgress.vue'
import BillingRoleProcess from '@/components/billing/BillingRoleProcess.vue'
import SoaDocumentModal from '@/components/billing/SoaDocumentModal.vue'

const soas = ref<StatementOfAccountData[]>([])
const loading = ref(false)
const submitting = ref(false)
const pendingCount = ref(0)

const currentPage = ref(1)
const totalSoas = ref(0)
const totalPages = ref(1)

const selectedStatus = ref('PendingApproval')

const filterTabs = [
  { label: 'Pending Review', value: 'PendingApproval' },
  { label: 'Approved Statements', value: 'Issued' },
  { label: 'Denied Statements', value: 'Denied' },
  { label: 'All Statements', value: '' },
]

const changePage = (page: number) => {
  currentPage.value = page
  loadApprovals()
}

// Modal states
const showApproveModal = ref(false)
const showDenyModal = ref(false)
const targetSoa = ref<StatementOfAccountData | null>(null)
const actionRemarks = ref('')

const showDocumentModal = ref(false)
const viewingSoaId = ref('')
const expandedSoaId = ref<string | null>(null)

const toggleDetails = (soaId: string) => {
  expandedSoaId.value = expandedSoaId.value === soaId ? null : soaId
}

const loadApprovals = async () => {
  loading.value = true
  try {
    const res = await fetchSoas({
      status: selectedStatus.value || undefined,
      page: currentPage.value,
      per_page: 10,
    })
    soas.value = res.data
    totalSoas.value = res.total
    totalPages.value = Math.ceil(res.total / 10) || 1

    if (selectedStatus.value === 'PendingApproval') {
      pendingCount.value = res.total
    } else {
      // also fetch pending count
      const pRes = await fetchSoas({ status: 'PendingApproval' })
      pendingCount.value = pRes.total
    }
  } catch (err) {
    console.error('Failed to load approvals:', err)
  } finally {
    loading.value = false
  }
}

const openApproveModal = (soa: StatementOfAccountData) => {
  targetSoa.value = soa
  actionRemarks.value = ''
  showApproveModal.value = true
}

const handleApproveSoa = async () => {
  if (!targetSoa.value) return
  submitting.value = true
  try {
    await approveSoaApi(targetSoa.value.id, actionRemarks.value || undefined)
    showApproveModal.value = false
    await loadApprovals()
    alert(`Statement ${targetSoa.value.soa_no} has been approved and is now active for cashier collection.`)
  } catch (err: any) {
    alert(err?.response?.data?.message || 'Failed to approve Statement of Account')
  } finally {
    submitting.value = false
  }
}

const openDenyModal = (soa: StatementOfAccountData) => {
  targetSoa.value = soa
  actionRemarks.value = ''
  showDenyModal.value = true
}

const handleDenySoa = async () => {
  if (!targetSoa.value || !actionRemarks.value.trim()) return
  submitting.value = true
  try {
    await denySoaApi(targetSoa.value.id, actionRemarks.value.trim())
    showDenyModal.value = false
    await loadApprovals()
    alert(`Statement ${targetSoa.value.soa_no} has been denied and returned to the Revenue Clerk.`)
  } catch (err: any) {
    alert(err?.response?.data?.message || 'Failed to deny Statement of Account')
  } finally {
    submitting.value = false
  }
}

const viewSoaDocument = (soaId: string) => {
  viewingSoaId.value = soaId
  showDocumentModal.value = true
}

const formatCurrency = (val?: number) => {
  if (val === undefined || val === null) return '0.00'
  return Number(val).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

const formatDate = (dateStr?: string) => {
  if (!dateStr) return '-'
  return new Date(dateStr).toLocaleDateString('en-PH', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  })
}

const formatStatus = (status: string) => {
  switch (status) {
    case 'PendingApproval': return 'Pending Treasurer Review'
    case 'Issued': return 'Approved / Issued'
    case 'Denied': return 'Denied'
    case 'Settled': return 'Settled'
    case 'Superseded': return 'Superseded'
    default: return status
  }
}

const getStatusBadgeClass = (status: string) => {
  switch (status) {
    case 'PendingApproval': return 'bg-amber-100 text-amber-800'
    case 'Issued': return 'bg-emerald-100 text-emerald-800'
    case 'Denied': return 'bg-red-100 text-red-800'
    case 'Settled': return 'bg-blue-100 text-blue-800'
    default: return 'bg-gray-100 text-gray-700'
  }
}

onMounted(() => {
  loadApprovals()
})
</script>
