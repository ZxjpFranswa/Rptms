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
              <span
                v-if="property.assessmentSummary?.tdNumber"
                class="px-2.5 py-1 rounded-full text-xs font-mono font-bold bg-primary-100 text-primary-900 dark:bg-primary-900/50 dark:text-primary-200"
              >
                TD: {{ property.assessmentSummary.tdNumber }}
              </span>
            </div>
            <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">
              {{ property.taxpayerName }} · {{ property.property?.propertyKind || 'Land' }} ({{ property.propertyType }}) · Brgy. {{ property.barangay || 'Missing' }}
              <template v-if="property.assessmentSummary">
                · AV: <strong class="font-mono text-emerald-700 dark:text-emerald-400">{{ peso(property.assessmentSummary.totalAssessedValue) }}</strong>
              </template>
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
                <template v-if="property.technical?.buildings?.length">
                  ({{ property.technical.buildings.length }})
                </template>
              </h4>
              <div v-if="property.technical?.buildings?.length" class="space-y-3">
                <div
                  v-for="(bldg, bIdx) in property.technical.buildings"
                  :key="bIdx"
                  class="p-4 rounded-xl border border-purple-200 dark:border-purple-800/70 bg-purple-50/30 dark:bg-purple-950/20 space-y-3"
                >
                  <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-purple-100 text-purple-800 dark:bg-purple-900/60 dark:text-purple-200">
                    BUILDING #{{ bIdx + 1 }}
                  </span>
                  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <InfoField label="Classification" :value="bldg.classification || property.property?.landClassification" />
                    <InfoField label="Actual Use" :value="bldg.actualUse || property.property?.actualUse" />
                    <InfoField label="Structural Type" :value="bldg.structuralType" />
                    <InfoField
                      label="Total Floor Area (all storeys)"
                      :value="bldg.buildingArea ? `${bldg.buildingArea} sq.m` : ''"
                    />
                    <InfoField label="Number of Storeys" :value="bldg.floors != null && bldg.floors !== '' ? String(bldg.floors) : ''" />
                    <InfoField
                      label="Year Built"
                      :value="
                        bldg.yearBuilt
                          ? `${bldg.yearBuilt} (Age: ${Math.max(0, new Date().getFullYear() - Number(bldg.yearBuilt))} yr${Math.max(0, new Date().getFullYear() - Number(bldg.yearBuilt)) === 1 ? '' : 's'})`
                          : ''
                      "
                    />
                  </div>
                </div>
              </div>
              <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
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

          <!-- Tab 4: Supporting Documents (Review-by-Exception) -->
          <div v-if="activeTab === 4" class="space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
              <div>
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">Supporting Documents</h3>
                <p class="text-xs text-gray-600 dark:text-gray-400">
                  Review-by-exception: required documents were pre-verified at intake by the Assessment Clerk. Spot-check via Preview and use <strong>Override / Reject</strong> only if you find a discrepancy.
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

            <div
              v-if="unverifiedRequired.length === 0 && rejectedDocs.length === 0"
              class="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 text-xs text-emerald-900 dark:text-emerald-200"
            >
              <strong>✓ Verified by Assessment Clerk:</strong> All required documents are already verified. No redundant re-clicking is required — proceed directly to <strong>Appraisal &amp; Valuation</strong> or <strong>Decision</strong> unless you need to override/reject a file.
            </div>

            <div class="space-y-3">
              <DocumentRow
                v-for="doc in visibleDocuments"
                :key="doc.type"
                :document="doc"
                :title-type="property.property?.titleType"
                :building-count="effectiveBuildingCount"
                :plants-trees-count="effectivePlantsTreesCount"
                :required="requiredList.includes(doc.type)"
                :show-verify="property.status === 'Under_Review' || property.status === 'On_Hold'"
                :review-by-exception="true"
                :busy="verifyingDocType === doc.type"
                @view="onViewDocument"
                @verify="verifyDocument"
                @reject="openRejectDocModal"
              />
            </div>
          </div>

          <!-- Tab 5: Appraisal & Valuation (Embedded AssessmentPanel) -->
          <div v-if="activeTab === 5" class="space-y-4">
            <AssessmentPanel
              :application-id="property.id"
              role="assessor"
              :hide-decision-panel="true"
              :barangay="property.location?.barangay || property.barangay || ''"
              :default-pin="property.property?.pin || ''"
              :default-arp="property.property?.arpNumber || ''"
              :default-classification="property.property?.landClassification || property.propertyType || 'Residential'"
              :default-actual-use="property.property?.actualUse || ''"
              :default-area="property.property?.totalAreaSqm ?? toAreaSqm(property.property?.totalArea, property.property?.areaUnit)"
              :default-buildings="property.technical?.buildings ?? []"
              :default-plants-trees="property.technical?.plantsTrees ?? []"
              :tax-exempt="!!property.taxExempt"
              :exemption-claim-status="property.exemptionClaimStatus"
              :exemption-notes="property.exemptionNotes ?? null"
              @changed="loadPropertyQuiet"
            />
          </div>

          <!-- Tab 6: Chronological Decision & Audit History -->
          <div v-if="activeTab === 6" class="space-y-6">
            <div class="space-y-4">
              <h3 class="text-lg font-bold text-gray-900 dark:text-white">Decision &amp; Status History</h3>
              <StatusHistoryTimeline :items="property.statusHistory" />
            </div>

            <div class="pt-5 border-t border-gray-200 dark:border-gray-700 space-y-3">
              <h4 class="text-sm font-bold text-gray-900 dark:text-white">Field &amp; Document Audit Trail</h4>
              <div v-if="auditLoading" class="text-xs text-gray-500">Loading audit trail…</div>
              <div v-else-if="auditEntries.length === 0" class="text-xs text-gray-500">No audit entries recorded yet.</div>
              <div v-else class="space-y-2.5">
                <div
                  v-for="entry in auditEntries"
                  :key="entry.id"
                  class="p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/40 text-xs space-y-2"
                >
                  <div class="flex items-center justify-between gap-2 flex-wrap">
                    <span class="font-bold text-gray-900 dark:text-white">{{ entry.action }}</span>
                    <span class="text-gray-500 dark:text-gray-400">{{ formatDateTime(entry.timestamp) }}</span>
                  </div>
                  <p class="text-gray-600 dark:text-gray-400 break-words">
                    By <strong class="text-gray-800 dark:text-gray-200">{{ entry.user }}</strong>
                    <span v-if="entry.userRole"> ({{ entry.userRole }})</span>
                    <template v-if="entry.newValue"> · {{ formatAuditSummaryText(entry.newValue) }}</template>
                  </p>

                  <!-- Human-Readable Field & Document Change Details (No Raw JSON) -->
                  <div
                    v-if="auditDetailRows(entry).length > 0"
                    class="rounded-lg border border-gray-200/80 dark:border-gray-700 bg-white dark:bg-gray-800/80 p-3 space-y-2"
                  >
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-5 gap-y-2">
                      <div
                        v-for="row in visibleAuditDetailRows(entry)"
                        :key="row.key"
                        :class="row.fullWidth ? 'sm:col-span-2' : ''"
                        class="min-w-0 space-y-0.5"
                      >
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                          {{ row.label }}
                        </p>

                        <!-- Before -> After change -->
                        <div v-if="row.kind === 'changed'" class="flex items-center gap-1.5 flex-wrap text-xs">
                          <span class="px-1.5 py-0.5 rounded bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 line-through break-words">
                            {{ row.before }}
                          </span>
                          <span class="text-gray-400" aria-hidden="true">→</span>
                          <span class="px-1.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-200 font-semibold break-words">
                            {{ row.after }}
                          </span>
                        </div>

                        <!-- Removed value -->
                        <p
                          v-else-if="row.kind === 'removed'"
                          class="inline-block px-1.5 py-0.5 rounded bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 line-through break-words"
                        >
                          {{ row.before }}
                        </p>

                        <!-- Added / recorded value -->
                        <p v-else class="text-gray-800 dark:text-gray-200 font-medium break-words">
                          {{ row.after }}
                        </p>
                      </div>
                    </div>

                    <button
                      v-if="auditDetailRows(entry).length > 6"
                      type="button"
                      class="text-[11px] font-semibold text-primary-700 dark:text-primary-400 hover:underline pt-1"
                      @click="toggleAuditExpanded(entry.id)"
                    >
                      {{
                        expandedAuditIds[entry.id]
                          ? 'Show fewer details'
                          : `Show all ${auditDetailRows(entry).length} details`
                      }}
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Tab 7: Assessor Decision, Valuation Recap & 1-Step TD Issuance -->
          <div v-if="activeTab === 7" class="space-y-6">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">Municipal Assessor Decision &amp; Tax Declaration Sign-Off</h3>

            <div
              v-if="property.status !== 'Under_Review' && property.status !== 'On_Hold'"
              class="p-4 bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 rounded-xl text-sm text-gray-700 dark:text-gray-300 space-y-1"
            >
              <p class="font-semibold">
                This registration is not currently awaiting review (status: {{ property.status.replace(/_/g, ' ') }}).
              </p>
              <p v-if="property.assessmentSummary?.tdNumber" class="text-xs font-semibold text-emerald-700 dark:text-emerald-400">
                Issued Tax Declaration: {{ property.assessmentSummary.tdNumber }}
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
                    Pre-Approval Readiness Check (Review-by-Exception)
                  </p>
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs font-semibold">
                    <div :class="unverifiedRequired.length === 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-300'">
                      {{ unverifiedRequired.length === 0 ? '✓ Required documents verified (Clerk)' : `✗ Unverified required docs: ${unverifiedRequired.join(', ')}` }}
                    </div>
                    <div :class="rejectedDocs.length === 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'">
                      {{ rejectedDocs.length === 0 ? '✓ Zero rejected documents' : `✗ Rejected docs: ${rejectedDocs.map((d) => d.type).join(', ')}` }}
                    </div>
                    <div :class="pinConfirmedAndValid ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-300'">
                      {{
                        pinConfirmedAndValid
                          ? `✓ Valid BLGF PIN (${decision.pin.trim()})`
                          : decision.pin.trim() === ''
                            ? '✗ BLGF PIN missing — override below to assign'
                            : '✗ PIN format invalid (use e.g. 026-20-0001-001-01)'
                      }}
                    </div>
                    <div :class="appraisalReadyForApproval ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-300'">
                      {{
                        !property.assessmentSummary || (property.assessmentSummary.itemsCount ?? 0) === 0
                          ? '✗ Appraisal valuation missing'
                          : (property.assessmentSummary.unpricedCustomPlantsCount ?? 0) > 0
                            ? `✗ ${property.assessmentSummary.unpricedCustomPlantsCount} custom plant(s) need Assessor unit pricing`
                            : '✓ Appraisal & valuation complete'
                      }}
                    </div>
                    <div :class="!duplicateCheck?.hasBlocking ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'">
                      {{ !duplicateCheck?.hasBlocking ? '✓ No blocking duplicate conflicts' : '✗ Blocking duplicate conflict detected' }}
                    </div>
                  </div>
                </div>

                <!-- Valuation & Taxability Recap Card -->
                <div class="p-4 rounded-xl border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/30 dark:bg-emerald-950/20 space-y-3">
                  <div class="flex items-center justify-between gap-2 flex-wrap">
                    <p class="text-xs font-bold uppercase tracking-wide text-emerald-900 dark:text-emerald-300">
                      Valuation &amp; Taxability Summary (Issued into Tax Declaration upon Approval)
                    </p>
                    <button
                      type="button"
                      class="text-xs font-semibold text-primary-700 dark:text-primary-400 hover:underline"
                      @click="activeTab = 5"
                    >
                      Review / Adjust Appraisal →
                    </button>
                  </div>
                  <div v-if="property.assessmentSummary" class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                    <div>
                      <p class="text-gray-500 dark:text-gray-400">Total Market Value</p>
                      <p class="text-sm font-bold font-mono text-gray-900 dark:text-white mt-0.5">
                        {{ peso(property.assessmentSummary.totalMarketValue) }}
                      </p>
                    </div>
                    <div>
                      <p class="text-gray-500 dark:text-gray-400">Total Assessed Value</p>
                      <p class="text-sm font-bold font-mono text-emerald-800 dark:text-emerald-300 mt-0.5">
                        {{ peso(property.assessmentSummary.totalAssessedValue) }}
                      </p>
                    </div>
                    <div>
                      <p class="text-gray-500 dark:text-gray-400">Official Taxability</p>
                      <p class="text-sm font-bold mt-0.5" :class="property.assessmentSummary.taxabilityStatus === 'Exempt' ? 'text-amber-700 dark:text-amber-300' : 'text-gray-900 dark:text-white'">
                        {{ property.assessmentSummary.taxabilityStatus || 'Taxable' }}
                      </p>
                    </div>
                    <div>
                      <p class="text-gray-500 dark:text-gray-400">Effectivity</p>
                      <p class="text-sm font-bold text-gray-900 dark:text-white mt-0.5">
                        Q{{ property.assessmentSummary.effectiveQuarter ?? 1 }} {{ property.assessmentSummary.effectiveYear ?? new Date().getFullYear() }}
                      </p>
                    </div>
                  </div>
                  <p v-else class="text-xs text-red-700 dark:text-red-300 font-medium">
                    No appraisal record linked yet. Return this application to the Assessment Clerk so they can prepare the valuation draft.
                  </p>
                  <div
                    v-if="(property.assessmentSummary?.unpricedCustomPlantsCount ?? 0) > 0"
                    class="p-2.5 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 flex items-center justify-between gap-2 text-xs text-amber-900 dark:text-amber-200"
                  >
                    <span>
                      <strong>Action Required:</strong> Set the unit value for {{ property.assessmentSummary?.unpricedCustomPlantsCount }} custom ("Other") plant/tree item(s) before approving.
                    </span>
                    <button
                      type="button"
                      class="px-2.5 py-1 rounded bg-amber-600 hover:bg-amber-700 text-white font-semibold whitespace-nowrap"
                      @click="activeTab = 5"
                    >
                      Price Now →
                    </button>
                  </div>
                </div>

                <!-- Clerk-Assigned PIN, ARP & Mapping Summary (Read-Only with Optional Override) -->
                <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 space-y-4">
                  <div class="flex items-center justify-between gap-2 flex-wrap">
                    <p class="text-xs font-bold uppercase tracking-wide text-gray-700 dark:text-gray-300">
                      Clerk-Assigned Property Identifiers &amp; Mapping Summary
                    </p>
                    <button
                      type="button"
                      class="text-xs font-semibold text-primary-700 dark:text-primary-400 hover:underline"
                      @click="overrideIdentifiers = !overrideIdentifiers"
                    >
                      {{ overrideIdentifiers ? 'Hide Override Fields' : 'Override Identifiers / Mapping' }}
                    </button>
                  </div>

                  <div v-if="!overrideIdentifiers" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 text-xs">
                    <div>
                      <p class="text-gray-500 dark:text-gray-400">Assigned BLGF PIN</p>
                      <p class="font-mono font-bold text-gray-900 dark:text-white mt-0.5">{{ decision.pin || 'Not assigned' }}</p>
                    </div>
                    <div>
                      <p class="text-gray-500 dark:text-gray-400">ARP Number</p>
                      <p class="font-mono font-semibold text-gray-900 dark:text-white mt-0.5">{{ decision.arpNumber || '—' }}</p>
                    </div>
                    <div>
                      <p class="text-gray-500 dark:text-gray-400">Tax Map / TMCR Ref</p>
                      <p class="font-semibold text-gray-900 dark:text-white mt-0.5">{{ decision.mappingReference || '—' }}</p>
                    </div>
                    <div>
                      <p class="text-gray-500 dark:text-gray-400">Ocular Inspection Date</p>
                      <p class="font-semibold text-gray-900 dark:text-white mt-0.5">{{ decision.ocularInspectionDate || '—' }}</p>
                    </div>
                    <div>
                      <p class="text-gray-500 dark:text-gray-400">Boundaries Verified</p>
                      <p class="font-semibold text-gray-900 dark:text-white mt-0.5">{{ decision.boundariesVerified ? 'Yes' : 'Not marked' }}</p>
                    </div>
                  </div>

                  <template v-else>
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
                  </template>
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
                  Approve &amp; Issue TD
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
                  Approval is blocked until all items in the Pre-Approval Readiness Check above pass.
                </p>
                <p v-if="property.taxExempt && property.assessmentSummary?.taxabilityStatus !== 'Exempt'" class="text-xs text-amber-900 dark:text-amber-200">
                  Note: The declarant claimed tax exemption, while official taxability is currently <strong>Taxable</strong>. If exempt under RA 7160 Sec. 234, update Taxability in the <strong>Appraisal &amp; Valuation</strong> tab before issuing the Tax Declaration.
                </p>
                <label class="flex items-center gap-3 cursor-pointer">
                  <input
                    v-model="decision.activateNow"
                    type="checkbox"
                    :disabled="!canApprove"
                    class="w-4 h-4 rounded border-gray-300 text-primary-600"
                  />
                  <span class="text-sm text-emerald-900 dark:text-emerald-200">
                    I confirm the property details, BLGF PIN, supporting documents, and appraisal valuation to establish the official Property Master Record and issue the Tax Declaration.
                  </span>
                </label>
                <button
                  type="button"
                  class="w-full px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-lg disabled:opacity-50 disabled:cursor-not-allowed transition"
                  :disabled="!canApprove || !decision.activateNow || submittingDecision"
                  @click="confirmDecision"
                >
                  {{ submittingDecision ? 'Approving & Issuing Tax Declaration...' : 'Confirm, Approve & Issue Tax Declaration' }}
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
import AssessmentPanel from '@/components/assessment/AssessmentPanel.vue'
import LandPhotosGallery from '@/components/assessment/LandPhotosGallery.vue'
import FormInput from '@/components/forms/FormInput.vue'
import StatusBadge from '@/components/common/StatusBadge.vue'
import ConfirmDialog from '@/components/clerk/ConfirmDialog.vue'
import StatusHistoryTimeline from '@/components/registration/StatusHistoryTimeline.vue'
import DeficiencyNoticeModal from '@/components/registration/DeficiencyNoticeModal.vue'
import {
  getVisibleDocuments,
  mergeDocumentsFromServer,
  rejectedDocumentsList,
  unverifiedRequiredDocuments,
} from '@/utils/documents'
import {
  formatAreaDisplay,
  isValidPinFormat,
  requiredDocumentTypesFor,
  toAreaSqm,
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
const overrideIdentifiers = ref(false)

const tabs = [
  'Owner & Declarant',
  'Property & Legal',
  'Location',
  'Technical & Photos',
  'Documents',
  'Appraisal & Valuation',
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

const effectiveBuildingCount = computed(() => {
  if (property.value?.property?.propertyKind !== 'Land with Improvements') return 0
  return Math.max(
    1,
    Number(property.value?.technical?.declaredBuildingCount ?? 0),
    property.value?.technical?.buildings?.length ?? 0,
  )
})

const effectivePlantsTreesCount = computed(() =>
  Math.max(
    Number(property.value?.technical?.declaredPlantsTreesCount ?? 0),
    property.value?.technical?.plantsTrees?.length ?? 0,
  ),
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
        effectiveBuildingCount.value,
      ),
)

const visibleDocuments = computed(() => {
  if (!property.value) return []
  const merged = mergeDocumentsFromServer(property.value.documents)
  return getVisibleDocuments(merged, {
    titleType: property.value.property?.titleType,
    propertyKind: property.value.property?.propertyKind ?? 'Land',
    hasPlantsTrees: effectivePlantsTreesCount.value > 0,
    buildingCount: effectiveBuildingCount.value,
    plantsTreesCount: effectivePlantsTreesCount.value,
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
        effectiveBuildingCount.value,
      ),
)

const rejectedDocs = computed(() => rejectedDocumentsList(visibleDocuments.value))

const verifiedRequiredCount = computed(() =>
  Math.max(0, requiredList.value.length - unverifiedRequired.value.length),
)

const pinConfirmedAndValid = computed(
  () => decision.value.pin.trim() !== '' && isValidPinFormat(decision.value.pin),
)

const appraisalReadyForApproval = computed(() => {
  const s = property.value?.assessmentSummary
  if (!s) return false
  if ((s.itemsCount ?? 0) < 1) return false
  if ((s.unpricedCustomPlantsCount ?? 0) > 0) return false
  return true
})

const canApprove = computed(
  () =>
    unverifiedRequired.value.length === 0 &&
    rejectedDocs.value.length === 0 &&
    pinConfirmedAndValid.value &&
    appraisalReadyForApproval.value &&
    !duplicateCheck.value?.hasBlocking,
)

const peso = (v: number | string | undefined | null) =>
  new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(Number(v ?? 0))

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

const loadPropertyQuiet = async () => {
  try {
    await propertyStore.fetchRegistrationById(propertyId.value)
    void loadAudit()
  } catch {
    // non-fatal background refresh
  }
}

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
    overrideIdentifiers.value = !decision.value.pin.trim() || !isValidPinFormat(decision.value.pin)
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
      const updated = await propertyStore.assessorApprove(
        id,
        decision.value.remarks.trim() || 'Application approved, Property Master Record established, and Tax Declaration issued',
        decision.value.pin.trim(),
        decision.value.arpNumber.trim() || undefined,
        {
          mappingReference: decision.value.mappingReference.trim() || undefined,
          ocularInspectionDate: decision.value.ocularInspectionDate || undefined,
          boundariesVerified: decision.value.boundariesVerified,
        },
      )
      const tdNum = updated?.assessmentSummary?.tdNumber
      toast.success(
        tdNum
          ? `Approved ${property.value.intakeRef} — Master Property activated and Tax Declaration ${tdNum} issued.`
          : `Registration ${property.value.intakeRef} approved and Property Master Record established.`,
      )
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

// Human-readable Audit Trail formatters (replaces raw JSON display)
const expandedAuditIds = ref<Record<string, boolean>>({})

const toggleAuditExpanded = (id: string) => {
  expandedAuditIds.value[id] = !expandedAuditIds.value[id]
}

const AUDIT_HIDDEN_KEYS = new Set([
  'storage_folder',
  'storage_path',
  'sha256_hash',
  'original_file_name',
  'application_id',
  'property_id',
])

const AUDIT_FIELD_LABELS: Record<string, string> = {
  status: 'Status',
  remarks: 'Remarks',
  reason: 'Reason',
  hold_reason: 'Hold Reason',
  correction_notes: 'Correction Notes',
  document_type: 'Document Type',
  file_name: 'File Name',
  version: 'Version',
  document_ref_no: 'Reference No.',
  issued_date: 'Issued Date',
  is_certified_true_copy: 'Certified True Copy',
  upload_status: 'Document Status',
  review_remarks: 'Verification Note',
  rejection_remarks: 'Rejection Reason',
  taxpayer_name: 'Declared Owner',
  property_type: 'Property Type',
  barangay: 'Barangay',
  street: 'Street',
  sitio_purok: 'Sitio / Purok',
  pin: 'BLGF PIN',
  arp_number: 'ARP Number',
  td_number: 'Tax Declaration No.',
  title_type: 'Title Type',
  title_number: 'Title Number',
  title_date: 'Title Date',
  survey_number: 'Survey Number',
  cadastral_lot_no: 'Cadastral Lot No.',
  block_no: 'Block No.',
  property_kind: 'Property Kind',
  land_classification: 'Classification',
  actual_use: 'Actual Use',
  total_area: 'Total Area',
  area_unit: 'Area Unit',
  declared_market_value: 'Declared Market Value',
  total_market_value: 'Total Market Value',
  total_assessed_value: 'Total Assessed Value',
  tax_exempt: 'Tax Exemption Claim',
  exemption_claim_status: 'Exemption Claim Status',
  exemption_notes: 'Exemption Basis',
  taxability_status: 'Taxability',
  record_status: 'Record Status',
  north_boundary: 'North Boundary',
  south_boundary: 'South Boundary',
  east_boundary: 'East Boundary',
  west_boundary: 'West Boundary',
  mapping_reference: 'Tax Map Reference',
  ocular_inspection_date: 'Ocular Inspection Date',
  boundaries_verified: 'Boundaries Verified',
  technical_verification_notes: 'Field Verification Notes',
  has_source_conflict: 'Source Conflict',
  source_conflict_notes: 'Conflict Notes',
  is_owner_declarant: 'Owner Filing Personally',
  declarant_capacity: 'Declarant Capacity',
  declarant_name: 'Declarant Name',
  declarant_address: 'Declarant Address',
  declarant_contact: 'Declarant Contact',
  sworn_statement_no: 'Sworn Statement No.',
  sworn_statement_date: 'Sworn Statement Date',
  prior_record_search_confirmed: 'Prior Record Check',
  buildings: 'Buildings',
  plants_trees: 'Plants / Trees',
}

const AUDIT_MONEY_KEYS = new Set([
  'declared_market_value',
  'total_market_value',
  'total_assessed_value',
])

const AUDIT_STATUS_LABELS: Record<string, string> = {
  Pending_Intake: 'Pending Intake',
  Under_Review: 'Under Review',
  UnderReview: 'Under Review',
  On_Hold: 'On Hold',
  Verified_Claim: 'Verified Claim',
  Not_Established: 'Not Established',
  Pending_Review: 'Pending Review',
}

const AUDIT_FULL_WIDTH_KEYS = new Set([
  'remarks',
  'reason',
  'hold_reason',
  'correction_notes',
  'review_remarks',
  'rejection_remarks',
  'exemption_notes',
  'technical_verification_notes',
  'source_conflict_notes',
  'file_name',
])

const formatAuditFieldLabel = (key: string): string => {
  if (AUDIT_FIELD_LABELS[key]) return AUDIT_FIELD_LABELS[key]
  return key
    .replace(/([a-z])([A-Z])/g, '$1 $2')
    .replace(/_/g, ' ')
    .replace(/\b\w/g, (ch) => ch.toUpperCase())
}

const isAuditValueEmpty = (val: unknown): boolean =>
  val === null || val === undefined || (typeof val === 'string' && val.trim() === '')

const formatAuditFieldValue = (key: string, val: unknown): string => {
  if (isAuditValueEmpty(val)) return 'None'
  if (typeof val === 'boolean') return val ? 'Yes' : 'No'
  if (key === 'version' && (typeof val === 'number' || typeof val === 'string')) {
    return `v${val}`
  }
  if (AUDIT_MONEY_KEYS.has(key) && !Number.isNaN(Number(val))) {
    return peso(Number(val))
  }
  if (typeof val === 'string') {
    const trimmed = val.trim()
    return AUDIT_STATUS_LABELS[trimmed] ?? trimmed
  }
  if (typeof val === 'number') {
    return val.toLocaleString('en-PH')
  }
  if (Array.isArray(val)) {
    if (val.length === 0) return 'None'
    if (val.every((item) => typeof item !== 'object' || item === null)) {
      return val.map((item) => formatAuditFieldValue('', item)).join(', ')
    }
    return `${val.length} item${val.length === 1 ? '' : 's'}`
  }
  if (typeof val === 'object') {
    const entries = Object.entries(val as Record<string, unknown>)
      .filter(([, v]) => !isAuditValueEmpty(v))
      .map(([k, v]) => `${formatAuditFieldLabel(k)}: ${formatAuditFieldValue(k, v)}`)
    return entries.length > 0 ? entries.join(' · ') : 'None'
  }
  return String(val)
}

const formatAuditSummaryText = (text: string): string =>
  text
    .replace(/\bPending_Intake\b/g, 'Pending Intake')
    .replace(/\bUnder_Review\b/g, 'Under Review')
    .replace(/\bUnderReview\b/g, 'Under Review')
    .replace(/\bOn_Hold\b/g, 'On Hold')
    .replace(/\bVerified_Claim\b/g, 'Verified Claim')
    .replace(/\bNot_Established\b/g, 'Not Established')

interface AuditDetailRow {
  key: string
  label: string
  kind: 'changed' | 'added' | 'removed'
  before?: string
  after?: string
  fullWidth: boolean
}

const auditDetailRows = (entry: AuditLog): AuditDetailRow[] => {
  const oldObj = entry.oldValues && typeof entry.oldValues === 'object' ? entry.oldValues : null
  const newObj = entry.newValues && typeof entry.newValues === 'object' ? entry.newValues : null
  if (!oldObj && !newObj) return []

  const keys = Array.from(
    new Set([...(oldObj ? Object.keys(oldObj) : []), ...(newObj ? Object.keys(newObj) : [])]),
  ).filter((k) => !AUDIT_HIDDEN_KEYS.has(k))

  const rows: AuditDetailRow[] = []
  for (const key of keys) {
    const hasOld = !!oldObj && Object.prototype.hasOwnProperty.call(oldObj, key)
    const hasNew = !!newObj && Object.prototype.hasOwnProperty.call(newObj, key)
    const rawOld = hasOld ? oldObj![key] : undefined
    const rawNew = hasNew ? newObj![key] : undefined
    const label = formatAuditFieldLabel(key)

    if (hasOld && hasNew) {
      const before = formatAuditFieldValue(key, rawOld)
      const after = formatAuditFieldValue(key, rawNew)
      if (before === after) continue
      rows.push({
        key,
        label,
        kind: 'changed',
        before,
        after,
        fullWidth: AUDIT_FULL_WIDTH_KEYS.has(key) || before.length > 42 || after.length > 42,
      })
    } else if (hasNew) {
      if (isAuditValueEmpty(rawNew)) continue
      const after = formatAuditFieldValue(key, rawNew)
      rows.push({
        key,
        label,
        kind: 'added',
        after,
        fullWidth: AUDIT_FULL_WIDTH_KEYS.has(key) || after.length > 52,
      })
    } else if (hasOld) {
      if (isAuditValueEmpty(rawOld)) continue
      const before = formatAuditFieldValue(key, rawOld)
      rows.push({
        key,
        label,
        kind: 'removed',
        before,
        fullWidth: AUDIT_FULL_WIDTH_KEYS.has(key) || before.length > 52,
      })
    }
  }

  return rows
}

const visibleAuditDetailRows = (entry: AuditLog): AuditDetailRow[] => {
  const all = auditDetailRows(entry)
  if (expandedAuditIds.value[entry.id] || all.length <= 6) return all
  return all.slice(0, 6)
}
</script>
