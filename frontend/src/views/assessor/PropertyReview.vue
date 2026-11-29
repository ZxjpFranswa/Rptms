<template>
  <div class="p-4 sm:p-6">
    <!-- Loading Skeleton -->
    <div v-if="loading" class="max-w-5xl mx-auto space-y-4 animate-pulse" aria-busy="true">
      <div class="h-8 w-1/3 bg-gray-200 dark:bg-gray-700 rounded-lg" />
      <div class="h-24 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700" />
      <div class="h-80 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700" />
    </div>

    <!-- Error State -->
    <div
      v-else-if="loadError"
      class="max-w-xl mx-auto bg-white dark:bg-gray-800 rounded-xl border border-red-200 dark:border-red-800 p-8 text-center space-y-4"
    >
      <p class="text-base font-bold text-red-700 dark:text-red-300">Unable to load registration for review</p>
      <p class="text-sm text-gray-600 dark:text-gray-400">{{ loadError }}</p>
      <div class="flex justify-center gap-3">
        <button
          type="button"
          class="px-4 py-2 text-sm font-semibold text-white bg-primary-700 hover:bg-primary-800 rounded-lg"
          @click="loadProperty"
        >
          Retry
        </button>
        <router-link
          to="/assessor/applications"
          class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600 rounded-lg"
        >
          Back to Applications
        </router-link>
      </div>
    </div>

    <!-- Review Workspace -->
    <div v-else-if="property" class="max-w-5xl mx-auto space-y-6">
      <!-- Top Header Card -->
      <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 sm:p-6">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
          <div>
            <router-link
              to="/assessor/applications"
              class="text-sm font-medium text-primary-700 dark:text-primary-400 hover:underline"
            >
              ← Back to Applications
            </router-link>
            <div class="flex items-center gap-3 flex-wrap mt-2">
              <h2 class="text-2xl font-bold text-gray-900 dark:text-white font-mono">
                {{ property.intakeRef }}
              </h2>
              <StatusBadge :status="property.status" size="md" />
              <StatusBadge :status="property.verificationStatus || 'Unverified'" />
              <span
                v-if="property.propertyRecord"
                class="px-2.5 py-1 rounded-full text-xs font-mono font-bold bg-emerald-100 text-emerald-900 dark:bg-emerald-900/50 dark:text-emerald-200"
              >
                Master PIN: {{ property.propertyRecord.pin }}
              </span>
            </div>
            <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">
              {{ property.taxpayerName }} · {{ property.property?.propertyKind || 'Land' }} ({{ property.propertyType }}) · Brgy. {{ property.barangay || 'Missing' }}
            </p>
          </div>

          <div class="flex flex-wrap gap-2">
            <button
              v-if="property.status === 'Returned' || property.status === 'Rejected'"
              type="button"
              class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-amber-800 dark:text-amber-200 bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 hover:bg-amber-100 rounded-lg transition"
              @click="showDeficiencyNotice = true"
            >
              <PrinterIcon class="w-4 h-4" />
              {{ property.status === 'Rejected' ? 'Print Rejection Notice' : 'Print Deficiency Notice' }}
            </button>
            <router-link
              v-if="property.status === 'Active'"
              :to="{ path: '/assessor/assessments', query: { applicationId: property.id } }"
              class="px-3.5 py-2 text-sm font-semibold text-white bg-emerald-700 hover:bg-emerald-800 rounded-lg transition"
            >
              Open Assessment Review →
            </router-link>
          </div>
        </div>
      </div>

      <!-- On-Hold Banner -->
      <div
        v-if="property.status === 'On_Hold'"
        class="p-4 rounded-xl bg-purple-50 dark:bg-purple-950/40 border border-purple-300 dark:border-purple-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
      >
        <div class="space-y-1">
          <p class="text-sm font-bold text-purple-950 dark:text-purple-200">
            Registration Currently On Hold
          </p>
          <p class="text-xs text-purple-900 dark:text-purple-100 whitespace-pre-wrap">
            {{ property.holdReason || property.remarks || 'Awaiting field inspection or mapping confirmation.' }}
          </p>
        </div>
        <button
          type="button"
          :disabled="submittingDecision"
          class="px-4 py-2 text-xs font-semibold text-white bg-purple-700 hover:bg-purple-800 disabled:opacity-50 rounded-lg whitespace-nowrap transition"
          @click="handleResumeReview"
        >
          {{ submittingDecision ? 'Resuming...' : 'Resume Review →' }}
        </button>
      </div>

      <!-- Duplicate Conflict Warning Banner -->
      <div
        v-if="duplicateCheck && duplicateCheck.matches.length > 0"
        role="alert"
        :class="[
          'p-4 rounded-xl border text-sm space-y-1.5',
          duplicateCheck.hasBlocking
            ? 'bg-red-50 dark:bg-red-950/40 border-red-300 dark:border-red-800 text-red-900 dark:text-red-200'
            : 'bg-amber-50 dark:bg-amber-950/40 border-amber-300 dark:border-amber-800 text-amber-900 dark:text-amber-200',
        ]"
      >
        <p class="font-bold">
          {{ duplicateCheck.hasBlocking ? 'Blocking Duplicate Property Conflict' : 'Duplicate Property Advisory' }}
        </p>
        <ul class="list-disc list-inside text-xs space-y-1">
          <li v-for="(m, idx) in duplicateCheck.matches" :key="idx">
            {{ m.message }} ({{ m.taxpayerName }}, Brgy. {{ m.barangay }})
          </li>
        </ul>
      </div>

      <!-- Main Tabbed Review Panel -->
      <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
        <div
          role="tablist"
          aria-label="Registration review sections"
          class="flex border-b border-gray-200 dark:border-gray-700 overflow-x-auto"
        >
          <button
            v-for="(tab, index) in tabs"
            :key="tab"
            type="button"
            role="tab"
            :aria-selected="activeTab === index"
            :class="[
              'px-5 py-3.5 text-sm font-semibold transition border-b-2 whitespace-nowrap',
              activeTab === index
                ? 'text-primary-700 dark:text-primary-400 border-primary-700 dark:border-primary-400'
                : 'text-gray-600 dark:text-gray-400 border-transparent hover:text-gray-900 dark:hover:text-white',
            ]"
            @click="activeTab = index"
          >
            {{ tab }}
          </button>
        </div>

        <div class="p-5 sm:p-8">
          <!-- Tab 0: Owner & Declarant -->
          <div v-if="activeTab === 0" class="space-y-6">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">Owner &amp; Declarant Information</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
              <InfoField label="Owner Type" :value="property.taxpayer?.ownerType || 'Individual'" />
              <InfoField label="Declared Owner Name" :value="property.taxpayerName" missing />
              <InfoField label="TIN" :value="property.taxpayer?.tin" />
              <InfoField label="Contact Number" :value="property.taxpayer?.contact" missing />
              <InfoField label="Email Address" :value="property.taxpayer?.email" />
              <InfoField label="Mailing Address" :value="property.taxpayer?.address" colspan missing />
            </div>

            <div class="pt-4 border-t border-gray-200 dark:border-gray-700 space-y-3">
              <h4 class="text-xs font-bold uppercase tracking-wide text-gray-600 dark:text-gray-400">
                Declarant / Person Filing
              </h4>
              <p v-if="property.isOwnerDeclarant ?? !property.declarantName" class="text-sm text-gray-700 dark:text-gray-300">
                Declared personally by the registered owner.
              </p>
              <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <InfoField label="Declarant Capacity" :value="property.declarantCapacity" missing />
                <InfoField label="Declarant Full Name" :value="property.declarantName || property.representativeName" missing />
                <InfoField label="Declarant Contact" :value="property.declarantContact || property.representativeContact" missing />
                <InfoField label="Declarant Address" :value="property.declarantAddress" missing />
              </div>
              <p class="text-xs text-gray-500 dark:text-gray-400">
                Pre-Registration Record Search Confirmed:
                <strong>{{ property.priorRecordSearchConfirmed ? 'Yes' : 'Not attested' }}</strong>
              </p>
            </div>
          </div>

          <!-- Tab 1: Property & Legal Info -->
          <div v-if="activeTab === 1" class="space-y-6">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">Property &amp; Legal Information</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
              <InfoField label="PIN" :value="property.property?.pin" />
              <InfoField label="ARP / Previous TD Number" :value="property.property?.arpNumber" />
              <InfoField label="Property Kind" :value="property.property?.propertyKind || 'Land'" />
              <InfoField label="Ownership / Title Type" :value="property.property?.titleType" />
              <InfoField label="Title / Patent Number" :value="property.property?.titleNumber" />
              <InfoField label="Title Issuance Date" :value="property.property?.titleDate" />
              <InfoField label="Survey / Plan Number" :value="property.property?.surveyNumber" />
              <InfoField label="Cadastral Lot No." :value="property.property?.cadastralLotNo" />
              <InfoField label="Block No." :value="property.property?.blockNo" />
              <InfoField label="Declared Classification" :value="property.property?.landClassification || property.propertyType" missing />
              <InfoField label="Declared Actual Use" :value="property.property?.actualUse || 'To be determined in Assessment'" />
              <InfoField label="Total Area" :value="areaDisplay" missing />
              <InfoField
                label="Exemption Claim"
                :value="property.taxExempt ? `${(property.exemptionClaimStatus || 'Pending_Review').replace(/_/g, ' ')} — Official Taxability remains Taxable until Assessment` : 'None (Taxable)'"
              />
              <InfoField
                v-if="property.taxExempt"
                label="Statutory Exemption Basis / Notes"
                :value="property.exemptionNotes"
                colspan
                missing
              />
            </div>
          </div>

          <!-- Tab 2: Property Location -->
          <div v-if="activeTab === 2" class="space-y-6">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">Property Location</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
              <InfoField label="Street Address" :value="property.location?.street" />
              <InfoField label="Sitio / Purok" :value="property.location?.sitioPurok" />
              <InfoField label="Barangay" :value="property.location?.barangay || property.barangay" missing />
              <InfoField label="Municipality" :value="property.location?.municipality" missing />
              <InfoField label="Province" :value="property.location?.province" missing />
              <InfoField label="ZIP Code" :value="property.location?.zip" />
            </div>
          </div>

          <!-- Tab 3: Technical Data, Mapping & Site Photos -->
          <div v-if="activeTab === 3" class="space-y-6">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">Technical Description, Mapping &amp; Site Photos</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
              <InfoField label="North Boundary" :value="property.technical?.northBoundary" />
              <InfoField label="South Boundary" :value="property.technical?.southBoundary" />
              <InfoField label="East Boundary" :value="property.technical?.eastBoundary" />
              <InfoField label="West Boundary" :value="property.technical?.westBoundary" />
              <InfoField label="PIN Status" :value="property.technical?.pinStatus || 'Pending'" />
              <InfoField label="Tax Map / Section Ref" :value="property.technical?.mappingReference" />
              <InfoField label="Ocular Inspection Date" :value="property.technical?.ocularInspectionDate" />
              <InfoField label="Boundaries Verified" :value="property.technical?.boundariesVerified ? 'Yes' : 'No'" />
              <InfoField label="Technical Verification Notes" :value="property.technical?.technicalVerificationNotes" colspan />
            </div>

            <div
              v-if="property.property?.propertyKind === 'Land with Improvements'"
              class="pt-5 border-t border-gray-200 dark:border-gray-700 space-y-3"
            >
              <h4 class="text-xs font-bold uppercase tracking-wide text-primary-800 dark:text-primary-400">
                Building / Improvement Information
              </h4>
              <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <InfoField label="Classification" :value="property.technical?.buildingClassification || property.property?.landClassification" />
                <InfoField label="Actual Use" :value="property.technical?.buildingActualUse || property.property?.actualUse" />
                <InfoField label="Structural Type" :value="property.technical?.buildingType" />
                <InfoField
                  label="Total Floor Area (all storeys)"
                  :value="property.technical?.buildingArea ? `${property.technical.buildingArea} sq.m` : ''"
                />
                <InfoField label="Number of Storeys" :value="property.technical?.floors" />
                <InfoField
                  label="Year Built"
                  :value="
                    property.technical?.yearBuilt
                      ? `${property.technical.yearBuilt} (Age: ${Math.max(0, new Date().getFullYear() - Number(property.technical.yearBuilt))} yr${Math.max(0, new Date().getFullYear() - Number(property.technical.yearBuilt)) === 1 ? '' : 's'})`
                      : ''
                  "
                />
              </div>
            </div>

            <div
              v-if="property.technical?.plantsTrees?.length"
              class="pt-5 border-t border-gray-200 dark:border-gray-700 space-y-3"
            >
              <h4 class="text-xs font-bold uppercase tracking-wide text-emerald-800 dark:text-emerald-400">
                Plants / Trees ({{ property.technical.plantsTrees.length }})
              </h4>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div
                  v-for="(plant, idx) in property.technical.plantsTrees"
                  :key="idx"
                  class="p-3.5 rounded-xl border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/40 dark:bg-emerald-950/20 text-xs space-y-1"
                >
                  <div class="flex items-center justify-between gap-2">
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-200">
                      PLANTS/TREES #{{ idx + 1 }}
                    </span>
                    <span class="font-bold text-emerald-800 dark:text-emerald-300">Qty: {{ plant.quantity }}</span>
                  </div>
                  <p class="font-semibold text-sm text-gray-900 dark:text-white">
                    {{ plant.plantKind === 'Other' ? (plant.customPlantKind || 'Other') : plant.plantKind }}
                  </p>
                  <p class="text-gray-600 dark:text-gray-300">
                    Age: <strong>{{ plant.ageBracket }}</strong> · Bearing Status: <strong>{{ plant.bearingStatus }}</strong>
                  </p>
                </div>
              </div>
            </div>

            <div class="pt-6 border-t border-gray-200 dark:border-gray-700">
              <LandPhotosGallery
                :application-id="property.id"
                :can-upload="property.status === 'Under_Review' || property.status === 'On_Hold'"
              />
            </div>
          </div>

          <!-- Tab 4: Supporting Documents -->
          <div v-if="activeTab === 4" class="space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
              <div>
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">Supporting Documents</h3>
                <p class="text-xs text-gray-600 dark:text-gray-400">
                  Preview each file and verify (with optional note) or reject with a mandatory reason. All required documents must be verified before approval.
                </p>
              </div>
              <span
                :class="[
                  'px-3 py-1 rounded-full text-xs font-semibold self-start sm:self-auto',
                  unverifiedRequired.length === 0 && rejectedDocs.length === 0
                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200'
                    : 'bg-amber-100 text-amber-900 dark:bg-amber-900/50 dark:text-amber-200',
                ]"
              >
                {{ verifiedRequiredCount }} of {{ requiredList.length }} required verified
              </span>
            </div>

            <div class="space-y-3">
              <DocumentRow
                v-for="doc in visibleDocuments"
                :key="doc.type"
                :document="doc"
                :title-type="property.property?.titleType"
                :required="requiredList.includes(doc.type)"
                :show-verify="property.status === 'Under_Review'"
                :busy="verifyingDocType === doc.type"
                @view="onViewDocument"
                @verify="verifyDocument"
                @reject="openRejectDocModal"
              />
            </div>
          </div>

          <!-- Tab 5: Chronological Decision & Audit History -->
          <div v-if="activeTab === 5" class="space-y-6">
            <div class="space-y-4">
              <h3 class="text-lg font-bold text-gray-900 dark:text-white">Decision &amp; Status History</h3>
              <StatusHistoryTimeline :items="property.statusHistory" />
            </div>

            <div class="pt-5 border-t border-gray-200 dark:border-gray-700 space-y-3">
              <h4 class="text-sm font-bold text-gray-900 dark:text-white">Field &amp; Document Audit Trail</h4>
              <div v-if="auditLoading" class="text-xs text-gray-500">Loading audit trail…</div>
              <div v-else-if="auditEntries.length === 0" class="text-xs text-gray-500">No audit entries recorded yet.</div>
              <div v-else class="space-y-2">
                <div
                  v-for="entry in auditEntries"
                  :key="entry.id"
                  class="p-3 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/40 text-xs space-y-1"
                >
                  <div class="flex items-center justify-between gap-2 flex-wrap">
                    <span class="font-bold text-gray-900 dark:text-white">{{ entry.action }}</span>
                    <span class="text-gray-500">{{ formatDateTime(entry.timestamp) }}</span>
                  </div>
                  <p class="text-gray-600 dark:text-gray-400">
                    By <strong>{{ entry.user }}</strong>
                    <span v-if="entry.userRole"> ({{ entry.userRole }})</span> · {{ entry.newValue }}
                  </p>
                  <div v-if="entry.oldValues || entry.newValues" class="mt-1.5 grid grid-cols-1 sm:grid-cols-2 gap-2 font-mono text-[11px]">
                    <pre v-if="entry.oldValues" class="p-2 rounded bg-red-50/60 dark:bg-red-950/30 text-red-900 dark:text-red-200 overflow-x-auto">Before: {{ JSON.stringify(entry.oldValues, null, 2) }}</pre>
                    <pre v-if="entry.newValues" class="p-2 rounded bg-emerald-50/60 dark:bg-emerald-950/30 text-emerald-900 dark:text-emerald-200 overflow-x-auto">After: {{ JSON.stringify(entry.newValues, null, 2) }}</pre>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Tab 6: Assessor Decision, On-Hold & PIN Confirmation -->
          <div v-if="activeTab === 6" class="space-y-6">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">Municipal Assessor Decision</h3>

            <div
              v-if="property.status !== 'Under_Review' && property.status !== 'On_Hold'"
              class="p-4 bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 rounded-xl text-sm text-gray-700 dark:text-gray-300 space-y-1"
            >
              <p class="font-semibold">
                This registration is not currently awaiting review (status: {{ property.status.replace(/_/g, ' ') }}).
              </p>
              <p v-if="property.remarks" class="text-xs text-gray-600 dark:text-gray-400">
                Recorded remarks: {{ property.remarks }}
              </p>
            </div>

            <template v-else>
              <!-- On-Hold State Guidance -->
              <div
                v-if="property.status === 'On_Hold'"
                class="p-4 rounded-xl bg-purple-50 dark:bg-purple-950/40 border border-purple-200 dark:border-purple-800 space-y-3"
              >
                <p class="text-sm font-bold text-purple-950 dark:text-purple-200">
                  This filing is currently On Hold. Resume review before approving, or Return / Reject directly below.
                </p>
                <button
                  type="button"
                  :disabled="submittingDecision"
                  class="px-4 py-2 text-xs font-semibold text-white bg-purple-700 hover:bg-purple-800 disabled:opacity-50 rounded-lg transition"
                  @click="handleResumeReview"
                >
                  {{ submittingDecision ? 'Resuming...' : 'Resume Review (Move Back to Under Review)' }}
                </button>
              </div>

              <!-- Pre-Approval Verification Gate (when Under_Review) -->
              <template v-if="property.status === 'Under_Review'">
                <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 space-y-2.5">
                  <p class="text-xs font-bold uppercase tracking-wide text-gray-600 dark:text-gray-400">
                    Pre-Approval Verification Gate
                  </p>
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs font-semibold">
                    <div :class="unverifiedRequired.length === 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-300'">
                      {{ unverifiedRequired.length === 0 ? '✓ All required documents verified' : `✗ Unverified required docs: ${unverifiedRequired.join(', ')}` }}
                    </div>
                    <div :class="rejectedDocs.length === 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'">
                      {{ rejectedDocs.length === 0 ? '✓ Zero rejected documents' : `✗ Rejected docs: ${rejectedDocs.map((d) => d.type).join(', ')}` }}
                    </div>
                    <div :class="pinConfirmedAndValid ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-300'">
                      {{
                        pinConfirmedAndValid
                          ? `✓ Valid BLGF PIN confirmed (${decision.pin.trim()})`
                          : decision.pin.trim() === ''
                            ? '✗ Assign / confirm PIN below before activating'
                            : '✗ PIN format invalid (use e.g. 026-20-0001-001-01)'
                      }}
                    </div>
                    <div :class="!duplicateCheck?.hasBlocking ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'">
                      {{ !duplicateCheck?.hasBlocking ? '✓ No blocking duplicate conflicts' : '✗ Blocking duplicate conflict detected' }}
                    </div>
                  </div>
                </div>

                <!-- PIN, ARP & Technical Mapping Confirmation -->
                <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 space-y-4">
                  <p class="text-xs font-bold uppercase tracking-wide text-gray-700 dark:text-gray-300">
                    PIN, ARP &amp; Technical Mapping Confirmation (Required to Approve &amp; Establish Property Master Record)
                  </p>
                  <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                      <FormInput
                        v-model="decision.pin"
                        label="Assigned / Confirmed PIN"
                        placeholder="e.g. 026-20-0001-001-01"
                        hint="Official BLGF numeric format: 026-20-BBBB-SSS-PP (Camarines Sur: 026, Magarao: 20)."
                      />
                      <button
                        type="button"
                        :disabled="suggestingPin"
                        class="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-primary-700 dark:text-primary-400 hover:underline disabled:opacity-50"
                        @click="handleAutoSuggestPin"
                      >
                        {{ suggestingPin ? 'Suggesting next PIN...' : '✨ Auto-Suggest Next BLGF PIN' }}
                      </button>
                      <p v-if="decision.pin.trim() && !pinConfirmedAndValid" class="text-xs text-red-600 dark:text-red-400 mt-1">
                        Invalid PIN format.
                      </p>
                    </div>
                    <FormInput
                      v-model="decision.arpNumber"
                      label="ARP Number (Optional)"
                      placeholder="e.g. 026-20-0001-0001"
                    />
                    <FormInput
                      v-model="decision.mappingReference"
                      label="Tax Map / Section Reference (Optional)"
                      placeholder="e.g. Sec. 012 / Map Sheet 04"
                    />
                    <FormInput
                      v-model="decision.ocularInspectionDate"
                      label="Ocular Inspection Date (Optional)"
                      type="date"
                      :max="todayIso"
                    />
                  </div>
                  <label class="inline-flex items-center gap-2 text-xs font-medium text-gray-700 dark:text-gray-300 cursor-pointer">
                    <input
                      v-model="decision.boundariesVerified"
                      type="checkbox"
                      class="w-4 h-4 rounded border-gray-300 text-primary-600"
                    />
                    <span>Boundaries and parcel location verified against tax map / inspection</span>
                  </label>
                </div>
              </template>

              <!-- Remarks -->
              <div>
                <label
                  for="assessor-decision-remarks"
                  class="block text-sm font-semibold text-gray-900 dark:text-gray-100 mb-1.5"
                >
                  Assessor Remarks
                  <span v-if="decision.action && decision.action !== 'approve'" class="text-red-600">*</span>
                </label>
                <textarea
                  id="assessor-decision-remarks"
                  v-model="decision.remarks"
                  placeholder="Enter clear decision remarks, hold justification, correction instructions, or grounds for rejection..."
                  class="w-full px-4 py-3 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-600"
                  rows="4"
                />
              </div>

              <!-- Action Selector -->
              <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <button
                  v-if="property.status === 'Under_Review'"
                  type="button"
                  :class="[
                    'px-4 py-3 text-sm font-semibold rounded-lg transition border-2',
                    decision.action === 'approve'
                      ? 'bg-emerald-600 text-white border-emerald-700 shadow-sm'
                      : 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-800 dark:text-emerald-200 border-emerald-200 dark:border-emerald-800 hover:bg-emerald-100',
                  ]"
                  @click="decision.action = 'approve'"
                >
                  Approve &amp; Activate
                </button>
                <button
                  v-if="property.status === 'Under_Review'"
                  type="button"
                  :class="[
                    'px-4 py-3 text-sm font-semibold rounded-lg transition border-2',
                    decision.action === 'hold'
                      ? 'bg-purple-600 text-white border-purple-700 shadow-sm'
                      : 'bg-purple-50 dark:bg-purple-950/30 text-purple-900 dark:text-purple-200 border-purple-200 dark:border-purple-800 hover:bg-purple-100',
                  ]"
                  @click="decision.action = 'hold'"
                >
                  Place On Hold
                </button>
                <button
                  type="button"
                  :class="[
                    'px-4 py-3 text-sm font-semibold rounded-lg transition border-2',
                    decision.action === 'return'
                      ? 'bg-amber-600 text-white border-amber-700 shadow-sm'
                      : 'bg-amber-50 dark:bg-amber-950/30 text-amber-900 dark:text-amber-200 border-amber-200 dark:border-amber-800 hover:bg-amber-100',
                  ]"
                  @click="decision.action = 'return'"
                >
                  Return for Correction
                </button>
                <button
                  type="button"
                  :class="[
                    'px-4 py-3 text-sm font-semibold rounded-lg transition border-2',
                    decision.action === 'reject'
                      ? 'bg-red-600 text-white border-red-700 shadow-sm'
                      : 'bg-red-50 dark:bg-red-950/30 text-red-800 dark:text-red-200 border-red-200 dark:border-red-800 hover:bg-red-100',
                  ]"
                  @click="decision.action = 'reject'"
                >
                  Reject Registration
                </button>
              </div>

              <!-- Approve Panel -->
              <div
                v-if="decision.action === 'approve' && property.status === 'Under_Review'"
                class="p-4 bg-emerald-50 dark:bg-emerald-950/30 rounded-xl border border-emerald-200 dark:border-emerald-800 space-y-3"
              >
                <p v-if="!canApprove" class="text-xs font-semibold text-red-700 dark:text-red-300">
                  Approval is blocked until all items in the Pre-Approval Verification Gate above pass.
                </p>
                <p v-if="property.taxExempt" class="text-xs text-amber-900 dark:text-amber-200">
                  Note: Approving verifies the exemption claim documentation only. The official Property Master Record will initialize as <strong>Taxable</strong> pending formal Appraisal &amp; Assessment determination.
                </p>
                <label class="flex items-center gap-3 cursor-pointer">
                  <input
                    v-model="decision.activateNow"
                    type="checkbox"
                    :disabled="!canApprove"
                    class="w-4 h-4 rounded border-gray-300 text-primary-600"
                  />
                  <span class="text-sm text-emerald-900 dark:text-emerald-200">
                    I confirm all submitted details, location, BLGF PIN, and required documents are verified to establish the official Property Master Record.
                  </span>
                </label>
                <button
                  type="button"
                  class="w-full px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-lg disabled:opacity-50 disabled:cursor-not-allowed transition"
                  :disabled="!canApprove || !decision.activateNow || submittingDecision"
                  @click="confirmDecision"
                >
                  {{ submittingDecision ? 'Activating...' : 'Confirm & Establish Property Master Record' }}
                </button>
              </div>

              <!-- Hold Panel -->
              <div
                v-if="decision.action === 'hold' && property.status === 'Under_Review'"
                class="p-4 bg-purple-50 dark:bg-purple-950/30 rounded-xl border border-purple-200 dark:border-purple-800 space-y-3"
              >
                <p class="text-sm text-purple-900 dark:text-purple-200">
                  Places this filing On Hold pending ocular inspection, mapping verification, or legal clarification without returning it to the Clerk. Remarks above are required.
                </p>
                <button
                  type="button"
                  class="w-full px-4 py-2.5 bg-purple-700 hover:bg-purple-800 text-white text-sm font-semibold rounded-lg disabled:opacity-50 disabled:cursor-not-allowed transition"
                  :disabled="decision.remarks.trim().length < 3 || submittingDecision"
                  @click="confirmDecision"
                >
                  {{ submittingDecision ? 'Placing On Hold...' : 'Confirm Place On Hold' }}
                </button>
              </div>

              <!-- Return Panel -->
              <div
                v-if="decision.action === 'return'"
                class="p-4 bg-amber-50 dark:bg-amber-950/30 rounded-xl border border-amber-200 dark:border-amber-800 space-y-3"
              >
                <p class="text-sm text-amber-900 dark:text-amber-200">
                  Remarks above are required and will be sent directly to the Assessment Clerk (and included on the printable Deficiency Notice).
                </p>
                <button
                  type="button"
                  class="w-full px-4 py-2.5 bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-lg disabled:opacity-50 disabled:cursor-not-allowed transition"
                  :disabled="decision.remarks.trim().length < 3 || submittingDecision"
                  @click="confirmDecision"
                >
                  {{ submittingDecision ? 'Returning...' : 'Confirm Return to Clerk' }}
                </button>
              </div>

              <!-- Reject Panel -->
              <div
                v-if="decision.action === 'reject'"
                class="p-4 bg-red-50 dark:bg-red-950/30 rounded-xl border border-red-200 dark:border-red-800 space-y-3"
              >
                <p class="text-sm text-red-900 dark:text-red-200">
                  Remarks above are required and will be permanently recorded as the grounds for rejection.
                </p>
                <button
                  type="button"
                  class="w-full px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-lg disabled:opacity-50 disabled:cursor-not-allowed transition"
                  :disabled="decision.remarks.trim().length < 3 || submittingDecision"
                  @click="confirmDecision"
                >
                  {{ submittingDecision ? 'Rejecting...' : 'Confirm Rejection' }}
                </button>
              </div>
            </template>
          </div>
        </div>
      </div>

      <!-- Modals -->
      <DocumentPreviewModal
        :open="!!previewDoc"
        :document="previewDoc"
        @close="previewDoc = null"
      />

      <ConfirmDialog
        :open="!!rejectDocTarget"
        :title="`Reject Document: ${rejectDocTarget?.type || ''}`"
        message="Specify why this document is rejected so the Assessment Clerk and walk-in taxpayer know exactly what replacement is required."
        confirm-label="Reject Document"
        confirm-variant="danger"
        :loading="!!verifyingDocType"
        require-reason
        reason-label="Rejection Reason"
        reason-placeholder="e.g. Scan is illegible, expired Government ID, name mismatch with title..."
        @confirm="confirmRejectDocument"
        @cancel="rejectDocTarget = null"
      />

      <DeficiencyNoticeModal
        :open="showDeficiencyNotice"
        :application="property"
        @close="showDeficiencyNotice = false"
      />
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { PrinterIcon } from '@heroicons/vue/24/outline'
import {
  usePropertyStore,
  type DuplicateCheckResult,
  type PropertyDocument,
} from '@/stores/property'
import type { AuditLog } from '@/stores/audit'
import InfoField from '@/components/review/InfoField.vue'
import DocumentRow from '@/components/review/DocumentRow.vue'
import DocumentPreviewModal from '@/components/review/DocumentPreviewModal.vue'
import LandPhotosGallery from '@/components/assessment/LandPhotosGallery.vue'
import FormInput from '@/components/forms/FormInput.vue'
import StatusBadge from '@/components/common/StatusBadge.vue'
import ConfirmDialog from '@/components/clerk/ConfirmDialog.vue'
import StatusHistoryTimeline from '@/components/registration/StatusHistoryTimeline.vue'
import DeficiencyNoticeModal from '@/components/registration/DeficiencyNoticeModal.vue'
import {
  createEmptyDocuments,
  getVisibleDocuments,
  rejectedDocumentsList,
  unverifiedRequiredDocuments,
} from '@/utils/documents'
import {
  formatAreaDisplay,
  isValidPinFormat,
  requiredDocumentTypesFor,
  todayIsoDate,
} from '@/constants/documents'
import { verifyDocumentApi } from '@/services/documentsApi'
import { checkDuplicatesApi, fetchApplicationAuditLogs, suggestPinApi } from '@/services/applicationsApi'
import { parseApiError } from '@/services/apiError'
import { useToast } from '@/composables/useToast'

const router = useRouter()
const route = useRoute()
const propertyStore = usePropertyStore()
const toast = useToast()

const activeTab = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const verifyingDocType = ref<string | null>(null)
const submittingDecision = ref(false)
const rejectDocTarget = ref<PropertyDocument | null>(null)
const previewDoc = ref<PropertyDocument | null>(null)
const showDeficiencyNotice = ref(false)
const duplicateCheck = ref<DuplicateCheckResult | null>(null)
const suggestingPin = ref(false)
const auditEntries = ref<AuditLog[]>([])

const handleAutoSuggestPin = async () => {
  const barangay = property.value?.location?.barangay || property.value?.barangay || ''
  if (!barangay) {
    toast.error('Barangay is missing on this application.', 'Cannot Suggest PIN')
    return
  }
  suggestingPin.value = true
  try {
    const res = await suggestPinApi(barangay)
    decision.value.pin = res.pin
    if (!decision.value.arpNumber.trim()) {
      decision.value.arpNumber = res.arpNumber
    }
    toast.success(`Suggested conflict-free PIN ${res.pin} for ${res.barangay}.`)
  } catch (e) {
    toast.error(parseApiError(e).message || 'Unable to suggest PIN.')
  } finally {
    suggestingPin.value = false
  }
}
const auditLoading = ref(false)

const tabs = [
  'Owner & Declarant',
  'Property & Legal',
  'Location',
  'Technical & Photos',
  'Documents',
  'History & Audit',
  'Decision',
]

const decision = ref({
  action: null as null | 'approve' | 'hold' | 'return' | 'reject',
  remarks: '',
  pin: '',
  arpNumber: '',
  mappingReference: '',
  ocularInspectionDate: '',
  boundariesVerified: false,
  activateNow: false,
})

const todayIso = todayIsoDate()

const propertyId = computed(() => route.params.id as string)
const property = computed(() => propertyStore.getRegistrationById(propertyId.value))

const areaDisplay = computed(() =>
  formatAreaDisplay(property.value?.property?.totalArea, property.value?.property?.areaUnit),
)

const requiredList = computed(() =>
  property.value?.requiredDocuments?.length
    ? property.value.requiredDocuments
    : requiredDocumentTypesFor(
        property.value?.property?.titleType,
        !!property.value?.taxExempt,
        property.value?.isOwnerDeclarant ?? true,
        property.value?.checklistVersion ?? 2,
        property.value?.property?.propertyKind ?? 'Land',
      ),
)

const visibleDocuments = computed(() => {
  if (!property.value) return []
  const empty = createEmptyDocuments()
  const merged = empty.map((slot) => property.value!.documents?.find((d) => d.type === slot.type) ?? slot)
  return getVisibleDocuments(merged, {
    titleType: property.value.property?.titleType,
    propertyKind: property.value.property?.propertyKind ?? 'Land',
    hasPlantsTrees: (property.value.technical?.plantsTrees?.length ?? 0) > 0,
    taxExempt: !!property.value.taxExempt,
    isOwnerDeclarant: property.value.isOwnerDeclarant ?? true,
    checklistVersion: property.value.checklistVersion ?? 2,
    requiredOverride: property.value.requiredDocuments,
  })
})

const unverifiedRequired = computed(() =>
  property.value?.requiredDocuments?.length
    ? property.value.requiredDocuments.filter((type) => {
        const doc = visibleDocuments.value.find((d) => d.type === type)
        return !doc || doc.uploadStatus !== 'Verified'
      })
    : unverifiedRequiredDocuments(
        visibleDocuments.value,
        property.value?.property?.titleType,
        !!property.value?.taxExempt,
        property.value?.isOwnerDeclarant ?? true,
        property.value?.checklistVersion ?? 2,
        property.value?.property?.propertyKind ?? 'Land',
      ),
)

const rejectedDocs = computed(() => rejectedDocumentsList(visibleDocuments.value))

const verifiedRequiredCount = computed(() =>
  Math.max(0, requiredList.value.length - unverifiedRequired.value.length),
)

const pinConfirmedAndValid = computed(
  () => decision.value.pin.trim() !== '' && isValidPinFormat(decision.value.pin),
)

const canApprove = computed(
  () =>
    unverifiedRequired.value.length === 0 &&
    rejectedDocs.value.length === 0 &&
    pinConfirmedAndValid.value &&
    !duplicateCheck.value?.hasBlocking,
)

const runDuplicateCheck = async () => {
  if (!property.value) return
  try {
    duplicateCheck.value = await checkDuplicatesApi({
      excludeApplicationId: property.value.id,
      pin: decision.value.pin.trim() || property.value.property?.pin || undefined,
      arpNumber: decision.value.arpNumber.trim() || property.value.property?.arpNumber || undefined,
      titleType: property.value.property?.titleType || undefined,
      titleNumber: property.value.property?.titleNumber || undefined,
      surveyNumber: property.value.property?.surveyNumber || undefined,
      barangay: property.value.location?.barangay || property.value.barangay || undefined,
      cadastralLotNo: property.value.property?.cadastralLotNo || undefined,
      blockNo: property.value.property?.blockNo || undefined,
    })
  } catch {
    // non-fatal
  }
}

const loadAudit = async () => {
  auditLoading.value = true
  try {
    const res = await fetchApplicationAuditLogs(propertyId.value, 1, 50)
    auditEntries.value = res.data
  } catch {
    auditEntries.value = []
  } finally {
    auditLoading.value = false
  }
}

let pinCheckTimer: ReturnType<typeof setTimeout> | null = null
watch(
  () => [decision.value.pin, decision.value.arpNumber],
  () => {
    if (pinCheckTimer) clearTimeout(pinCheckTimer)
    pinCheckTimer = setTimeout(() => void runDuplicateCheck(), 400)
  },
)

const loadProperty = async () => {
  loading.value = true
  loadError.value = null
  try {
    const app = await propertyStore.fetchRegistrationById(propertyId.value)
    decision.value.pin = app.property?.pin || ''
    decision.value.arpNumber = app.property?.arpNumber || ''
    decision.value.mappingReference = app.technical?.mappingReference || ''
    decision.value.ocularInspectionDate = app.technical?.ocularInspectionDate || ''
    decision.value.boundariesVerified = !!app.technical?.boundariesVerified
    await Promise.all([runDuplicateCheck(), loadAudit()])
  } catch (e) {
    loadError.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  void loadProperty()
})

const onViewDocument = (doc: PropertyDocument) => {
  previewDoc.value = { ...doc, previewUrl: undefined }
}

const verifyDocument = async (doc: PropertyDocument, reviewRemarks?: string) => {
  if (!property.value) return
  verifyingDocType.value = doc.type
  try {
    await verifyDocumentApi(property.value.id, doc.type, 'Verified', undefined, reviewRemarks)
    await propertyStore.fetchRegistrationById(property.value.id)
    void loadAudit()
    toast.success(`${doc.type} marked as Verified.`)
  } catch (e) {
    toast.error(parseApiError(e).message, 'Verification Failed')
  } finally {
    verifyingDocType.value = null
  }
}

const openRejectDocModal = (doc: PropertyDocument) => {
  rejectDocTarget.value = doc
}

const confirmRejectDocument = async (reason: string) => {
  if (!property.value || !rejectDocTarget.value) return
  const doc = rejectDocTarget.value
  verifyingDocType.value = doc.type
  try {
    await verifyDocumentApi(property.value.id, doc.type, 'Rejected', reason)
    await propertyStore.fetchRegistrationById(property.value.id)
    void loadAudit()
    rejectDocTarget.value = null
    toast.warning(`${doc.type} marked as Rejected.`)
  } catch (e) {
    toast.error(parseApiError(e).message, 'Rejection Failed')
  } finally {
    verifyingDocType.value = null
  }
}

const handleResumeReview = async () => {
  if (!property.value) return
  submittingDecision.value = true
  try {
    await propertyStore.assessorResumeReview(
      property.value.id,
      decision.value.remarks.trim() || undefined,
    )
    decision.value.action = null
    toast.success(`Review resumed for ${property.value.intakeRef}.`)
    void propertyStore.fetchSummary()
    void loadAudit()
  } catch (e) {
    toast.error(parseApiError(e).message, 'Resume Failed')
  } finally {
    submittingDecision.value = false
  }
}

const confirmDecision = async () => {
  if (!property.value || !decision.value.action) return
  const id = property.value.id
  submittingDecision.value = true

  try {
    if (decision.value.action === 'approve') {
      await propertyStore.assessorApprove(
        id,
        decision.value.remarks.trim() || 'Application approved and Property Master Record established',
        decision.value.pin.trim(),
        decision.value.arpNumber.trim() || undefined,
        {
          mappingReference: decision.value.mappingReference.trim() || undefined,
          ocularInspectionDate: decision.value.ocularInspectionDate || undefined,
          boundariesVerified: decision.value.boundariesVerified,
        },
      )
      toast.success(`Registration ${property.value.intakeRef} approved and Property Master Record established.`)
      void propertyStore.fetchSummary()
      router.push('/assessor/dashboard')
    } else if (decision.value.action === 'hold') {
      if (decision.value.remarks.trim().length < 3) return
      await propertyStore.assessorHold(id, decision.value.remarks.trim())
      decision.value.action = null
      decision.value.remarks = ''
      toast.info(`Registration ${property.value.intakeRef} placed On Hold.`)
      void propertyStore.fetchSummary()
      void loadAudit()
    } else if (decision.value.action === 'return') {
      if (decision.value.remarks.trim().length < 3) return
      await propertyStore.assessorReturn(id, decision.value.remarks.trim())
      toast.warning(`Registration ${property.value.intakeRef} returned to clerk for correction.`)
      void propertyStore.fetchSummary()
      showDeficiencyNotice.value = true
    } else if (decision.value.action === 'reject') {
      if (decision.value.remarks.trim().length < 3) return
      await propertyStore.assessorReject(id, decision.value.remarks.trim())
      toast.info(`Registration ${property.value.intakeRef} rejected.`)
      void propertyStore.fetchSummary()
      showDeficiencyNotice.value = true
    }
  } catch (e) {
    toast.error(parseApiError(e).message, 'Decision Failed')
  } finally {
    submittingDecision.value = false
  }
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
</script>
