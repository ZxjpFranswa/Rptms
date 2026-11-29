<template>
  <div class="p-4 sm:p-6 space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h2 class="text-2xl sm:text-3xl font-bold text-gray-900">Payment Collection Desk</h2>
        <p class="text-gray-600 mt-1">Search taxpayer accounts, verify active SOAs, calculate prompt/advance discounts, and issue Official Receipts</p>
      </div>
      <div class="flex items-center gap-3">
        <router-link
          to="/cashier/receipts"
          class="px-4 py-2 text-xs font-semibold text-gray-700 bg-white border border-gray-300 hover:bg-gray-50 rounded-lg transition"
        >
          View OR Register
        </router-link>
      </div>
    </div>

    <!-- Step 1: Search & Select Taxpayer / Property -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5 space-y-4">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-gray-100 pb-3">
        <h3 class="text-sm font-bold text-gray-900 uppercase tracking-wider flex items-center gap-2">
          <span class="w-6 h-6 rounded-full bg-primary-100 text-primary-700 flex items-center justify-center text-xs font-bold">1</span>
          Taxpayer Directory & Property Search
        </h3>
        <span class="text-xs text-primary-700 bg-primary-50 px-2.5 py-1 rounded-full font-semibold">
          Alphabetical Order (A-Z) &bull; {{ allTaxpayers.length }} Registered Taxpayers
        </span>
      </div>

      <!-- If a property is currently selected, show selected summary card -->
      <div v-if="selectedProperty" class="bg-primary-50/70 border border-primary-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
          <div class="w-10 h-10 rounded-xl bg-primary-700 text-white flex items-center justify-center font-bold text-sm">
            {{ selectedProperty.owner_name?.slice(0, 2).toUpperCase() }}
          </div>
          <div>
            <div class="flex items-center gap-2 flex-wrap">
              <span class="font-bold text-gray-900 text-sm">{{ selectedProperty.owner_name }}</span>
              <span class="px-2 py-0.5 bg-emerald-100 text-emerald-800 text-[10px] font-bold rounded">Selected</span>
              <span
                v-if="selectedProperty.payment_status === 'Fully Paid'"
                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200"
              >
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                Fully Paid
              </span>
              <span
                v-else-if="selectedProperty.payment_status === 'Partial'"
                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200"
              >
                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                Partial
              </span>
              <span
                v-else
                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-200"
              >
                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                Unpaid
              </span>
            </div>
            <p class="text-xs text-gray-600 mt-0.5">
              TD: <strong class="font-mono text-primary-800">{{ selectedProperty.td_number }}</strong> &bull; Brgy. {{ selectedProperty.barangay }}
              <span v-if="selectedProperty.pin" class="font-mono text-gray-500"> &bull; PIN: {{ selectedProperty.pin }}</span>
            </p>
          </div>
        </div>
        <button
          @click="clearSelectedProperty"
          class="px-3.5 py-1.5 text-xs font-semibold text-gray-700 hover:text-red-700 bg-white hover:bg-red-50 border border-gray-300 hover:border-red-300 rounded-lg transition self-start sm:self-auto"
        >
          &larr; Change Taxpayer
        </button>
      </div>

      <!-- Otherwise, show search bar + alphabetical table -->
      <div v-else class="space-y-4">
        <!-- Search & Filter Controls -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
          <div class="md:col-span-2 relative">
            <input
              v-model="searchQuery"
              type="text"
              placeholder="Search by Taxpayer Name, TD Number, PIN, or Barangay..."
              class="w-full pl-10 pr-10 py-2.5 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:outline-none"
            />
            <svg class="w-4 h-4 text-gray-400 absolute left-3.5 top-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <button
              v-if="searchQuery"
              @click="searchQuery = ''"
              class="absolute right-3.5 top-3 text-gray-400 hover:text-gray-600 text-xs font-bold"
              title="Clear search"
            >
              ✕
            </button>
          </div>
          <div>
            <select
              v-model="selectedBarangay"
              class="w-full px-3 py-2.5 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:outline-none"
            >
              <option value="">All Barangays</option>
              <option v-for="b in barangaysList" :key="b" :value="b">{{ b }}</option>
            </select>
          </div>
          <div>
            <select
              v-model="selectedPaymentStatus"
              class="w-full px-3 py-2.5 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:outline-none"
            >
              <option value="">All Payment Statuses</option>
              <option value="Fully Paid">Fully Paid</option>
              <option value="Partial">Partial</option>
              <option value="Unpaid">Unpaid</option>
            </select>
          </div>
        </div>

        <!-- Pre-existing Alphabetical Taxpayers Table -->
        <div class="border border-gray-200 rounded-xl overflow-hidden shadow-sm">
          <div v-if="loadingTaxpayers" class="p-8 text-center text-gray-500">
            <svg class="animate-spin h-6 w-6 mx-auto text-primary-600 mb-2" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
            </svg>
            Loading alphabetical taxpayer directory...
          </div>

          <div v-else-if="filteredTaxpayers.length === 0" class="p-8 text-center text-gray-500 text-xs">
            No taxpayers found matching your search. Try adjusting the search term or barangay filter.
          </div>

          <div v-else class="overflow-x-auto max-h-96 overflow-y-auto">
            <table class="w-full text-left text-xs border-collapse">
              <thead class="bg-gray-50 text-gray-600 uppercase font-semibold text-[11px] sticky top-0 z-10 border-b border-gray-200">
                <tr>
                  <th class="py-3 px-4">Taxpayer / Owner</th>
                  <th class="py-3 px-4">Tax Declaration No.</th>
                  <th class="py-3 px-4">Barangay</th>
                  <th class="py-3 px-4 text-right">Assessed Value</th>
                  <th class="py-3 px-4 text-right">Outstanding Principal</th>
                  <th class="py-3 px-4 text-center">Payment Status</th>
                  <th class="py-3 px-4 text-center">SOA Status</th>
                  <th class="py-3 px-4 text-center">Action</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr
                  v-for="taxpayer in paginatedTaxpayers"
                  :key="taxpayer.tax_declaration_id"
                  @click="selectProperty(taxpayer)"
                  class="hover:bg-primary-50/60 cursor-pointer transition"
                >
                  <td class="py-3 px-4">
                    <div class="flex items-center gap-2.5">
                      <div class="w-7 h-7 rounded-full bg-primary-100 text-primary-800 flex items-center justify-center font-bold text-xs flex-shrink-0">
                        {{ taxpayer.owner_name?.charAt(0).toUpperCase() }}
                      </div>
                      <div>
                        <strong class="text-gray-900 block text-xs">{{ taxpayer.owner_name }}</strong>
                        <span v-if="taxpayer.taxpayer_contact" class="text-[11px] text-gray-500">{{ taxpayer.taxpayer_contact }}</span>
                      </div>
                    </div>
                  </td>
                  <td class="py-3 px-4 font-mono font-medium text-gray-800">
                    <div>{{ taxpayer.td_number }}</div>
                    <div v-if="taxpayer.pin" class="text-[10px] text-gray-400 font-mono">PIN: {{ taxpayer.pin }}</div>
                  </td>
                  <td class="py-3 px-4 text-gray-600">{{ taxpayer.barangay }}</td>
                  <td class="py-3 px-4 text-right font-medium text-gray-800">
                    ₱{{ formatCurrency(taxpayer.total_assessed_value) }}
                  </td>
                  <td class="py-3 px-4 text-right font-medium">
                    <span :class="taxpayer.outstanding_principal > 0 ? 'text-amber-700 font-bold' : 'text-emerald-700 font-semibold'">
                      ₱{{ formatCurrency(taxpayer.outstanding_principal) }}
                    </span>
                  </td>
                  <td class="py-3 px-4 text-center whitespace-nowrap">
                    <span
                      v-if="taxpayer.payment_status === 'Fully Paid'"
                      class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200"
                    >
                      <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                      Fully Paid
                    </span>
                    <span
                      v-else-if="taxpayer.payment_status === 'Partial'"
                      class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800 border border-amber-200"
                    >
                      <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                      Partial
                    </span>
                    <span
                      v-else
                      class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-rose-100 text-rose-800 border border-rose-200"
                    >
                      <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                      Unpaid
                    </span>
                  </td>
                  <td class="py-3 px-4 text-center">
                    <div class="flex flex-col items-center gap-1">
                      <span
                        v-if="taxpayer.pending_soa_request"
                        class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-amber-100 text-amber-800 border border-amber-300"
                      >
                        Req Pending (Q{{ taxpayer.pending_soa_request.target_quarter }})
                      </span>
                      <span
                        v-if="taxpayer.active_soa && taxpayer.active_soa.status === 'Issued'"
                        class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-emerald-100 text-emerald-800"
                      >
                        SOA: {{ taxpayer.active_soa.soa_no }} (Issued)
                      </span>
                      <span
                        v-else-if="taxpayer.active_soa && taxpayer.active_soa.status === 'PendingApproval'"
                        class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-amber-100 text-amber-800 border border-amber-300"
                      >
                        SOA: {{ taxpayer.active_soa.soa_no }} (Pending Treasurer)
                      </span>
                      <span v-else-if="!taxpayer.pending_soa_request" class="text-gray-400 text-[11px]">
                        None
                      </span>
                    </div>
                  </td>
                  <td class="py-3 px-4 text-center">
                    <button
                      type="button"
                      @click.stop="selectProperty(taxpayer)"
                      class="px-3 py-1.5 bg-primary-600 hover:bg-primary-700 text-white font-semibold text-xs rounded-lg transition shadow-sm"
                    >
                      Select &bull; Transact
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Pagination -->
          <div class="p-3 border-t border-gray-200 flex items-center justify-between bg-white rounded-b-xl">
            <p class="text-xs text-gray-500">
              Showing page {{ currentPage }} of {{ totalPages }} ({{ filteredTaxpayers.length }} total taxpayers, 10 per page)
            </p>
            <div class="flex items-center gap-2">
              <button
                type="button"
                :disabled="currentPage <= 1"
                @click="currentPage--"
                class="px-3 py-1.5 text-xs font-semibold border border-gray-300 rounded-lg disabled:opacity-40 disabled:cursor-not-allowed hover:bg-gray-50 transition"
              >
                &larr; Previous Page
              </button>
              <button
                type="button"
                :disabled="currentPage >= totalPages"
                @click="currentPage++"
                class="px-3 py-1.5 text-xs font-semibold border border-gray-300 rounded-lg disabled:opacity-40 disabled:cursor-not-allowed hover:bg-gray-50 transition"
              >
                Next Page &rarr;
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Step 2: Selected Property & Statement of Account Details -->
    <div v-if="selectedProperty" class="bg-white rounded-xl shadow-sm border border-gray-200 p-5 space-y-4">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-gray-200 pb-3">
        <h3 class="text-sm font-bold text-gray-900 uppercase tracking-wider flex items-center gap-2">
          <span class="w-6 h-6 rounded-full bg-primary-100 text-primary-700 flex items-center justify-center text-xs font-bold">2</span>
          Account Dues & Active Statement
        </h3>
        <button
          @click="clearSelectedProperty"
          class="text-xs text-gray-500 hover:text-red-600 font-medium"
        >
          Change Property
        </button>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-5 gap-4 bg-gray-50 p-4 rounded-xl text-xs">
        <div>
          <span class="text-gray-500 block">Tax Declaration No.</span>
          <strong class="text-gray-900 font-mono text-sm">{{ selectedProperty.td_number }}</strong>
        </div>
        <div>
          <span class="text-gray-500 block">Property Owner</span>
          <strong class="text-gray-900 text-sm">{{ selectedProperty.owner_name }}</strong>
        </div>
        <div>
          <span class="text-gray-500 block">Barangay</span>
          <strong class="text-gray-900">{{ selectedProperty.barangay }}</strong>
        </div>
        <div>
          <span class="text-gray-500 block">Total Assessed Value</span>
          <strong class="text-gray-900">₱{{ formatCurrency(selectedProperty.total_assessed_value) }}</strong>
        </div>
        <div>
          <span class="text-gray-500 block">Payment Status</span>
          <div class="mt-1">
            <span
              v-if="selectedProperty.payment_status === 'Fully Paid'"
              class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200"
            >
              <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
              Fully Paid
            </span>
            <span
              v-else-if="selectedProperty.payment_status === 'Partial'"
              class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-200"
            >
              <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
              Partial
            </span>
            <span
              v-else
              class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200"
            >
              <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
              Unpaid
            </span>
          </div>
        </div>
      </div>

      <!-- Pending Succeeding Quarters SOA Request Banner -->
      <div v-if="pendingSoaRequest" class="bg-amber-50 border border-amber-300 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-amber-900 shadow-sm">
        <div class="flex items-start gap-3">
          <div class="w-8 h-8 rounded-full bg-amber-200 text-amber-800 flex items-center justify-center font-bold flex-shrink-0 mt-0.5">
            ⏳
          </div>
          <div>
            <div class="flex items-center gap-2">
              <span class="font-bold text-amber-950 text-sm">
                {{ pendingSoaRequest.target_year && pendingSoaRequest.target_year > currentYearNum ? 'Advance Year SOA Request Pending Review' : 'Succeeding Quarters SOA Request Pending Review' }}
              </span>
              <span class="px-2 py-0.5 bg-amber-200 text-amber-800 font-bold rounded text-[10px]">
                Target: Year {{ pendingSoaRequest.target_year || (currentQuarterNum === 4 ? nextYearNum : currentYearNum) }} - Q{{ pendingSoaRequest.target_quarter }}
              </span>
            </div>
            <p class="text-amber-800 mt-1">
              A request for an advance statement of account was submitted to the Revenue Clerk.
              <span v-if="pendingSoaRequest.reason" class="font-medium"> Reason: "{{ pendingSoaRequest.reason }}"</span>
            </p>
          </div>
        </div>
        <button
          type="button"
          @click="checkSoaRequestStatus"
          :disabled="checkingRequestStatus"
          class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-lg shadow-sm transition flex-shrink-0 flex items-center gap-1.5"
        >
          <svg v-if="checkingRequestStatus" class="animate-spin h-3.5 w-3.5" viewBox="0 0 24 24" fill="none">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
          </svg>
          {{ checkingRequestStatus ? 'Checking...' : 'Check / Refresh SOA' }}
        </button>
      </div>

      <!-- Active Statement Info -->
      <div v-if="activeSoa && activeSoa.status === 'Issued'" class="bg-primary-50/70 border border-primary-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <div class="flex items-center gap-2">
            <span class="font-bold text-primary-900 text-sm">Active Statement: {{ activeSoa.soa_no }}</span>
            <span class="px-2 py-0.5 bg-emerald-100 text-emerald-800 text-xs font-bold rounded">
              Issued
            </span>
          </div>
          <p class="text-xs text-primary-700 mt-1">
            As-of: {{ formatDate(activeSoa.as_of_date) }} | Valid until: {{ formatDate(activeSoa.valid_until) }}
          </p>
        </div>

        <div class="flex items-center gap-3 text-right">
          <div>
            <span class="text-xs text-gray-500 block">Total Amount Due</span>
            <span class="text-xl font-bold text-primary-900">₱{{ formatCurrency(activeSoa.total_amount_due) }}</span>
          </div>
          <button
            @click="showSoaDocument = true"
            class="px-3 py-1.5 text-xs font-semibold text-primary-700 bg-white border border-primary-300 hover:bg-primary-50 rounded-lg shadow-sm"
          >
            View SOA
          </button>
          <button
            v-if="!pendingSoaRequest"
            type="button"
            @click="openRequestModal"
            class="px-3 py-1.5 text-xs font-semibold text-amber-800 bg-amber-50 border border-amber-300 hover:bg-amber-100 rounded-lg shadow-sm flex items-center gap-1"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
            </svg>
            {{ currentQuarterNum === 4 ? `Advance Payment (Year ${nextYearNum})` : 'Pay Succeeding Quarters' }}
          </button>
        </div>
      </div>

      <!-- SOA Awaiting Treasurer Approval -->
      <div v-else-if="pendingTreasurerSoa" class="bg-amber-50 border border-amber-300 rounded-xl p-4 text-xs text-amber-900">
        <p class="font-bold text-sm text-amber-950">
          SOA {{ pendingTreasurerSoa.soa_no }} is Pending Treasurer Approval
        </p>
        <p class="mt-0.5">
          The Revenue Clerk has generated this Statement of Account (Total Due: ₱{{ formatCurrency(pendingTreasurerSoa.total_amount_due) }}).
          It includes late penalties and must be approved by the Municipal Treasurer before payment can be accepted.
        </p>
      </div>

      <!-- No Active SOA Alert -->
      <div v-else class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-xs text-amber-800 flex items-center justify-between">
        <div>
          <p class="font-bold">No Active Statement of Account Found</p>
          <p class="mt-0.5">Payments must be processed against an Issued Statement of Account.</p>
        </div>
        <div class="flex items-center gap-2">
          <button
            v-if="!pendingSoaRequest"
            type="button"
            @click="openRequestModal"
            class="px-3.5 py-2 bg-white border border-amber-300 hover:bg-amber-100 text-amber-900 font-bold rounded-lg shadow-sm flex-shrink-0"
          >
            {{ currentQuarterNum === 4 ? `Request Advance SOA (${nextYearNum})` : 'Request Succeeding Quarters' }}
          </button>
          <button
            @click="generateQuickSoa"
            :disabled="creatingSoa"
            class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-lg shadow-sm disabled:opacity-50 flex-shrink-0"
          >
            {{ creatingSoa ? 'Generating...' : 'Generate SOA Now' }}
          </button>
        </div>
      </div>
    </div>

    <!-- Step 3: Payment Entry & Real-time Allocation Preview -->
    <div v-if="selectedProperty && activeSoa" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
      <!-- Left Column: Payment Details Form (5 cols) -->
      <div class="lg:col-span-5 bg-white rounded-xl shadow-sm border border-gray-200 p-5 space-y-4">
        <h3 class="text-sm font-bold text-gray-900 uppercase tracking-wider flex items-center gap-2">
          <span class="w-6 h-6 rounded-full bg-primary-100 text-primary-700 flex items-center justify-center text-xs font-bold">3</span>
          Payment & Tender Details
        </h3>

        <div>
          <label class="block text-xs font-semibold text-gray-700 mb-1">Payor Name *</label>
          <input
            v-model="payorName"
            type="text"
            required
            class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:outline-none"
          />
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Payment Date *</label>
            <input
              v-model="paymentDate"
              @change="triggerPreview"
              type="date"
              class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:outline-none"
            />
          </div>
          <div>
            <label class="block text-xs font-semibold text-gray-700 mb-1">Payment Method *</label>
            <select
              v-model="paymentMethod"
              class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:outline-none"
            >
              <option value="Cash">Cash</option>
              <option value="Check">Check</option>
            </select>
          </div>
        </div>

        <!-- Check Details if Check -->
        <div v-if="paymentMethod === 'Check'" class="space-y-3 p-3 bg-gray-50 border border-gray-200 rounded-lg text-xs">
          <div>
            <label class="block font-semibold text-gray-700 mb-1">Check Number / Reference *</label>
            <input
              v-model="checkReference"
              type="text"
              placeholder="e.g. LBP-CHK-981244"
              class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:outline-none bg-white"
            />
          </div>
        </div>

        <!-- Amount Tendered -->
        <div>
          <label class="block text-xs font-bold text-gray-800 uppercase mb-1">
            Amount Tendered (₱) *
          </label>
          <div class="relative">
            <span class="absolute left-3 top-2.5 text-gray-500 font-bold text-lg">₱</span>
            <input
              v-model.number="amountTendered"
              @input="debouncePreview"
              type="number"
              step="0.01"
              min="1"
              placeholder="0.00"
              class="w-full pl-8 pr-4 py-2.5 text-lg font-bold font-mono text-gray-900 border border-gray-300 rounded-xl focus:ring-2 focus:ring-primary-500 focus:outline-none"
            />
          </div>
          <!-- Quick Amount Buttons -->
          <div class="flex flex-wrap gap-2 mt-2">
            <button
              v-if="previewData?.net_amount_due"
              @click="setTenderExact(previewData.net_amount_due)"
              type="button"
              class="px-2.5 py-1 text-xs bg-gray-100 hover:bg-gray-200 rounded text-gray-700 font-medium"
            >
              Exact Due (₱{{ formatCurrency(previewData.net_amount_due) }})
            </button>
            <button
              v-for="amt in [500, 1000, 2000, 5000]"
              :key="amt"
              @click="setTender(amt)"
              type="button"
              class="px-2.5 py-1 text-xs bg-gray-100 hover:bg-gray-200 rounded text-gray-700 font-medium"
            >
              ₱{{ amt }}
            </button>
          </div>
        </div>

        <div>
          <label class="block text-xs font-semibold text-gray-700 mb-1">Remarks (Optional)</label>
          <input
            v-model="remarks"
            type="text"
            placeholder="e.g. Prompt payment discount applied"
            class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:outline-none"
          />
        </div>

        <!-- Process Button -->
        <button
          @click="processPayment"
          :disabled="submitting || !canProcessPayment"
          class="w-full py-3 px-4 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-bold text-base rounded-xl shadow-md transition flex items-center justify-center gap-2 mt-4"
        >
          <svg v-if="!submitting" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          <svg v-else class="animate-spin h-5 w-5 text-white" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
          </svg>
          {{ submitting ? 'Issuing Official Receipt...' : 'Record Payment & Issue OR' }}
        </button>
      </div>

      <!-- Right Column: Live Breakdown & Statutory Allocation (7 cols) -->
      <div class="lg:col-span-7 bg-white rounded-xl shadow-sm border border-gray-200 p-5 space-y-4">
        <h3 class="text-sm font-bold text-gray-900 uppercase tracking-wider flex items-center justify-between">
          <span>Live Allocation & Discount Breakdown</span>
          <span v-if="previewLoading" class="text-xs text-primary-600 font-normal">Updating preview...</span>
        </h3>

        <!-- Financial Summary Ribbon -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 bg-gray-50 p-3.5 rounded-xl border border-gray-200 text-xs">
          <div>
            <span class="text-gray-500 block">Gross Due</span>
            <strong class="text-gray-900 text-sm">₱{{ formatCurrency(previewData?.total_gross_due || activeSoa.total_amount_due) }}</strong>
          </div>
          <div>
            <span class="text-blue-700 block font-semibold">Total Discount</span>
            <strong class="text-blue-700 text-sm">₱{{ formatCurrency(previewData?.total_discount || 0) }}</strong>
          </div>
          <div>
            <span class="text-emerald-700 block font-semibold">Net Due</span>
            <strong class="text-emerald-800 text-base font-bold">₱{{ formatCurrency(previewData?.net_amount_due || activeSoa.total_amount_due) }}</strong>
          </div>
          <div>
            <span class="text-gray-600 block">Change Given</span>
            <strong class="text-gray-900 text-base font-bold">₱{{ formatCurrency(previewData?.change_amount || 0) }}</strong>
          </div>
        </div>

        <!-- Statutory Discount Callout -->
        <div v-if="previewData && previewData.total_discount > 0" class="bg-blue-50 border border-blue-200 rounded-xl p-3 text-xs text-blue-900 flex items-start gap-2.5">
          <svg class="w-5 h-5 text-blue-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
          </svg>
          <div>
            <span class="font-bold">Statutory Discount Applied: ₱{{ formatCurrency(previewData.total_discount) }}</span>
            <p class="text-blue-700 mt-0.5">
              Eligible prompt/advance payment discount deducted strictly from principal tax due in compliance with Republic Act No. 7160.
            </p>
          </div>
        </div>

        <!-- Installment Allocation Table -->
        <div class="overflow-x-auto border border-gray-200 rounded-lg">
          <table class="w-full text-left text-xs border-collapse">
            <thead>
              <tr class="bg-gray-50 text-gray-600 font-semibold border-b border-gray-200">
                <th class="py-2.5 px-3">Period</th>
                <th class="py-2.5 px-3 text-right">Basic Due</th>
                <th class="py-2.5 px-3 text-right">SEF Due</th>
                <th class="py-2.5 px-3 text-right">Penalty</th>
                <th class="py-2.5 px-3 text-right">Discount</th>
                <th class="py-2.5 px-3 text-right">Applied</th>
                <th class="py-2.5 px-3 text-right">Bal After</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr
                v-for="alloc in (previewData?.allocations || [])"
                :key="alloc.installment_id"
                class="hover:bg-gray-50"
              >
                <td class="py-2.5 px-3 font-semibold text-gray-900 whitespace-nowrap">
                  {{ alloc.taxable_year }} - Q{{ alloc.quarter }}
                  <span v-if="alloc.discount_type" class="block text-[10px] text-blue-600 font-normal">
                    {{ alloc.discount_type }}
                  </span>
                </td>
                <td class="py-2.5 px-3 text-right font-medium">₱{{ formatCurrency(alloc.basic_balance) }}</td>
                <td class="py-2.5 px-3 text-right font-medium">₱{{ formatCurrency(alloc.sef_balance) }}</td>
                <td class="py-2.5 px-3 text-right text-amber-700">₱{{ formatCurrency(alloc.penalty_due) }}</td>
                <td class="py-2.5 px-3 text-right text-blue-700">₱{{ formatCurrency(alloc.discount_amount) }}</td>
                <td class="py-2.5 px-3 text-right font-bold text-emerald-700">₱{{ formatCurrency(alloc.cash_applied) }}</td>
                <td class="py-2.5 px-3 text-right font-medium text-gray-800">
                  ₱{{ formatCurrency(alloc.remaining_principal + alloc.remaining_penalty) }}
                </td>
              </tr>
              <tr v-if="!previewData?.allocations || previewData.allocations.length === 0">
                <td colspan="7" class="py-6 text-center text-gray-500">
                  Enter an amount tendered to preview exact quarter installment allocations.
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Remaining Balance After Payment -->
        <div v-if="previewData" class="flex justify-between items-center bg-gray-50 p-3 rounded-lg text-xs font-semibold">
          <span class="text-gray-700">Account Balance After This Transaction:</span>
          <span :class="previewData.balance_after === 0 ? 'text-emerald-700' : 'text-amber-700'">
            {{ previewData.balance_after === 0 ? 'Fully Paid (₱0.00)' : `₱${formatCurrency(previewData.balance_after)} Remaining` }}
          </span>
        </div>
      </div>
    </div>

    <!-- Official Receipt Modal -->
    <OfficialReceiptModal
      :visible="showReceiptModal"
      :receipt="viewingPayment"
      :payment-id="viewingPaymentId"
      @close="onCloseReceiptModal"
    />

    <!-- SOA Document Modal -->
    <SoaDocumentModal
      v-if="activeSoa"
      :visible="showSoaDocument"
      :soa-id="activeSoa.id"
      @close="showSoaDocument = false"
    />

    <!-- Request Succeeding Quarters SOA Modal -->
    <div
      v-if="showRequestModal"
      class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
    >
      <div class="bg-white rounded-2xl max-w-lg w-full p-6 space-y-5 shadow-2xl">
        <div class="flex items-center justify-between border-b border-gray-100 pb-3">
          <div>
            <h3 class="text-lg font-bold text-gray-900">
              {{ currentQuarterNum === 4 ? `Request Advance Payment SOA (${nextYearNum})` : 'Request Succeeding Quarters SOA' }}
            </h3>
            <p class="text-xs text-gray-500 mt-0.5">
              {{ currentQuarterNum === 4 ? `Submit advance payment statement request for Tax Year ${nextYearNum} to Revenue Clerk` : 'Submit advance payment statement request to Revenue Clerk' }}
            </p>
          </div>
          <button @click="showRequestModal = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">✕</button>
        </div>

        <div class="bg-gray-50 p-3.5 rounded-xl text-xs space-y-1">
          <div class="flex justify-between">
            <span class="text-gray-500">Taxpayer:</span>
            <strong class="text-gray-900">{{ selectedProperty?.owner_name }}</strong>
          </div>
          <div class="flex justify-between">
            <span class="text-gray-500">Tax Declaration #:</span>
            <span class="font-mono font-medium text-gray-800">{{ selectedProperty?.td_number }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-gray-500">Barangay:</span>
            <span class="text-gray-800">{{ selectedProperty?.barangay }}</span>
          </div>
        </div>

        <div v-if="currentQuarterNum === 4" class="p-3 bg-blue-50 border border-blue-200 rounded-xl text-xs text-blue-900">
          <div class="font-bold flex items-center gap-1.5 text-blue-950">
            <span>📅</span> Current Assessment Period: Q4 {{ currentYearNum }} (Last Quarter of the Year)
          </div>
          <p class="mt-1 text-blue-800">
            All quarters for the current year ({{ currentYearNum }}) are already active or due. Advance payment will be assessed for <strong>Tax Year {{ nextYearNum }}</strong> (eligible for statutory 20% Advance Payment Discount if settled before Jan 1).
          </p>
        </div>

        <div class="space-y-3">
          <div>
            <label class="block text-xs font-bold text-gray-700 mb-1">Target Tax Year</label>
            <div class="flex items-center gap-2">
              <span class="px-3 py-1.5 bg-gray-100 border border-gray-300 rounded-lg text-sm font-bold text-gray-800">
                Taxable Year {{ requestYear }}
              </span>
              <span v-if="requestYear > currentYearNum" class="text-xs text-emerald-700 font-semibold bg-emerald-50 border border-emerald-200 px-2.5 py-1 rounded-lg">
                Advance Billing Year
              </span>
            </div>
          </div>

          <div>
            <label class="block text-xs font-bold text-gray-700 mb-1">Select Advance / Succeeding Coverage</label>
            <select
              v-model.number="requestQuarter"
              class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:outline-none"
            >
              <template v-if="requestYear > currentYearNum">
                <option :value="4">Full Year {{ requestYear }} (All 4 Quarters / Q1 to Q4) - 20% Advance Discount Eligible</option>
                <option :value="1">1st Quarter only ({{ requestYear }} Q1)</option>
                <option :value="2">Up to 2nd Quarter ({{ requestYear }} Q1 & Q2)</option>
                <option :value="3">Up to 3rd Quarter ({{ requestYear }} Q1 to Q3)</option>
              </template>
              <template v-else>
                <option v-if="currentQuarterNum < 2" :value="2">Up to 2nd Quarter (Q1 & Q2)</option>
                <option v-if="currentQuarterNum < 3" :value="3">Up to 3rd Quarter (Q1, Q2 & Q3)</option>
                <option :value="4">Full Year {{ requestYear }} (All 4 Quarters / Q1 to Q4)</option>
              </template>
            </select>
            <p class="text-[11px] text-gray-500 mt-1">
              {{ requestYear > currentYearNum ? `Select how many quarters of Tax Year ${requestYear} to bill in advance.` : 'Select which succeeding quarter the taxpayer wishes to pay in advance.' }}
            </p>
          </div>

          <div>
            <label class="block text-xs font-bold text-gray-700 mb-1">Reason / Notes for Revenue Clerk</label>
            <textarea
              v-model="requestReason"
              rows="3"
              placeholder="e.g. Taxpayer requested full-year advance payment at collection desk..."
              class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:outline-none"
            ></textarea>
          </div>
        </div>

        <div v-if="requestError" class="p-3 bg-red-50 text-red-700 text-xs rounded-lg">
          {{ requestError }}
        </div>

        <div class="flex items-center justify-end gap-3 pt-2">
          <button
            type="button"
            @click="showRequestModal = false"
            class="px-4 py-2 text-sm text-gray-600 hover:bg-gray-100 rounded-lg font-medium"
          >
            Cancel
          </button>
          <button
            type="button"
            @click="submitSoaRequest"
            :disabled="submittingRequest"
            class="px-5 py-2 text-sm bg-primary-600 hover:bg-primary-700 text-white font-bold rounded-lg shadow-sm transition disabled:opacity-50 flex items-center gap-1.5"
          >
            <svg v-if="submittingRequest" class="animate-spin h-4 w-4" viewBox="0 0 24 24" fill="none">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
            </svg>
            {{ submittingRequest ? 'Submitting...' : 'Send Request to Clerk' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue'
import {
  searchPropertiesForBilling,
  previewPaymentApi,
  recordPaymentApi,
  createSoaApi,
  fetchPropertyDues,
  createSoaRequestApi,
  type PropertySearchResult,
  type StatementOfAccountData,
  type PaymentPreviewData,
  type PaymentData,
  type SoaRequestData,
} from '@/services/billingApi'
import OfficialReceiptModal from '@/components/billing/OfficialReceiptModal.vue'
import SoaDocumentModal from '@/components/billing/SoaDocumentModal.vue'
import { magaraoBarangays } from '@/constants/assessment'

const searchQuery = ref('')
const searching = ref(false)
const searchResults = ref<PropertySearchResult[]>([])

// Preexisting Alphabetical Taxpayers Directory
const allTaxpayers = ref<PropertySearchResult[]>([])
const loadingTaxpayers = ref(false)
const selectedBarangay = ref('')
const selectedPaymentStatus = ref('')

const barangaysList = magaraoBarangays

const loadAlphabeticalTaxpayers = async () => {
  loadingTaxpayers.value = true
  try {
    const list = await searchPropertiesForBilling('')
    allTaxpayers.value = list
  } catch (err) {
    console.error('Failed to load taxpayers:', err)
  } finally {
    loadingTaxpayers.value = false
  }
}

const currentPage = ref(1)
const pageSize = 10

const filteredTaxpayers = computed(() => {
  let list = allTaxpayers.value
  if (selectedBarangay.value) {
    const cleanB = selectedBarangay.value.replace('Barangay ', '').toLowerCase()
    list = list.filter(p => p.barangay?.toLowerCase().includes(cleanB))
  }
  if (selectedPaymentStatus.value) {
    list = list.filter(p => p.payment_status === selectedPaymentStatus.value)
  }
  if (searchQuery.value.trim()) {
    const q = searchQuery.value.toLowerCase().trim()
    list = list.filter(p =>
      p.owner_name?.toLowerCase().includes(q) ||
      p.td_number?.toLowerCase().includes(q) ||
      (p.pin && p.pin.toLowerCase().includes(q)) ||
      p.barangay?.toLowerCase().includes(q)
    )
  }
  return list
})

const totalPages = computed(() => Math.ceil(filteredTaxpayers.value.length / pageSize) || 1)
const paginatedTaxpayers = computed(() =>
  filteredTaxpayers.value.slice((currentPage.value - 1) * pageSize, currentPage.value * pageSize)
)

watch([searchQuery, selectedBarangay, selectedPaymentStatus], () => {
  currentPage.value = 1
})

onMounted(() => {
  loadAlphabeticalTaxpayers()
})

const selectedProperty = ref<PropertySearchResult | null>(null)
const activeSoa = ref<StatementOfAccountData | null>(null)
const pendingTreasurerSoa = ref<StatementOfAccountData | null>(null)
const creatingSoa = ref(false)

// Current calendar dates for quarter/advance calculation
const currentQuarterNum = Math.ceil((new Date().getMonth() + 1) / 3)
const currentYearNum = new Date().getFullYear()
const nextYearNum = currentYearNum + 1

// Succeeding Quarters SOA Request State
const pendingSoaRequest = ref<SoaRequestData | null>(null)
const showRequestModal = ref(false)
const requestYear = ref(currentQuarterNum === 4 ? nextYearNum : currentYearNum)
const requestQuarter = ref(4)
const requestReason = ref('')
const submittingRequest = ref(false)
const requestError = ref('')
const checkingRequestStatus = ref(false)

const payorName = ref('')
const paymentDate = ref(new Date().toISOString().split('T')[0])
const paymentMethod = ref<'Cash' | 'Check'>('Cash')
const checkReference = ref('')
const remarks = ref('')
const amountTendered = ref<number | null>(null)

const previewData = ref<PaymentPreviewData | null>(null)
const previewLoading = ref(false)
const submitting = ref(false)

// Modals
const showReceiptModal = ref(false)
const viewingPayment = ref<PaymentData | null>(null)
const viewingPaymentId = ref('')
const showSoaDocument = ref(false)

const canProcessPayment = computed(() => {
  return (
    selectedProperty.value &&
    activeSoa.value &&
    activeSoa.value.status === 'Issued' &&
    payorName.value.trim().length > 0 &&
    Number(amountTendered.value || 0) > 0 &&
    (paymentMethod.value !== 'Check' || checkReference.value.trim().length > 0)
  )
})

let searchTimer: any = null
const handleSearchInput = () => {
  clearTimeout(searchTimer)
  if (!searchQuery.value.trim() || searchQuery.value.length < 2) {
    searchResults.value = []
    return
  }
  searchTimer = setTimeout(async () => {
    searching.value = true
    try {
      searchResults.value = await searchPropertiesForBilling(searchQuery.value)
    } catch (err) {
      console.error(err)
    } finally {
      searching.value = false
    }
  }, 300)
}

const selectProperty = async (prop: PropertySearchResult) => {
  selectedProperty.value = { ...prop }
  searchResults.value = []
  searchQuery.value = `${prop.td_number} - ${prop.owner_name}`
  payorName.value = prop.owner_name

  try {
    const dues = await fetchPropertyDues(prop.tax_declaration_id)
    pendingSoaRequest.value = dues.pending_soa_request || null
    pendingTreasurerSoa.value = dues.active_soa?.status === 'PendingApproval' ? dues.active_soa : null
    if (dues.property?.payment_status && selectedProperty.value) {
      selectedProperty.value.payment_status = dues.property.payment_status
    }
    if (dues.active_soa && dues.active_soa.status === 'Issued') {
      activeSoa.value = dues.active_soa
      amountTendered.value = activeSoa.value.total_amount_due
      await triggerPreview()
    } else {
      activeSoa.value = null
      amountTendered.value = null
      previewData.value = null
    }
  } catch (err) {
    console.error(err)
  }
}

const clearSelectedProperty = () => {
  selectedProperty.value = null
  activeSoa.value = null
  pendingTreasurerSoa.value = null
  pendingSoaRequest.value = null
  previewData.value = null
  searchQuery.value = ''
  amountTendered.value = null
  loadAlphabeticalTaxpayers()
}

const openRequestModal = () => {
  requestYear.value = currentQuarterNum === 4 ? nextYearNum : currentYearNum
  requestQuarter.value = 4
  requestReason.value = currentQuarterNum === 4
    ? `Taxpayer requested full-year advance payment for Tax Year ${nextYearNum} at collection desk`
    : 'Taxpayer wishes to pay succeeding quarters in advance at collection desk'
  requestError.value = ''
  showRequestModal.value = true
}

const submitSoaRequest = async () => {
  if (!selectedProperty.value) return
  submittingRequest.value = true
  requestError.value = ''
  try {
    const res = await createSoaRequestApi({
      tax_declaration_id: selectedProperty.value.tax_declaration_id,
      target_quarter: requestQuarter.value,
      target_year: requestYear.value,
      reason: requestReason.value,
    })
    pendingSoaRequest.value = res
    if (selectedProperty.value) {
      selectedProperty.value.pending_soa_request = res
    }
    showRequestModal.value = false
    await loadAlphabeticalTaxpayers()
  } catch (err: any) {
    requestError.value = err?.response?.data?.message || 'Failed to submit SOA request'
  } finally {
    submittingRequest.value = false
  }
}

const checkSoaRequestStatus = async () => {
  if (!selectedProperty.value) return
  checkingRequestStatus.value = true
  try {
    const dues = await fetchPropertyDues(selectedProperty.value.tax_declaration_id)
    pendingSoaRequest.value = dues.pending_soa_request || null
    pendingTreasurerSoa.value = dues.active_soa?.status === 'PendingApproval' ? dues.active_soa : null
    if (selectedProperty.value) {
      selectedProperty.value.pending_soa_request = dues.pending_soa_request || null
      if (dues.property?.payment_status) {
        selectedProperty.value.payment_status = dues.property.payment_status
      }
    }
    if (dues.active_soa && dues.active_soa.status === 'Issued') {
      activeSoa.value = dues.active_soa
      amountTendered.value = activeSoa.value.total_amount_due
      await triggerPreview()
    }
    await loadAlphabeticalTaxpayers()
  } catch (err) {
    console.error('Failed to refresh dues:', err)
  } finally {
    checkingRequestStatus.value = false
  }
}

const generateQuickSoa = async () => {
  if (!selectedProperty.value) return
  creatingSoa.value = true
  try {
    const created = await createSoaApi({
      tax_declaration_id: selectedProperty.value.tax_declaration_id,
      as_of_date: paymentDate.value,
    })
    if (created.status === 'Issued') {
      activeSoa.value = created
      amountTendered.value = created.total_amount_due
      await triggerPreview()
    } else {
      activeSoa.value = null
      amountTendered.value = null
      previewData.value = null
      alert('This Statement of Account requires Treasurer review before payments can be collected.')
    }
  } catch (err: any) {
    alert(err?.response?.data?.message || 'Failed to generate SOA')
  } finally {
    creatingSoa.value = false
  }
}

let previewTimer: any = null
const debouncePreview = () => {
  clearTimeout(previewTimer)
  previewTimer = setTimeout(() => {
    triggerPreview()
  }, 300)
}

const setTender = (amt: number) => {
  amountTendered.value = amt
  triggerPreview()
}

const setTenderExact = (amt: number) => {
  amountTendered.value = amt
  triggerPreview()
}

const triggerPreview = async () => {
  if (!activeSoa.value || !amountTendered.value || amountTendered.value <= 0) {
    previewData.value = null
    return
  }
  previewLoading.value = true
  try {
    previewData.value = await previewPaymentApi(
      activeSoa.value.id,
      amountTendered.value,
      paymentDate.value,
    )
  } catch (err) {
    console.error('Failed to preview payment:', err)
  } finally {
    previewLoading.value = false
  }
}

const processPayment = async () => {
  if (!canProcessPayment.value || !activeSoa.value) return
  submitting.value = true
  try {
    const payment = await recordPaymentApi(activeSoa.value.id, {
      payor_name: payorName.value.trim() || undefined,
      amount_tendered: Number(amountTendered.value),
      payment_method: paymentMethod.value,
      reference_no: paymentMethod.value === 'Check' ? checkReference.value : undefined,
      remarks: remarks.value || undefined,
      payment_date: paymentDate.value,
    })

    // Immediately open Official Receipt Modal with full payment object
    viewingPayment.value = payment
    viewingPaymentId.value = payment.id
    showReceiptModal.value = true
  } catch (err: any) {
    alert(err?.response?.data?.message || 'Payment processing failed')
  } finally {
    submitting.value = false
  }
}

const onCloseReceiptModal = () => {
  showReceiptModal.value = false
  viewingPayment.value = null
  viewingPaymentId.value = ''
  // Reset desk for next transaction
  clearSelectedProperty()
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
</script>
