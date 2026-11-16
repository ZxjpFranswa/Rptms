<template>
  <div class="p-4 sm:p-6 space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h2 class="text-2xl sm:text-3xl font-bold text-gray-900">Statements of Account (SOA)</h2>
        <p class="text-gray-600 mt-1">Generate quarterly statements, review requests, and manage official billing statements</p>
      </div>
      <button
        type="button"
        @click="openQuarterlyBatchModal"
        :disabled="loadingQuarterlyBatchPreview"
        class="inline-flex items-center gap-2 px-5 py-2.5 bg-primary-600 hover:bg-primary-700 text-white font-semibold rounded-lg shadow-sm transition disabled:opacity-50"
      >
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
        </svg>
        {{ loadingQuarterlyBatchPreview ? 'Preparing preview...' : 'Generate Quarterly SOAs' }}
      </button>
    </div>

    <!-- Quarterly SOA Batch Preview -->
    <div
      v-if="showQuarterlyBatchModal && quarterlyBatchPreview"
      class="fixed inset-0 z-50 overflow-y-auto bg-black bg-opacity-50 flex items-center justify-center p-4"
    >
      <div class="bg-white rounded-2xl shadow-xl w-full max-w-xl overflow-hidden">
        <div class="bg-primary-700 text-white px-6 py-4 flex items-center justify-between">
          <div>
            <h3 class="text-lg font-bold">Generate Quarterly SOAs</h3>
            <p class="text-xs text-primary-100 mt-0.5">
              Tax year {{ quarterlyBatchPreview.taxable_year }} · Quarter {{ quarterlyBatchPreview.quarter }}
            </p>
          </div>
          <button type="button" @click="showQuarterlyBatchModal = false" class="text-primary-200 hover:text-white">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <div class="p-6 space-y-4">
          <p class="text-sm text-gray-700">
            This creates one SOA for each active taxable property with unpaid current-quarter installments or arrears.
            Paid installments are excluded.
          </p>

          <div class="grid grid-cols-2 gap-3 text-sm">
            <div class="rounded-lg bg-primary-50 p-3">
              <span class="block text-xs text-primary-700">Eligible properties</span>
              <strong class="text-xl text-primary-900">{{ quarterlyBatchPreview.eligible_count }}</strong>
            </div>
            <div class="rounded-lg bg-amber-50 p-3">
              <span class="block text-xs text-amber-700">Have active SOAs</span>
              <strong class="text-xl text-amber-900">{{ quarterlyBatchPreview.skipped_active_soa_count }}</strong>
            </div>
            <div class="rounded-lg bg-gray-50 p-3">
              <span class="block text-xs text-gray-600">Already generated this quarter</span>
              <strong class="text-xl text-gray-900">{{ quarterlyBatchPreview.skipped_already_generated_count }}</strong>
            </div>
            <div class="rounded-lg bg-gray-50 p-3">
              <span class="block text-xs text-gray-600">No balance due</span>
              <strong class="text-xl text-gray-900">{{ quarterlyBatchPreview.skipped_no_balance_count }}</strong>
            </div>
          </div>

          <p v-if="quarterlyBatchPreview.missing_bill_count > 0" class="rounded-lg bg-blue-50 border border-blue-200 p-3 text-xs text-blue-800">
            Annual bills are missing for {{ quarterlyBatchPreview.missing_bill_count }} eligible properties. The run will create those bills before generating their SOAs.
          </p>
          <p v-if="quarterlyBatchPreview.eligible_count === 0" class="text-sm font-semibold text-gray-700">
            No properties are eligible for a new quarterly SOA.
          </p>
          <p class="rounded-lg bg-amber-50 border border-amber-200 p-3 text-xs text-amber-900">
            SOAs with penalties will wait for Treasurer approval. Properties with an active SOA are skipped, not replaced.
          </p>

          <div class="flex justify-end gap-3 border-t border-gray-200 pt-4">
            <button
              type="button"
              @click="showQuarterlyBatchModal = false"
              class="px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 rounded-lg font-medium"
            >
              Cancel
            </button>
            <button
              type="button"
              @click="generateQuarterlyBatch"
              :disabled="submittingQuarterlyBatch || quarterlyBatchPreview.eligible_count === 0"
              class="px-5 py-2 text-sm text-white bg-primary-600 hover:bg-primary-700 disabled:opacity-50 font-semibold rounded-lg shadow-sm"
            >
              {{ submittingQuarterlyBatch ? 'Generating...' : 'Confirm & Generate' }}
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Notification Banner when SOA is Generated -->
    <div
      v-if="soaSuccessNotice"
      class="bg-emerald-50 border border-emerald-200 text-emerald-900 rounded-xl p-4 flex items-start justify-between gap-3 shadow-sm"
    >
      <div class="flex items-start gap-3">
        <svg class="w-5 h-5 text-emerald-600 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <div>
          <p class="font-bold text-sm text-emerald-900">Statement of Account Generated</p>
          <p class="text-xs text-emerald-800 mt-0.5">{{ soaSuccessNotice }}</p>
        </div>
      </div>
      <button @click="soaSuccessNotice = ''" class="text-emerald-700 hover:text-emerald-900 text-sm font-bold">✕</button>
    </div>

    <!-- Main View Switcher Tabs -->
    <div class="flex items-center gap-3 border-b border-gray-200 pb-2">
      <button
        type="button"
        @click="activeMainTab = 'soas'"
        :class="[
          'px-4 py-2.5 text-sm font-bold rounded-lg transition flex items-center gap-2',
          activeMainTab === 'soas'
            ? 'bg-primary-600 text-white shadow-sm'
            : 'bg-white text-gray-700 hover:bg-gray-100 border border-gray-200'
        ]"
      >
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
        </svg>
        Statements of Account
      </button>

      <button
        type="button"
        @click="activeMainTab = 'requests'"
        :class="[
          'px-4 py-2.5 text-sm font-bold rounded-lg transition flex items-center gap-2 relative',
          activeMainTab === 'requests'
            ? 'bg-amber-600 text-white shadow-sm'
            : 'bg-white text-gray-700 hover:bg-gray-100 border border-gray-200'
        ]"
      >
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        Cashier Advance Requests
        <span
          v-if="pendingRequestsCount > 0"
          :class="[
            'px-2 py-0.5 text-xs font-black rounded-full',
            activeMainTab === 'requests' ? 'bg-white text-amber-800' : 'bg-amber-600 text-white'
          ]"
        >
          {{ pendingRequestsCount }}
        </span>
      </button>
    </div>

    <!-- Pending Cashier Requests Reminder Banner -->
    <div
      v-if="pendingRequestsCount > 0 && activeMainTab === 'soas'"
      class="bg-amber-50 border border-amber-300 rounded-xl p-4 flex items-center justify-between text-xs text-amber-900 shadow-sm"
    >
      <div class="flex items-center gap-3">
        <span class="text-xl">⚠️</span>
        <div>
          <span class="font-bold text-amber-950">
            {{ pendingRequestsCount }} Pending Succeeding Quarters SOA Request(s) from Cashier Desk
          </span>
          <p class="text-amber-800 mt-0.5">Cashiers submitted requests for advance quarterly billings awaiting your generation.</p>
        </div>
      </div>
      <button
        type="button"
        @click="activeMainTab = 'requests'"
        class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-lg shadow-sm transition"
      >
        View & Fulfill Requests &rarr;
      </button>
    </div>

    <!-- SOAs Main View Container -->
    <div v-if="activeMainTab === 'soas'" class="space-y-6">
      <!-- Status Tabs & Filters -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 space-y-4">
      <!-- Status Tabs -->
      <div class="flex flex-wrap gap-2 border-b border-gray-200 pb-3">
        <button
          v-for="tab in statusTabs"
          :key="tab.value"
          @click="selectedStatus = tab.value; loadSoas()"
          :class="[
            'px-4 py-2 text-sm font-medium rounded-lg transition-colors flex items-center gap-2',
            selectedStatus === tab.value
              ? 'bg-primary-50 text-primary-700 font-semibold border border-primary-200'
              : 'text-gray-600 hover:bg-gray-50'
          ]"
        >
          <span>{{ tab.label }}</span>
        </button>
      </div>

      <!-- Search & Filters -->
      <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
        <div>
          <label class="block text-xs font-semibold text-gray-600 mb-1">Search Property or Taxpayer</label>
          <input
            v-model="searchQuery"
            @input="debounceSearch"
            type="text"
            placeholder="Search SOA #, TD #, or Owner..."
            class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:outline-none"
          />
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-600 mb-1">Filter by Barangay</label>
          <select
            v-model="selectedBarangay"
            @change="loadSoas"
            class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:outline-none"
          >
            <option value="">All Barangays</option>
            <option v-for="b in barangays" :key="b" :value="b">{{ b }}</option>
          </select>
        </div>
        <div class="flex items-end">
          <button
            @click="resetFilters"
            class="w-full px-4 py-2 text-sm text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg font-medium transition"
          >
            Reset Filters
          </button>
        </div>
      </div>
    </div>

    <!-- SOAs Table -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
      <div v-if="loading" class="p-8 text-center text-gray-500">
        <svg class="animate-spin h-8 w-8 mx-auto text-primary-600 mb-2" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
        </svg>
        Loading Statements of Account...
      </div>

      <div v-else-if="soas.length === 0" class="p-12 text-center text-gray-500">
        <svg class="w-12 h-12 mx-auto text-gray-400 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
        </svg>
        <p class="text-base font-semibold text-gray-800">No Statements of Account Found</p>
        <p class="text-sm text-gray-500 mt-1">Try adjusting your filters or generate a new SOA for a property.</p>
      </div>

      <div v-else class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
          <thead>
            <tr class="bg-gray-50 text-gray-600 text-xs uppercase font-semibold border-b border-gray-200">
              <th class="py-3 px-4">SOA Number</th>
              <th class="py-3 px-4">Property / TD #</th>
              <th class="py-3 px-4">Taxpayer / Owner</th>
              <th class="py-3 px-4">Barangay</th>
              <th class="py-3 px-4 text-right">Principal</th>
              <th class="py-3 px-4 text-right">Penalty</th>
              <th class="py-3 px-4 text-right">Total Due</th>
              <th class="py-3 px-4">Valid Until</th>
              <th class="py-3 px-4">Status</th>
              <th class="py-3 px-4 text-center">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr
              v-for="soa in soas"
              :key="soa.id"
              class="hover:bg-gray-50/80 transition"
            >
              <td class="py-3 px-4 font-mono font-semibold text-primary-700 whitespace-nowrap">
                {{ soa.soa_no }}
              </td>
              <td class="py-3 px-4 whitespace-nowrap">
                <span class="font-medium text-gray-900">{{ soa.td_number }}</span>
                <span v-if="soa.pin" class="block text-xs text-gray-500 font-mono">PIN: {{ soa.pin }}</span>
              </td>
              <td class="py-3 px-4 text-gray-800 font-medium whitespace-nowrap">
                {{ soa.owner_name }}
              </td>
              <td class="py-3 px-4 text-gray-600 whitespace-nowrap">
                {{ soa.barangay }}
              </td>
              <td class="py-3 px-4 text-right font-medium text-gray-800 whitespace-nowrap">
                ₱{{ formatCurrency(soa.total_principal) }}
              </td>
              <td class="py-3 px-4 text-right font-medium whitespace-nowrap" :class="soa.total_penalty > 0 ? 'text-amber-600' : 'text-gray-500'">
                ₱{{ formatCurrency(soa.total_penalty) }}
              </td>
              <td class="py-3 px-4 text-right font-bold text-gray-900 whitespace-nowrap">
                ₱{{ formatCurrency(soa.total_amount_due) }}
              </td>
              <td class="py-3 px-4 text-gray-600 text-xs whitespace-nowrap">
                {{ formatDate(soa.valid_until) }}
              </td>
              <td class="py-3 px-4 whitespace-nowrap">
                <span
                  :class="[
                    'px-2.5 py-1 text-xs font-semibold rounded-full',
                    getStatusBadgeClass(soa.status)
                  ]"
                >
                  {{ formatStatus(soa.status) }}
                </span>
                <span
                  v-if="soa.status === 'PendingApproval'"
                  class="block text-[11px] text-amber-600 mt-0.5"
                >
                  Forwarded to Treasurer
                </span>
              </td>
              <td class="py-3 px-4 text-center whitespace-nowrap">
                <div class="flex items-center justify-center gap-1.5">
                  <!-- View/Print Document -->
                  <button
                    @click="viewSoaDocument(soa.id)"
                    class="px-2.5 py-1 text-xs font-medium text-primary-700 bg-primary-50 hover:bg-primary-100 rounded-md transition"
                    title="View & Print Official Statement"
                  >
                    View / Print
                  </button>

                  <!-- Revise Denied SOA -->
                  <button
                    v-if="soa.status === 'Denied'"
                    @click="openReviseModal(soa)"
                    class="px-2.5 py-1 text-xs font-medium text-amber-700 bg-amber-50 hover:bg-amber-100 rounded-md transition"
                    title="Revise and Resubmit to Treasurer"
                  >
                    Revise
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div class="p-4 border-t border-gray-200 flex items-center justify-between">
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
  </div>

    <!-- Cashier Advance Requests View -->
    <div v-else class="space-y-6">
      <!-- Requests Summary Cards -->
      <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div class="bg-amber-50 border border-amber-200 p-4 rounded-xl shadow-sm">
          <span class="text-xs font-bold text-amber-700 uppercase tracking-wider block">Pending Review</span>
          <div class="text-2xl font-black text-amber-900 mt-1">{{ pendingRequestsCount }}</div>
          <span class="text-[11px] text-amber-600">Awaiting SOA generation</span>
        </div>
        <div class="bg-emerald-50 border border-emerald-200 p-4 rounded-xl shadow-sm">
          <span class="text-xs font-bold text-emerald-700 uppercase tracking-wider block">Fulfilled</span>
          <div class="text-2xl font-black text-emerald-900 mt-1">{{ fulfilledRequestsCount }}</div>
          <span class="text-[11px] text-emerald-600">SOAs issued to Cashiers</span>
        </div>
        <div class="bg-rose-50 border border-rose-200 p-4 rounded-xl shadow-sm">
          <span class="text-xs font-bold text-rose-700 uppercase tracking-wider block">Declined</span>
          <div class="text-2xl font-black text-rose-900 mt-1">{{ rejectedRequestsCount }}</div>
          <span class="text-[11px] text-rose-600">Rejected requests</span>
        </div>
        <div class="bg-gray-50 border border-gray-200 p-4 rounded-xl shadow-sm">
          <span class="text-xs font-bold text-gray-700 uppercase tracking-wider block">Total Requests</span>
          <div class="text-2xl font-black text-gray-900 mt-1">{{ soaRequests.length }}</div>
          <span class="text-[11px] text-gray-500">Historical advance inquiries</span>
        </div>
      </div>

      <!-- Filters for Requests -->
      <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 flex flex-col sm:flex-row items-center justify-between gap-4">
        <div class="flex items-center gap-2">
          <button
            v-for="st in [
              { label: 'All Requests', value: '' },
              { label: 'Pending Only', value: 'Pending' },
              { label: 'Fulfilled', value: 'Fulfilled' },
              { label: 'Declined', value: 'Rejected' },
            ]"
            :key="st.value"
            @click="selectedRequestStatus = st.value"
            :class="[
              'px-3 py-1.5 text-xs font-semibold rounded-lg transition',
              selectedRequestStatus === st.value
                ? 'bg-amber-600 text-white shadow-sm'
                : 'bg-gray-100 text-gray-700 hover:bg-gray-200'
            ]"
          >
            {{ st.label }}
          </button>
        </div>

        <div class="w-full sm:w-72">
          <input
            v-model="requestSearchQuery"
            type="text"
            placeholder="Search TD, Owner, or Cashier..."
            class="w-full px-3 py-1.5 text-xs border border-gray-300 rounded-lg focus:ring-2 focus:ring-amber-500 focus:outline-none"
          />
        </div>
      </div>

      <!-- Requests Table -->
      <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div v-if="loadingRequests" class="p-8 text-center text-gray-500">
          <svg class="animate-spin h-8 w-8 mx-auto text-amber-600 mb-2" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
          </svg>
          Loading Advance Requests...
        </div>

        <div v-else-if="filteredSoaRequests.length === 0" class="p-12 text-center text-gray-500">
          <p class="text-base font-semibold">No requests found</p>
          <p class="text-xs text-gray-400 mt-1">There are no cashier advance payment requests matching your current filter.</p>
        </div>

        <div v-else class="overflow-x-auto">
          <table class="w-full text-left text-xs">
            <thead class="bg-gray-50 text-gray-600 font-semibold border-b border-gray-200">
              <tr>
                <th class="py-3 px-4">Date / Time</th>
                <th class="py-3 px-4">Property / Tax Declaration</th>
                <th class="py-3 px-4">Requested By</th>
                <th class="py-3 px-4 text-center">Target Quarter</th>
                <th class="py-3 px-4">Reason / Notes</th>
                <th class="py-3 px-4 text-center">Status</th>
                <th class="py-3 px-4 text-center">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="req in filteredSoaRequests" :key="req.id" class="hover:bg-amber-50/30 transition">
                <td class="py-3 px-4 font-mono text-gray-600 whitespace-nowrap">
                  {{ formatDate(req.created_at) }}
                </td>
                <td class="py-3 px-4">
                  <strong class="text-gray-900 block text-xs">{{ req.tax_declaration?.owner_name || '—' }}</strong>
                  <div class="text-[11px] font-mono text-gray-600">TD: {{ req.tax_declaration?.td_number }}</div>
                  <div class="text-[10px] text-gray-400">{{ req.tax_declaration?.barangay }}</div>
                </td>
                <td class="py-3 px-4">
                  <span class="font-medium text-gray-900">{{ req.requester?.full_name || 'Cashier' }}</span>
                  <span class="block text-[10px] text-gray-400">Cashier Desk</span>
                </td>
                <td class="py-3 px-4 text-center">
                  <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                    Year {{ req.target_year || '2026' }} - Up to Q{{ req.target_quarter }} ({{ req.target_quarter === 4 ? 'Full Year' : `Quarter ${req.target_quarter}` }})
                  </span>
                </td>
                <td class="py-3 px-4 max-w-xs text-gray-700">
                  <p class="truncate" :title="req.reason || ''">{{ req.reason || '—' }}</p>
                  <p v-if="req.clerk_remarks" class="text-[10px] text-gray-500 mt-0.5 italic">
                    Clerk: {{ req.clerk_remarks }}
                  </p>
                </td>
                <td class="py-3 px-4 text-center whitespace-nowrap">
                  <span
                    v-if="req.status === 'Pending'"
                    class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800 border border-amber-300"
                  >
                    Pending Review
                  </span>
                  <span
                    v-else-if="req.status === 'Fulfilled'"
                    class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300"
                  >
                    Fulfilled
                  </span>
                  <span
                    v-else
                    class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800 border border-rose-300"
                  >
                    Declined
                  </span>
                </td>
                <td class="py-3 px-4 text-center whitespace-nowrap">
                  <div v-if="req.status === 'Pending'" class="flex items-center justify-center gap-2">
                    <button
                      type="button"
                      @click="handleFulfillRequest(req)"
                      :disabled="fulfillingId === req.id"
                      class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-lg shadow-sm transition disabled:opacity-50 flex items-center gap-1"
                    >
                      <svg v-if="fulfillingId === req.id" class="animate-spin h-3.5 w-3.5" viewBox="0 0 24 24" fill="none">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                      </svg>
                      {{ fulfillingId === req.id ? 'Generating...' : 'Generate SOA' }}
                    </button>
                    <button
                      type="button"
                      @click="openDeclineModal(req)"
                      class="px-3 py-1.5 bg-white border border-rose-300 hover:bg-rose-50 text-rose-700 font-semibold rounded-lg shadow-sm transition"
                    >
                      Decline
                    </button>
                  </div>
                  <div v-else-if="req.status === 'Fulfilled'" class="flex items-center justify-center gap-2">
                    <button
                      v-if="req.statement_of_account_id"
                      type="button"
                      @click="viewSoaDocument(req.statement_of_account_id)"
                      class="px-3 py-1.5 bg-primary-50 border border-primary-200 hover:bg-primary-100 text-primary-700 font-bold rounded-lg shadow-sm transition"
                    >
                      View SOA
                    </button>
                    <span v-else class="text-gray-400 text-[11px]">Fulfilled</span>
                  </div>
                  <div v-else class="text-gray-400 text-[11px]">
                    No action needed
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Decline Modal -->
    <div
      v-if="showDeclineModal"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
    >
      <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl">
        <div class="flex items-center justify-between border-b border-gray-100 pb-3">
          <h3 class="text-base font-bold text-gray-900">Decline Succeeding Quarters Request</h3>
          <button @click="showDeclineModal = false" class="text-gray-400 hover:text-gray-600 font-bold">✕</button>
        </div>

        <p class="text-xs text-gray-600">
          Provide remarks explaining why this advance SOA cannot be generated at this time:
        </p>

        <textarea
          v-model="declineRemarks"
          rows="3"
          placeholder="e.g. Property has unverified assessment updates or tax mapping review required..."
          class="w-full px-3 py-2 text-xs border border-gray-300 rounded-lg focus:ring-2 focus:ring-rose-500 focus:outline-none"
        ></textarea>

        <div class="flex justify-end gap-3 pt-2">
          <button
            type="button"
            @click="showDeclineModal = false"
            class="px-4 py-2 text-xs text-gray-600 hover:bg-gray-100 rounded-lg font-medium"
          >
            Cancel
          </button>
          <button
            type="button"
            @click="submitDeclineRequest"
            :disabled="decliningSubmitting || !declineRemarks.trim()"
            class="px-4 py-2 text-xs bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-lg shadow-sm disabled:opacity-50"
          >
            {{ decliningSubmitting ? 'Declining...' : 'Confirm Decline' }}
          </button>
        </div>
      </div>
    </div>

    <!-- Revise Denied SOA Modal -->
    <div
      v-if="showReviseModal && revisingSoa"
      class="fixed inset-0 z-50 overflow-y-auto bg-black bg-opacity-50 flex items-center justify-center p-4"
    >
      <div class="bg-white rounded-2xl shadow-xl w-full max-w-xl overflow-hidden animate-fadeIn">
        <div class="bg-amber-600 text-white px-6 py-4 flex items-center justify-between">
          <div>
            <h3 class="text-lg font-bold">Revise Denied Statement of Account</h3>
            <p class="text-xs text-amber-100 font-mono mt-0.5">{{ revisingSoa.soa_no }}</p>
          </div>
          <button @click="showReviseModal = false" class="text-amber-200 hover:text-white">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <form @submit.prevent="handleReviseSoa" class="p-6 space-y-4">
          <!-- Treasurer's Denial Reason -->
          <div class="bg-red-50 border border-red-200 rounded-xl p-3.5 text-xs">
            <p class="font-bold text-red-800">Treasurer's Review / Denial Remarks:</p>
            <p class="mt-1 text-red-700 italic font-medium">"{{ revisingSoa.review_remarks || 'Penalty calculation requires adjustment.' }}"</p>
            <p class="mt-1 text-[11px] text-gray-500">Reviewed by: {{ revisingSoa.reviewer?.full_name || 'Municipal Treasurer' }}</p>
          </div>

          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Clerk Revision Notes & Explanation *</label>
            <textarea
              v-model="reviseForm.remarks"
              required
              rows="3"
              placeholder="Explain changes made to address the Treasurer's denial..."
              class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-amber-500 focus:outline-none"
            ></textarea>
          </div>

          <div class="flex justify-end gap-3 pt-3 border-t border-gray-200">
            <button
              type="button"
              @click="showReviseModal = false"
              class="px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 rounded-lg font-medium transition"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="submitting"
              class="px-5 py-2 text-sm text-white bg-amber-600 hover:bg-amber-700 disabled:opacity-50 font-semibold rounded-lg shadow-sm transition"
            >
              {{ submitting ? 'Submitting...' : 'Resubmit to Treasurer' }}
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
import { ref, computed, onMounted } from 'vue'
import {
  fetchSoas,
  previewQuarterlySoaBatchApi,
  generateQuarterlySoaBatchApi,
  reviseSoaApi,
  fetchSoaRequests,
  fulfillSoaRequestApi,
  rejectSoaRequestApi,
  type StatementOfAccountData,
  type QuarterlySoaBatchSummary,
  type SoaRequestData,
} from '@/services/billingApi'
import SoaDocumentModal from '@/components/billing/SoaDocumentModal.vue'

const soas = ref<StatementOfAccountData[]>([])
const loading = ref(false)
const submitting = ref(false)
const totalSoas = ref(0)
const currentPage = ref(1)
const totalPages = ref(1)

const selectedStatus = ref('')
const selectedBarangay = ref('')
const searchQuery = ref('')

const barangays = [
  'Barangay Poblacion',
  'Barangay San Juan',
  'Barangay Santa Maria',
  'Barangay San Pedro',
  'Barangay San Isidro',
]

const statusTabs = [
  { label: 'All Statements', value: '' },
  { label: 'Pending Approval', value: 'PendingApproval' },
  { label: 'Issued (Ready for Payment)', value: 'Issued' },
  { label: 'Denied by Treasurer', value: 'Denied' },
  { label: 'Settled', value: 'Settled' },
]

const soaSuccessNotice = ref('')
const showQuarterlyBatchModal = ref(false)
const loadingQuarterlyBatchPreview = ref(false)
const submittingQuarterlyBatch = ref(false)
const quarterlyBatchPreview = ref<QuarterlySoaBatchSummary | null>(null)

// Revise SOA modal state
const showReviseModal = ref(false)
const revisingSoa = ref<StatementOfAccountData | null>(null)
const reviseForm = ref({
  remarks: '',
})

// Document modal state
const showDocumentModal = ref(false)
const viewingSoaId = ref('')

const loadSoas = async () => {
  loading.value = true
  try {
    const res = await fetchSoas({
      status: selectedStatus.value || undefined,
      barangay: selectedBarangay.value || undefined,
      search: searchQuery.value || undefined,
      page: currentPage.value,
      per_page: 10,
    })
    soas.value = res.data
    totalSoas.value = res.total
    totalPages.value = Math.ceil(res.total / 10) || 1
  } catch (err) {
    console.error('Failed to load SOAs:', err)
  } finally {
    loading.value = false
  }
}

let searchTimer: any = null
const debounceSearch = () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    currentPage.value = 1
    loadSoas()
  }, 350)
}

const resetFilters = () => {
  selectedStatus.value = ''
  selectedBarangay.value = ''
  searchQuery.value = ''
  currentPage.value = 1
  loadSoas()
}

const changePage = (page: number) => {
  currentPage.value = page
  loadSoas()
}

const openQuarterlyBatchModal = async () => {
  loadingQuarterlyBatchPreview.value = true
  try {
    quarterlyBatchPreview.value = await previewQuarterlySoaBatchApi()
    showQuarterlyBatchModal.value = true
  } catch (err: any) {
    alert(err?.response?.data?.message || 'Failed to prepare quarterly SOA preview')
  } finally {
    loadingQuarterlyBatchPreview.value = false
  }
}

const generateQuarterlyBatch = async () => {
  if (!quarterlyBatchPreview.value || quarterlyBatchPreview.value.eligible_count === 0) return
  submittingQuarterlyBatch.value = true
  try {
    const result = await generateQuarterlySoaBatchApi()
    showQuarterlyBatchModal.value = false
    await loadSoas()
    soaSuccessNotice.value = `Quarterly SOA run for Tax Year ${result.taxable_year} Q${result.quarter} completed. Generated ${result.generated_count ?? 0} SOA(s); ${result.pending_approval_count ?? 0} require Treasurer approval. Skipped ${result.skipped_active_soa_count} active and ${result.skipped_already_generated_count} previously generated SOA(s).`
  } catch (err: any) {
    alert(err?.response?.data?.message || 'Failed to generate quarterly SOAs')
  } finally {
    submittingQuarterlyBatch.value = false
  }
}

const openReviseModal = (soa: StatementOfAccountData) => {
  revisingSoa.value = soa
  reviseForm.value.remarks = ''
  showReviseModal.value = true
}

const handleReviseSoa = async () => {
  if (!revisingSoa.value) return
  submitting.value = true
  try {
    await reviseSoaApi(revisingSoa.value.id, {
      remarks: reviseForm.value.remarks,
    })
    showReviseModal.value = false
    await loadSoas()
    alert('Statement of Account has been revised and resubmitted to the Municipal Treasurer.')
  } catch (err: any) {
    alert(err?.response?.data?.message || 'Failed to revise SOA')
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
    case 'Issued': return 'Issued / Approved'
    case 'Denied': return 'Denied by Treasurer'
    case 'Settled': return 'Settled / Paid'
    case 'Superseded': return 'Superseded'
    default: return status
  }
}

const getStatusBadgeClass = (status: string) => {
  switch (status) {
    case 'PendingApproval': return 'bg-amber-100 text-amber-800 border border-amber-200'
    case 'Issued': return 'bg-emerald-100 text-emerald-800 border border-emerald-200'
    case 'Denied': return 'bg-red-100 text-red-800 border border-red-200'
    case 'Settled': return 'bg-blue-100 text-blue-800 border border-blue-200'
    case 'Superseded': return 'bg-gray-100 text-gray-600 border border-gray-200'
    default: return 'bg-gray-100 text-gray-800'
  }
}

// Cashier Advance Requests State & Logic
const activeMainTab = ref<'soas' | 'requests'>('soas')
const soaRequests = ref<SoaRequestData[]>([])
const loadingRequests = ref(false)
const selectedRequestStatus = ref('')
const requestSearchQuery = ref('')
const fulfillingId = ref('')

const showDeclineModal = ref(false)
const decliningRequest = ref<SoaRequestData | null>(null)
const declineRemarks = ref('')
const decliningSubmitting = ref(false)

const pendingRequestsCount = computed(() =>
  soaRequests.value.filter(r => r.status === 'Pending').length
)
const fulfilledRequestsCount = computed(() =>
  soaRequests.value.filter(r => r.status === 'Fulfilled').length
)
const rejectedRequestsCount = computed(() =>
  soaRequests.value.filter(r => r.status === 'Rejected').length
)

const filteredSoaRequests = computed(() => {
  let list = soaRequests.value
  if (selectedRequestStatus.value) {
    list = list.filter(r => r.status === selectedRequestStatus.value)
  }
  if (requestSearchQuery.value.trim()) {
    const q = requestSearchQuery.value.toLowerCase().trim()
    list = list.filter(r =>
      r.tax_declaration?.owner_name?.toLowerCase().includes(q) ||
      r.tax_declaration?.td_number?.toLowerCase().includes(q) ||
      r.requester?.full_name?.toLowerCase().includes(q) ||
      (r.reason && r.reason.toLowerCase().includes(q))
    )
  }
  return list
})

const loadSoaRequests = async () => {
  loadingRequests.value = true
  try {
    soaRequests.value = await fetchSoaRequests()
  } catch (err) {
    console.error('Failed to load SOA requests:', err)
  } finally {
    loadingRequests.value = false
  }
}

const handleFulfillRequest = async (req: SoaRequestData) => {
  fulfillingId.value = req.id
  try {
    const res = await fulfillSoaRequestApi(req.id, {
      remarks: 'Fulfilled advance SOA request from Cashier desk'
    })
    soaSuccessNotice.value = `Statement of Account ${res.statement_of_account.soa_no} successfully generated for ${req.tax_declaration?.owner_name} (covering up to Q${req.target_quarter}). Cashier has been notified.`
    await loadSoaRequests()
    await loadSoas()
  } catch (err: any) {
    alert(err?.response?.data?.message || 'Failed to fulfill SOA request')
  } finally {
    fulfillingId.value = ''
  }
}

const openDeclineModal = (req: SoaRequestData) => {
  decliningRequest.value = req
  declineRemarks.value = ''
  showDeclineModal.value = true
}

const submitDeclineRequest = async () => {
  if (!decliningRequest.value || !declineRemarks.value.trim()) return
  decliningSubmitting.value = true
  try {
    await rejectSoaRequestApi(decliningRequest.value.id, {
      remarks: declineRemarks.value.trim()
    })
    showDeclineModal.value = false
    await loadSoaRequests()
  } catch (err: any) {
    alert(err?.response?.data?.message || 'Failed to decline request')
  } finally {
    decliningSubmitting.value = false
  }
}

onMounted(() => {
  loadSoas()
  loadSoaRequests()
})
</script>
