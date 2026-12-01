<template>
  <div class="p-4 sm:p-6 space-y-6">
    <div class="flex flex-col gap-1">
      <h2 class="text-2xl sm:text-3xl font-bold text-gray-900">Taxpayer Register</h2>
      <p class="text-gray-600">View taxpayer property accounts, current balances, statements, and payment history.</p>
    </div>

    <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
      <form class="flex flex-col gap-3 sm:flex-row" @submit.prevent="searchRecords">
        <label class="sr-only" for="taxpayer-search">Search taxpayers and properties</label>
        <input
          id="taxpayer-search"
          v-model="searchQuery"
          type="search"
          placeholder="Search taxpayer, TD, PIN, ARP, or barangay"
          class="min-w-0 flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500"
        />
        <div class="flex gap-2">
          <button type="submit" class="rounded-lg bg-primary-700 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-800">
            Search
          </button>
          <button
            type="button"
            :disabled="loading"
            @click="refreshRecords"
            class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 disabled:opacity-50"
          >
            Refresh
          </button>
        </div>
      </form>
    </section>

    <div v-if="errorMessage" role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
      {{ errorMessage }}
    </div>

    <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
      <div v-if="loading" class="p-10 text-center text-sm text-gray-500">Loading taxpayer accounts...</div>
      <div v-else-if="records.length === 0" class="p-10 text-center text-sm text-gray-500">
        No taxpayer property accounts found.
      </div>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[980px] text-left text-xs">
          <thead class="border-b border-gray-200 bg-gray-50 font-semibold text-gray-600">
            <tr>
              <th class="px-4 py-3">Taxpayer</th>
              <th class="px-4 py-3">Property / TD</th>
              <th class="px-4 py-3 text-right">Assessed Value</th>
              <th class="px-4 py-3 text-right">Current Outstanding</th>
              <th class="px-4 py-3">Payment Status</th>
              <th class="px-4 py-3">Active SOA</th>
              <th class="px-4 py-3 text-right">Details</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-200">
            <template v-for="record in records" :key="record.tax_declaration_id">
              <tr class="align-top hover:bg-gray-50/70">
                <td class="px-4 py-3">
                  <span class="font-semibold text-gray-900">{{ record.taxpayer_name }}</span>
                  <span v-if="record.taxpayer_contact" class="mt-1 block text-gray-500">{{ record.taxpayer_contact }}</span>
                </td>
                <td class="px-4 py-3">
                  <span class="font-mono font-semibold text-primary-800">{{ record.td_number }}</span>
                  <span class="mt-1 block text-gray-600">{{ record.barangay }}</span>
                  <span v-if="record.pin || record.arp_number" class="mt-1 block font-mono text-gray-500">
                    {{ record.pin || record.arp_number }}
                  </span>
                </td>
                <td class="px-4 py-3 text-right font-medium text-gray-800">₱{{ formatCurrency(record.total_assessed_value) }}</td>
                <td class="px-4 py-3 text-right font-bold" :class="record.outstanding_principal > 0 ? 'text-amber-700' : 'text-emerald-700'">
                  ₱{{ formatCurrency(record.outstanding_principal) }}
                </td>
                <td class="px-4 py-3">
                  <span :class="['rounded-full px-2 py-1 text-[10px] font-bold', paymentStatusClass(record.payment_status)]">
                    {{ record.payment_status }}
                  </span>
                </td>
                <td class="px-4 py-3">
                  <template v-if="record.active_soa">
                    <span class="font-mono font-semibold text-gray-800">{{ record.active_soa.soa_no }}</span>
                    <span class="mt-1 block text-gray-500">{{ formatSoaStatus(record.active_soa.status) }}</span>
                    <span class="mt-1 block font-semibold text-gray-700">₱{{ formatCurrency(record.active_soa.total_amount_due) }}</span>
                    <BillingWorkflowProgress class="mt-2" :status="record.active_soa.status" />
                  </template>
                  <span v-else class="text-gray-400">No active SOA</span>
                </td>
                <td class="px-4 py-3 text-right">
                  <button
                    type="button"
                    :aria-expanded="expandedId === record.tax_declaration_id"
                    @click="toggleDetails(record.tax_declaration_id)"
                    class="rounded-lg border border-gray-200 px-3 py-1.5 font-semibold text-primary-700 hover:bg-primary-50"
                  >
                    {{ expandedId === record.tax_declaration_id ? 'Hide' : 'View' }}
                  </button>
                </td>
              </tr>
              <tr v-if="expandedId === record.tax_declaration_id">
                <td colspan="7" class="bg-gray-50 p-4">
                  <div v-if="detailsLoading" class="py-5 text-center text-gray-500">Loading account details...</div>
                  <div v-else-if="detailsError" role="alert" class="rounded-lg bg-red-50 p-3 text-red-800">
                    {{ detailsError }}
                  </div>
                  <div v-else-if="details" class="space-y-5">
                    <div class="grid gap-3 rounded-lg border border-gray-200 bg-white p-3 sm:grid-cols-2 lg:grid-cols-4">
                      <div><span class="block text-gray-500">Registered Owner</span><strong>{{ details.property.owner_name }}</strong></div>
                      <div><span class="block text-gray-500">Taxpayer Contact</span><strong>{{ details.property.taxpayer_contact || '—' }}</strong></div>
                      <div><span class="block text-gray-500">Email</span><strong>{{ details.property.taxpayer_email || '—' }}</strong></div>
                      <div><span class="block text-gray-500">ARP Number</span><strong>{{ details.property.arp_number || '—' }}</strong></div>
                    </div>

                    <section>
                      <h3 class="mb-2 text-xs font-bold uppercase tracking-wide text-gray-700">Tax Bills & Quarterly Balances</h3>
                      <div v-if="details.bills.length === 0" class="rounded-lg border border-gray-200 bg-white p-4 text-gray-500">
                        No tax bills are available for this property.
                      </div>
                      <div v-else class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
                        <table class="w-full min-w-[820px] text-left text-xs">
                          <thead class="bg-gray-100 text-gray-600">
                            <tr>
                              <th class="px-3 py-2">Tax Year / Quarter</th>
                              <th class="px-3 py-2">Due Date</th>
                              <th class="px-3 py-2 text-right">Basic Due</th>
                              <th class="px-3 py-2 text-right">SEF Due</th>
                              <th class="px-3 py-2 text-right">Principal Paid</th>
                              <th class="px-3 py-2 text-right">Principal Balance</th>
                              <th class="px-3 py-2">Status</th>
                            </tr>
                          </thead>
                          <tbody class="divide-y divide-gray-100">
                            <tr v-for="installment in billInstallments" :key="installment.key">
                              <td class="px-3 py-2 font-semibold">
                                {{ installment.year }} / Q{{ installment.quarter }}
                                <span v-if="installment.isFuture" class="ml-1 rounded bg-blue-50 px-1.5 py-0.5 text-[9px] text-blue-700">Advance</span>
                              </td>
                              <td class="px-3 py-2">{{ formatDate(installment.dueDate) }}</td>
                              <td class="px-3 py-2 text-right">₱{{ formatCurrency(installment.basicDue) }}</td>
                              <td class="px-3 py-2 text-right">₱{{ formatCurrency(installment.sefDue) }}</td>
                              <td class="px-3 py-2 text-right">₱{{ formatCurrency(installment.basicPaid + installment.sefPaid) }}</td>
                              <td class="px-3 py-2 text-right font-semibold">₱{{ formatCurrency(installment.balance) }}</td>
                              <td class="px-3 py-2">{{ installment.status }}</td>
                            </tr>
                          </tbody>
                        </table>
                      </div>
                    </section>

                    <div class="grid gap-5 lg:grid-cols-2">
                      <section>
                        <h3 class="mb-2 text-xs font-bold uppercase tracking-wide text-gray-700">Recent Statements of Account</h3>
                        <div v-if="details.statements.length === 0" class="rounded-lg border border-gray-200 bg-white p-4 text-gray-500">
                          No statements are available.
                        </div>
                        <div v-else class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
                          <table class="w-full text-left text-xs">
                            <thead class="bg-gray-100 text-gray-600">
                              <tr><th class="px-3 py-2">SOA</th><th class="px-3 py-2">Status</th><th class="px-3 py-2 text-right">Total Due</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                              <tr v-for="soa in details.statements" :key="soa.soa_no">
                                <td class="px-3 py-2">
                                  <strong class="font-mono">{{ soa.soa_no }}</strong>
                                  <span class="mt-1 block text-gray-500">{{ formatDate(soa.created_at) }}</span>
                                  <span v-if="soa.review_remarks || soa.remarks" class="mt-1 block max-w-xs text-gray-500">
                                    {{ soa.review_remarks || soa.remarks }}
                                  </span>
                                </td>
                                <td class="px-3 py-2">{{ formatSoaStatus(soa.status) }}</td>
                                <td class="px-3 py-2 text-right font-semibold">₱{{ formatCurrency(soa.total_amount_due) }}</td>
                              </tr>
                            </tbody>
                          </table>
                        </div>
                      </section>

                      <section>
                        <h3 class="mb-2 text-xs font-bold uppercase tracking-wide text-gray-700">Recent Payment / Receipt History</h3>
                        <div v-if="details.payments.length === 0" class="rounded-lg border border-gray-200 bg-white p-4 text-gray-500">
                          No payments are recorded.
                        </div>
                        <div v-else class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
                          <table class="w-full text-left text-xs">
                            <thead class="bg-gray-100 text-gray-600">
                              <tr><th class="px-3 py-2">Official Receipt</th><th class="px-3 py-2">Date / Method</th><th class="px-3 py-2 text-right">Amount</th><th class="px-3 py-2">Status</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                              <tr v-for="payment in details.payments" :key="payment.or_number">
                                <td class="px-3 py-2">
                                  <strong class="font-mono">{{ payment.or_number }}</strong>
                                  <span v-if="payment.allocations.length" class="mt-1 block text-gray-500">
                                    {{ payment.allocations.map(item => `${item.taxable_year} Q${item.quarter}`).join(', ') }}
                                  </span>
                                </td>
                                <td class="px-3 py-2">{{ formatDate(payment.payment_date) }}<span class="block text-gray-500">{{ payment.payment_method }}</span></td>
                                <td class="px-3 py-2 text-right font-semibold">₱{{ formatCurrency(payment.amount_paid) }}</td>
                                <td class="px-3 py-2">{{ payment.status }}</td>
                              </tr>
                            </tbody>
                          </table>
                        </div>
                      </section>
                    </div>
                  </div>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>

      <div v-if="!loading && total > 0" class="flex flex-col gap-3 border-t border-gray-200 bg-white px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-xs text-gray-500">Showing {{ records.length }} of {{ total }} property accounts</p>
        <div class="flex items-center gap-2">
          <button
            type="button"
            :disabled="currentPage <= 1 || loading"
            @click="changePage(currentPage - 1)"
            class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 disabled:opacity-40"
          >
            Previous
          </button>
          <span class="px-2 text-xs text-gray-600">Page {{ currentPage }} of {{ lastPage }}</span>
          <button
            type="button"
            :disabled="currentPage >= lastPage || loading"
            @click="changePage(currentPage + 1)"
            class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-700 disabled:opacity-40"
          >
            Next
          </button>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import {
  fetchTreasurerTaxpayerDetails,
  fetchTreasurerTaxpayers,
  type TreasurerTaxpayerDetails,
  type TreasurerTaxpayerRow,
} from '@/services/billingApi'
import BillingWorkflowProgress from '@/components/billing/BillingWorkflowProgress.vue'

const records = ref<TreasurerTaxpayerRow[]>([])
const details = ref<TreasurerTaxpayerDetails | null>(null)
const searchQuery = ref('')
const errorMessage = ref('')
const detailsError = ref('')
const loading = ref(false)
const detailsLoading = ref(false)
const expandedId = ref<string | null>(null)
const currentPage = ref(1)
const lastPage = ref(1)
const total = ref(0)
const perPage = 15

const billInstallments = computed(() => details.value?.bills.flatMap(bill =>
  bill.installments.map(installment => ({
    key: `${bill.taxable_year}-${installment.quarter}`,
    year: bill.taxable_year,
    quarter: installment.quarter,
    dueDate: installment.due_date,
    basicDue: installment.basic_due,
    sefDue: installment.sef_due,
    basicPaid: installment.basic_paid,
    sefPaid: installment.sef_paid,
    balance: installment.principal_balance,
    status: installment.status,
    isFuture: bill.is_future_year,
  }))
) ?? [])

const loadRecords = async (page = 1) => {
  loading.value = true
  errorMessage.value = ''
  expandedId.value = null
  details.value = null

  try {
    const result = await fetchTreasurerTaxpayers({
      q: searchQuery.value.trim() || undefined,
      page,
      per_page: perPage,
    })
    records.value = result.data
    currentPage.value = result.current_page
    lastPage.value = result.last_page
    total.value = result.total
  } catch (error) {
    console.error('Failed to load Treasurer taxpayer register:', error)
    errorMessage.value = 'Unable to load taxpayer accounts. Please try again.'
  } finally {
    loading.value = false
  }
}

const searchRecords = () => loadRecords(1)
const refreshRecords = () => loadRecords(currentPage.value)
const changePage = (page: number) => loadRecords(page)

const toggleDetails = async (taxDeclarationId: string) => {
  if (expandedId.value === taxDeclarationId) {
    expandedId.value = null
    details.value = null
    detailsError.value = ''
    return
  }

  expandedId.value = taxDeclarationId
  details.value = null
  detailsError.value = ''
  detailsLoading.value = true
  try {
    details.value = await fetchTreasurerTaxpayerDetails(taxDeclarationId)
  } catch (error) {
    console.error('Failed to load taxpayer account details:', error)
    detailsError.value = 'Unable to load this account’s details. Please try again.'
  } finally {
    detailsLoading.value = false
  }
}

const formatCurrency = (amount: number) =>
  new Intl.NumberFormat('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(amount || 0))

const formatDate = (value: string | null) =>
  value ? new Date(value).toLocaleDateString('en-PH') : '—'

const formatSoaStatus = (status: string) => ({
  PendingApproval: 'Pending Treasurer Review',
  Issued: 'Issued for Payment',
  Settled: 'Settled',
  Denied: 'Denied',
  Superseded: 'Superseded',
}[status] || status)

const paymentStatusClass = (status: TreasurerTaxpayerRow['payment_status']) => ({
  'Fully Paid': 'bg-emerald-100 text-emerald-800',
  Partial: 'bg-amber-100 text-amber-800',
  Unpaid: 'bg-rose-100 text-rose-800',
}[status])

onMounted(() => loadRecords())
</script>
