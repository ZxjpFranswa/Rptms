<template>
  <div class="space-y-6">
    <div v-if="loading" class="text-center py-10 text-gray-500">Loading assessment…</div>

    <template v-else>
      <!-- Status banner -->
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
          <h3 class="text-lg font-bold text-gray-900">Appraisal &amp; Assessment</h3>
          <span :class="['px-3 py-1 rounded-full text-xs font-semibold', statusClass]">
            {{ statusLabel }}
          </span>
        </div>
        <p v-if="!assessment && role === 'assessor'" class="text-sm text-gray-500">
          Awaiting Assessment Clerk submission. The Clerk prepares the appraisal draft before forwarding the packet for review.
        </p>
        <p v-else-if="assessment?.status === 'Draft' && role === 'assessor'" class="text-sm text-gray-500">
          Awaiting Assessment Clerk submission. This appraisal is still in Draft.
        </p>
      </div>

      <div role="note" class="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-xs text-sky-950">
        <strong>Capstone demonstration:</strong> valuation schedules, default rates, and fallback values are illustrative sample data,
        not approved for real property assessment or collection. Actual payment deadlines are managed by Billing.
      </div>

      <div
        v-if="assessment?.status === 'Returned' && assessment.remarks"
        class="p-4 bg-yellow-50 border border-yellow-200 rounded-xl text-sm text-yellow-900"
      >
        <p class="font-semibold">Returned by Municipal Assessor</p>
        <p class="mt-1">{{ assessment.remarks }}</p>
      </div>
      <div
        v-if="assessment?.status === 'Rejected'"
        class="p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-900 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
      >
        <div>
          <p class="font-semibold">Rejected</p>
          <p v-if="assessment.remarks" class="mt-1">{{ assessment.remarks }}</p>
        </div>
        <button
          v-if="canReopenRejected"
          type="button"
          :disabled="busy"
          class="px-3.5 py-2 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 disabled:opacity-50 rounded-lg whitespace-nowrap self-start sm:self-center transition"
          @click="reopenRejected"
        >
          {{ busy ? 'Reopening...' : 'Reopen as Draft' }}
        </button>
      </div>

      <!-- Advisory Exemption Claim Banner (Never auto-exempts) -->
      <div
        v-if="taxExempt && form.is_taxable"
        class="p-4 bg-amber-50 border border-amber-300 rounded-xl text-xs text-amber-950 space-y-1"
      >
        <p class="font-bold uppercase tracking-wide text-amber-900">
          Exemption Claim Submitted During Registration ({{ (exemptionClaimStatus || 'Verified_Claim').replace(/_/g, ' ') }})
        </p>
        <p>
          Per RA 7160, this property defaults to <strong>Taxable</strong> until formally determined Exempt during Appraisal &amp; Assessment.
          Review the owner's legal basis and verified exemption documents before unchecking <strong>Taxable</strong>.
        </p>
        <p v-if="exemptionNotes" class="italic text-amber-900">
          Claimed basis: "{{ exemptionNotes }}"
        </p>
      </div>

      <template v-if="assessment || canEdit">
        <!-- Top Overall KPI Summary (Always visible) -->
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
          <div class="rounded-xl p-4 bg-gradient-to-br from-primary-700 to-primary-900 text-white shadow-md">
            <p class="text-xs uppercase tracking-wide opacity-80 font-medium">Total Market Value</p>
            <p class="text-xl font-bold mt-1">{{ peso(totals.mv) }}</p>
            <p class="text-[11px] opacity-75 mt-0.5">Base: {{ peso(valuationSummary?.total_base_market_value ?? totals.mv) }}</p>
          </div>
          <div class="rounded-xl p-4 bg-gradient-to-br from-emerald-600 to-emerald-800 text-white shadow-md">
            <p class="text-xs uppercase tracking-wide opacity-80 font-medium">Total Assessed Value</p>
            <p class="text-xl font-bold mt-1">{{ peso(totals.av) }}</p>
            <p class="text-[11px] opacity-75 mt-0.5">Effective Level: {{ valuationSummary?.effective_assessment_level_pct ?? 0 }}%</p>
          </div>
          <div class="rounded-xl p-4 bg-gradient-to-br from-amber-600 to-amber-800 text-white shadow-md">
            <p class="text-xs uppercase tracking-wide opacity-80 font-medium">Estimated Annual Tax Due ({{ totalTaxRatePct }}%)</p>
            <p class="text-xl font-bold mt-1">{{ peso(annualTaxDue) }}</p>
            <p class="text-[11px] opacity-75 mt-0.5">Q1-Q4: {{ peso(quarterlyInstallment) }}/qtr</p>
          </div>
          <div class="rounded-xl p-4 bg-white border border-gray-200 shadow-sm flex flex-col justify-between gap-2">
            <div>
              <p class="text-xs uppercase tracking-wide text-gray-500 font-medium">Taxability</p>
              <label v-if="canEditTaxability" class="flex items-center gap-2 mt-1.5 text-sm font-medium text-gray-800 cursor-pointer">
                <input v-model="form.is_taxable" type="checkbox" class="w-4 h-4 rounded text-primary-600" />
                <span>{{ form.is_taxable ? 'Taxable' : 'Exempt (RA 7160 Sec. 234)' }}</span>
              </label>
              <p v-else class="text-base font-bold mt-1" :class="form.is_taxable ? 'text-gray-900' : 'text-amber-700'">
                {{ form.is_taxable ? 'Taxable' : 'Exempt' }}
              </p>
            </div>
            <input
              v-if="!form.is_taxable"
              v-model="form.exemption_reason"
              :disabled="!canEditTaxability"
              placeholder="Legal basis (RA 7160 Sec. 234)"
              class="w-full px-2.5 py-1 border border-gray-300 rounded text-xs disabled:bg-gray-50"
            />
            <p v-if="!form.is_taxable" class="text-[11px] text-gray-600">
              Assessed value is retained for the declaration; tax due is zero while exempt.
            </p>
            <button
              v-if="canAssessorUpdateTaxability && taxabilityDirty"
              type="button"
              :disabled="busy || (!form.is_taxable && !form.exemption_reason.trim())"
              class="w-full px-2.5 py-1.5 text-xs font-semibold text-white bg-primary-700 hover:bg-primary-800 disabled:opacity-50 rounded-lg transition"
              @click="saveAssessorTaxability"
            >
              {{ busy ? 'Saving...' : 'Save Taxability' }}
            </button>
          </div>
        </div>

        <!-- Section Navigation Tabs -->
        <div class="border-b border-gray-200">
          <nav class="flex space-x-2 sm:space-x-4 overflow-x-auto pb-px" aria-label="Tabs">
            <button
              v-for="tab in panelTabs"
              :key="tab.id"
              type="button"
              :class="[
                'px-4 py-2.5 text-sm font-semibold border-b-2 whitespace-nowrap transition flex items-center gap-2',
                activePanelTab === tab.id
                  ? 'border-primary-700 text-primary-700'
                  : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300',
              ]"
              @click="activePanelTab = tab.id"
            >
              <span>{{ tab.label }}</span>
              <span
                v-if="tab.badge"
                class="px-1.5 py-0.5 text-[10px] rounded-full bg-primary-100 text-primary-800 font-bold"
              >
                {{ tab.badge }}
              </span>
            </button>
          </nav>
        </div>

        <!-- TAB 1: ITEMS & APPRAISAL -->
        <div v-show="activePanelTab === 'items'" class="space-y-6">
          <!-- Wizard Single-Source-of-Truth Guidance -->
          <div
            v-if="embeddedInWizard"
            class="rounded-xl border border-primary-200 bg-primary-50/70 px-4 py-3 text-xs text-primary-950"
          >
            <p class="font-bold text-primary-900">Appraisal, Property Identifiers &amp; Improvements</p>
            <p class="text-primary-800 mt-0.5">
              Encode Property Identifiers (BLGF PIN &amp; ARP), Land Classification &amp; Area, SMV details, and any Buildings or Plants/Trees directly here. Saving updates the registration record and Step 5 document requirements automatically.
            </p>
          </div>
          <div
            v-else
            class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-xs text-gray-700"
          >
            Registration details are read-only here. To correct property identifiers, land/building details, or declared plants and trees, update the Registration record. Appraisal values and assessor adjustments remain editable according to your role.
          </div>

          <!-- Property Identifiers, Effectivity & RPVARA guidance -->
          <div class="bg-white rounded-xl border border-gray-200 p-5 space-y-5">
            <!-- Property Identifiers -->
            <div class="space-y-3">
              <div class="flex items-start justify-between gap-3 flex-wrap">
                <div class="flex items-center gap-2">
                  <IdentificationIcon class="w-4 h-4 text-primary-700 flex-shrink-0" />
                  <h4 class="text-xs font-bold uppercase tracking-wider text-primary-800">
                    Property Identifiers
                  </h4>
                </div>
                <span
                  v-if="canEditRegistrationData && !isPinLocked"
                  class="text-[11px] font-semibold px-2 py-0.5 rounded bg-amber-100 text-amber-900"
                >
                  Required before submission
                </span>
                <span
                  v-else-if="!canEditRegistrationData"
                  class="text-[11px] font-semibold px-2 py-0.5 rounded bg-gray-100 text-gray-600"
                >
                  Read-only in Appraisal
                </span>
                <span
                  v-else-if="role === 'clerk'"
                  class="text-[11px] font-semibold px-2 py-0.5 rounded bg-gray-100 text-gray-600"
                >
                  Locked to Property Record
                </span>
              </div>
              <p class="text-xs text-gray-500 -mt-1.5">
                The next available BLGF PIN is generated automatically from the selected barangay (editable if this parcel already has a Tax Map PIN). The Municipal Assessor confirms this PIN upon final approval.
              </p>

              <!-- Live PIN / ARP Duplicate Detection Alert -->
              <div
                v-if="pinDuplicateMatches.length > 0"
                role="alert"
                :class="[
                  'p-3.5 rounded-xl border text-xs space-y-1',
                  hasBlockingPinDuplicate
                    ? 'bg-red-50 border-red-300 text-red-900'
                    : 'bg-amber-50 border-amber-300 text-amber-900',
                ]"
              >
                <p class="font-bold flex items-center gap-1.5">
                  <ExclamationTriangleIcon class="w-4 h-4 flex-shrink-0" />
                  <span>
                    {{
                      hasBlockingPinDuplicate
                        ? 'Blocking Duplicate PIN Conflict Detected'
                        : 'Potential Duplicate Identifier Match Found'
                    }}
                  </span>
                </p>
                <ul class="list-disc list-inside space-y-0.5">
                  <li v-for="(m, idx) in pinDuplicateMatches" :key="idx">
                    {{ m.message }} (Owner: {{ m.taxpayerName }}, Brgy. {{ m.barangay }})
                  </li>
                </ul>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="space-y-1">
                  <label class="block text-sm">
                    <span class="lbl">
                      PIN (Property Identification Number) <span v-if="canEditRegistrationData && !isPinLocked" class="text-red-600">*</span>
                    </span>
                    <input
                      v-model="form.pin"
                      :readonly="!canEditRegistrationData || isPinLocked"
                      placeholder="Auto-generated from Barangay (e.g. 026-20-0001-001-01)"
                      class="field font-mono"
                      :class="
                        canEditRegistrationData && !isPinLocked && form.pin.trim() && !pinFormatValid
                          ? 'border-red-400 focus:ring-red-500'
                          : ''
                      "
                    />
                  </label>
                  <p v-if="canEditRegistrationData && !isPinLocked && form.pin.trim() && !pinFormatValid" class="text-xs text-red-600">
                    PIN must match numeric BLGF format (e.g. 026-20-0001-001-01).
                  </p>
                  <p v-else class="text-xs text-gray-500">
                    BLGF numeric format: 026-20-BBBB-SSS-PP (Camarines Sur: 026, Magarao: 20).
                  </p>
                  <div class="flex items-center justify-between gap-2 text-[11px] flex-wrap pt-0.5">
                    <span v-if="suggestingPin" class="text-primary-700 font-medium">
                      Generating next BLGF PIN...
                    </span>
                    <span
                      v-else-if="barangay && form.pin.trim() && form.pin.trim() === lastAutoAssignedPin"
                      class="text-emerald-700 font-medium"
                    >
                      Auto-assigned next available BLGF PIN
                    </span>
                    <span v-else-if="barangay && canEditRegistrationData && !isPinLocked" class="text-gray-500">
                      Editable if parcel has an existing Tax Map PIN
                      <button
                        type="button"
                        class="ml-1.5 font-semibold text-primary-700 hover:underline"
                        @click="autoSuggestPin(true)"
                      >
                        Auto-suggest PIN
                      </button>
                    </span>
                    <span v-else-if="!barangay && canEditRegistrationData && !isPinLocked" class="text-gray-400">
                      {{ embeddedInWizard ? 'Select a Barangay on Step 2 to auto-assign PIN' : 'Barangay required to auto-assign PIN' }}
                    </span>
                    <span v-else class="text-gray-500">
                      {{ canEditRegistrationData ? 'Confirmed property identifier' : 'Read-only registration identifier' }}
                    </span>
                    <span v-if="barangay" class="text-emerald-700 font-medium">
                      Brgy. {{ barangay }}
                    </span>
                  </div>
                </div>

                <div class="space-y-1">
                  <label class="block text-sm">
                    <span class="lbl">ARP / Previous TD Number</span>
                    <input
                      v-model="form.arp_number"
                      :readonly="!canEditRegistrationData"
                      placeholder="Optional (if previously declared)"
                      class="field"
                    />
                  </label>
                  <p class="text-xs text-gray-500">
                    Enter only if replacing or referencing a prior Tax Declaration.
                  </p>
                </div>
              </div>
            </div>

            <!-- Effectivity -->
            <div class="pt-4 border-t border-gray-100 grid grid-cols-1 md:grid-cols-2 gap-4">
              <label class="text-sm">
                <span class="lbl">Effective Year</span>
                <input v-model.number="form.effective_year" type="number" :disabled="!canEdit" class="field" />
              </label>
              <label class="text-sm">
                <span class="lbl">Effective Quarter</span>
                <select v-model.number="form.effective_quarter" :disabled="!canEdit" class="field">
                  <option v-for="q in 4" :key="q" :value="q">Q{{ q }}</option>
                </select>
              </label>
            </div>

            <div class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-xs text-blue-950 space-y-1">
              <p>
                <strong>General Revision:</strong> LGUs update their Schedule of Market Values and conduct a general
                revision every three years (RA 12001, Section 19).
              </p>
              <p>
                <strong>First-year tax protection:</strong> In the first year an approved SMV takes effect, the increase
                in real property taxes is capped at 6% of the prior real property taxes assessed (Section 29). This is
                a tax cap, not a cap on market or assessed property value.
              </p>
              <a
                class="inline-block font-semibold underline"
                href="https://lawphil.net/statutes/repacts/ra2024/ra_12001_2024.html"
                target="_blank"
                rel="noopener noreferrer"
              >
                Republic Act No. 12001 (2024)
              </a>
            </div>
          </div>

          <!-- Items List -->
          <div class="space-y-4">
            <div
              v-for="(item, i) in form.items"
              :key="i"
              class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-gray-300"
            >
              <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-2">
                  <span
                    :class="[
                      'px-2.5 py-0.5 rounded-full text-xs font-bold uppercase',
                      item.item_type === 'Plants/Trees'
                        ? 'bg-emerald-100 text-emerald-800'
                        : item.item_type === 'Land'
                        ? 'bg-blue-100 text-blue-800'
                        : item.item_type === 'Building'
                        ? 'bg-purple-100 text-purple-800'
                        : 'bg-orange-100 text-orange-800',
                    ]"
                  >
                    {{ item.item_type }} #{{ i + 1 }}
                  </span>
                  <span v-if="item.item_type === 'Plants/Trees'" class="text-xs text-emerald-700 font-semibold">
                    {{ displayedPlantSpecies(item) }} · {{ displayedPlantAgeBracket(item) }}
                  </span>
                  <span v-else-if="item.item_type === 'Building'" class="text-xs text-purple-700 font-semibold">
                    {{ buildingSummary(item) }}
                  </span>
                </div>

                <div class="flex items-center gap-3 flex-wrap">
                  <button
                    v-if="embeddedInWizard && item.item_type === 'Building'"
                    type="button"
                    class="text-xs font-semibold text-purple-700 hover:underline"
                    @click="emit('openDocument', documentSlotForItem(i, 'Building'))"
                  >
                    Attach Building Docs →
                  </button>
                  <button
                    v-else-if="embeddedInWizard && item.item_type === 'Plants/Trees'"
                    type="button"
                    class="text-xs font-semibold text-emerald-700 hover:underline"
                    @click="emit('openDocument', documentSlotForItem(i, 'Plants/Trees'))"
                  >
                    Attach Crop Cert →
                  </button>
                  <button
                    v-if="canEditRegistrationData && form.items.length > 1 && !(item.item_type === 'Land' && i === 0)"
                    type="button"
                    class="text-xs font-semibold text-red-600 hover:text-red-800"
                    @click="removeItem(i)"
                  >
                    Remove Item
                  </button>
                </div>
              </div>

              <!-- Item Fields -->
              <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <!-- Plants/Trees Specific Inputs -->
                <template v-if="item.item_type === 'Plants/Trees'">
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 sm:col-span-2">
                    <label class="text-sm">
                      <span class="lbl">Plant / Tree Species</span>
                      <select
                        :value="item.details?.plant_kind ?? 'Coconut'"
                        :disabled="!canEditRegistrationData"
                        class="field"
                        @change="onPlantKindChange(item, ($event.target as HTMLSelectElement).value)"
                      >
                        <option
                          v-if="item.details?.plant_kind && item.details.plant_kind !== 'Other' && !plantSpeciesList.includes(item.details.plant_kind)"
                          :value="item.details.plant_kind"
                        >
                          {{ item.details.plant_kind }}
                        </option>
                        <option v-for="sp in plantSpeciesList" :key="sp">{{ sp }}</option>
                        <option>Other</option>
                      </select>
                    </label>
                    <label v-if="item.details?.plant_kind === 'Other'" class="text-sm">
                      <span class="lbl">Custom Plant / Tree Name</span>
                      <input
                        :value="item.details?.custom_plant_kind ?? ''"
                        type="text"
                        :readonly="!canEditRegistrationData"
                        class="field"
                        placeholder="Enter plant/tree name"
                        @input="onCustomPlantNameChange(item, ($event.target as HTMLInputElement).value)"
                      />
                    </label>
                  </div>

                  <label class="text-sm">
                    <span class="lbl">Age of Plant (Years)</span>
                    <select
                      :value="displayedPlantAgeBracket(item)"
                      :disabled="!canEditRegistrationData"
                      class="field font-bold text-emerald-700"
                      @change="onPlantAgeBracketChange(item, ($event.target as HTMLSelectElement).value)"
                    >
                      <option v-for="bracket in plantAgeBrackets" :key="bracket">{{ bracket }}</option>
                    </select>
                  </label>

                  <label class="text-sm">
                    <span class="lbl">Bearing Status</span>
                    <select
                      :value="item.details?.bearing_status ?? item.details?.fruit_classification ?? 'Bearing'"
                      :disabled="!canEditRegistrationData"
                      class="field"
                      @change="onBearingStatusChange(item, ($event.target as HTMLSelectElement).value as 'Bearing' | 'Non-bearing' | 'N/A')"
                    >
                      <option v-for="status in plantBearingStatuses" :key="status">{{ status }}</option>
                    </select>
                  </label>

                  <label class="text-sm">
                    <span class="lbl">Quantity</span>
                    <input
                      v-model.number="item.area_sqm"
                      type="number"
                      min="1"
                      step="1"
                      :readonly="!canEditRegistrationData"
                      class="field"
                      @input="onPlantQuantityChange(item)"
                    />
                  </label>
                </template>

                <!-- Building Appraisal Inputs -->
                <template v-else-if="item.item_type === 'Building'">
                  <label class="text-sm">
                    <span class="lbl">Classification</span>
                    <select v-model="item.classification" :disabled="!canEditRegistrationData" class="field" @change="lookupSmv(item)">
                      <option v-if="!landClassifications.includes(item.classification)" :value="item.classification">
                        {{ item.classification }} (existing)
                      </option>
                      <option v-for="c in landClassifications" :key="c">{{ c }}</option>
                    </select>
                  </label>
                  <label class="text-sm">
                    <span class="lbl">Actual Use</span>
                    <select v-model="item.actual_use" :disabled="!canEditRegistrationData" class="field" @change="onActualUseChange(item)">
                      <option v-if="!actualUseOptions.includes(item.actual_use)" :value="item.actual_use">
                        {{ item.actual_use }} (existing)
                      </option>
                      <option v-for="use in actualUseOptions" :key="use">{{ use }}</option>
                    </select>
                  </label>
                  <label class="text-sm">
                    <span class="lbl">Structural Type</span>
                    <select
                      :value="item.details?.structural_type ?? ''"
                      :disabled="!canEditRegistrationData"
                      class="field"
                      @change="setBuildingStructuralType(item, ($event.target as HTMLSelectElement).value)"
                    >
                      <option value="" disabled>Select structural type</option>
                      <option
                        v-if="item.details?.structural_type && !buildingStructuralTypes.includes(item.details.structural_type)"
                        :value="item.details.structural_type"
                      >
                        {{ item.details.structural_type }}
                      </option>
                      <option v-for="st in buildingStructuralTypes" :key="st" :value="st">{{ st }}</option>
                    </select>
                  </label>
                  <label class="text-sm">
                    <span class="lbl">Total Floor Area (all storeys) (sq.m)</span>
                    <input
                      v-model.number="item.area_sqm"
                      type="number"
                      min="0"
                      step="0.01"
                      :readonly="!canEditRegistrationData || hasFloorValuations(item)"
                      class="field"
                    />
                    <p class="mt-1 text-xs text-gray-500">Enter the combined floor area, not only the ground-floor footprint.</p>
                  </label>
                  <label class="text-sm">
                    <span class="lbl">Number of Storeys</span>
                    <input
                      :value="item.details?.number_of_storeys ?? 1"
                      type="number"
                      min="1"
                      step="1"
                      :readonly="!canEditRegistrationData"
                      class="field"
                      @input="setBuildingStoreys(item, ($event.target as HTMLInputElement).value)"
                    />
                  </label>
                  <label class="text-sm">
                    <span class="lbl">Year Built</span>
                    <input
                      :value="item.details?.year_built || ''"
                      type="number"
                      min="1800"
                      :max="currentYear"
                      :readonly="!canEditRegistrationData"
                      class="field"
                      @input="setBuildingYear(item, ($event.target as HTMLInputElement).value)"
                    />
                    <p class="mt-1 text-xs text-gray-500">Age: {{ buildingAge(item) }} years</p>
                  </label>
                  <p
                    v-if="buildingFootprintWarning(item)"
                    class="col-span-full text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2"
                  >
                    <strong>Area Check:</strong> {{ buildingFootprintWarning(item) }}
                  </p>
                  <label class="col-span-full flex items-start gap-2 text-sm text-gray-700">
                    <input
                      type="checkbox"
                      :checked="hasFloorValuations(item)"
                      :disabled="!canEdit && !canAdjustBuildingPricing"
                      class="mt-1 rounded border-gray-300 text-primary-600"
                      @change="toggleFloorValuations(item, ($event.target as HTMLInputElement).checked)"
                    />
                    <span>
                      Use different unit values by floor
                      <span class="block text-xs text-gray-500">Enter each floor's area and local SMV rate when upper floors have different rates.</span>
                    </span>
                  </label>
                  <div v-if="hasFloorValuations(item)" class="col-span-full space-y-3 rounded-lg border border-purple-100 bg-purple-50/40 p-3">
                    <div class="grid grid-cols-[minmax(5rem,0.5fr)_1fr_1fr] gap-3 text-xs font-semibold uppercase tracking-wide text-gray-600">
                      <span>Floor</span>
                      <span>Floor Area (sq.m)</span>
                      <span>Unit Value (₱/sq.m)</span>
                    </div>
                    <div
                      v-for="floorValue in item.details?.floor_valuations ?? []"
                      :key="floorValue.floor"
                      class="grid grid-cols-[minmax(5rem,0.5fr)_1fr_1fr] items-center gap-3"
                    >
                      <span class="text-sm font-semibold text-gray-700">Floor {{ floorValue.floor }}</span>
                      <input
                        :value="floorValue.area_sqm"
                        type="number"
                        min="0"
                        step="0.01"
                        :disabled="!canEdit && !canAdjustBuildingPricing"
                        class="field"
                        :aria-label="`Floor ${floorValue.floor} area in square meters`"
                        @input="setFloorArea(item, floorValue.floor, ($event.target as HTMLInputElement).value)"
                        @blur="persistBuildingPricing(item)"
                      />
                      <CurrencyInput
                        :model-value="floorValue.unit_value"
                        :disabled="!canEdit && !canAdjustBuildingPricing"
                        class="field"
                        :aria-label="`Floor ${floorValue.floor} unit value per square meter`"
                        @update:model-value="setFloorUnitValue(item, floorValue.floor, $event ?? 0)"
                        @blur="persistBuildingPricing(item)"
                      />
                    </div>
                    <p class="text-xs text-gray-600">
                      Combined floor area: {{ Number(item.area_sqm || 0).toLocaleString() }} sq.m
                    </p>
                  </div>
                </template>

                <!-- Standard Land Inputs -->
                <template v-else-if="item.item_type === 'Land'">
                  <!-- Property Classification & Area -->
                  <div class="col-span-full space-y-4 pb-4 border-b border-gray-100">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                      <div class="flex items-center gap-2">
                        <BuildingOffice2Icon class="w-4 h-4 text-primary-700 flex-shrink-0" />
                        <h4 class="text-xs font-bold uppercase tracking-wider text-primary-800">
                          Property Classification &amp; Area
                        </h4>
                      </div>
                      <span
                        v-if="canEditRegistrationData"
                        class="text-[11px] font-semibold px-2 py-0.5 rounded bg-amber-100 text-amber-900"
                      >
                        Required before submission
                      </span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                      <label class="text-sm">
                        <span class="lbl">
                          Declared Classification <span v-if="canEditRegistrationData" class="text-red-600">*</span>
                        </span>
                        <select
                          v-model="item.classification"
                          :disabled="!canEditRegistrationData"
                          class="field"
                          @change="onLandClassificationChange(item)"
                        >
                          <option
                            v-if="item.classification && !landClassifications.includes(item.classification)"
                            :value="item.classification"
                          >
                            {{ item.classification }} (existing)
                          </option>
                          <option v-for="c in landClassifications" :key="c">{{ c }}</option>
                        </select>
                      </label>
                      <label class="text-sm">
                        <span class="lbl">Declared Actual Use</span>
                        <select
                          v-model="item.actual_use"
                          :disabled="!canEditRegistrationData"
                          class="field"
                          @change="onActualUseChange(item)"
                        >
                          <option
                            v-if="item.actual_use && !actualUseOptions.includes(item.actual_use)"
                            :value="item.actual_use"
                          >
                            {{ item.actual_use }} (existing)
                          </option>
                          <option v-for="use in actualUseOptions" :key="use">{{ use }}</option>
                        </select>
                        <p class="mt-1 text-xs text-gray-500">
                          Determines the Assessment Level (%) under RA 7160.
                        </p>
                      </label>
                    </div>

                    <div
                      v-if="item.actual_use === 'Special - Government / Religious (Exempt)' && !taxExempt && form.is_taxable"
                      class="p-3 rounded-lg bg-amber-50 border border-amber-200 text-xs text-amber-900"
                    >
                      <strong>Advisory:</strong> You selected an Exempt actual use category. If formally claiming exemption under RA 7160 Sec. 234,
                      <template v-if="embeddedInWizard">
                        enable the <em>Tax Exemption Claim</em> on Step 2 and verify Taxability above.
                      </template>
                      <template v-else>
                        verify supporting exemption documentation and update Taxability above.
                      </template>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                      <label class="text-sm">
                        <span class="lbl">
                          Total Area <span v-if="canEditRegistrationData" class="text-red-600">*</span>
                        </span>
                        <input
                          :value="landAreaInputs[i] ?? ''"
                          type="number"
                          :step="landAreaUnit(item) === 'hectares' ? '0.0001' : '0.01'"
                          :min="landAreaUnit(item) === 'hectares' ? '0.0001' : '0.01'"
                          :placeholder="landAreaUnit(item) === 'hectares' ? 'e.g. 1.7500' : 'e.g. 250.50'"
                          :readonly="!canEditRegistrationData"
                          class="field"
                          :class="
                            canEditRegistrationData && landAreaInputs[i] !== '' && Number(landAreaInputs[i]) <= 0
                              ? 'border-red-400 focus:ring-red-500'
                              : ''
                          "
                          @input="onLandAreaInput(item, i, ($event.target as HTMLInputElement).value)"
                        />
                        <p
                          v-if="canEditRegistrationData && landAreaInputs[i] !== '' && Number(landAreaInputs[i]) <= 0"
                          class="mt-1 text-xs text-red-600"
                        >
                          Total Area must be a positive number.
                        </p>
                        <p v-else class="mt-1 text-xs text-gray-500">
                          {{ landAreaHint(item) }}
                        </p>
                      </label>
                      <label class="text-sm">
                        <span class="lbl">
                          Area Unit <span v-if="canEditRegistrationData" class="text-red-600">*</span>
                        </span>
                        <select
                          :value="landAreaUnit(item)"
                          :disabled="!canEditRegistrationData"
                          class="field"
                          @change="onLandAreaUnitChange(item, i, ($event.target as HTMLSelectElement).value as 'sq.m' | 'hectares')"
                        >
                          <option value="sq.m">sq.m</option>
                          <option value="hectares">hectares</option>
                        </select>
                      </label>
                    </div>
                  </div>

                  <label class="text-sm">
                    <span class="lbl">Sub-classification</span>
                    <select
                      :value="item.details?.sub_classification ?? ''"
                      :disabled="!canEditRegistrationData"
                      class="field"
                      @change="setLandSubClassification(item, ($event.target as HTMLSelectElement).value)"
                    >
                      <option value="">Select sub-classification</option>
                      <option
                        v-if="item.details?.sub_classification && !landSubClassifications.includes(String(item.details.sub_classification))"
                        :value="item.details.sub_classification"
                      >
                        {{ item.details.sub_classification }} (existing)
                      </option>
                      <option v-for="option in landSubClassifications" :key="option">{{ option }}</option>
                    </select>
                  </label>
                  <div class="col-span-full flex flex-wrap items-center justify-between gap-2 text-xs">
                    <p v-if="calc[i]?.details?.unit_value_source === 'smv_schedule'" class="text-emerald-700">
                      Admin SMV revision {{ calc[i]?.details?.smv_revision_year }} is applied for {{ form.effective_year }}.
                    </p>
                    <p v-else-if="calc[i]?.details?.unit_value_source === 'classification_fallback'" class="text-amber-700">
                      No matching admin SMV revision for {{ form.effective_year }}; using the illustrative classification fallback.
                    </p>
                    <p v-else-if="calc[i]?.details?.unit_value_source === 'manual_override'" class="text-gray-600">
                      Manual unit value; it will not change when the SMV schedule is revised.
                    </p>
                    <p v-else-if="item.unit_value > 0" class="text-gray-600">
                      Saved unit value retained. Refresh to apply an available admin SMV revision.
                    </p>
                    <button
                      v-if="canEdit && barangay && item.details?.sub_classification"
                      type="button"
                      :disabled="busy"
                      class="font-semibold text-primary-700 hover:underline disabled:opacity-50"
                      @click="refreshSmv(item)"
                    >
                      Refresh from SMV for {{ form.effective_year }}
                    </button>
                  </div>
                </template>

                <!-- Unit Value Input -->
                <label v-if="item.item_type !== 'Building'" class="text-sm">
                  <span class="lbl">
                    Unit Value (₱{{ item.item_type === 'Plants/Trees' ? '/tree' : '/sq.m' }})
                  </span>
                  <div class="relative flex items-center gap-1.5">
                    <CurrencyInput
                      :model-value="item.unit_value"
                      :disabled="
                        item.item_type === 'Plants/Trees'
                          ? !(canPriceCustomPlants && item.details?.plant_kind === 'Other')
                          : !canEdit
                      "
                      class="field font-semibold"
                      @update:model-value="setUnitValue(item, $event)"
                      @blur="
                        item.item_type === 'Plants/Trees' &&
                        item.details?.plant_kind === 'Other' &&
                        persistCustomPlantPricing(item)
                      "
                    />
                    <button
                      v-if="
                        item.item_type === 'Plants/Trees' &&
                        item.details?.plant_kind === 'Other' &&
                        canPriceCustomPlants
                      "
                      type="button"
                      :disabled="busy || Number(item.unit_value) <= 0"
                      class="px-2.5 py-2 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-lg whitespace-nowrap transition"
                      @click="persistCustomPlantPricing(item)"
                    >
                      Save
                    </button>
                    <span
                      v-if="item.item_type === 'Plants/Trees' && item.details?.plant_kind !== 'Other'"
                      class="absolute right-2 top-2 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded"
                      title="Automatic Schedule Price"
                    >
                      {{ item.details?.manual_unit_value ? 'Manual' : 'Auto' }}
                    </span>
                  </div>
                  <p
                    v-if="item.item_type === 'Plants/Trees' && item.details?.plant_kind === 'Other'"
                    class="text-xs mt-1"
                    :class="Number(item.unit_value) <= 0 ? 'text-amber-700 font-semibold' : 'text-gray-500'"
                  >
                    {{
                      canPriceCustomPlants
                        ? Number(item.unit_value) <= 0
                          ? 'Assessor Action Required: Enter a positive unit value per tree/hill before approving.'
                          : 'Custom species unit value set by Municipal Assessor.'
                        : 'Custom species — unit value will be priced by the Municipal Assessor during review.'
                    }}
                  </p>
                </label>

                <!-- Adjustment Factor / Depreciation -->
                <label v-if="item.item_type === 'Land' || item.item_type === 'Plants/Trees'" class="text-sm">
                  <span class="lbl">Adjustment (%)</span>
                  <input v-model.number="item.adjustment_factor_pct" type="number" step="0.1" :disabled="!canEdit" class="field" />
                </label>
                <label v-else-if="item.item_type !== 'Building'" class="text-sm">
                  <span class="lbl">Depreciation (%)</span>
                  <input
                    :value="item.details?.depreciation_pct ?? 0"
                    type="number"
                    min="0"
                    max="100"
                    step="0.1"
                    :disabled="!canEdit"
                    class="field"
                    @input="setDepreciation(item, ($event.target as HTMLInputElement).value)"
                  />
                </label>
                <label v-if="item.item_type === 'Building' && !hasFloorValuations(item)" class="text-sm">
                  <span class="lbl">Unit Value (₱/sq.m)</span>
                  <CurrencyInput
                    :model-value="item.unit_value"
                    :disabled="!canAdjustBuildingPricing"
                    class="field font-semibold"
                    @update:model-value="setBuildingUnitValue(item, $event)"
                    @blur="persistBuildingPricing(item)"
                  />
                </label>
                <label v-if="item.item_type === 'Building'" class="text-sm">
                  <span class="lbl">Depreciation (%)</span>
                  <input
                    :value="item.details?.depreciation_pct ?? 0"
                    type="number"
                    min="0"
                    max="80"
                    step="0.1"
                    :disabled="!canAdjustBuildingPricing"
                    class="field"
                    @input="setBuildingDepreciation(item, ($event.target as HTMLInputElement).value)"
                    @blur="persistBuildingPricing(item)"
                  />
                  <p class="mt-1 text-xs text-gray-500">
                    Suggested by age: {{ buildingScheduleRate(item)?.annual_depreciation_pct ?? 0 }}% per year, capped at 80%.
                  </p>
                </label>
                <p v-if="item.item_type === 'Building' && buildingPricingError" class="col-span-full text-xs text-red-600">
                  {{ buildingPricingError }}
                </p>

                <!-- Assessment Level -->
                <label class="text-sm">
                  <span class="lbl">Assessment Level (%) · based on Actual Use</span>
                  <input
                    :value="calc[i]?.assessment_level_pct ?? item.assessment_level_pct ?? 0"
                    type="number"
                    readonly
                    class="field bg-gray-50"
                  />
                </label>

              </div>

              <!-- Computed Single Item Totals -->
              <div class="mt-4 pt-4 border-t border-gray-100 grid grid-cols-2 gap-4 text-sm">
                <div>
                  <p class="text-gray-500">Market Value</p>
                  <p class="font-bold text-gray-900">{{ peso(calc[i]?.market_value) }}</p>
                  <p class="text-[11px] text-gray-400">Base: {{ peso(calc[i]?.base_market_value) }}</p>
                </div>
                <div>
                  <p class="text-gray-500">Assessed Value ({{ calc[i]?.assessment_level_pct ?? 0 }}%)</p>
                  <p class="font-bold text-emerald-700">{{ peso(form.is_taxable ? calc[i]?.assessed_value : 0) }}</p>
                  <p class="text-[11px] text-gray-400">Taxable Base</p>
                </div>
              </div>
            </div>

            <!-- Add Item Buttons -->
            <div class="flex flex-wrap gap-2 pt-2">
              <button
                v-if="canEdit || canAdjustLandPrice"
                type="button"
                class="px-4 py-2 text-xs font-semibold border border-dashed border-primary-600 text-primary-700 rounded-lg hover:bg-primary-50 transition disabled:opacity-50"
                :disabled="!landItems.length"
                @click="openPriceValue"
              >
                + Price Value
              </button>
              <button
                v-if="canEditRegistrationData"
                type="button"
                class="px-4 py-2 text-xs font-semibold border border-dashed border-purple-600 text-purple-700 rounded-lg hover:bg-purple-50 transition"
                @click="addItem('Building')"
              >
                + Add Building
              </button>
              <button
                v-if="canEditRegistrationData"
                type="button"
                class="px-4 py-2 text-xs font-semibold border border-dashed border-emerald-600 text-emerald-700 rounded-lg hover:bg-emerald-50 transition flex items-center gap-1.5"
                @click="addItem('Plants/Trees')"
              >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z" />
                </svg>
                + Add Plants &amp; Trees
              </button>
            </div>
          </div>

          <label v-if="canEdit" class="block text-sm">
            <span class="block font-medium text-gray-700 mb-1">Clerk Remarks</span>
            <textarea v-model="form.remarks" rows="2" class="field" />
          </label>

          <p v-if="error" class="text-sm text-red-600">{{ error }}</p>

          <!-- Clerk action buttons -->
          <div v-if="canSave" class="flex flex-wrap items-center gap-3 pt-2">
            <button type="button" class="btn-primary" :disabled="busy" @click="save">
              {{ embeddedInWizard ? 'Save Appraisal Draft' : 'Save Draft' }}
            </button>
            <button
              v-if="canEdit && !embeddedInWizard"
              type="button"
              class="btn-secondary"
              :disabled="busy || !form.items.length"
              @click="saveAndSubmit"
            >
              Save &amp; Submit for Review
            </button>
            <span v-if="embeddedInWizard" class="text-xs text-gray-500">
              Save your appraisal draft, or click <strong>Next</strong> below to save and proceed to Supporting Documents.
            </span>
          </div>
        </div>

        <!-- TAB 2: VALUATION & TAX SUMMARY -->
        <div v-show="activePanelTab === 'summary'" class="space-y-6">
          <!-- Valuation Summary Header -->
          <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm space-y-4">
            <h4 class="text-base font-bold text-gray-900 flex items-center gap-2">
              <svg class="w-5 h-5 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
              </svg>
              Automatic Valuation Summary Breakdown
            </h4>

            <!-- Component Breakdown Table -->
            <div class="overflow-x-auto">
              <table class="w-full text-left text-sm border-collapse">
                <thead class="bg-gray-50 text-xs uppercase tracking-wider text-gray-500 border-b">
                  <tr>
                    <th class="p-3">Component Type</th>
                    <th class="p-3">Quantity / Area</th>
                    <th class="p-3 text-right">Base Market Value</th>
                    <th class="p-3 text-right">Net Market Value</th>
                    <th class="p-3 text-right">Assessed Value</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  <tr v-if="valuationSummary?.breakdown.land.count" class="hover:bg-gray-50">
                    <td class="p-3 font-semibold text-gray-800">
                      Land Parcels ({{ valuationSummary.breakdown.land.count }})
                    </td>
                    <td class="p-3 text-gray-600">{{ valuationSummary.breakdown.land.area_sqm }} sq.m</td>
                    <td class="p-3 text-right text-gray-600">{{ peso(valuationSummary.breakdown.land.base_mv) }}</td>
                    <td class="p-3 text-right font-semibold text-gray-900">{{ peso(valuationSummary.breakdown.land.market_value) }}</td>
                    <td class="p-3 text-right font-bold text-emerald-700">{{ peso(valuationSummary.breakdown.land.assessed_value) }}</td>
                  </tr>

                  <tr v-if="valuationSummary?.breakdown.building.count" class="hover:bg-gray-50">
                    <td class="p-3 font-semibold text-gray-800">
                      Buildings &amp; Structures ({{ valuationSummary.breakdown.building.count }})
                    </td>
                    <td class="p-3 text-gray-600">{{ valuationSummary.breakdown.building.area_sqm }} sq.m</td>
                    <td class="p-3 text-right text-gray-600">{{ peso(valuationSummary.breakdown.building.base_mv) }}</td>
                    <td class="p-3 text-right font-semibold text-gray-900">{{ peso(valuationSummary.breakdown.building.market_value) }}</td>
                    <td class="p-3 text-right font-bold text-emerald-700">{{ peso(valuationSummary.breakdown.building.assessed_value) }}</td>
                  </tr>

                  <tr v-if="valuationSummary?.breakdown.plants_trees.count" class="hover:bg-gray-50 bg-emerald-50/20">
                    <td class="p-3 font-semibold text-emerald-900 flex items-center gap-1.5">
                      <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z" />
                      </svg>
                      Plants &amp; Trees ({{ valuationSummary.breakdown.plants_trees.count }})
                    </td>
                    <td class="p-3 text-emerald-800 font-medium">{{ valuationSummary.breakdown.plants_trees.total_trees }} trees/hills</td>
                    <td class="p-3 text-right text-gray-600">{{ peso(valuationSummary.breakdown.plants_trees.base_mv) }}</td>
                    <td class="p-3 text-right font-semibold text-gray-900">{{ peso(valuationSummary.breakdown.plants_trees.market_value) }}</td>
                    <td class="p-3 text-right font-bold text-emerald-700">{{ peso(valuationSummary.breakdown.plants_trees.assessed_value) }}</td>
                  </tr>

                  <tr class="bg-gray-50 font-bold border-t-2 border-gray-200">
                    <td class="p-3 text-gray-900">Total Valuation</td>
                    <td class="p-3 text-gray-500">—</td>
                    <td class="p-3 text-right text-gray-700">{{ peso(valuationSummary?.total_base_market_value ?? totals.mv) }}</td>
                    <td class="p-3 text-right text-primary-900">{{ peso(totals.mv) }}</td>
                    <td class="p-3 text-right text-emerald-800 text-base">{{ peso(totals.av) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- Real Property Tax Due & Installments -->
          <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm space-y-4">
            <h4 class="text-base font-bold text-gray-900 flex items-center gap-2">
              <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
              Estimated Real Property Tax Due &amp; Installments
            </h4>

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
              <div class="p-3.5 rounded-lg bg-gray-50 border border-gray-200">
                <p class="text-xs text-gray-500">
                  Basic Tax ({{ basicTaxRatePct }}%)
                </p>
                <p class="text-base font-bold text-gray-900 mt-1">{{ peso(taxSummary?.basic_tax_amount ?? (form.is_taxable ? totals.av * basicTaxRatePct / 100 : 0)) }}</p>
              </div>
              <div class="p-3.5 rounded-lg bg-gray-50 border border-gray-200">
                <p class="text-xs text-gray-500">
                  Special Education Fund ({{ sefTaxRatePct }}%)
                </p>
                <p class="text-base font-bold text-gray-900 mt-1">{{ peso(taxSummary?.sef_tax_amount ?? (form.is_taxable ? totals.av * sefTaxRatePct / 100 : 0)) }}</p>
              </div>
              <div class="p-3.5 rounded-lg bg-emerald-50 border border-emerald-200">
                <p class="text-xs text-emerald-700 font-semibold">Total Annual Tax</p>
                <p class="text-lg font-bold text-emerald-900 mt-1">{{ peso(annualTaxDue) }}</p>
              </div>
              <div class="p-3.5 rounded-lg bg-blue-50 border border-blue-200">
                <p class="text-xs text-blue-700 font-semibold">
                  Estimated Prompt-payment Discount ({{ promptDiscountPct }}%)
                </p>
                <p class="text-base font-bold text-blue-900 mt-1">
                  {{ peso(discountedAnnualTax) }}
                </p>
                <p class="text-[10px] text-blue-600">Save {{ peso(promptDiscountAmount) }}</p>
              </div>
            </div>

            <!-- Quarterly Installments Breakdown -->
            <div class="pt-3 border-t border-gray-100">
              <p class="text-xs uppercase font-bold text-gray-500 tracking-wider mb-2">Quarterly Payment Schedule (25% each)</p>
              <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                <div class="p-2.5 rounded border border-gray-200 bg-gray-50 text-center">
                  <span class="text-gray-500 font-semibold">Q1</span>
                  <p class="text-sm font-bold text-gray-900 mt-1">{{ peso(quarterlyInstallment) }}</p>
                </div>
                <div class="p-2.5 rounded border border-gray-200 bg-gray-50 text-center">
                  <span class="text-gray-500 font-semibold">Q2</span>
                  <p class="text-sm font-bold text-gray-900 mt-1">{{ peso(quarterlyInstallment) }}</p>
                </div>
                <div class="p-2.5 rounded border border-gray-200 bg-gray-50 text-center">
                  <span class="text-gray-500 font-semibold">Q3</span>
                  <p class="text-sm font-bold text-gray-900 mt-1">{{ peso(quarterlyInstallment) }}</p>
                </div>
                <div class="p-2.5 rounded border border-gray-200 bg-gray-50 text-center">
                  <span class="text-gray-500 font-semibold">Q4</span>
                  <p class="text-sm font-bold text-gray-900 mt-1">{{ peso(quarterlyInstallment) }}</p>
                </div>
              </div>
              <p class="mt-2 text-[11px] text-gray-500">
                Installment due dates are set by the Billing workflow and are not represented in this appraisal estimate.
              </p>

              <div
                v-if="taxSummary?.rate_version"
                class="rounded-lg border border-sky-200 bg-sky-50 px-3.5 py-3 text-xs text-sky-950 space-y-1"
              >
                <p class="font-semibold">
                  Tax-rate source for {{ taxSummary.rate_version.tax_year }}:
                  {{ taxSummary.rate_version.status }}
                  <template v-if="taxSummary.rate_version.effective_year">
                    (effective {{ taxSummary.rate_version.effective_year }})
                  </template>
                </p>
                <p v-if="taxSummary.rate_version.ordinance_name">
                  {{ taxSummary.rate_version.ordinance_name }}
                </p>
                <p v-if="taxSummary.rate_version.change_note">
                  {{ taxSummary.rate_version.change_note }}
                </p>
                <p>
                  Delinquency interest and penalties are calculated against the applicable tax bill during
                  billing/collection; they are not added to this property appraisal estimate.
                </p>
              </div>

              <div
                v-if="assessment?.status_histories?.length"
                class="rounded-xl border border-gray-200 bg-white p-5 space-y-3"
              >
                <h4 class="text-sm font-bold text-gray-900">Assessment Workflow History</h4>
                <ol class="space-y-3">
                  <li
                    v-for="entry in assessment.status_histories"
                    :key="entry.id"
                    class="border-l-2 border-primary-200 pl-3 text-xs"
                  >
                    <p class="font-semibold text-gray-900">
                      {{ entry.from_status ? `${entry.from_status} → ` : '' }}{{ entry.to_status }}
                    </p>
                    <p class="text-gray-500">
                      {{ entry.actor?.full_name || 'System' }} ·
                      {{ new Date(entry.created_at).toLocaleString('en-PH') }}
                    </p>
                    <p v-if="entry.remarks" class="mt-1 whitespace-pre-wrap text-gray-700">
                      {{ entry.remarks }}
                    </p>
                  </li>
                </ol>
              </div>
            </div>
          </div>

        </div>

        <!-- TAB 3: PICTURES IMAGE OF THE LAND -->
        <div v-show="activePanelTab === 'photos'" class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm">
          <LandPhotosGallery
            :application-id="applicationId"
            :can-upload="canEdit || (role === 'assessor' && (!assessment || ['Draft', 'Returned', 'UnderReview'].includes(assessment.status)))"
          />
        </div>

        <!-- TAB 4: REASSESSMENT (PRICE CHANGES INCREASE / DECREASE) -->
        <div v-show="activePanelTab === 'reassessment'" class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm">
          <ReassessmentModal
            :application-id="applicationId"
            :current-market-value="totals.mv"
            :current-assessed-value="totals.av"
            :role="role"
            @updated="load(true)"
          />
        </div>

        <!-- TAB 5: READ-ONLY REGISTRATION RECORD & VERIFIED DOCS -->
        <div v-show="activePanelTab === 'registration'" class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm space-y-5">
          <div class="flex items-center justify-between flex-wrap gap-2 border-b border-gray-100 pb-3">
            <div>
              <h4 class="text-base font-bold text-gray-900">Property Registration Record &amp; Verified Documents</h4>
              <p class="text-xs text-gray-500">
                Read-only reference from the approved Property Registration filing for appraisal verification.
              </p>
            </div>
            <span v-if="registrationRecord?.propertyRecord?.pin" class="px-2.5 py-1 rounded-full text-xs font-mono font-bold bg-emerald-100 text-emerald-900">
              PIN {{ registrationRecord.propertyRecord.pin }}
            </span>
          </div>

          <div v-if="registrationRecord" class="space-y-5">
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 text-xs">
              <div>
                <p class="text-gray-500 uppercase">Declared Owner</p>
                <p class="font-semibold text-gray-900 mt-0.5">{{ registrationRecord.taxpayerName }}</p>
              </div>
              <div>
                <p class="text-gray-500 uppercase">Property Kind / Class</p>
                <p class="font-semibold text-gray-900 mt-0.5">
                  {{ registrationRecord.property?.propertyKind || 'Land' }} · {{ registrationRecord.property?.landClassification || registrationRecord.propertyType }}
                </p>
              </div>
              <div>
                <p class="text-gray-500 uppercase">Title / Survey Ref</p>
                <p class="font-semibold text-gray-900 mt-0.5">
                  {{ [registrationRecord.property?.titleType, registrationRecord.property?.titleNumber, registrationRecord.property?.surveyNumber].filter(Boolean).join(' · ') || '—' }}
                </p>
              </div>
              <div>
                <p class="text-gray-500 uppercase">Cadastral Lot / Block</p>
                <p class="font-semibold text-gray-900 mt-0.5">
                  {{ [registrationRecord.property?.cadastralLotNo, registrationRecord.property?.blockNo].filter(Boolean).join(' / ') || '—' }}
                </p>
              </div>
              <div>
                <p class="text-gray-500 uppercase">Tax Map Reference</p>
                <p class="font-semibold text-gray-900 mt-0.5">
                  {{ registrationRecord.technical?.mappingReference || '—' }}
                </p>
              </div>
              <div class="sm:col-span-2 md:col-span-3">
                <p class="text-gray-500 uppercase">Adjoining Boundaries</p>
                <p class="text-gray-800 mt-0.5">
                  N: {{ registrationRecord.technical?.northBoundary || '—' }} ·
                  S: {{ registrationRecord.technical?.southBoundary || '—' }} ·
                  E: {{ registrationRecord.technical?.eastBoundary || '—' }} ·
                  W: {{ registrationRecord.technical?.westBoundary || '—' }}
                </p>
              </div>
            </div>

            <div
              v-if="registrationRecord.technical?.buildings?.length"
              class="pt-4 border-t border-gray-100 space-y-2"
            >
              <p class="text-xs font-bold uppercase tracking-wide text-purple-800">
                Declared Buildings / Improvements ({{ registrationRecord.technical.buildings.length }})
              </p>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5 text-xs">
                <div
                  v-for="(bldg, idx) in registrationRecord.technical.buildings"
                  :key="idx"
                  class="p-3 rounded-lg border border-purple-200 bg-purple-50/40"
                >
                  <p class="font-bold text-purple-900">Building #{{ idx + 1 }} · {{ bldg.structuralType || 'Unspecified' }}</p>
                  <p class="text-gray-600 mt-0.5">
                    {{ bldg.classification || registrationRecord.property?.landClassification }} ·
                    {{ bldg.buildingArea || 0 }} sq.m · {{ bldg.floors || 1 }} storey(s)
                    <template v-if="bldg.yearBuilt"> · Built {{ bldg.yearBuilt }}</template>
                  </p>
                </div>
              </div>
            </div>

            <div
              v-if="registrationRecord.technical?.plantsTrees?.length"
              class="pt-4 border-t border-gray-100 space-y-2"
            >
              <p class="text-xs font-bold uppercase tracking-wide text-emerald-800">
                Declared Plants / Trees ({{ registrationRecord.technical.plantsTrees.length }})
              </p>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5 text-xs">
                <div
                  v-for="(plant, idx) in registrationRecord.technical.plantsTrees"
                  :key="idx"
                  class="p-3 rounded-lg border border-emerald-200 bg-emerald-50/40"
                >
                  <p class="font-bold text-emerald-900">
                    {{ plant.plantKind === 'Other' ? (plant.customPlantKind || 'Other') : plant.plantKind }} × {{ plant.quantity }}
                  </p>
                  <p class="text-gray-600 mt-0.5">
                    Age: {{ plant.ageBracket }} · {{ plant.bearingStatus }}
                  </p>
                </div>
              </div>
            </div>

            <div class="pt-4 border-t border-gray-100 space-y-2.5">
              <p class="text-xs font-bold uppercase tracking-wide text-gray-600">
                Uploaded Supporting Documents ({{ uploadedRegistrationDocs.length }})
              </p>
              <div v-if="uploadedRegistrationDocs.length === 0" class="text-xs text-gray-500">
                No supporting documents attached to this registration.
              </div>
              <div v-else class="divide-y divide-gray-100 border border-gray-200 rounded-lg overflow-hidden">
                <div
                  v-for="doc in uploadedRegistrationDocs"
                  :key="doc.type"
                  class="px-3.5 py-2.5 flex items-center justify-between gap-3 text-xs hover:bg-gray-50"
                >
                  <div class="min-w-0">
                    <p class="font-semibold text-gray-900">
                      {{ doc.type }}
                      <span
                        class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-semibold"
                        :class="
                          doc.uploadStatus === 'Verified'
                            ? 'bg-emerald-50 text-emerald-700'
                            : doc.uploadStatus === 'Rejected'
                              ? 'bg-red-50 text-red-700'
                              : 'bg-blue-50 text-blue-700'
                        "
                      >
                        {{ doc.uploadStatus }}
                      </span>
                      <span v-if="doc.isCertifiedTrueCopy" class="ml-1 px-1.5 py-0.5 rounded text-[10px] bg-emerald-50 text-emerald-700 font-semibold">CTC</span>
                    </p>
                    <p class="text-gray-500 truncate">
                      {{ doc.fileName }}
                      <span v-if="doc.documentRefNo"> · Ref: {{ doc.documentRefNo }}</span>
                      <span v-if="doc.verifierName"> · Verified by {{ doc.verifierName }}</span>
                    </p>
                  </div>
                  <button
                    type="button"
                    class="px-2.5 py-1 text-xs font-semibold text-primary-700 bg-primary-50 hover:bg-primary-100 rounded-lg whitespace-nowrap"
                    @click="previewRegDoc = { ...doc, previewUrl: undefined }"
                  >
                    Preview
                  </button>
                </div>
              </div>
            </div>
          </div>
          <p v-else class="text-xs text-gray-500">Registration details could not be loaded.</p>
        </div>

        <DocumentPreviewModal
          :open="!!previewRegDoc"
          :document="previewRegDoc"
          @close="previewRegDoc = null"
        />

        <!-- Assessor actions (hidden when embedded in unified PropertyReview screen) -->
        <div
          v-if="!hideDecisionPanel && role === 'assessor' && assessment && ['UnderReview', 'Approved'].includes(assessment.status)"
          class="rounded-xl border border-gray-200 bg-gray-50 p-5 space-y-4"
        >
          <h4 class="font-bold text-gray-900">
            {{ assessment.status === 'Approved' ? 'Final Authorization' : 'Assessor Decision' }}
          </h4>

          <template v-if="assessment.status === 'UnderReview'">
            <p class="text-xs text-gray-600">
              Approving validates the appraisal and moves it to Awaiting Authorization. The Tax Declaration is issued only after final authorization.
            </p>
            <textarea
              v-model="decisionText"
              rows="3"
              placeholder="Remarks (required for Return to Clerk)"
              class="field"
            />
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <button type="button" class="btn-green" :disabled="busy" @click="decide('approve')">Approve</button>
              <button type="button" class="btn-yellow" :disabled="busy || !decisionText.trim()" @click="decide('return')">
                Return to Clerk
              </button>
            </div>
          </template>

          <template v-else>
            <p class="text-sm text-gray-600">
              Authorizing issues the official Tax Declaration and activates the property for
              taxation. This cannot be undone.
            </p>
            <label class="flex items-center gap-2 text-sm">
              <input v-model="confirmAuthorize" type="checkbox" class="w-4 h-4 rounded text-primary-600" />
              I validated the appraisal and authorize this assessment.
            </label>
            <button type="button" class="btn-green" :disabled="busy || !confirmAuthorize" @click="authorize">
              Authorize &amp; Issue Tax Declaration
            </button>
          </template>
        </div>

        <!-- Official Tax Declaration Issued Card -->
        <div
          v-if="assessment?.tax_declaration"
          class="rounded-xl border-2 border-emerald-500 bg-emerald-50 p-5"
        >
          <p class="text-xs uppercase tracking-wide text-emerald-700 font-semibold">Tax Declaration Issued</p>
          <p class="text-2xl font-bold text-emerald-900 mt-1">{{ assessment.tax_declaration.td_number }}</p>
          <p class="text-sm text-emerald-800 mt-1">
            Effective {{ assessment.tax_declaration.effectivity_date?.slice(0, 10) }} ·
            AV {{ peso(assessment.tax_declaration.total_assessed_value) }}
          </p>
        </div>

        <!-- History -->
        <div v-if="assessment?.status_histories?.length" class="space-y-2">
          <h4 class="font-bold text-gray-900 text-sm">Assessment History</h4>
          <ol class="border-l-2 border-gray-200 ml-2 space-y-3">
            <li v-for="h in assessment.status_histories" :key="h.id" class="pl-4 relative text-sm">
              <span class="absolute -left-[5px] top-1.5 w-2 h-2 rounded-full bg-primary-600" />
              <p class="font-semibold text-gray-900">
                {{ h.from_status ?? '—' }} → {{ h.to_status }}
              </p>
              <p class="text-gray-600">{{ h.remarks }}</p>
              <p class="text-xs text-gray-400">
                {{ h.actor?.full_name ?? 'System' }} · {{ new Date(h.created_at).toLocaleString() }}
              </p>
            </li>
          </ol>
        </div>

        <div
          v-if="showPriceValueModal"
          class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
          role="dialog"
          aria-modal="true"
          aria-labelledby="price-value-title"
        >
          <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-white p-5 shadow-xl">
            <div class="flex items-start justify-between gap-4">
              <div>
                <h3 id="price-value-title" class="text-lg font-bold text-gray-900">Adjust Land Price Value</h3>
                <p class="mt-1 text-xs text-gray-600">
                  Check each factor supported by parcel evidence. The suggested rates are provisional starting values;
                  use the adopted local Schedule of Market Values (SMV) where it specifies different rates.
                </p>
              </div>
              <button type="button" class="text-gray-500 hover:text-gray-800" aria-label="Close" @click="showPriceValueModal = false">
                Close
              </button>
            </div>

            <label class="mt-4 block text-sm">
              <span class="lbl">Land parcel</span>
              <select v-model.number="priceValueItemIndex" class="field" @change="loadPriceModifiers">
                <option v-for="index in landItemIndexes" :key="index" :value="index">Land #{{ index + 1 }}</option>
              </select>
            </label>

            <div class="mt-4 space-y-4">
              <section
                v-for="group in priceModifierGroups"
                :key="group.label"
                class="rounded-lg border border-gray-200 p-3"
              >
                <h4 class="mb-2 text-xs font-bold uppercase tracking-wide text-gray-500">{{ group.label }}</h4>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                  <label
                    v-for="field in group.fields"
                    :key="field.key"
                    class="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-200 p-3 transition hover:border-primary-300 hover:bg-primary-50/40"
                    :class="{ 'border-primary-400 bg-primary-50': priceModifierDraft[field.key] !== 0 }"
                  >
                    <input
                      type="checkbox"
                      class="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                      :checked="priceModifierDraft[field.key] !== 0"
                      :disabled="busy"
                      @change="setPriceFactor(field, ($event.target as HTMLInputElement).checked)"
                    />
                    <span class="min-w-0 text-sm">
                      <span class="block font-semibold text-gray-800">{{ field.label }}</span>
                      <span
                        class="mt-0.5 block text-xs font-semibold"
                        :class="(priceModifierDraft[field.key] || field.percent) > 0 ? 'text-emerald-700' : 'text-red-700'"
                      >
                        {{ (priceModifierDraft[field.key] || field.percent) > 0 ? '+' : '' }}
                        {{ priceModifierDraft[field.key] || field.percent }}%
                      </span>
                    </span>
                  </label>
                </div>
              </section>

              <label
                v-if="priceModifierDraft.manual_adjustment !== 0"
                class="flex cursor-pointer items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm"
              >
                <input
                  type="checkbox"
                  class="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                  :checked="priceModifierDraft.manual_adjustment !== 0"
                  :disabled="busy"
                  @change="priceModifierDraft.manual_adjustment = ($event.target as HTMLInputElement).checked ? priceModifierDraft.manual_adjustment : 0"
                />
                <span>
                  <span class="block font-semibold text-gray-800">Keep previously saved manual adjustment</span>
                  <span class="block text-xs text-gray-600">
                    {{ priceModifierDraft.manual_adjustment > 0 ? '+' : '' }}{{ priceModifierDraft.manual_adjustment }}% ·
                    uncheck to remove it
                  </span>
                </span>
              </label>
            </div>
            <div class="mt-4 rounded-lg bg-gray-50 p-3 text-sm text-gray-700">
              <p>Combined adjustment: <strong>{{ combinedPriceAdjustment }}%</strong></p>
              <p class="mt-1">Base market value: <strong>{{ peso(priceValueBase) }}</strong></p>
              <p class="mt-1 text-base">Adjusted market value: <strong>{{ peso(priceValuePreview) }}</strong></p>
            </div>
            <p v-if="priceValueError" class="mt-2 text-sm text-red-600">{{ priceValueError }}</p>
            <div class="mt-5 flex justify-end gap-2">
              <button type="button" class="btn-secondary" :disabled="busy" @click="showPriceValueModal = false">Cancel</button>
              <button
                type="button"
                class="btn-primary"
                :disabled="busy || form.items[priceValueItemIndex]?.item_type !== 'Land' || combinedPriceAdjustment < -100"
                @click="applyPriceValue"
              >
                Apply Adjustment
              </button>
            </div>
          </div>
        </div>
      </template>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import {
  BuildingOffice2Icon,
  ExclamationTriangleIcon,
  IdentificationIcon,
} from '@heroicons/vue/24/outline'
import {
  actualUseOptions,
  buildingStructuralTypes,
  landClassifications,
  landSubClassifications,
  plantBearingStatuses,
  plantSpeciesOptions,
} from '@/constants/assessment'
import { isValidPinFormat } from '@/constants/documents'
import {
  approveAssessmentApi,
  authorizeAssessmentApi,
  calculateAssessmentApi,
  fetchAssessmentApi,
  fetchBuildingScheduleApi,
  fetchModifierScheduleApi,
  fetchSmvApi,
  lookupPlantPriceApi,
  reopenAssessmentApi,
  returnAssessmentApi,
  saveAssessmentTaxabilityApi,
  saveCustomPlantPricingApi,
  saveLandPriceModifiersApi,
  saveBuildingPricingApi,
  saveAssessmentApi,
  submitAssessmentApi,
  type Assessment,
  type AssessmentItem,
  type AssessmentItemInput,
  type BuildingFloorValuation,
  type BuildingScheduleEntry,
  type ItemType,
  type ModifierScheduleEntry,
  type TaxSummary,
  type ValuationSummary,
} from '@/services/assessmentsApi'
import { parseApiError } from '@/services/apiError'
import { fetchApplication, suggestPinApi } from '@/services/applicationsApi'
import type {
  BuildingDeclaration,
  DuplicateCheckResult,
  PlantTreeDeclaration,
  PropertyApplication,
  PropertyDocument,
} from '@/stores/property'
import LandPhotosGallery from '@/components/assessment/LandPhotosGallery.vue'
import CurrencyInput from '@/components/assessment/CurrencyInput.vue'
import ReassessmentModal from '@/components/assessment/ReassessmentModal.vue'
import DocumentPreviewModal from '@/components/review/DocumentPreviewModal.vue'

interface Props {
  applicationId: string
  role: 'clerk' | 'assessor' | 'admin'
  embeddedInWizard?: boolean
  hideDecisionPanel?: boolean
  barangay?: string
  defaultPin?: string
  defaultArp?: string
  defaultClassification?: string
  defaultActualUse?: string
  defaultArea?: number
  defaultAreaUnit?: string
  defaultDeclaredArea?: number
  defaultBuildingType?: string
  defaultBuildingClassification?: string
  defaultBuildingActualUse?: string
  defaultBuildingArea?: number
  defaultBuildingStoreys?: number
  defaultBuildingYearBuilt?: number
  defaultBuildings?: BuildingDeclaration[]
  defaultPlantsTrees?: PlantTreeDeclaration[]
  taxExempt?: boolean
  exemptionClaimStatus?: string
  exemptionNotes?: string | null
  declaredMarketValue?: number | null
  hasSourceConflict?: boolean
  sourceConflictNotes?: string | null
  duplicateCheck?: DuplicateCheckResult | null
  initialAssessment?: Assessment | null
}

const props = withDefaults(defineProps<Props>(), {
  embeddedInWizard: false,
  hideDecisionPanel: false,
  barangay: '',
  defaultPin: '',
  defaultArp: '',
  defaultClassification: 'Residential',
  defaultActualUse: '',
  defaultArea: 0,
  defaultAreaUnit: 'sq.m',
  defaultDeclaredArea: 0,
  defaultBuildingType: '',
  defaultBuildingClassification: '',
  defaultBuildingActualUse: '',
  defaultBuildingArea: 0,
  defaultBuildingStoreys: 1,
  defaultBuildingYearBuilt: 0,
  defaultBuildings: () => [],
  defaultPlantsTrees: () => [],
  taxExempt: false,
  exemptionClaimStatus: 'None',
  exemptionNotes: null,
  declaredMarketValue: null,
  hasSourceConflict: false,
  sourceConflictNotes: null,
  duplicateCheck: null,
  initialAssessment: null,
})

const emit = defineEmits<{
  (e: 'changed'): void
  (e: 'editStep', step: number): void
  (e: 'openDocument', docType: string): void
  (e: 'itemsChanged', payload: { buildings: BuildingDeclaration[]; plantsTrees: PlantTreeDeclaration[] }): void
  (
    e: 'propertySync',
    payload: {
      pin: string
      arpNumber: string
      landClassification: string
      actualUse: string
      totalArea: string
      areaUnit: 'sq.m' | 'hectares'
      lastAutoAssignedPin: string | null
    },
  ): void
}>()

const plantSpeciesList = plantSpeciesOptions
const plantAgeBrackets = [
  '0-10 years',
  '10-20 years',
  '20-30 years',
  '30-40 years',
  '40-50 years',
  '50-60 years',
  '60-70 years',
  '70-80 years',
  '80-90 years',
  '90-100 years',
  '100 years+',
]

const loading = ref(!props.initialAssessment)
const hydrating = ref(false)
const busy = ref(false)
const error = ref('')
const assessment = ref<Assessment | null>(null)
const buildingSchedule = ref<BuildingScheduleEntry[]>([])
const buildingPricingError = ref('')
const currentYear = new Date().getFullYear()
const decisionText = ref('')
const confirmAuthorize = ref(false)
const calc = ref<AssessmentItem[]>([])
const totals = reactive({ mv: 0, av: 0 })
const valuationSummary = ref<ValuationSummary | null>(null)
const taxSummary = ref<TaxSummary | null>(null)

const activePanelTab = ref<'items' | 'summary' | 'photos' | 'reassessment' | 'registration'>('items')
const registrationRecord = ref<PropertyApplication | null>(null)
const previewRegDoc = ref<PropertyDocument | null>(null)
const uploadedRegistrationDocs = computed(() =>
  (registrationRecord.value?.documents ?? []).filter((d) => !!d.fileName),
)
const showPriceValueModal = ref(false)
const priceValueItemIndex = ref(0)
const priceValueError = ref('')
type PriceModifierKey = string
interface PriceModifierField {
  key: PriceModifierKey
  label: string
  percent: number
  min: number
  max: number
  group: string
}
const priceModifierGroups = ref<Array<{ label: string; fields: PriceModifierField[] }>>([])
const priceModifierFields = computed(() => priceModifierGroups.value.flatMap((group) => group.fields))
const priceModifierDraft = reactive<Record<PriceModifierKey, number>>({ manual_adjustment: 0 })

const panelTabs = computed(() => {
  const list: Array<{
    id: 'items' | 'summary' | 'photos' | 'reassessment' | 'registration'
    label: string
    badge?: string
  }> = [
    { id: 'items', label: 'Appraisal & Items', badge: `${form.items.length}` },
    { id: 'summary', label: 'Valuation & Tax Summary' },
  ]
  if (!props.embeddedInWizard) {
    list.push({ id: 'photos', label: 'Pictures of Land' })
  }
  if (assessment.value?.status === 'Authorized') {
    list.push({
      id: 'reassessment',
      label: 'Reassessment (Price Changes)',
      badge: assessment.value?.reassessments?.length
        ? `${assessment.value.reassessments.length}`
        : undefined,
    })
  }
  if (!props.embeddedInWizard && !props.hideDecisionPanel) {
    list.push({
      id: 'registration',
      label: 'Registration & Docs',
      badge: uploadedRegistrationDocs.value.length
        ? `${uploadedRegistrationDocs.value.length}`
        : undefined,
    })
  }
  return list
})

const groupModifierSchedule = (schedule: ModifierScheduleEntry[]) => {
  const grouped = new Map<string, PriceModifierField[]>()
  for (const modifier of schedule) {
    if (modifier.key === 'manual_adjustment') continue
    const fields = grouped.get(modifier.group) ?? []
    fields.push({
      key: modifier.key,
      label: modifier.label,
      percent: modifier.percent,
      min: modifier.min,
      max: modifier.max,
      group: modifier.group,
    })
    grouped.set(modifier.group, fields)
  }
  priceModifierGroups.value = Array.from(grouped, ([label, fields]) => ({ label, fields }))
}

const form = reactive({
  pin: '',
  arp_number: '',
  is_taxable: true,
  exemption_reason: '',
  effective_year: new Date().getFullYear(),
  effective_quarter: 1,
  remarks: '',
  items: [] as AssessmentItemInput[],
})

const basicTaxRatePct = computed(() => Number(taxSummary.value?.basic_tax_rate_pct ?? 1))
const sefTaxRatePct = computed(() => Number(taxSummary.value?.sef_tax_rate_pct ?? 1))
const totalTaxRatePct = computed(() => basicTaxRatePct.value + sefTaxRatePct.value)
const promptDiscountPct = computed(() => Number(taxSummary.value?.prompt_discount_pct ?? 10))
const annualTaxDue = computed(
  () => Number(taxSummary.value?.total_annual_tax ?? (form.is_taxable ? totals.av * totalTaxRatePct.value / 100 : 0)),
)
const quarterlyInstallment = computed(
  () => Number(taxSummary.value?.quarterly_installment ?? annualTaxDue.value / 4),
)
const promptDiscountAmount = computed(
  () => Number(taxSummary.value?.prompt_discount_amount ?? annualTaxDue.value * promptDiscountPct.value / 100),
)
const discountedAnnualTax = computed(
  () => Number(taxSummary.value?.discounted_annual_tax ?? annualTaxDue.value - promptDiscountAmount.value),
)

const canEdit = computed(
  () =>
    props.role === 'clerk' &&
    (!assessment.value || ['Draft', 'Returned'].includes(assessment.value.status)),
)
const canEditRegistrationData = computed(
  () => props.embeddedInWizard && canEdit.value,
)
const isPinLocked = computed(
  () =>
    !canEdit.value ||
    assessment.value?.application_status === 'Active' ||
    registrationRecord.value?.status === 'Active' ||
    !!registrationRecord.value?.propertyId ||
    !!assessment.value?.registration_context?.property_id,
)
const pinFormatValid = computed(() => isValidPinFormat(form.pin))
const suggestingPin = ref(false)
const lastAutoAssignedPin = ref<string | null>(null)
let pinRequestSeq = 0

const pinDuplicateMatches = computed(() =>
  (props.duplicateCheck?.matches ?? []).filter((m) => m.field === 'pin' || m.field === 'arpNumber'),
)
const hasBlockingPinDuplicate = computed(() =>
  pinDuplicateMatches.value.some((m) => m.severity === 'blocking'),
)

const landAreaInputs = reactive<Record<number, string>>({})

const landAreaUnit = (item: AssessmentItemInput): 'sq.m' | 'hectares' =>
  item.details?.area_unit === 'hectares' ? 'hectares' : 'sq.m'

const syncLandAreaInputs = () => {
  for (const key of Object.keys(landAreaInputs)) {
    delete landAreaInputs[Number(key)]
  }
  const fallbackUnit: 'sq.m' | 'hectares' =
    (registrationRecord.value?.property?.areaUnit ?? props.defaultAreaUnit) === 'hectares'
      ? 'hectares'
      : 'sq.m'
  const fallbackDeclared = Number(
    registrationRecord.value?.property?.totalArea ?? props.defaultDeclaredArea ?? 0,
  )

  form.items.forEach((item, idx) => {
    if (item.item_type !== 'Land') return
    const explicitUnit = item.details?.area_unit
    const unit: 'sq.m' | 'hectares' =
      explicitUnit === 'hectares' || explicitUnit === 'sq.m'
        ? explicitUnit
        : idx === 0
          ? fallbackUnit
          : 'sq.m'
    const areaSqm = Number(item.area_sqm) || 0
    let displayNum = 0
    if (unit === 'hectares') {
      const savedDeclared = Number(item.details?.declared_area ?? 0)
      if (savedDeclared > 0 && Math.abs(savedDeclared * 10000 - areaSqm) <= 0.05) {
        displayNum = savedDeclared
      } else if (idx === 0 && fallbackDeclared > 0 && Math.abs(fallbackDeclared * 10000 - areaSqm) <= 0.05) {
        displayNum = fallbackDeclared
      } else if (areaSqm > 0) {
        displayNum = Number((areaSqm / 10000).toFixed(4))
      }
    } else {
      displayNum = areaSqm
    }

    landAreaInputs[idx] = displayNum > 0 ? String(displayNum) : ''
    item.details = {
      ...(item.details ?? {}),
      area_unit: unit,
      declared_area: displayNum,
    }
  })
}

const landAreaHint = (item: AssessmentItemInput) => {
  if (landAreaUnit(item) !== 'hectares') return 'Enter land area in square meters (sq.m).'
  const sqm = Number(item.area_sqm) || 0
  return sqm > 0
    ? `Equivalent: ${sqm.toLocaleString('en-PH', { maximumFractionDigits: 2 })} sq.m`
    : 'Enter up to 4 decimals (0.0001 ha = 1 sq.m). Automatically converted to sq.m for SMV.'
}

const onLandAreaInput = (item: AssessmentItemInput, index: number, raw: string) => {
  landAreaInputs[index] = raw
  const unit = landAreaUnit(item)
  const trimmed = raw.trim()
  const numeric = trimmed === '' ? 0 : Number(trimmed)
  if (!Number.isFinite(numeric) || numeric <= 0) {
    item.area_sqm = 0
    item.details = {
      ...(item.details ?? {}),
      area_unit: unit,
      declared_area: 0,
    }
    return
  }
  item.area_sqm =
    unit === 'hectares' ? Number((numeric * 10000).toFixed(2)) : Number(numeric.toFixed(2))
  item.details = {
    ...(item.details ?? {}),
    area_unit: unit,
    declared_area: numeric,
  }
}

const onLandAreaUnitChange = (
  item: AssessmentItemInput,
  index: number,
  nextUnit: 'sq.m' | 'hectares',
) => {
  const prevUnit = landAreaUnit(item)
  if (prevUnit === nextUnit) return
  const raw = Number(landAreaInputs[index] ?? 0)
  if (Number.isFinite(raw) && raw > 0) {
    if (prevUnit === 'sq.m' && nextUnit === 'hectares') {
      const converted = Number((raw / 10000).toFixed(4))
      landAreaInputs[index] = converted > 0 ? String(converted) : ''
      item.area_sqm = Number((converted * 10000).toFixed(2))
      item.details = { ...(item.details ?? {}), area_unit: 'hectares', declared_area: converted }
    } else {
      const converted = Number((raw * 10000).toFixed(2))
      landAreaInputs[index] = converted > 0 ? String(converted) : ''
      item.area_sqm = converted
      item.details = { ...(item.details ?? {}), area_unit: 'sq.m', declared_area: converted }
    }
  } else {
    item.details = { ...(item.details ?? {}), area_unit: nextUnit, declared_area: 0 }
  }
}

const onLandClassificationChange = (item: AssessmentItemInput) => {
  if (!item.actual_use && actualUseOptions.includes(item.classification)) {
    item.actual_use = item.classification
  }
  item.unit_value = 0
  item.details = {
    ...(item.details ?? {}),
    manual_unit_value: false,
    unit_value_source: 'classification_fallback',
  }
  delete item.details.smv_revision_year
  void lookupSmv(item)
}

const autoSuggestPin = async (force = false) => {
  const trimmedBarangay = (props.barangay || '').trim()
  if (!canEditRegistrationData.value || !trimmedBarangay || isPinLocked.value) return
  const currentPin = form.pin.trim()
  const pinIsAutoOrEmpty = !currentPin || currentPin === lastAutoAssignedPin.value
  if (!force && !pinIsAutoOrEmpty) return

  const reqId = ++pinRequestSeq
  suggestingPin.value = true
  try {
    const suggestion = await suggestPinApi(trimmedBarangay)
    if (reqId !== pinRequestSeq) return
    const latestPin = form.pin.trim()
    if (!force && latestPin && latestPin !== lastAutoAssignedPin.value) return
    form.pin = suggestion.pin
    lastAutoAssignedPin.value = suggestion.pin
    emitPropertySync()
  } catch {
    // Non-fatal: clerk can still enter the Tax Map PIN manually
  } finally {
    if (reqId === pinRequestSeq) {
      suggestingPin.value = false
    }
  }
}
const canPriceCustomPlants = computed(
  () => props.role === 'assessor' && assessment.value?.status === 'UnderReview',
)
const canAssessorUpdateTaxability = computed(
  () => props.role === 'assessor' && assessment.value?.status === 'UnderReview',
)
const canEditTaxability = computed(
  () => canEdit.value || canAssessorUpdateTaxability.value,
)
const taxabilityDirty = computed(() => {
  if (!assessment.value) return false
  const savedIsTaxable = assessment.value.taxability_status === 'Taxable'
  const savedReason = (assessment.value.exemption_reason ?? '').trim()
  return (
    form.is_taxable !== savedIsTaxable ||
    (!form.is_taxable && form.exemption_reason.trim() !== savedReason)
  )
})
const canReopenRejected = computed(
  () =>
    assessment.value?.status === 'Rejected' &&
    ['clerk', 'assessor'].includes(props.role) &&
    (assessment.value?.application_status === 'Active' ||
      registrationRecord.value?.status === 'Active'),
)
const canSave = computed(() => canEdit.value)
const canAdjustLandPrice = computed(
  () => props.role === 'assessor' && assessment.value?.status === 'UnderReview',
)
const canAdjustBuildingPricing = computed(() => canAdjustLandPrice.value)
const landItems = computed(() => form.items.filter((item) => item.item_type === 'Land'))
const landItemIndexes = computed(() =>
  form.items.flatMap((item, index) => (item.item_type === 'Land' ? [index] : [])),
)
const combinedPriceAdjustment = computed(() =>
  priceModifierFields.value.reduce((total, { key }) => total + (Number(priceModifierDraft[key]) || 0), 0)
    + (Number(priceModifierDraft.manual_adjustment) || 0),
)
const priceValueBase = computed(() => {
  const item = form.items[priceValueItemIndex.value]
  return calc.value[priceValueItemIndex.value]?.base_market_value
    ?? Number(item?.area_sqm ?? 0) * Number(item?.unit_value ?? 0)
})
const priceValuePreview = computed(() =>
  Math.max(0, priceValueBase.value * (1 + combinedPriceAdjustment.value / 100)),
)

const loadPriceModifiers = () => {
  const item = form.items[priceValueItemIndex.value]
  const saved = (item?.details?.price_modifiers ?? {}) as Partial<Record<PriceModifierKey, number>>
  const knownTotal = priceModifierFields.value
    .reduce((total, { key }) => total + (Number(saved[key]) || 0), 0)
  for (const key of Object.keys(priceModifierDraft)) {
    if (key !== 'manual_adjustment') delete priceModifierDraft[key]
  }
  for (const { key } of priceModifierFields.value) {
    priceModifierDraft[key] = Number(saved[key]) || 0
  }
  priceModifierDraft.manual_adjustment = Number(
    saved.manual_adjustment ?? (Number(item?.adjustment_factor_pct ?? 0) - knownTotal),
  )
}

const setPriceFactor = (field: PriceModifierField, selected: boolean) => {
  priceModifierDraft[field.key] = selected ? field.percent : 0
  priceValueError.value = ''
}

const openPriceValue = () => {
  const firstLandIndex = landItemIndexes.value[0]
  if (firstLandIndex === undefined) return
  priceValueItemIndex.value = firstLandIndex
  priceValueError.value = ''
  loadPriceModifiers()
  showPriceValueModal.value = true
}

const applyPriceValue = async () => {
  const item = form.items[priceValueItemIndex.value]
  if (!item || item.item_type !== 'Land') return
  if (combinedPriceAdjustment.value < -100) {
    priceValueError.value = 'Combined discounts cannot reduce the market value below zero.'
    return
  }
  for (const field of priceModifierFields.value) {
    const value = Number(priceModifierDraft[field.key]) || 0
    if (value !== 0 && (value < field.min || value > field.max)) {
      priceValueError.value = `${field.label} must be between ${field.min}% and ${field.max}%.`
      return
    }
  }

  const modifiers: Record<string, number> = Object.fromEntries(
    priceModifierFields.value.map(({ key }) => [key, Number(priceModifierDraft[key]) || 0]),
  )
  modifiers.manual_adjustment = Number(priceModifierDraft.manual_adjustment) || 0
  priceValueError.value = ''

  if (canAdjustLandPrice.value && !canEdit.value) {
    const itemId = item.id
    if (!itemId) {
      priceValueError.value = 'This land item is missing its record identifier. Reload the assessment and try again.'
      return
    }
    busy.value = true
    try {
      await saveLandPriceModifiersApi(props.applicationId, [{ id: itemId, price_modifiers: modifiers }])
      emit('changed')
      await load(true)
      showPriceValueModal.value = false
    } catch (e) {
      priceValueError.value = parseApiError(e).message
    } finally {
      busy.value = false
    }
  } else {
    item.adjustment_factor_pct = combinedPriceAdjustment.value
    item.details = { ...(item.details ?? {}), price_modifiers: modifiers }
    await recalc()
    showPriceValueModal.value = false
  }
}

const displayedPlantSpecies = (item: AssessmentItemInput) =>
  item.details?.plant_kind === 'Other'
    ? String(item.details.custom_plant_kind || 'Other')
    : String(item.details?.plant_kind ?? 'Plant')

const ageBracketForYears = (age: number) => {
  const decade = Math.floor(Math.max(0, age) / 10) * 10
  if (decade >= 100) return '100 years+'
  return `${decade}-${decade + 10} years`
}

const displayedPlantAgeBracket = (item: AssessmentItemInput) => {
  const savedBracket = String(item.details?.age_bracket ?? '')
  return plantAgeBrackets.includes(savedBracket)
    ? savedBracket
    : ageBracketForYears(Number(item.details?.age_years) || 10)
}

const ageForBracket = (bracket: string) => {
  if (bracket === '100 years+') return 100
  const [min, max] = bracket.replace(' years', '').split('-').map(Number)
  return (min + max) / 2
}

const statusLabel = computed(() =>
  assessment.value ? assessment.value.status.replace(/([a-z])([A-Z])/g, '$1 $2') : 'Not started',
)

const statusClass = computed(() => {
  const map: Record<string, string> = {
    Draft: 'bg-gray-100 text-gray-800',
    UnderReview: 'bg-blue-100 text-blue-800',
    Approved: 'bg-green-100 text-green-800',
    Returned: 'bg-yellow-100 text-yellow-800',
    Rejected: 'bg-red-100 text-red-800',
    Authorized: 'bg-emerald-100 text-emerald-800',
  }
  const s = assessment.value?.status
  return (s && map[s]) || 'bg-gray-100 text-gray-600'
})

const peso = (v: number | string | undefined | null) =>
  new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(Number(v ?? 0))

const resolvedDefaultActualUse = () => {
  if (props.defaultActualUse && actualUseOptions.includes(props.defaultActualUse)) {
    return props.defaultActualUse
  }
  if (actualUseOptions.includes(props.defaultClassification)) {
    return props.defaultClassification
  }
  return 'Residential'
}

const buildingItemFromDeclaration = (bldg?: Partial<BuildingDeclaration>): AssessmentItemInput => {
  const structuralType = normalizeBuildingType(
    bldg?.structuralType || props.defaultBuildingType || buildingStructuralTypes[0],
  )
  const schedule = buildingScheduleRateForType(structuralType)
  const bldgClass = bldg?.classification || props.defaultBuildingClassification || props.defaultClassification
  const rawActualUse = bldg?.actualUse || props.defaultBuildingActualUse
  const bldgActualUse =
    rawActualUse && actualUseOptions.includes(rawActualUse)
      ? rawActualUse
      : actualUseOptions.includes(bldgClass)
        ? bldgClass
        : resolvedDefaultActualUse()
  const yearBuilt = Number(bldg?.yearBuilt ?? props.defaultBuildingYearBuilt) || 0
  const ageYears = yearBuilt >= 1800 && yearBuilt <= currentYear ? Math.max(0, currentYear - yearBuilt) : 0
  const depreciation = Math.min(
    ageYears * (schedule?.annual_depreciation_pct ?? 0),
    schedule?.maximum_depreciation_pct ?? 80,
  )
  return {
    item_type: 'Building',
    classification: bldgClass,
    actual_use: bldgActualUse,
    area_sqm: Number(bldg?.buildingArea ?? props.defaultBuildingArea) || 0,
    unit_value: schedule?.unit_value ?? 0,
    adjustment_factor_pct: 0,
    details: {
      structural_type: structuralType,
      number_of_storeys: Math.max(1, Number(bldg?.floors ?? props.defaultBuildingStoreys) || 1),
      year_built: yearBuilt,
      age_years: ageYears,
      depreciation_pct: depreciation,
      manual_unit_value: false,
      manual_depreciation: false,
    },
  }
}

const blankItem = (type: ItemType): AssessmentItemInput => {
  if (type === 'Building') {
    return buildingItemFromDeclaration()
  }

  if (type === 'Plants/Trees') {
    return {
      item_type: 'Plants/Trees',
      classification: 'Agricultural',
      actual_use: 'Agricultural',
      area_sqm: 50,
      unit_value: 0,
      adjustment_factor_pct: 0,
      assessment_level_pct: 40,
      details: {
        plant_kind: 'Coconut',
        age_years: 15,
        age_bracket: '10-20 years',
        bearing_status: 'Bearing',
        quantity_trees: 50,
      },
    }
  }

  const unit: 'sq.m' | 'hectares' = props.defaultAreaUnit === 'hectares' ? 'hectares' : 'sq.m'
  const declaredArea =
    unit === 'hectares'
      ? Number(props.defaultDeclaredArea || Number(((props.defaultArea || 0) / 10000).toFixed(4)))
      : Number(props.defaultArea || 0)

  return {
    item_type: type,
    classification: props.defaultClassification,
    actual_use: resolvedDefaultActualUse(),
    area_sqm: type === 'Land' ? props.defaultArea : 0,
    unit_value: 0,
    adjustment_factor_pct: 0,
    details: type === 'Land' ? { area_unit: unit, declared_area: declaredArea } : {},
  }
}

const documentSlotForItem = (index: number, type: 'Building' | 'Plants/Trees'): string => {
  let ord = 0
  for (let idx = 0; idx <= index; idx++) {
    if (form.items[idx]?.item_type === type) ord++
  }
  const base = type === 'Building' ? 'Building Permit' : 'Agricultural / Crop Certification'
  return ord <= 1 ? base : `${base} #${ord}`
}

const extractDeclarationsFromItems = () => {
  const buildings: BuildingDeclaration[] = []
  const plantsTrees: PlantTreeDeclaration[] = []
  for (const item of form.items) {
    if (item.item_type === 'Building') {
      buildings.push({
        classification: item.classification || '',
        actualUse: item.actual_use || '',
        structuralType: String(item.details?.structural_type || ''),
        floors: item.details?.number_of_storeys != null ? String(item.details.number_of_storeys) : '',
        buildingArea: item.area_sqm != null && Number(item.area_sqm) > 0 ? String(item.area_sqm) : '',
        yearBuilt: item.details?.year_built != null && Number(item.details.year_built) > 0 ? String(item.details.year_built) : '',
      })
    } else if (item.item_type === 'Plants/Trees') {
      const species = String(item.details?.plant_kind || 'Coconut')
      plantsTrees.push({
        plantKind: species,
        customPlantKind: species === 'Other' ? String(item.details?.custom_plant_kind || '') : '',
        ageBracket: displayedPlantAgeBracket(item),
        bearingStatus: (item.details?.bearing_status as 'Bearing' | 'Non-bearing' | 'N/A') || 'Bearing',
        quantity: Math.max(1, Number(item.details?.quantity_trees ?? item.area_sqm) || 1),
      })
    }
  }
  return { buildings, plantsTrees }
}

const emitLiveItems = () => {
  if (loading.value || hydrating.value || !props.embeddedInWizard || !canEdit.value) return
  emit('itemsChanged', extractDeclarationsFromItems())
}

const emitPropertySync = () => {
  if (loading.value || hydrating.value || !props.embeddedInWizard || !canEdit.value) return
  const primaryLandIdx = form.items.findIndex((it) => it.item_type === 'Land')
  const primaryLand = primaryLandIdx >= 0 ? form.items[primaryLandIdx] : null
  const unit = primaryLand ? landAreaUnit(primaryLand) : 'sq.m'
  const rawAreaStr = primaryLandIdx >= 0 ? (landAreaInputs[primaryLandIdx] ?? '') : ''
  emit('propertySync', {
    pin: form.pin,
    arpNumber: form.arp_number,
    landClassification: primaryLand?.classification ?? '',
    actualUse: primaryLand?.actual_use ?? '',
    totalArea: rawAreaStr,
    areaUnit: unit,
    lastAutoAssignedPin: lastAutoAssignedPin.value,
  })
}

const addItem = async (type: ItemType) => {
  const item = blankItem(type)
  form.items.push(item)
  if (type === 'Land') syncLandAreaInputs()
  emitLiveItems()
  emitPropertySync()
  if (type === 'Plants/Trees') {
    await autoPricePlant(item)
  } else {
    lookupSmv(item)
  }
}

const removeItem = (i: number) => {
  form.items.splice(i, 1)
  syncLandAreaInputs()
  emitLiveItems()
  emitPropertySync()
}

const setDepreciation = (item: AssessmentItemInput, value: string) => {
  item.details = { ...(item.details ?? {}), depreciation_pct: Number(value) || 0 }
}

const normalizeBuildingType = (type: string) => {
  const aliases: Record<string, string> = {
    Concrete: buildingStructuralTypes[0],
    Steel: buildingStructuralTypes[0],
    'Semi-Concrete': buildingStructuralTypes[1],
    Wood: buildingStructuralTypes[2],
    Mixed: buildingStructuralTypes[1],
  }
  return aliases[type] ?? type
}

const buildingScheduleRateForType = (type: string) =>
  buildingSchedule.value.find((entry) => entry.structural_type === normalizeBuildingType(type))

const buildingScheduleRate = (item: AssessmentItemInput) =>
  buildingScheduleRateForType(item.details?.structural_type ?? '')

const buildingSummary = (item: AssessmentItemInput) => {
  const type = (item.details?.structural_type ?? '').replace(/^Type [IVX]+ - /, '') || 'Select structural type'
  return `${type} · ${Number(item.area_sqm) || 0} sq.m`
}

const buildingAge = (item: AssessmentItemInput) => {
  const yearBuilt = Number(item.details?.year_built) || 0
  return yearBuilt ? Math.max(0, currentYear - yearBuilt) : 0
}

const buildingFootprintWarning = (item: AssessmentItemInput): string | null => {
  const landSqm = Number(landItems.value[0]?.area_sqm || props.defaultArea || 0)
  const bArea = Number(item.area_sqm)
  const storeys = Math.max(1, Number(item.details?.number_of_storeys) || 1)
  if (landSqm <= 0 || !Number.isFinite(bArea) || bArea <= 0) return null
  const estFootprint = bArea / storeys
  if (estFootprint > landSqm) {
    return `Estimated building footprint (${estFootprint.toLocaleString('en-PH', { maximumFractionDigits: 2 })} sq.m across ${storeys} storey${storeys === 1 ? '' : 's'}) exceeds the declared land area (${landSqm.toLocaleString('en-PH', { maximumFractionDigits: 2 })} sq.m). Please double-check floor area, storeys, or land area.`
  }
  return null
}

const updateBuildingDepreciationSuggestion = (item: AssessmentItemInput) => {
  const schedule = buildingScheduleRate(item)
  const ageYears = buildingAge(item)
  const depreciation = Math.min(
    ageYears * (schedule?.annual_depreciation_pct ?? 0),
    schedule?.maximum_depreciation_pct ?? 80,
  )
  item.details = {
    ...(item.details ?? {}),
    age_years: ageYears,
    depreciation_pct: depreciation,
    manual_depreciation: false,
  }
}

const setBuildingStructuralType = (item: AssessmentItemInput, value: string) => {
  const normalized = normalizeBuildingType(value)
  item.details = { ...(item.details ?? {}), structural_type: normalized }
  const schedule = buildingScheduleRateForType(normalized)
  if (schedule && !item.details?.manual_unit_value && !hasFloorValuations(item)) {
    item.unit_value = schedule.unit_value
  }
  updateBuildingDepreciationSuggestion(item)
}

const setBuildingStoreys = (item: AssessmentItemInput, value: string) => {
  item.details = { ...(item.details ?? {}), number_of_storeys: Number(value) || 0 }
  if (hasFloorValuations(item)) syncBuildingFloorRows(item)
}

const setBuildingYear = (item: AssessmentItemInput, value: string) => {
  item.details = { ...(item.details ?? {}), year_built: Number(value) || 0 }
  updateBuildingDepreciationSuggestion(item)
}

const markBuildingUnitValueManual = (item: AssessmentItemInput) => {
  item.details = { ...(item.details ?? {}), manual_unit_value: true }
  buildingPricingError.value = ''
}

const setBuildingDepreciation = (item: AssessmentItemInput, value: string) => {
  item.details = {
    ...(item.details ?? {}),
    depreciation_pct: Math.min(80, Math.max(0, Number(value) || 0)),
    manual_depreciation: true,
  }
  buildingPricingError.value = ''
}

const hasFloorValuations = (item: AssessmentItemInput) =>
  Boolean(item.details?.floor_valuations?.length)

const syncBuildingFloorRows = (item: AssessmentItemInput) => {
  const existing = item.details?.floor_valuations ?? []
  const numberOfStoreys = Math.max(1, Number(item.details?.number_of_storeys) || 1)
  const defaultUnitValue = buildingScheduleRate(item)?.unit_value ?? (Number(item.unit_value) || 0)
  const floorValuations: BuildingFloorValuation[] = Array.from(
    { length: numberOfStoreys },
    (_, index) => existing.find((floor) => floor.floor === index + 1) ?? {
      floor: index + 1,
      area_sqm: 0,
      unit_value: defaultUnitValue,
    },
  )
  item.details = { ...(item.details ?? {}), floor_valuations: floorValuations }
  updateBuildingFloorTotals(item)
}

const updateBuildingFloorTotals = (item: AssessmentItemInput) => {
  const floorValuations = item.details?.floor_valuations ?? []
  const totalArea = floorValuations.reduce((total, floor) => total + (Number(floor.area_sqm) || 0), 0)
  const totalBaseMarketValue = floorValuations.reduce(
    (total, floor) => total + (Number(floor.area_sqm) || 0) * (Number(floor.unit_value) || 0),
    0,
  )
  item.area_sqm = Number(totalArea.toFixed(2))
  if (totalArea > 0) item.unit_value = Number((totalBaseMarketValue / totalArea).toFixed(2))
}

const toggleFloorValuations = (item: AssessmentItemInput, enabled: boolean) => {
  if (enabled) {
    syncBuildingFloorRows(item)
  } else {
    const details = { ...(item.details ?? {}) }
    delete details.floor_valuations
    item.details = details
    item.unit_value = buildingScheduleRate(item)?.unit_value ?? (Number(item.unit_value) || 0)
    if (canAdjustBuildingPricing.value) {
      void persistBuildingPricing(item)
    }
  }
  buildingPricingError.value = ''
}

const setFloorArea = (item: AssessmentItemInput, floorNumber: number, value: string) => {
  const floorValuations = item.details?.floor_valuations ?? []
  item.details = {
    ...(item.details ?? {}),
    floor_valuations: floorValuations.map((floor) =>
      floor.floor === floorNumber ? { ...floor, area_sqm: Number(value) || 0 } : floor,
    ),
  }
  updateBuildingFloorTotals(item)
  buildingPricingError.value = ''
}

const setFloorUnitValue = (item: AssessmentItemInput, floorNumber: number, value: number | string) => {
  const floorValuations = item.details?.floor_valuations ?? []
  item.details = {
    ...(item.details ?? {}),
    floor_valuations: floorValuations.map((floor) =>
      floor.floor === floorNumber ? { ...floor, unit_value: Number(value) || 0 } : floor,
    ),
  }
  updateBuildingFloorTotals(item)
  buildingPricingError.value = ''
}

const persistBuildingPricing = async (item: AssessmentItemInput) => {
  if (!canAdjustBuildingPricing.value || !item.id) return
  buildingPricingError.value = ''
  try {
    assessment.value = await saveBuildingPricingApi(props.applicationId, [{
      id: item.id,
      area_sqm: Number(item.area_sqm) || 0,
      unit_value: Number(item.unit_value) || 0,
      depreciation_pct: Number(item.details?.depreciation_pct) || 0,
      floor_valuations: item.details?.floor_valuations ?? [],
    }])
    emit('changed')
    await recalc()
  } catch (e) {
    buildingPricingError.value = parseApiError(e).message
  }
}

const onPlantKindChange = async (item: AssessmentItemInput, species: string) => {
  item.details = {
    ...(item.details ?? {}),
    plant_kind: species,
    custom_plant_kind: species === 'Other' ? '' : undefined,
    manual_unit_value: false,
  }
  if (species === 'Other') {
    item.unit_value = 0
    return
  }
  item.unit_value = 0
  await autoPricePlant(item)
}

const onCustomPlantNameChange = (item: AssessmentItemInput, name: string) => {
  item.details = { ...(item.details ?? {}), custom_plant_kind: name }
}

const onPlantAgeBracketChange = async (item: AssessmentItemInput, bracket: string) => {
  item.details = {
    ...(item.details ?? {}),
    age_years: ageForBracket(bracket),
    age_bracket: bracket,
  }
  await autoPricePlant(item)
}

const onBearingStatusChange = async (
  item: AssessmentItemInput,
  status: 'Bearing' | 'Non-bearing' | 'N/A',
) => {
  item.details = {
    ...(item.details ?? {}),
    bearing_status: status,
  }
  await autoPricePlant(item)
}

const onPlantQuantityChange = (item: AssessmentItemInput) => {
  item.details = { ...(item.details ?? {}), quantity_trees: item.area_sqm }
}

const onPlantUnitValueChange = (item: AssessmentItemInput) => {
  if (canPriceCustomPlants.value && item.details?.plant_kind === 'Other') {
    item.details = { ...(item.details ?? {}), manual_unit_value: true }
  }
}

const setUnitValue = (item: AssessmentItemInput, value: number | null) => {
  item.unit_value = value ?? 0
  if (item.item_type === 'Plants/Trees') {
    onPlantUnitValueChange(item)
  } else if (item.item_type === 'Land') {
    item.details = {
      ...(item.details ?? {}),
      manual_unit_value: true,
      unit_value_source: 'manual_override',
    }
    delete item.details.smv_revision_year
  }
}

const setBuildingUnitValue = (item: AssessmentItemInput, value: number | null) => {
  item.unit_value = value ?? 0
  markBuildingUnitValueManual(item)
}

const persistCustomPlantPricing = async (item: AssessmentItemInput) => {
  if (!canPriceCustomPlants.value || !item.id || item.details?.plant_kind !== 'Other') return
  const uv = Number(item.unit_value) || 0
  if (uv <= 0) return
  busy.value = true
  error.value = ''
  try {
    assessment.value = await saveCustomPlantPricingApi(props.applicationId, [
      {
        id: item.id,
        unit_value: uv,
        custom_plant_kind: String(item.details?.custom_plant_kind || '').trim() || undefined,
      },
    ])
    emit('changed')
    await recalc()
  } catch (e) {
    error.value = parseApiError(e).message
  } finally {
    busy.value = false
  }
}

const saveAssessorTaxability = () =>
  run(async () => {
    await saveAssessmentTaxabilityApi(props.applicationId, {
      is_taxable: form.is_taxable,
      exemption_reason: form.is_taxable ? null : form.exemption_reason.trim(),
    })
  })

const reopenRejected = () =>
  run(async () => {
    await reopenAssessmentApi(props.applicationId)
  })

// Automatic price lookup for plants and trees based on species and age
const autoPricePlant = async (item: AssessmentItemInput) => {
  if (item.details?.plant_kind === 'Other' || item.details?.manual_unit_value) return
  const species = item.details?.plant_kind ?? 'Coconut'
  const age = Number(item.details?.age_years) || 0
  try {
    const res = await lookupPlantPriceApi(
      species,
      age,
      String(item.details?.bearing_status ?? item.details?.fruit_classification ?? 'Bearing'),
    )
    item.unit_value = res.unit_value
    const details: NonNullable<AssessmentItemInput['details']> = {
      ...(item.details ?? {}),
      bearing_status: res.bearing_status,
      age_bracket: res.age_bracket,
      unit: res.unit,
      standard_unit_value: res.unit_value,
    }
    delete details.stage
    delete details.is_bearing
    delete details.fruit_classification
    item.details = details
  } catch (e) {
    error.value = parseApiError(e).message
  }
}

// Pre-fill unit value from the Schedule of Market Values when the clerk picks a class.
const lookupSmv = async (item: AssessmentItemInput) => {
  if (!canEdit.value || !props.barangay || item.item_type !== 'Land') return
  const subClassification = String(item.details?.sub_classification ?? '').trim()
  if (!subClassification) return
  const classification = item.classification
  const effectiveYear = form.effective_year
  const barangay = props.barangay

  try {
    const rows = await fetchSmvApi(barangay, classification, effectiveYear)
    if (
      item.classification !== classification ||
      String(item.details?.sub_classification ?? '').trim() !== subClassification ||
      form.effective_year !== effectiveYear ||
      props.barangay !== barangay ||
      item.details?.manual_unit_value
    ) {
      return
    }

    const match = rows.find((rate) => rate.sub_classification === subClassification)
    item.details = {
      ...(item.details ?? {}),
      manual_unit_value: false,
      unit_value_source: match ? 'smv_schedule' : 'classification_fallback',
      ...(match ? { smv_revision_year: Number(match.revision_year) } : {}),
    }
    if (match) {
      item.unit_value = Number(match.unit_value)
    } else {
      item.unit_value = 0
      delete item.details.smv_revision_year
    }
  } catch (e) {
    error.value = parseApiError(e).message
  }
}

const refreshSmv = (item: AssessmentItemInput) => {
  if (!canEdit.value || !props.barangay || !item.details?.sub_classification) return
  item.unit_value = 0
  item.details = {
    ...(item.details ?? {}),
    manual_unit_value: false,
    unit_value_source: 'classification_fallback',
  }
  delete item.details.smv_revision_year
  void lookupSmv(item)
}

const setLandSubClassification = (item: AssessmentItemInput, value: string) => {
  item.unit_value = 0
  item.details = {
    ...(item.details ?? {}),
    sub_classification: value,
    manual_unit_value: false,
    unit_value_source: 'classification_fallback',
  }
  delete item.details.smv_revision_year
  void lookupSmv(item)
}

const onActualUseChange = (item: AssessmentItemInput) => {
  item.assessment_level_pct = 0
}

const applyAssessment = (a: Assessment | null) => {
  hydrating.value = true
  try {
    assessment.value = a
    if (a) {
      form.pin = a.pin ?? ''
      form.arp_number = a.arp_number ?? ''
      form.is_taxable = a.taxability_status === 'Taxable'
      form.exemption_reason = a.exemption_reason ?? ''
      form.effective_year = a.effective_year
      form.effective_quarter = a.effective_quarter
      form.remarks = ''
      form.items = a.items.map((i) => ({
        id: i.id,
        item_type: i.item_type,
        classification: i.classification,
        actual_use: i.actual_use,
        area_sqm: Number(i.area_sqm),
        unit_value: Number(i.unit_value),
        adjustment_factor_pct: Number(i.adjustment_factor_pct),
        assessment_level_pct: Number(i.assessment_level_pct),
        details: {
          ...(i.details ?? {}),
          ...(i.item_type === 'Building' && i.details?.structural_type
            ? { structural_type: normalizeBuildingType(i.details.structural_type) }
            : {}),
        },
      }))
      calc.value = a.items.map((i) => ({
        ...i,
        area_sqm: Number(i.area_sqm),
        unit_value: Number(i.unit_value),
        adjustment_factor_pct: Number(i.adjustment_factor_pct),
        base_market_value: Number(i.base_market_value ?? 0),
        market_value: Number(i.market_value ?? 0),
        assessment_level_pct: Number(i.assessment_level_pct ?? 0),
        assessed_value: Number(i.assessed_value ?? 0),
      }))
      totals.mv = Number(a.total_market_value ?? 0)
      totals.av = Number(a.total_assessed_value ?? 0)
      valuationSummary.value = a.valuation_summary ?? null
      taxSummary.value = a.tax_summary ?? null
    } else {
      form.pin = props.defaultPin
      form.arp_number = props.defaultArp
      // Per BLGF / RA 7160, default Taxable; Assessor explicitly unchecks only after verifying exemption basis
      form.is_taxable = true
      form.exemption_reason = props.exemptionNotes ?? ''
      const initialItems: AssessmentItemInput[] = [blankItem('Land')]
      if ((props.defaultBuildings ?? []).length > 0) {
        for (const bldg of props.defaultBuildings ?? []) {
          initialItems.push(buildingItemFromDeclaration(bldg))
        }
      } else if ((props.defaultBuildingArea ?? 0) > 0 || (props.defaultBuildingType ?? '').trim() !== '') {
        initialItems.push(blankItem('Building'))
      }
      const plantItemsToPrice: AssessmentItemInput[] = []
      for (const plant of props.defaultPlantsTrees ?? []) {
        const qty = Math.max(1, Number(plant.quantity) || 1)
        const bracket = plant.ageBracket || '10-20 years'
        const plantItem: AssessmentItemInput = {
          item_type: 'Plants/Trees',
          classification: 'Agricultural',
          actual_use: 'Agricultural',
          area_sqm: qty,
          unit_value: 0,
          adjustment_factor_pct: 0,
          assessment_level_pct: 40,
          details: {
            plant_kind: plant.plantKind || 'Coconut',
            custom_plant_kind: plant.plantKind === 'Other' ? (plant.customPlantKind || '') : undefined,
            age_years: ageForBracket(bracket),
            age_bracket: bracket,
            bearing_status: plant.bearingStatus || 'Bearing',
            quantity_trees: qty,
          },
        }
        initialItems.push(plantItem)
        plantItemsToPrice.push(plantItem)
      }
      form.items = initialItems
      lookupSmv(form.items[0])
      for (const plantItem of plantItemsToPrice) {
        void autoPricePlant(plantItem)
      }
    }
    syncLandAreaInputs()
  } finally {
    hydrating.value = false
  }
}

if (props.initialAssessment) {
  applyAssessment(props.initialAssessment)
}

let timer: ReturnType<typeof setTimeout> | undefined
const recalc = async () => {
  if (!form.items.length) {
    calc.value = []
    totals.mv = totals.av = 0
    valuationSummary.value = null
    taxSummary.value = null
    return
  }
  try {
    const res = await calculateAssessmentApi(form.items, form.is_taxable, {
      barangay: props.barangay,
      effective_year: form.effective_year,
    })
    calc.value = res.items
    totals.mv = res.total_market_value
    totals.av = res.total_assessed_value
    if (res.valuation_summary) valuationSummary.value = res.valuation_summary
    if (res.tax_summary) taxSummary.value = res.tax_summary
  } catch {
    /* transient validation errors while typing are expected */
  }
}

watch(
  () => form.effective_year,
  (effectiveYear, previousYear) => {
    if (effectiveYear === previousYear || loading.value || hydrating.value || !canEdit.value) return

    for (const item of form.items) {
      if (
        item.item_type === 'Land' &&
        ['smv_schedule', 'classification_fallback'].includes(String(item.details?.unit_value_source)) &&
        item.details?.sub_classification
      ) {
        void lookupSmv(item)
      }
    }
  },
)

watch(
  () => [form.pin, form.arp_number],
  () => {
    emitPropertySync()
  },
)

watch(
  () => [
    form.items,
    form.is_taxable,
    form.effective_year,
  ],
  () => {
    if (loading.value || hydrating.value) return
    emitLiveItems()
    emitPropertySync()
    if (
      !canEdit.value &&
      !canPriceCustomPlants.value &&
      !canAssessorUpdateTaxability.value &&
      assessment.value
    ) {
      return
    }
    clearTimeout(timer)
    timer = setTimeout(recalc, 300)
  },
  { deep: true },
)

const loadSchedulesInBackground = async () => {
  try {
    const [schedule, modifierSchedule] = await Promise.all([
      fetchBuildingScheduleApi(),
      fetchModifierScheduleApi(),
    ])
    buildingSchedule.value = schedule
    groupModifierSchedule(modifierSchedule)
  } catch {
    // Non-fatal: schedules are fetched on demand for buildings and land modifiers
  }
}

const load = async (silent = false) => {
  if (!silent && !assessment.value) {
    loading.value = true
  }
  try {
    const needRegistrationRecord = !props.embeddedInWizard && !props.hideDecisionPanel
    const [currentAssessment, regApp] = await Promise.all([
      fetchAssessmentApi(props.applicationId),
      needRegistrationRecord ? fetchApplication(props.applicationId).catch(() => null) : Promise.resolve(null),
    ])
    if (regApp) {
      registrationRecord.value = regApp
    }
    applyAssessment(currentAssessment)
    if (!currentAssessment || !currentAssessment.valuation_summary) {
      void recalc()
    }
  } catch (e) {
    error.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
  if (!error.value && form.items.length > 0) {
    emitLiveItems()
    emitPropertySync()
    if (canEditRegistrationData.value && !isPinLocked.value && props.barangay && !form.pin.trim()) {
      void autoSuggestPin(false)
    }
  }
}

onMounted(() => {
  void loadSchedulesInBackground()
  if (props.initialAssessment) {
    if (form.items.length > 0) {
      emitLiveItems()
      emitPropertySync()
    }
    if (canEditRegistrationData.value && !isPinLocked.value && props.barangay && !form.pin.trim()) {
      void autoSuggestPin(false)
    }
    if (!props.initialAssessment.valuation_summary) {
      void recalc()
    }
  } else {
    void load(false)
  }
})

const run = async (fn: () => Promise<unknown>) => {
  busy.value = true
  error.value = ''
  try {
    await fn()
    emit('changed')
    await load(true)
  } catch (e) {
    error.value = parseApiError(e).message
  } finally {
    busy.value = false
  }
}

const payload = () => ({
  pin: form.pin,
  arp_number: form.arp_number,
  is_taxable: form.is_taxable,
  exemption_reason: form.is_taxable ? undefined : form.exemption_reason,
  effective_year: form.effective_year,
  effective_quarter: form.effective_quarter,
  remarks: form.remarks,
  items: form.items,
})

const validateBeforeSave = (): boolean => {
  if (canEditRegistrationData.value && !isPinLocked.value && form.pin.trim() && !pinFormatValid.value) {
    error.value = 'PIN must match numeric BLGF format (e.g. 026-20-0001-001-01).'
    return false
  }
  return true
}

const save = () => {
  if (!validateBeforeSave()) return
  return run(() => saveAssessmentApi(props.applicationId, payload()))
}

const saveDraft = async (): Promise<boolean> => {
  if (!canEdit.value) return true
  if (!validateBeforeSave()) return false
  busy.value = true
  error.value = ''
  try {
    await saveAssessmentApi(props.applicationId, payload())
    emit('changed')
    await load(true)
    return true
  } catch (e) {
    error.value = parseApiError(e).message
    return false
  } finally {
    busy.value = false
  }
}

defineExpose({ saveDraft })

const saveAndSubmit = () => {
  if (!validateBeforeSave()) return
  return run(async () => {
    await saveAssessmentApi(props.applicationId, payload())
    await submitAssessmentApi(props.applicationId)
  })
}

const decide = (action: 'approve' | 'return') =>
  run(async () => {
    if (action === 'approve') await approveAssessmentApi(props.applicationId, decisionText.value)
    if (action === 'return') await returnAssessmentApi(props.applicationId, decisionText.value)
    decisionText.value = ''
  })

const authorize = () =>
  run(async () => {
    await authorizeAssessmentApi(props.applicationId)
    confirmAuthorize.value = false
  })
</script>

<style scoped>
.field {
  @apply w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-primary-600 disabled:bg-gray-50 disabled:text-gray-600;
}
.lbl {
  @apply block font-medium text-gray-700 mb-1;
}
.btn-primary {
  @apply px-5 py-2.5 bg-primary-700 hover:bg-primary-800 text-white font-semibold rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed text-sm;
}
.btn-secondary {
  @apply px-5 py-2.5 border border-primary-700 text-primary-700 hover:bg-primary-50 font-semibold rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed text-sm;
}
.btn-green {
  @apply px-4 py-3 bg-green-600 hover:bg-green-700 text-white font-semibold rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed text-sm;
}
.btn-yellow {
  @apply px-4 py-3 bg-yellow-600 hover:bg-yellow-700 text-white font-semibold rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed text-sm;
}
.btn-red {
  @apply px-4 py-3 bg-red-600 hover:bg-red-700 text-white font-semibold rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed text-sm;
}
</style>
