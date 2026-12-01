<template>
  <div class="p-3 sm:p-6 space-y-5 sm:space-y-6 max-w-7xl mx-auto">
    <!-- Welcome Header / Taxpayer Banner -->
    <div class="bg-gradient-to-r from-primary-800 to-primary-900 rounded-2xl shadow-md p-4 sm:p-6 text-white flex flex-col md:flex-row md:items-center justify-between gap-4">
      <div>
        <div class="flex items-center gap-2">
          <span class="px-2.5 py-0.5 bg-primary-700/80 text-primary-200 text-xs font-semibold rounded-full uppercase">
            Official Taxpayer Portal
          </span>
          <span class="text-xs text-primary-200">Republic of the Philippines</span>
        </div>
        <h2 class="text-2xl sm:text-3xl font-bold mt-1">
          Welcome, {{ duesData?.taxpayer?.name || authStore.currentUser?.fullName || 'Valued Taxpayer' }}
        </h2>
        <p class="text-sm text-primary-200 mt-0.5">
          View your registered properties, annual tax dues, payment history, and submit property declaration documents online.
        </p>
        <div class="flex flex-wrap gap-2.5 mt-3">
          <router-link
            to="/taxpayer/declarations/new"
            class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white text-primary-900 hover:bg-primary-50 text-xs font-semibold rounded-lg shadow-sm transition"
          >
            + Submit Property Declaration &amp; Docs
          </router-link>
          <router-link
            to="/taxpayer/declarations"
            class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white/15 hover:bg-white/25 text-white border border-white/25 text-xs font-semibold rounded-lg transition"
          >
            Track My Submissions
          </router-link>
        </div>
      </div>

      <!-- Outstanding Balance Highlight -->
      <div class="bg-white/10 backdrop-blur border border-white/20 rounded-xl p-4 w-full md:w-auto text-left md:text-right">
        <span class="text-xs text-primary-200 uppercase tracking-wider block">Total Amount to be Paid After Discounts</span>
        <p class="text-2xl sm:text-3xl font-extrabold text-white mt-1">
          ₱{{ formatCurrency(duesData?.total_outstanding || 0) }}
        </p>
        <span class="text-[11px] text-primary-300 block mt-0.5">
          Before discounts: ₱{{ formatCurrency(duesData?.total_outstanding_before_discounts || 0) }}
        </span>
        <span class="text-[11px] text-primary-300 block">
          Estimated discounts: ₱{{ formatCurrency(duesData?.estimated_discount_total || 0) }} across all declarations
        </span>
      </div>
    </div>

    <!-- Portal Navigation Tabs -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-2 sm:p-4">
      <div class="grid grid-cols-2 sm:flex sm:flex-wrap gap-2">
        <button
          v-for="tab in portalTabs"
          :key="tab.id"
          @click="activeTab = tab.id"
          :class="[
            'min-w-0 justify-center px-2.5 sm:px-4 py-2 text-xs sm:text-sm text-center font-semibold rounded-lg transition flex items-center gap-2',
            activeTab === tab.id
              ? 'bg-primary-600 text-white shadow-sm'
              : 'text-gray-600 hover:bg-gray-100'
          ]"
        >
          <span>{{ tab.name }}</span>
        </button>
      </div>
    </div>

    <!-- Content Sections -->
    <div class="space-y-6">
      <!-- TAB 1: MY PROPERTIES & DUES -->
      <div v-if="activeTab === 'properties'" class="space-y-4">
        <div v-if="loadingDues" class="p-12 text-center text-gray-500 bg-white rounded-xl border border-gray-200">
          <svg class="animate-spin h-8 w-8 mx-auto text-primary-600 mb-2" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
          </svg>
          Loading your declared properties...
        </div>

        <div v-else-if="!duesData?.properties || duesData.properties.length === 0" class="p-12 text-center text-gray-500 bg-white rounded-xl border border-gray-200 space-y-3">
          <p class="text-base font-semibold text-gray-800">No Real Properties Linked to Account Yet</p>
          <p class="text-xs text-gray-500 max-w-md mx-auto">
            You can declare a property and submit your supporting documents online, or track an in-progress declaration.
          </p>
          <div class="flex justify-center gap-2.5 pt-1 flex-wrap">
            <router-link
              to="/taxpayer/declarations/new"
              class="px-4 py-2 text-xs font-semibold text-white bg-primary-800 hover:bg-primary-900 rounded-lg transition"
            >
              Submit New Property Declaration
            </router-link>
            <router-link
              to="/taxpayer/declarations"
              class="px-4 py-2 text-xs font-semibold text-primary-800 border border-primary-200 hover:bg-primary-50 rounded-lg transition"
            >
              View My Submissions
            </router-link>
          </div>
        </div>

        <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div
            v-for="prop in duesData.properties"
            :key="prop.tax_declaration_id"
            class="bg-white rounded-xl shadow-sm border border-gray-200 p-5 space-y-4 hover:shadow-md transition"
          >
            <div class="flex items-start justify-between border-b border-gray-100 pb-3">
              <div>
                <span class="text-xs text-gray-500 block">Tax Declaration Number</span>
                <h4 class="font-mono font-bold text-lg text-primary-800">{{ prop.td_number }}</h4>
                <p class="text-xs text-gray-600 mt-0.5">Barangay {{ prop.barangay }}</p>
                <p v-if="prop.pin" class="text-xs text-gray-500 font-mono">PIN: {{ prop.pin }}</p>
              </div>
              <span
                :class="[
                  'px-2.5 py-1 rounded-full text-xs font-semibold',
                  (prop.total_due ?? prop.outstanding_balance ?? prop.outstanding_principal) > 0 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'
                ]"
              >
                {{ (prop.total_due ?? prop.outstanding_balance ?? prop.outstanding_principal) > 0 ? 'Unpaid Balance' : 'Current / Paid' }}
              </span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
              <div class="bg-gray-50 p-2.5 rounded-lg">
                <span class="text-gray-500 block">Total Assessed Value</span>
                <strong class="text-gray-900 text-sm">₱{{ formatCurrency(prop.total_assessed_value) }}</strong>
              </div>
              <div class="bg-gray-50 p-2.5 rounded-lg">
                <span class="text-gray-500 block">Amount to be Paid After Discount</span>
                <strong class="text-gray-900 text-sm" :class="(prop.total_due ?? prop.outstanding_balance) > 0 ? 'text-amber-700' : 'text-emerald-700'">
                  ₱{{ formatCurrency(prop.total_due ?? prop.outstanding_balance ?? prop.outstanding_principal) }}
                </strong>
                <span v-if="prop.estimated_discount_total > 0" class="text-[10px] text-emerald-700 block mt-0.5">
                  Estimated discount: ₱{{ formatCurrency(prop.estimated_discount_total) }}
                </span>
                <span v-if="prop.active_soa" class="text-[10px] text-blue-700 block mt-0.5 font-medium">As per {{ prop.active_soa.soa_no }}</span>
                <span v-else-if="(prop.total_due ?? prop.outstanding_balance) > 0" class="text-[10px] text-gray-500 block mt-0.5">As per Tax Bill</span>
              </div>
            </div>

            <!-- Active Statement If Any -->
            <div v-if="prop.active_soa" class="bg-blue-50/70 border border-blue-200 rounded-lg p-3 text-xs text-blue-900 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div>
                <span class="font-bold">Active SOA: {{ prop.active_soa.soa_no }}</span>
                <span class="block text-blue-700 text-[11px]">Due after estimated discount: ₱{{ formatCurrency(prop.active_soa.estimated_amount_due) }}</span>
                <span v-if="prop.active_soa.estimated_discount_total > 0" class="block text-emerald-700 text-[10px]">
                  Estimated discount: ₱{{ formatCurrency(prop.active_soa.estimated_discount_total) }}
                </span>
              </div>
              <button
                @click="openSoaModal(prop.active_soa.id)"
                class="w-full sm:w-auto px-2.5 py-2 sm:py-1 text-xs font-semibold bg-white text-blue-700 border border-blue-300 rounded shadow-sm hover:bg-blue-50"
              >
                View Statement
              </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <label class="text-xs font-medium text-gray-700">
                Calculate through tax year
                <select
                  :value="estimateYearFor(prop.tax_declaration_id)"
                  @change="setEstimateYear(prop.tax_declaration_id, Number(($event.target as HTMLSelectElement).value))"
                  class="mt-1 w-full px-2.5 py-2 border border-gray-300 rounded-lg bg-white text-gray-900"
                >
                  <option v-for="year in advanceEstimateYears" :key="year" :value="year">{{ year }}</option>
                </select>
              </label>
              <label class="text-xs font-medium text-gray-700">
                Through quarter
                <select
                  :value="estimateQuarterFor(prop.tax_declaration_id)"
                  @change="setEstimateQuarter(prop.tax_declaration_id, Number(($event.target as HTMLSelectElement).value))"
                  class="mt-1 w-full px-2.5 py-2 border border-gray-300 rounded-lg bg-white text-gray-900"
                >
                  <option
                    v-for="quarter in [1, 2, 3, 4]"
                    :key="quarter"
                    :value="quarter"
                    :disabled="estimateYearFor(prop.tax_declaration_id) === estimateCurrentYear && quarter < estimateCurrentQuarter"
                  >
                    Q{{ quarter }}
                  </option>
                </select>
              </label>
            </div>

            <button
              type="button"
              :disabled="estimateLoadingId === prop.tax_declaration_id"
              @click="loadAdvanceEstimate(prop.tax_declaration_id)"
              class="w-full px-3 py-2 text-xs font-semibold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg disabled:opacity-50"
            >
              {{ estimateLoadingId === prop.tax_declaration_id ? 'Calculating estimate…' : `Estimate total through ${estimateYearFor(prop.tax_declaration_id)} Q${estimateQuarterFor(prop.tax_declaration_id)}` }}
            </button>

            <p v-if="estimateErrors[prop.tax_declaration_id]" class="text-xs text-red-700">
              {{ estimateErrors[prop.tax_declaration_id] }}
            </p>

            <div v-if="advanceEstimates[prop.tax_declaration_id]" class="rounded-lg border border-emerald-200 bg-emerald-50/60 p-3 space-y-2">
              <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2">
                <div>
                  <p class="text-xs font-bold text-emerald-900">Estimated total payable</p>
                  <p class="text-[11px] text-emerald-800">Includes overdue balances and unpaid installments through {{ advanceEstimates[prop.tax_declaration_id].target_year }} Q{{ advanceEstimates[prop.tax_declaration_id].target_quarter }}.</p>
                </div>
                <strong class="text-sm text-emerald-900 sm:whitespace-nowrap">
                  ₱{{ formatCurrency(advanceEstimates[prop.tax_declaration_id].total_payable) }}
                </strong>
              </div>
              <div class="grid grid-cols-2 gap-2 text-[11px] text-gray-700">
                <span>Overdue balance</span>
                <strong class="text-right">₱{{ formatCurrency(advanceEstimates[prop.tax_declaration_id].overdue_balance) }}</strong>
                <span>Estimated discount</span>
                <strong class="text-right">₱{{ formatCurrency(advanceEstimates[prop.tax_declaration_id].discount_total) }}</strong>
              </div>
              <div class="overflow-x-auto border-t border-emerald-200 pt-2">
                <table class="min-w-[620px] w-full text-[11px]">
                  <thead class="text-left text-emerald-900">
                    <tr>
                      <th class="py-1">Tax year</th>
                      <th class="py-1">Status</th>
                      <th class="py-1">Through</th>
                      <th class="py-1 text-right">Principal</th>
                      <th class="py-1 text-right">Penalty</th>
                      <th class="py-1 text-right">Discount</th>
                      <th class="py-1 text-right">Total</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-emerald-100 text-gray-700">
                    <tr v-for="year in advanceEstimates[prop.tax_declaration_id].years" :key="year.taxable_year">
                      <td class="py-1">{{ year.taxable_year }}</td>
                      <td class="py-1">{{ year.status }}</td>
                      <td class="py-1">Q{{ year.through_quarter }}</td>
                      <td class="py-1 text-right">₱{{ formatCurrency(year.principal) }}</td>
                      <td class="py-1 text-right">₱{{ formatCurrency(year.penalty) }}</td>
                      <td class="py-1 text-right">₱{{ formatCurrency(year.discount) }}</td>
                      <td class="py-1 text-right font-semibold">₱{{ formatCurrency(year.total) }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <p class="text-[10px] text-gray-500">Estimate as of {{ formatDate(advanceEstimates[prop.tax_declaration_id].as_of_date) }}. Final amount is subject to an issued Statement of Account.</p>
            </div>
          </div>
        </div>
      </div>

      <!-- TAB 2: ANNUAL TAX BILLS -->
      <div v-if="activeTab === 'bills'" class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="p-4 border-b border-gray-200">
          <h3 class="font-bold text-gray-900">Annual Tax Bills & Quarterly Schedules</h3>
          <p class="text-xs text-gray-500">Breakdown of 1% Basic Tax and 1% Special Education Fund (SEF)</p>
        </div>

        <div v-if="loadingBills" class="p-8 text-center text-gray-500">
          Loading tax bills...
        </div>

        <div v-else-if="bills.length === 0" class="p-8 text-center text-gray-500">
          No tax bills generated yet.
        </div>

        <div v-else class="divide-y divide-gray-200">
          <div v-for="b in paginatedBills" :key="b.id" class="p-5 space-y-3">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
              <div>
                <div class="flex items-center gap-2">
                  <span class="font-mono font-bold text-primary-800 text-sm">Bill # {{ b.bill_no }}</span>
                  <span class="font-semibold text-gray-900 text-sm">&bull; Tax Year {{ b.taxable_year }}</span>
                  <span
                    :class="[
                      'px-2 py-0.5 rounded text-[11px] font-semibold',
                      b.status === 'Paid' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'
                    ]"
                  >
                    {{ b.status }}
                  </span>
                </div>
                <p class="text-xs text-gray-500 mt-0.5">
                  TD No: {{ b.tax_declaration?.td_number }} ({{ b.tax_declaration?.barangay }})
                  &bull; Assessed Value: ₱{{ formatCurrency(b.assessed_value) }}
                </p>
              </div>

              <div class="text-left sm:text-right">
                <span class="text-xs text-gray-500 block">Total Annual Tax Due</span>
                <span class="text-base font-bold text-gray-900">₱{{ formatCurrency(b.total_tax) }}</span>
              </div>
            </div>

            <!-- Installment Cards -->
            <div class="grid grid-cols-1 min-[400px]:grid-cols-2 sm:grid-cols-4 gap-2 pt-2">
              <div
                v-for="inst in b.installments"
                :key="inst.id"
                :class="[
                  'p-2.5 rounded-lg border text-xs',
                  inst.status === 'Paid'
                    ? 'bg-emerald-50/60 border-emerald-200 text-emerald-900'
                    : 'bg-gray-50 border-gray-200 text-gray-800'
                ]"
              >
                <div class="flex justify-between items-center font-semibold">
                  <span>Q{{ inst.quarter }} Installment</span>
                  <span
                    :class="[
                      'px-1.5 py-0.2 rounded text-[10px]',
                      inst.status === 'Paid' ? 'bg-emerald-200 text-emerald-900 font-bold' : 'bg-gray-200 text-gray-700'
                    ]"
                  >
                    {{ inst.status }}
                  </span>
                </div>
                <p class="text-gray-500 text-[11px] mt-1">Due: {{ formatDate(inst.due_date) }}</p>
                <div class="mt-2 flex justify-between font-bold">
                  <span>₱{{ formatCurrency(inst.total_due) }}</span>
                  <span v-if="inst.status === 'Paid'" class="text-emerald-700">Settled</span>
                  <span v-else class="text-amber-700">Bal: ₱{{ formatCurrency(inst.principal_balance) }}</span>
                </div>
              </div>
            </div>
          </div>

          <!-- Pagination for Bills -->
          <div class="p-3 border-t border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <p class="text-xs text-gray-500">
              Showing page {{ billCurrentPage }} of {{ billTotalPages }} ({{ bills.length }} total tax bills, 10 per page)
            </p>
            <div class="flex flex-wrap items-center gap-2">
              <button
                :disabled="billCurrentPage <= 1"
                @click="billCurrentPage--"
                class="px-3 py-1.5 text-xs font-semibold border border-gray-300 rounded-lg disabled:opacity-40 disabled:cursor-not-allowed hover:bg-gray-50 transition"
              >
                &larr; Previous Page
              </button>
              <button
                :disabled="billCurrentPage >= billTotalPages"
                @click="billCurrentPage++"
                class="px-3 py-1.5 text-xs font-semibold border border-gray-300 rounded-lg disabled:opacity-40 disabled:cursor-not-allowed hover:bg-gray-50 transition"
              >
                Next Page &rarr;
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- TAB 3: STATEMENTS OF ACCOUNT -->
      <div v-if="activeTab === 'soas'" class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="p-4 border-b border-gray-200">
          <h3 class="font-bold text-gray-900">Statements of Account (SOA)</h3>
          <p class="text-xs text-gray-500">Official billing notices issued by the Municipal Revenue Office</p>
        </div>

        <div v-if="loadingSoas" class="p-8 text-center text-gray-500">
          Loading statements...
        </div>

        <div v-else-if="activeSoasList.length === 0" class="p-8 text-center text-gray-500">
          No statements issued for your account yet.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="min-w-[820px] w-full text-left text-xs border-collapse">
            <thead>
              <tr class="bg-gray-50 text-gray-600 font-semibold border-b border-gray-200 uppercase">
                <th class="py-2.5 px-4">SOA Number</th>
                <th class="py-2.5 px-4">TD Number</th>
                <th class="py-2.5 px-4 text-right">Principal</th>
                <th class="py-2.5 px-4 text-right">Penalty</th>
                <th class="py-2.5 px-4 text-right">Total Due</th>
                <th class="py-2.5 px-4">Valid Until</th>
                <th class="py-2.5 px-4 text-center">Status</th>
                <th class="py-2.5 px-4 text-center">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="s in paginatedSoas" :key="s.id" class="hover:bg-gray-50">
                <td class="py-2.5 px-4 font-mono font-bold text-primary-700">{{ s.soa_no }}</td>
                <td class="py-2.5 px-4 font-mono text-gray-800">{{ s.td_number }}</td>
                <td class="py-2.5 px-4 text-right font-medium">₱{{ formatCurrency(s.total_principal) }}</td>
                <td class="py-2.5 px-4 text-right text-amber-700 font-medium">₱{{ formatCurrency(s.total_penalty) }}</td>
                <td class="py-2.5 px-4 text-right font-bold text-gray-900">₱{{ formatCurrency(s.total_amount_due) }}</td>
                <td class="py-2.5 px-4 text-gray-600">{{ formatDate(s.valid_until) }}</td>
                <td class="py-2.5 px-4 text-center">
                  <span
                    :class="[
                      'px-2 py-0.5 rounded text-[11px] font-semibold',
                      s.status === 'Issued' ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-800'
                    ]"
                  >
                    {{ s.status }}
                  </span>
                </td>
                <td class="py-2.5 px-4 text-center">
                  <button
                    @click="openSoaModal(s.id)"
                    class="px-2.5 py-1 text-xs font-semibold text-primary-700 bg-primary-50 hover:bg-primary-100 rounded"
                  >
                    View Statement
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Pagination for SOAs -->
        <div class="p-3 border-t border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <p class="text-xs text-gray-500">
            Showing page {{ soaCurrentPage }} of {{ soaTotalPages }} ({{ activeSoasList.length }} total statements, 10 per page)
          </p>
          <div class="flex flex-wrap items-center gap-2">
            <button
              :disabled="soaCurrentPage <= 1"
              @click="soaCurrentPage--"
              class="px-3 py-1.5 text-xs font-semibold border border-gray-300 rounded-lg disabled:opacity-40 disabled:cursor-not-allowed hover:bg-gray-50 transition"
            >
              &larr; Previous Page
            </button>
            <button
              :disabled="soaCurrentPage >= soaTotalPages"
              @click="soaCurrentPage++"
              class="px-3 py-1.5 text-xs font-semibold border border-gray-300 rounded-lg disabled:opacity-40 disabled:cursor-not-allowed hover:bg-gray-50 transition"
            >
              Next Page &rarr;
            </button>
          </div>
        </div>
      </div>

      <!-- TAB 4: PAYMENT HISTORY & OFFICIAL RECEIPTS -->
      <div v-if="activeTab === 'payments'" class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="p-4 border-b border-gray-200">
          <h3 class="font-bold text-gray-900">Payment History & Official Receipts</h3>
          <p class="text-xs text-gray-500">Historical records of paid property taxes and official receipts</p>
        </div>

        <div v-if="loadingPayments" class="p-8 text-center text-gray-500">
          Loading payment history...
        </div>

        <div v-else-if="payments.length === 0" class="p-8 text-center text-gray-500">
          No payment transactions found.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="min-w-[760px] w-full text-left text-xs border-collapse">
            <thead>
              <tr class="bg-gray-50 text-gray-600 font-semibold border-b border-gray-200 uppercase">
                <th class="py-2.5 px-4">Payment Date</th>
                <th class="py-2.5 px-4">OR Number</th>
                <th class="py-2.5 px-4">TD Number</th>
                <th class="py-2.5 px-4">Method</th>
                <th class="py-2.5 px-4 text-right">Discount</th>
                <th class="py-2.5 px-4 text-right">Amount Paid</th>
                <th class="py-2.5 px-4 text-center">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="p in paginatedPayments" :key="p.id" class="hover:bg-gray-50">
                <td class="py-2.5 px-4">{{ formatDate(p.payment_date) }}</td>
                <td class="py-2.5 px-4 font-mono font-bold text-primary-700">{{ p.or_number }}</td>
                <td class="py-2.5 px-4 font-mono text-gray-800">{{ p.tax_declaration?.td_number || '-' }}</td>
                <td class="py-2.5 px-4 text-gray-600">{{ p.payment_method }}</td>
                <td class="py-2.5 px-4 text-right text-blue-700 font-medium">₱{{ formatCurrency(p.discount_amount) }}</td>
                <td class="py-2.5 px-4 text-right font-bold text-emerald-700">₱{{ formatCurrency(p.amount_paid) }}</td>
                <td class="py-2.5 px-4 text-center">
                  <button
                    @click="openReceiptModal(p)"
                    class="px-2.5 py-1 text-xs font-semibold text-primary-700 bg-primary-50 hover:bg-primary-100 rounded"
                  >
                    View Receipt
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Pagination for Payments -->
        <div class="p-3 border-t border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <p class="text-xs text-gray-500">
            Showing page {{ paymentCurrentPage }} of {{ paymentTotalPages }} ({{ payments.length }} total payments, 10 per page)
          </p>
          <div class="flex flex-wrap items-center gap-2">
            <button
              :disabled="paymentCurrentPage <= 1"
              @click="paymentCurrentPage--"
              class="px-3 py-1.5 text-xs font-semibold border border-gray-300 rounded-lg disabled:opacity-40 disabled:cursor-not-allowed hover:bg-gray-50 transition"
            >
              &larr; Previous Page
            </button>
            <button
              :disabled="paymentCurrentPage >= paymentTotalPages"
              @click="paymentCurrentPage++"
              class="px-3 py-1.5 text-xs font-semibold border border-gray-300 rounded-lg disabled:opacity-40 disabled:cursor-not-allowed hover:bg-gray-50 transition"
            >
              Next Page &rarr;
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Official Receipt Modal -->
    <OfficialReceiptModal
      :visible="showReceiptModal"
      :receipt="viewingPayment"
      :payment-id="viewingPaymentId"
      :can-print="false"
      @close="showReceiptModal = false"
    />

    <!-- SOA Document Modal -->
    <SoaDocumentModal
      :visible="showSoaModal"
      :soa-id="viewingSoaId"
      :can-print="false"
      @close="showSoaModal = false"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useAuthStore } from '@/stores/auth'
import {
  fetchMyDues,
  fetchMyBills,
  fetchMySoas,
  fetchMyPayments,
  fetchAdvancePaymentEstimate,
  type AdvancePaymentEstimate,
  type TaxBillData,
  type StatementOfAccountData,
  type PaymentData,
} from '@/services/billingApi'
import OfficialReceiptModal from '@/components/billing/OfficialReceiptModal.vue'
import SoaDocumentModal from '@/components/billing/SoaDocumentModal.vue'

const authStore = useAuthStore()

const activeTab = ref('properties')
const portalTabs = [
  { id: 'properties', name: 'My Properties & Dues' },
  { id: 'bills', name: 'Annual Tax Bills' },
  { id: 'soas', name: 'Statements of Account (SOA)' },
  { id: 'payments', name: 'Payment History & Receipts' },
]

const pageSize = 10

const duesData = ref<any>(null)
const loadingDues = ref(false)
const advanceEstimates = ref<Record<string, AdvancePaymentEstimate>>({})
const estimateErrors = ref<Record<string, string>>({})
const estimateLoadingId = ref<string | null>(null)
const estimateCurrentYear = new Date().getFullYear()
const estimateCurrentQuarter = Math.ceil((new Date().getMonth() + 1) / 3)
const advanceEstimateYears = [0, 1, 2, 3].map(offset => estimateCurrentYear + offset)
const selectedEstimateYears = ref<Record<string, number>>({})
const selectedEstimateQuarters = ref<Record<string, number>>({})

const bills = ref<TaxBillData[]>([])
const loadingBills = ref(false)
const billCurrentPage = ref(1)
const billTotalPages = computed(() => Math.ceil(bills.value.length / pageSize) || 1)
const paginatedBills = computed(() =>
  bills.value.slice((billCurrentPage.value - 1) * pageSize, billCurrentPage.value * pageSize)
)

const soas = ref<StatementOfAccountData[]>([])
const loadingSoas = ref(false)
const soaCurrentPage = ref(1)
const activeSoasList = computed(() => soas.value.filter(s => s.status !== 'Superseded'))
const soaTotalPages = computed(() => Math.ceil(activeSoasList.value.length / pageSize) || 1)
const paginatedSoas = computed(() =>
  activeSoasList.value.slice((soaCurrentPage.value - 1) * pageSize, soaCurrentPage.value * pageSize)
)

const payments = ref<PaymentData[]>([])
const loadingPayments = ref(false)
const paymentCurrentPage = ref(1)
const paymentTotalPages = computed(() => Math.ceil(payments.value.length / pageSize) || 1)
const paginatedPayments = computed(() =>
  payments.value.slice((paymentCurrentPage.value - 1) * pageSize, paymentCurrentPage.value * pageSize)
)

// Modals
const showReceiptModal = ref(false)
const viewingPayment = ref<PaymentData | null>(null)
const viewingPaymentId = ref('')
const showSoaModal = ref(false)
const viewingSoaId = ref('')

const loadAllData = async () => {
  loadingDues.value = true
  loadingBills.value = true
  loadingSoas.value = true
  loadingPayments.value = true

  try {
    const [duesRes, billsRes, soasRes, paymentsRes] = await Promise.all([
      fetchMyDues(),
      fetchMyBills(),
      fetchMySoas(),
      fetchMyPayments(),
    ])

    duesData.value = duesRes
    bills.value = billsRes
    soas.value = soasRes
    payments.value = (paymentsRes || []).filter(p => p.status === 'Posted')
  } catch (err) {
    console.error('Failed to load taxpayer portal data:', err)
  } finally {
    loadingDues.value = false
    loadingBills.value = false
    loadingSoas.value = false
    loadingPayments.value = false
  }
}

const openReceiptModal = (p: PaymentData) => {
  viewingPayment.value = p
  viewingPaymentId.value = p.id
  showReceiptModal.value = true
}

const openSoaModal = (id: string) => {
  viewingSoaId.value = id
  showSoaModal.value = true
}

const estimateYearFor = (taxDeclarationId: string) =>
  selectedEstimateYears.value[taxDeclarationId] ?? estimateCurrentYear + 3

const estimateQuarterFor = (taxDeclarationId: string) =>
  selectedEstimateQuarters.value[taxDeclarationId] ?? 4

const setEstimateYear = (taxDeclarationId: string, year: number) => {
  selectedEstimateYears.value = { ...selectedEstimateYears.value, [taxDeclarationId]: year }
  if (year === estimateCurrentYear && estimateQuarterFor(taxDeclarationId) < estimateCurrentQuarter) {
    setEstimateQuarter(taxDeclarationId, estimateCurrentQuarter)
  }
}

const setEstimateQuarter = (taxDeclarationId: string, quarter: number) => {
  selectedEstimateQuarters.value = { ...selectedEstimateQuarters.value, [taxDeclarationId]: quarter }
}

const loadAdvanceEstimate = async (taxDeclarationId: string) => {
  estimateLoadingId.value = taxDeclarationId
  estimateErrors.value = { ...estimateErrors.value, [taxDeclarationId]: '' }
  try {
    advanceEstimates.value = {
      ...advanceEstimates.value,
      [taxDeclarationId]: await fetchAdvancePaymentEstimate(
        taxDeclarationId,
        estimateYearFor(taxDeclarationId),
        estimateQuarterFor(taxDeclarationId),
      ),
    }
  } catch (error: any) {
    estimateErrors.value = {
      ...estimateErrors.value,
      [taxDeclarationId]: error?.response?.data?.message || 'Unable to calculate the advance payment estimate.',
    }
  } finally {
    estimateLoadingId.value = null
  }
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

onMounted(() => {
  loadAllData()
})
</script>
