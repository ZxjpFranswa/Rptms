<template>
  <div class="p-4 sm:p-6 space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h2 class="text-2xl sm:text-3xl font-bold text-gray-900">Statements of Account (SOA)</h2>
        <p class="text-gray-600 mt-1">Generate, track, and manage official real property tax billing statements</p>
      </div>
      <button
        @click="openCreateModal"
        class="inline-flex items-center gap-2 px-5 py-2.5 bg-primary-600 hover:bg-primary-700 text-white font-semibold rounded-lg shadow-sm transition"
      >
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
        </svg>
        Generate SOA
      </button>
    </div>

    <BillingRoleProcess
      title="Revenue Clerk process"
      :steps="[
        'Review cashier advance requests',
        'Verify the property and requested coverage',
        'Generate the SOA with the applicable charges',
        'Submit the SOA to the Treasurer for review',
      ]"
    />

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
                <BillingWorkflowProgress class="mt-2" :status="soa.status" />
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
                  <BillingWorkflowProgress
                    class="mt-2"
                    :status="req.status === 'Pending'
                      ? 'RequestPending'
                      : req.status === 'Rejected'
                      ? 'RequestRejected'
                      : (req.statement_of_account?.status || 'Issued')"
                  />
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

    <!-- Generate SOA Modal -->
    <div
      v-if="showCreateModal"
      class="fixed inset-0 z-50 overflow-y-auto bg-black bg-opacity-50 flex items-center justify-center p-4"
    >
      <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl overflow-hidden animate-fadeIn">
        <div class="bg-primary-700 text-white px-6 py-4 flex items-center justify-between">
          <h3 class="text-lg font-bold">Generate Statement of Account</h3>
          <button @click="showCreateModal = false" class="text-primary-200 hover:text-white">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <form @submit.prevent="handleCreateSoa" class="p-6 space-y-4">
          <!-- Select Taxpayer / Property: Search and Dropdown Side-by-Side -->
          <div class="space-y-2">
            <div class="flex items-center justify-between">
              <label class="block text-xs font-bold text-gray-700 uppercase">
                Select Taxpayer / Property *
              </label>
              <span v-if="allTaxpayersList.length" class="text-[11px] text-primary-700 bg-primary-50 px-2.5 py-0.5 rounded-full font-semibold">
                {{ allTaxpayersList.length }} Registered Taxpayers
              </span>
            </div>

            <!-- Side-by-Side: Search Input (Left) + Dropdown (Right) -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
              <!-- Search Bar -->
              <div class="relative">
                <label class="block text-[11px] font-semibold text-gray-600 mb-1">
                  Search by Name, TD #, or PIN
                </label>
                <div class="relative">
                  <input
                    v-model="createSearchQuery"
                    @input="searchProperties"
                    type="text"
                    placeholder="Type name, TD #, or PIN..."
                    class="w-full pl-9 pr-7 py-2.5 text-xs border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:outline-none bg-white font-medium shadow-xs"
                  />
                  <svg class="w-4 h-4 text-gray-400 absolute left-3 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                  </svg>
                  <button
                    v-if="createSearchQuery"
                    @click="clearSelectedPropertyForSoa"
                    type="button"
                    class="absolute right-2.5 top-2.5 text-gray-400 hover:text-gray-600 text-xs font-bold"
                  >
                    ✕
                  </button>
                </div>

                <!-- Search Results Dropdown List -->
                <div
                  v-if="propertySearchResults.length > 0"
                  class="absolute z-30 left-0 right-0 mt-1 max-h-48 overflow-y-auto bg-white border border-gray-200 rounded-xl shadow-lg divide-y divide-gray-100"
                >
                  <div
                    v-for="prop in propertySearchResults"
                    :key="prop.tax_declaration_id"
                    @click="selectPropertyForSoa(prop)"
                    class="p-2.5 hover:bg-primary-50 cursor-pointer transition text-xs"
                  >
                    <div class="font-bold text-gray-900">{{ prop.owner_name }}</div>
                    <div class="text-[11px] text-gray-500 flex items-center justify-between mt-0.5">
                      <span>TD: <strong class="font-mono text-primary-800">{{ prop.td_number }}</strong> ({{ prop.barangay }})</span>
                      <span class="text-amber-700 font-semibold" v-if="prop.outstanding_principal > 0">₱{{ formatCurrency(prop.outstanding_principal) }} Bal</span>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Dropdown Selector Beside Search -->
              <div>
                <label class="block text-[11px] font-semibold text-gray-600 mb-1">
                  Or Choose from Dropdown
                </label>
                <select
                  v-model="selectedPropertyId"
                  @change="onSelectDropdownProperty"
                  class="w-full px-3 py-2.5 text-xs border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:outline-none bg-white font-medium text-gray-900 shadow-xs"
                >
                  <option value="">-- Choose Taxpayer (Dropdown) --</option>
                  <option
                    v-for="prop in allTaxpayersList"
                    :key="prop.tax_declaration_id"
                    :value="prop.tax_declaration_id"
                  >
                    {{ prop.owner_name }} — TD: {{ prop.td_number }} ({{ prop.barangay }})
                  </option>
                </select>
              </div>
            </div>
          </div>

          <!-- Selected Property Preview -->
          <div v-if="selectedProperty" class="bg-primary-50/60 border border-primary-200 rounded-xl p-4 space-y-2.5 text-xs">
            <div class="flex justify-between items-center border-b border-primary-100 pb-2">
              <div class="flex items-center gap-2">
                <div class="w-6 h-6 rounded-full bg-primary-700 text-white flex items-center justify-center font-bold text-[10px]">
                  ✓
                </div>
                <span class="font-bold text-gray-900 text-sm">{{ selectedProperty.owner_name }}</span>
              </div>
              <span class="px-2 py-0.5 bg-emerald-100 text-emerald-800 rounded text-[11px] font-semibold">Active TD</span>
            </div>
            <div class="grid grid-cols-2 gap-2 text-gray-700">
              <div><span class="text-gray-500">TD Number:</span> <strong class="font-mono text-primary-800 ml-1">{{ selectedProperty.td_number }}</strong></div>
              <div><span class="text-gray-500">Barangay:</span> <span class="font-medium text-gray-900 ml-1">{{ selectedProperty.barangay }}</span></div>
              <div><span class="text-gray-500">Assessed Value:</span> <strong class="ml-1">₱{{ formatCurrency(selectedProperty.total_assessed_value) }}</strong></div>
              <div><span class="text-gray-500">Outstanding Principal:</span> <strong class="text-amber-700 ml-1">₱{{ formatCurrency(selectedProperty.outstanding_principal) }}</strong></div>
              <div v-if="selectedProperty.pin" class="col-span-2"><span class="text-gray-500">PIN:</span> <span class="font-mono text-gray-700 ml-1">{{ selectedProperty.pin }}</span></div>
            </div>
            <!-- If an SOA already exists -->
            <div v-if="selectedProperty.active_soa" class="mt-2 p-2 bg-amber-50 border border-amber-200 rounded-lg text-[11px] text-amber-800">
              Notice: An active SOA (<strong>{{ selectedProperty.active_soa.soa_no }}</strong>) already exists for this TD. Generating a new one will supersede it.
            </div>
          </div>

          <!-- Dates & Options -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">As-Of Date (Computation Base)</label>
              <input
                v-model="createForm.as_of_date"
                @input="updateAsOfDate"
                type="date"
                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:outline-none"
              />
            </div>
            <div>
              <label class="block text-xs font-semibold text-gray-700 mb-1">Validity Date (End of Current Quarter) *</label>
              <input
                v-model="createForm.valid_until"
                type="date"
                readonly
                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg bg-gray-50 text-gray-700 font-medium cursor-not-allowed focus:outline-none"
              />
              <span class="block text-[11px] text-gray-500 mt-1">Fixed to the end of the current quarter.</span>
            </div>
          </div>

          <!-- Quarterly Payment Coverage & Succeeding Quarters Option -->
          <div class="border border-gray-200 bg-gray-50/70 p-3.5 rounded-xl space-y-2.5 text-xs">
            <div class="flex items-center justify-between">
              <span class="font-bold text-gray-800">Quarterly Payment Coverage</span>
              <span class="text-[11px] text-primary-700 bg-primary-50 px-2 py-0.5 rounded font-semibold">
                Current Quarter: Q{{ currentQuarterNum }} ({{ currentYearNum }})
              </span>
            </div>
            <p class="text-[11px] text-gray-600">
              Taxpayers can pay only their current quarter dues or elect to settle succeeding quarters in advance.
            </p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
              <label
                :class="[
                  'p-2.5 border rounded-lg cursor-pointer transition flex items-start gap-2',
                  createForm.coverage_mode === 'current'
                    ? 'border-primary-500 bg-primary-50/40 text-primary-950 font-semibold shadow-xs'
                    : 'border-gray-200 bg-white hover:bg-gray-50 text-gray-700'
                ]"
              >
                <input
                  type="radio"
                  v-model="createForm.coverage_mode"
                  value="current"
                  class="mt-0.5 text-primary-600 focus:ring-primary-500"
                />
                <div>
                  <span class="block font-bold">{{ currentQuarterNum === 4 ? `Current Year Only (${currentYearNum})` : 'Current Quarter Only' }}</span>
                  <span class="block text-[11px] text-gray-500 font-normal">Settle dues through Q{{ currentQuarterNum }} of {{ currentYearNum }} (plus prior overdue years)</span>
                </div>
              </label>

              <label
                :class="[
                  'p-2.5 border rounded-lg cursor-pointer transition flex items-start gap-2',
                  createForm.coverage_mode === 'succeeding'
                    ? 'border-primary-500 bg-primary-50/40 text-primary-950 font-semibold shadow-xs'
                    : 'border-gray-200 bg-white hover:bg-gray-50 text-gray-700'
                ]"
              >
                <input
                  type="radio"
                  v-model="createForm.coverage_mode"
                  value="succeeding"
                  class="mt-0.5 text-primary-600 focus:ring-primary-500"
                />
                <div>
                  <span class="block font-bold">Advance Payment Through Year {{ createForm.target_year }}</span>
                  <span class="block text-[11px] text-gray-500 font-normal">
                    Include overdue/current dues and coverage through the selected year and quarter, up to three future years.
                  </span>
                </div>
              </label>
            </div>

            <div v-if="createForm.coverage_mode === 'succeeding'" class="grid grid-cols-2 gap-3 p-2.5 bg-white border border-primary-200 rounded-lg">
              <label class="text-xs font-semibold text-gray-700">
                Advance through year
                <select
                  v-model.number="createForm.target_year"
                  @change="onTargetYearChange"
                  class="mt-1 w-full px-3 py-1.5 font-medium border border-gray-300 rounded-lg bg-gray-50 focus:bg-white focus:ring-2 focus:ring-primary-500 focus:outline-none"
                >
                  <option v-for="year in succeedingTargetYears" :key="year" :value="year">{{ year }}</option>
                </select>
              </label>
              <label class="text-xs font-semibold text-gray-700">
                Through quarter
                <select
                  v-model.number="createForm.target_quarter"
                  class="mt-1 w-full px-3 py-1.5 font-medium border border-gray-300 rounded-lg bg-gray-50 focus:bg-white focus:ring-2 focus:ring-primary-500 focus:outline-none"
                >
                  <option
                    v-for="quarter in [1, 2, 3, 4]"
                    :key="quarter"
                    :value="quarter"
                    :disabled="createForm.target_year === currentYearNum && quarter < currentQuarterNum"
                  >
                    Q{{ quarter }}{{ quarter === 4 ? ' (Full Year)' : '' }}
                  </option>
                </select>
              </label>
            </div>
          </div>

          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Remarks / Notes</label>
            <textarea
              v-model="createForm.remarks"
              rows="2"
              placeholder="e.g. Generated upon taxpayer request for transfer or clearance..."
              class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:outline-none"
            ></textarea>
          </div>

          <div class="bg-blue-50 border border-blue-200 rounded-xl p-3 flex gap-3 items-start text-xs text-blue-800">
            <svg class="w-5 h-5 flex-shrink-0 text-blue-600 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <div>
              <p class="font-semibold">Statutory Workflow Rule</p>
              <p class="mt-0.5 text-blue-700">
                If late penalties apply to this account, the Statement of Account will be automatically routed to the <strong>Municipal Treasurer</strong> for official review and approval before payments can be settled against it.
              </p>
            </div>
          </div>

          <!-- Buttons -->
          <div class="flex justify-end gap-3 pt-3 border-t border-gray-200">
            <button
              type="button"
              @click="showCreateModal = false"
              class="px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 rounded-lg font-medium transition"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="submitting || !selectedProperty"
              class="px-5 py-2 text-sm text-white bg-primary-600 hover:bg-primary-700 disabled:opacity-50 font-semibold rounded-lg shadow-sm transition"
            >
              {{ submitting ? 'Generating...' : 'Generate & Issue SOA' }}
            </button>
          </div>
        </form>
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
  searchPropertiesForBilling,
  createSoaApi,
  reviseSoaApi,
  fetchSoaRequests,
  fulfillSoaRequestApi,
  rejectSoaRequestApi,
  type StatementOfAccountData,
  type PropertySearchResult,
  type SoaRequestData,
} from '@/services/billingApi'
import SoaDocumentModal from '@/components/billing/SoaDocumentModal.vue'
import BillingWorkflowProgress from '@/components/billing/BillingWorkflowProgress.vue'
import BillingRoleProcess from '@/components/billing/BillingRoleProcess.vue'
import { magaraoBarangays } from '@/constants/assessment'

const soas = ref<StatementOfAccountData[]>([])
const loading = ref(false)
const submitting = ref(false)
const totalSoas = ref(0)
const currentPage = ref(1)
const totalPages = ref(1)

const selectedStatus = ref('')
const selectedBarangay = ref('')
const searchQuery = ref('')

const barangays = magaraoBarangays

const statusTabs = [
  { label: 'All Statements', value: '' },
  { label: 'Pending Approval', value: 'PendingApproval' },
  { label: 'Issued (Ready for Payment)', value: 'Issued' },
  { label: 'Denied by Treasurer', value: 'Denied' },
  { label: 'Settled', value: 'Settled' },
]

// Create SOA modal state
const showCreateModal = ref(false)
const soaSuccessNotice = ref('')

const getEndOfCurrentQuarter = (dateStr?: string) => {
  const d = dateStr ? new Date(dateStr) : new Date()
  const year = d.getFullYear()
  const month = d.getMonth() // 0-11
  if (month < 3) return `${year}-03-31`
  if (month < 6) return `${year}-06-30`
  if (month < 9) return `${year}-09-30`
  return `${year}-12-31`
}

const allTaxpayersList = ref<PropertySearchResult[]>([])
const loadingTaxpayers = ref(false)
const selectedPropertyId = ref('')
const taxpayerFilterQuery = ref('')
const createSearchQuery = ref('')
const searchingProperties = ref(false)
const propertySearchResults = ref<PropertySearchResult[]>([])
const selectedProperty = ref<PropertySearchResult | null>(null)
const todayStr = new Date().toISOString().split('T')[0]
const initialDate = new Date()
const initialYear = initialDate.getFullYear()
const initialQuarter = Math.ceil((initialDate.getMonth() + 1) / 3)

const currentQuarterNum = computed(() => {
  const d = createForm.value.as_of_date ? new Date(createForm.value.as_of_date) : new Date()
  return Math.min(4, Math.max(1, Math.ceil((d.getMonth() + 1) / 3)))
})

const currentYearNum = computed(() => {
  const d = createForm.value.as_of_date ? new Date(createForm.value.as_of_date) : new Date()
  return d.getFullYear()
})

const nextYearNum = computed(() => currentYearNum.value + 1)
const succeedingTargetYears = computed(() => [0, 1, 2, 3].map(offset => currentYearNum.value + offset))

const createForm = ref({
  as_of_date: todayStr,
  valid_until: getEndOfCurrentQuarter(todayStr),
  remarks: '',
  coverage_mode: 'current' as 'current' | 'succeeding',
  target_year: initialQuarter === 4 ? initialYear + 1 : initialYear,
  target_quarter: 4,
})

const updateAsOfDate = () => {
  createForm.value.valid_until = getEndOfCurrentQuarter(createForm.value.as_of_date)
  if (createForm.value.target_year < currentYearNum.value || createForm.value.target_year > currentYearNum.value + 3) {
    createForm.value.target_year = currentYearNum.value
  }
  onTargetYearChange()
}

const onTargetYearChange = () => {
  if (createForm.value.target_year === currentYearNum.value && createForm.value.target_quarter < currentQuarterNum.value) {
    createForm.value.target_quarter = currentQuarterNum.value
  }
}

const loadTaxpayersList = async () => {
  if (allTaxpayersList.value.length > 0) return
  loadingTaxpayers.value = true
  try {
    allTaxpayersList.value = await searchPropertiesForBilling('')
  } catch (err) {
    console.error('Failed to load taxpayers:', err)
  } finally {
    loadingTaxpayers.value = false
  }
}

const filteredDropdownTaxpayers = computed(() => {
  let list = allTaxpayersList.value
  if (!taxpayerFilterQuery.value.trim()) {
    return list
  }
  const q = taxpayerFilterQuery.value.toLowerCase().trim()
  return list.filter(p =>
    p.owner_name?.toLowerCase().includes(q) ||
    p.td_number?.toLowerCase().includes(q) ||
    p.barangay?.toLowerCase().includes(q) ||
    (p.pin && p.pin.toLowerCase().includes(q))
  )
})

const onSelectDropdownProperty = () => {
  if (!selectedPropertyId.value) {
    selectedProperty.value = null
    return
  }
  const found = allTaxpayersList.value.find(p => p.tax_declaration_id === selectedPropertyId.value)
  if (found) {
    selectedProperty.value = found
  }
}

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

const openCreateModal = () => {
  selectedProperty.value = null
  selectedPropertyId.value = ''
  taxpayerFilterQuery.value = ''
  createSearchQuery.value = ''
  propertySearchResults.value = []
  const today = new Date().toISOString().split('T')[0]
  createForm.value = {
    as_of_date: today,
    valid_until: getEndOfCurrentQuarter(today),
    remarks: '',
    coverage_mode: 'current',
    target_year: currentQuarterNum.value === 4 ? currentYearNum.value + 1 : currentYearNum.value,
    target_quarter: 4,
  }
  showCreateModal.value = true
  loadTaxpayersList()
}

let propSearchTimer: any = null
const searchProperties = () => {
  clearTimeout(propSearchTimer)
  if (!createSearchQuery.value.trim() || createSearchQuery.value.length < 2) {
    propertySearchResults.value = []
    return
  }
  propSearchTimer = setTimeout(async () => {
    searchingProperties.value = true
    try {
      propertySearchResults.value = await searchPropertiesForBilling(createSearchQuery.value)
    } catch (err) {
      console.error(err)
    } finally {
      searchingProperties.value = false
    }
  }, 300)
}

const selectPropertyForSoa = (prop: PropertySearchResult) => {
  selectedProperty.value = prop
  selectedPropertyId.value = prop.tax_declaration_id
  propertySearchResults.value = []
  createSearchQuery.value = `${prop.td_number} - ${prop.owner_name}`
}

const clearSelectedPropertyForSoa = () => {
  selectedProperty.value = null
  selectedPropertyId.value = ''
  createSearchQuery.value = ''
  propertySearchResults.value = []
}

const handleCreateSoa = async () => {
  if (!selectedProperty.value) return
  submitting.value = true
  try {
    const propOwner = selectedProperty.value.owner_name
    const propTd = selectedProperty.value.td_number
    const created = await createSoaApi({
      tax_declaration_id: selectedProperty.value.tax_declaration_id,
      as_of_date: createForm.value.as_of_date,
      valid_until: createForm.value.valid_until,
      remarks: createForm.value.remarks,
      pay_succeeding_quarters: createForm.value.coverage_mode === 'succeeding',
      target_quarter: createForm.value.coverage_mode === 'succeeding' ? createForm.value.target_quarter : undefined,
      target_year: createForm.value.coverage_mode === 'succeeding' ? createForm.value.target_year : undefined,
    })
    showCreateModal.value = false
    await loadSoas()

    // No need to print after creating SOA; show notification that SOA was generated and reminder sent to taxpayer
    soaSuccessNotice.value = `Statement of Account ${created.soa_no} for ${propOwner} (TD: ${propTd}) was successfully generated. An official payment reminder and notification were sent to the taxpayer.`
  } catch (err: any) {
    alert(err?.response?.data?.message || 'Failed to generate Statement of Account')
  } finally {
    submitting.value = false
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
  loadTaxpayersList()
  loadSoaRequests()
})
</script>
