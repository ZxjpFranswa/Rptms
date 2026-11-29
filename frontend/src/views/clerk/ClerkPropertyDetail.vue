<template>
  <div class="p-4 sm:p-6">
    <!-- Loading Skeleton -->
    <div
      v-if="loading"
      class="max-w-5xl mx-auto space-y-4 animate-pulse"
      aria-busy="true"
    >
      <div class="h-8 w-1/3 bg-gray-200 dark:bg-gray-700 rounded-lg" />
      <div class="h-24 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700" />
      <div class="h-64 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700" />
    </div>

    <!-- Error State -->
    <div
      v-else-if="loadError"
      class="max-w-xl mx-auto bg-white dark:bg-gray-800 rounded-xl border border-red-200 dark:border-red-800 p-8 text-center space-y-4"
    >
      <p class="text-base font-bold text-red-700 dark:text-red-300">Unable to load registration record</p>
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
          to="/clerk/registrations"
          class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600 rounded-lg"
        >
          Back to Registrations
        </router-link>
      </div>
    </div>

    <!-- Main Detail -->
    <div v-else-if="property" class="max-w-5xl mx-auto space-y-6">
      <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
          <router-link
            to="/clerk/registrations"
            class="text-sm font-medium text-primary-700 dark:text-primary-400 hover:underline"
          >
            ← Back to Registration Queue
          </router-link>
          <div class="flex items-center gap-3 flex-wrap mt-2">
            <h2 class="text-2xl font-bold text-gray-900 dark:text-white font-mono">
              {{ property.intakeRef }}
            </h2>
            <StatusBadge :status="property.status" size="md" />
            <span
              v-if="property.submissionChannel === 'taxpayer_portal'"
              class="px-2.5 py-1 rounded-full text-xs font-semibold bg-indigo-100 text-indigo-800 dark:bg-indigo-900/50 dark:text-indigo-200"
            >
              Online Taxpayer Portal
            </span>
            <span
              v-if="property.propertyRecord"
              class="px-2.5 py-1 rounded-full text-xs font-mono font-bold bg-emerald-100 text-emerald-900 dark:bg-emerald-900/50 dark:text-emerald-200"
            >
              Property PIN: {{ property.propertyRecord.pin }}
            </span>
          </div>
          <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">
            {{ property.taxpayerName }} · {{ property.property?.propertyKind || 'Land' }} ({{ property.propertyType }}) · {{ property.barangay || 'No Barangay' }}
          </p>
        </div>

        <div class="flex flex-wrap gap-2">
          <button
            v-if="property.status !== 'Draft'"
            type="button"
            class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700 rounded-lg transition"
            @click="showReceivingSlip = true"
          >
            <PrinterIcon class="w-4 h-4" />
            Receiving Slip
          </button>
          <button
            v-if="property.status === 'Returned' || property.status === 'Rejected'"
            type="button"
            class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-amber-800 dark:text-amber-200 bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 hover:bg-amber-100 dark:hover:bg-amber-900/50 rounded-lg transition"
            @click="showDeficiencyNotice = true"
          >
            <PrinterIcon class="w-4 h-4" />
            {{ property.status === 'Rejected' ? 'Rejection Notice' : 'Deficiency Notice' }}
          </button>
        </div>
      </div>

      <!-- Status & Alert Banners -->
      <div
        v-if="property.status === 'Pending_Intake'"
        class="p-4 sm:p-5 bg-indigo-50/90 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 rounded-xl space-y-4"
      >
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
          <div class="space-y-1">
            <div class="flex items-center gap-2 flex-wrap">
              <p class="text-sm font-bold text-indigo-950 dark:text-indigo-200">
                Automated Pre-Intake Screening — Online Taxpayer Submission
              </p>
              <span
                v-if="intakeScreening"
                :class="[
                  'px-2 py-0.5 rounded-full text-[11px] font-bold uppercase tracking-wide',
                  intakeScreening.verdict === 'ready'
                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-200'
                    : intakeScreening.verdict === 'needs_review'
                      ? 'bg-amber-100 text-amber-900 dark:bg-amber-900/60 dark:text-amber-200'
                      : 'bg-red-100 text-red-800 dark:bg-red-900/60 dark:text-red-200',
                ]"
              >
                {{
                  intakeScreening.verdict === 'ready'
                    ? `Ready (${intakeScreening.score}%)`
                    : intakeScreening.verdict === 'needs_review'
                      ? `Needs Quick Review (${intakeScreening.score}%)`
                      : `Blocked (${intakeScreening.score}%)`
                }}
              </span>
            </div>
            <p class="text-xs sm:text-sm text-indigo-900 dark:text-indigo-200">
              {{
                intakeScreening?.summary ||
                  'Running automated duplicate, checklist, and file integrity checks...'
              }}
            </p>
            <p v-if="flaggedDocCount > 0" class="text-xs font-semibold text-red-700 dark:text-red-300">
              {{ flaggedDocCount }} document{{ flaggedDocCount === 1 ? '' : 's' }} currently flagged for taxpayer replacement.
            </p>
          </div>

          <div class="flex flex-wrap gap-2 flex-shrink-0">
            <button
              type="button"
              :disabled="fastTracking || intakeScreening?.verdict === 'blocked'"
              class="px-4 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-lg shadow-sm transition"
              @click="handleFastTrack"
            >
              {{ fastTracking ? 'Fast-Tracking...' : '⚡ 1-Click Fast-Track to Assessor' }}
            </button>
            <button
              type="button"
              class="px-3.5 py-2 text-xs font-semibold text-indigo-900 dark:text-indigo-100 bg-white dark:bg-gray-800 border border-indigo-300 dark:border-indigo-700 hover:bg-indigo-100/60 rounded-lg transition"
              @click="activeTab = 4"
            >
              Inspect Documents
            </button>
            <button
              type="button"
              class="px-3.5 py-2 text-xs font-semibold text-amber-800 dark:text-amber-200 bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 hover:bg-amber-100 rounded-lg transition"
              @click="openReturnToTaxpayerConfirm(property)"
            >
              Return to Taxpayer
            </button>
          </div>
        </div>

        <div
          v-if="intakeScreening?.checks?.length"
          class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2.5 pt-2 border-t border-indigo-200/70 dark:border-indigo-800/70"
        >
          <div
            v-for="chk in intakeScreening.checks"
            :key="chk.key"
            class="p-2.5 rounded-lg bg-white/85 dark:bg-gray-900/70 border text-xs space-y-0.5"
            :class="
              chk.status === 'pass'
                ? 'border-emerald-200 dark:border-emerald-800/70'
                : chk.status === 'warn'
                  ? 'border-amber-300 dark:border-amber-800'
                  : 'border-red-300 dark:border-red-800'
            "
          >
            <div class="flex items-center justify-between gap-1.5 font-semibold">
              <span class="text-gray-900 dark:text-white">{{ chk.label }}</span>
              <span
                :class="
                  chk.status === 'pass'
                    ? 'text-emerald-700 dark:text-emerald-400'
                    : chk.status === 'warn'
                      ? 'text-amber-700 dark:text-amber-300'
                      : 'text-red-700 dark:text-red-400'
                "
              >
                {{ chk.status === 'pass' ? '✓ Pass' : chk.status === 'warn' ? '⚠ Warn' : '✗ Fail' }}
              </span>
            </div>
            <p class="text-[11px] text-gray-600 dark:text-gray-400 leading-snug">{{ chk.detail }}</p>
          </div>
        </div>
      </div>

      <!-- Server-Archived Official Notices Bar -->
      <div
        v-if="archivedNotices.length > 0"
        class="p-3.5 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-3"
      >
        <div>
          <p class="text-xs font-bold uppercase tracking-wide text-gray-700 dark:text-gray-200">
            Auto-Archived System Notices ({{ archivedNotices.length }})
          </p>
          <p class="text-[11px] text-gray-500 dark:text-gray-400 font-mono">
            {{ archivedNotices[0].storageFolder }}/
          </p>
        </div>
        <div class="flex flex-wrap gap-2">
          <button
            v-for="notice in archivedNotices"
            :key="notice.fileName"
            type="button"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-primary-800 dark:text-primary-200 bg-primary-50 dark:bg-primary-900/40 border border-primary-200 dark:border-primary-800 hover:bg-primary-100 rounded-lg transition"
            :title="notice.fileName"
            @click="openArchivedNotice(notice)"
          >
            <PrinterIcon class="w-3.5 h-3.5" />
            <span>{{ notice.label }}</span>
          </button>
        </div>
      </div>

      <div
        v-if="property.status === 'On_Hold'"
        class="p-4 bg-purple-50 dark:bg-purple-950/40 border border-purple-200 dark:border-purple-800 rounded-xl space-y-1"
      >
        <p class="text-sm font-bold text-purple-950 dark:text-purple-200">
          Placed On Hold by Municipal Assessor
        </p>
        <p class="text-sm text-purple-900 dark:text-purple-100 whitespace-pre-wrap">
          {{ property.holdReason || property.remarks || 'Pending field inspection or additional technical verification.' }}
        </p>
      </div>

      <div
        v-if="property.status === 'Returned'"
        class="p-4 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 rounded-xl space-y-1"
      >
        <p class="text-sm font-bold text-amber-950 dark:text-amber-200">Assessor Remarks (Correction Required)</p>
        <p class="text-sm text-amber-900 dark:text-amber-100 whitespace-pre-wrap">
          {{ property.remarks || 'Please review rejected documents and return details.' }}
        </p>
      </div>

      <div
        v-if="property.status === 'Rejected'"
        class="p-4 bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 rounded-xl space-y-1"
      >
        <p class="text-sm font-bold text-red-900 dark:text-red-200">Rejection Reason</p>
        <p class="text-sm text-red-800 dark:text-red-100 whitespace-pre-wrap">
          {{ property.remarks || 'No rejection remarks recorded.' }}
        </p>
      </div>

      <div
        v-if="property.status === 'Active'"
        class="p-4 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-3"
      >
        <div>
          <p class="text-sm font-bold text-emerald-950 dark:text-emerald-200">
            Official Property Master Record Established — Ready for Appraisal &amp; Assessment
          </p>
          <p class="text-xs text-emerald-800 dark:text-emerald-300 mt-0.5">
            PIN: {{ property.propertyRecord?.pin || property.property?.pin || '—' }} ·
            Taxability: {{ property.propertyRecord?.taxabilityStatus || 'Taxable' }} ·
            Approved by {{ property.reviewedByName || 'Municipal Assessor' }}
          </p>
        </div>
        <div class="flex flex-wrap gap-2">
          <router-link
            to="/clerk/property-registry"
            class="px-3 py-2 text-xs font-semibold text-emerald-900 dark:text-emerald-200 border border-emerald-400 dark:border-emerald-700 rounded-lg hover:bg-emerald-100 dark:hover:bg-emerald-900/40 transition"
          >
            Property Registry
          </router-link>
          <router-link
            :to="{ path: '/clerk/assessments', query: { applicationId: property.id } }"
            class="px-3.5 py-2 text-xs font-semibold text-white bg-emerald-700 hover:bg-emerald-800 rounded-lg whitespace-nowrap transition"
          >
            Open Appraisal &amp; Assessment →
          </router-link>
        </div>
      </div>

      <!-- Tabbed Card -->
      <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
        <div
          role="tablist"
          aria-label="Registration record sections"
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
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
              <InfoField label="Owner Type" :value="property.taxpayer?.ownerType || 'Individual'" />
              <InfoField label="Declared Owner Name" :value="property.taxpayerName" />
              <InfoField label="TIN" :value="property.taxpayer?.tin" />
              <InfoField label="Contact Number" :value="property.taxpayer?.contact" />
              <InfoField label="Email Address" :value="property.taxpayer?.email" />
              <InfoField label="Mailing Address" :value="property.taxpayer?.address" colspan />
            </div>

            <div class="pt-4 border-t border-gray-200 dark:border-gray-700">
              <p class="text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-3">
                Declarant / Counter Filer
              </p>
              <div v-if="property.isOwnerDeclarant ?? !property.declarantName" class="text-sm text-gray-700 dark:text-gray-300">
                Filed personally by the declared owner.
              </div>
              <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <InfoField label="Declarant Capacity" :value="property.declarantCapacity" />
                <InfoField label="Declarant Full Name" :value="property.declarantName || property.representativeName" />
                <InfoField label="Declarant Contact" :value="property.declarantContact || property.representativeContact" />
                <InfoField label="Declarant Address" :value="property.declarantAddress" />
              </div>
            </div>
          </div>

          <!-- Tab 1: Property & Legal -->
          <div v-if="activeTab === 1" class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <InfoField label="PIN" :value="property.property?.pin || 'Pending Assignment'" />
            <InfoField label="ARP / Previous TD Number" :value="property.property?.arpNumber" />
            <InfoField label="Property Kind" :value="property.property?.propertyKind || 'Land'" />
            <InfoField label="Ownership / Title Type" :value="property.property?.titleType" />
            <InfoField label="Title / Patent Number" :value="property.property?.titleNumber" />
            <InfoField label="Title Date" :value="property.property?.titleDate" />
            <InfoField label="Survey / Plan Number" :value="property.property?.surveyNumber" />
            <InfoField label="Cadastral Lot No." :value="property.property?.cadastralLotNo" />
            <InfoField label="Block No." :value="property.property?.blockNo" />
            <InfoField label="Declared Classification" :value="property.property?.landClassification || property.propertyType" />
            <InfoField label="Declared Actual Use" :value="property.property?.actualUse || 'To be determined in Assessment'" />
            <InfoField label="Total Area" :value="areaLabel" />
            <InfoField
              label="Exemption Claim Status"
              :value="property.taxExempt ? `${(property.exemptionClaimStatus || 'Submitted').replace(/_/g, ' ')} (Taxable until Assessment)` : 'None (Taxable)'"
            />
            <InfoField
              v-if="property.taxExempt"
              label="Statutory Exemption Basis / Notes"
              :value="property.exemptionNotes"
              colspan
            />
          </div>

          <!-- Tab 2: Location -->
          <div v-if="activeTab === 2" class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <InfoField label="Street Address" :value="property.location?.street" />
            <InfoField label="Sitio / Purok" :value="property.location?.sitioPurok" />
            <InfoField label="Barangay" :value="property.location?.barangay || property.barangay" />
            <InfoField label="Municipality" :value="property.location?.municipality" />
            <InfoField label="Province" :value="property.location?.province" />
            <InfoField label="ZIP Code" :value="property.location?.zip" />
          </div>

          <!-- Tab 3: Technical, Mapping & Photos -->
          <div v-if="activeTab === 3" class="space-y-6">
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
              <p class="text-xs font-bold uppercase tracking-wide text-primary-800 dark:text-primary-400">
                Building / Improvement Information
              </p>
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
              <p class="text-xs font-bold uppercase tracking-wide text-emerald-800 dark:text-emerald-400">
                Plants / Trees ({{ property.technical.plantsTrees.length }})
              </p>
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
                :can-upload="canUploadPhotos"
              />
            </div>
          </div>

          <!-- Tab 4: Documents -->
          <div v-if="activeTab === 4" class="space-y-4">
            <div class="flex items-center justify-between flex-wrap gap-2">
              <p class="text-sm text-gray-600 dark:text-gray-400">
                Required documents:
                <strong class="text-gray-900 dark:text-white">{{ requiredList.join(', ') }}</strong>
              </p>
              <button
                v-if="canUploadDocs"
                type="button"
                class="text-sm font-semibold text-primary-700 dark:text-primary-400 hover:underline"
                @click="openUploadModal(property)"
              >
                Upload / Replace Documents
              </button>
            </div>
            <p
              v-if="property.status === 'Pending_Intake'"
              class="text-xs text-indigo-800 dark:text-indigo-200 bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 rounded-lg px-3.5 py-2.5"
            >
              <strong>Clerk Intake Check:</strong> Preview each uploaded document below. If a scan is blurred, incomplete, or mismatched, click <strong>Flag for Replacement</strong> with a specific reason, then click <strong>Return to Taxpayer</strong> below. Final document verification remains with the Municipal Assessor.
            </p>
            <DocumentRow
              v-for="doc in visibleDocuments"
              :key="doc.type"
              :document="doc"
              :title-type="property.property?.titleType"
              :show-flag-only="property.status === 'Pending_Intake'"
              :busy="flaggingDocType === doc.type"
              :required="requiredList.includes(doc.type)"
              @view="onViewDocument"
              @reject="flagDocTarget = $event"
            />
          </div>

          <!-- Tab 5: Chronological Decision & Audit History -->
          <div v-if="activeTab === 5" class="space-y-6">
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4 pb-5 border-b border-gray-200 dark:border-gray-700">
              <InfoField label="Intake Completeness" :value="property.intakeCompleteness || 'Incomplete'" />
              <InfoField label="Assessor Verification" :value="property.verificationStatus || 'Unverified'" />
              <InfoField label="Last Assessor Action" :value="property.lastAssessorAction" />
              <InfoField label="Return Cycles" :value="String(property.returnCount ?? 0)" />
            </div>

            <StatusHistoryTimeline :items="property.statusHistory" />

            <div class="pt-5 border-t border-gray-200 dark:border-gray-700 space-y-3">
              <h4 class="text-sm font-bold text-gray-900 dark:text-white">Record Audit Trail</h4>
              <div v-if="auditLoading" class="text-xs text-gray-500">Loading audit entries…</div>
              <div v-else-if="auditEntries.length === 0" class="text-xs text-gray-500">No audit trail entries recorded yet.</div>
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
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Contextual Clerk Action Footer -->
      <div class="flex flex-wrap gap-3">
        <button
          v-if="property.status === 'Pending_Intake'"
          type="button"
          class="px-5 py-2.5 bg-primary-700 hover:bg-primary-800 text-white text-sm font-semibold rounded-lg transition"
          @click="goToEdit(property)"
        >
          Review Intake in Wizard
        </button>
        <button
          v-if="property.status === 'Pending_Intake'"
          type="button"
          class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-lg transition"
          @click="openSubmitConfirm(property)"
        >
          Forward to Assessor
        </button>
        <button
          v-if="property.status === 'Pending_Intake'"
          type="button"
          class="px-5 py-2.5 bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-lg transition"
          @click="openReturnToTaxpayerConfirm(property)"
        >
          Return to Taxpayer
        </button>
        <button
          v-if="property.status === 'Draft'"
          type="button"
          class="px-5 py-2.5 bg-primary-700 hover:bg-primary-800 text-white text-sm font-semibold rounded-lg transition"
          @click="goToEdit(property)"
        >
          Continue Draft
        </button>
        <button
          v-if="property.status === 'Draft'"
          type="button"
          class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-lg transition"
          @click="openSubmitConfirm(property)"
        >
          Submit for Review
        </button>
        <button
          v-if="property.status === 'Returned'"
          type="button"
          class="px-5 py-2.5 bg-primary-700 hover:bg-primary-800 text-white text-sm font-semibold rounded-lg transition"
          @click="goToEdit(property)"
        >
          Edit &amp; Fix Registration
        </button>
        <button
          v-if="property.status === 'Returned'"
          type="button"
          class="px-5 py-2.5 bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-lg transition"
          @click="openResubmitConfirm(property)"
        >
          Resubmit for Review
        </button>
        <button
          v-if="canUploadDocs"
          type="button"
          class="px-5 py-2.5 border border-primary-700 dark:border-primary-500 text-primary-700 dark:text-primary-300 text-sm font-semibold rounded-lg hover:bg-primary-50 dark:hover:bg-primary-900/30 transition"
          @click="openUploadModal(property)"
        >
          Manage Documents
        </button>
        <button
          v-if="property.status === 'Draft'"
          type="button"
          class="px-5 py-2.5 border border-red-300 dark:border-red-800 text-red-700 dark:text-red-300 text-sm font-semibold rounded-lg hover:bg-red-50 dark:hover:bg-red-950/40 transition"
          @click="openDeleteConfirm(property)"
        >
          Discard Draft
        </button>
      </div>

      <DocumentPreviewModal
        :open="!!previewDoc"
        :document="previewDoc"
        @close="previewDoc = null"
      />
      <ReceivingSlipModal
        :open="showReceivingSlip"
        :application="property"
        @close="showReceivingSlip = false"
      />
      <DeficiencyNoticeModal
        :open="showDeficiencyNotice"
        :application="property"
        @close="showDeficiencyNotice = false"
      />
      <ConfirmDialog
        :open="!!flagDocTarget"
        title="Flag Document for Taxpayer Replacement"
        :message="`Flag ${flagDocTarget?.type || 'this document'} (${flagDocTarget?.fileName || ''}) so the taxpayer knows why a clearer or corrected replacement upload is needed.`"
        confirm-label="Flag Document"
        confirm-variant="warning"
        :loading="!!flaggingDocType"
        require-reason
        reason-label="Reason for Replacement Request"
        reason-placeholder="e.g. Scan is blurred/cut off, title number is unreadable, or signature is missing..."
        @confirm="confirmFlagDocument"
        @cancel="flagDocTarget = null"
      />
      <ClerkActionOverlays />
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { PrinterIcon } from '@heroicons/vue/24/outline'
import { usePropertyStore, type PropertyDocument } from '@/stores/property'
import type { AuditLog } from '@/stores/audit'
import {
  fetchApplicationAuditLogs,
  fetchApplicationNoticesApi,
  fetchArchivedNoticeHtmlApi,
  fetchIntakeScreeningApi,
  type ArchivedNoticeItem,
  type IntakeScreeningResult,
} from '@/services/applicationsApi'
import { verifyDocumentApi } from '@/services/documentsApi'
import InfoField from '@/components/review/InfoField.vue'
import DocumentRow from '@/components/review/DocumentRow.vue'
import DocumentPreviewModal from '@/components/review/DocumentPreviewModal.vue'
import LandPhotosGallery from '@/components/assessment/LandPhotosGallery.vue'
import StatusBadge from '@/components/common/StatusBadge.vue'
import StatusHistoryTimeline from '@/components/registration/StatusHistoryTimeline.vue'
import ReceivingSlipModal from '@/components/registration/ReceivingSlipModal.vue'
import DeficiencyNoticeModal from '@/components/registration/DeficiencyNoticeModal.vue'
import ConfirmDialog from '@/components/clerk/ConfirmDialog.vue'
import ClerkActionOverlays from '@/components/clerk/ClerkActionOverlays.vue'
import { useClerkPropertyActions } from '@/composables/useClerkPropertyActions'
import { createEmptyDocuments, getVisibleDocuments } from '@/utils/documents'
import { formatAreaDisplay, requiredDocumentTypesFor } from '@/constants/documents'
import { parseApiError } from '@/services/apiError'
import { useToast } from '@/composables/useToast'

const route = useRoute()
const router = useRouter()
const propertyStore = usePropertyStore()
const toast = useToast()
const {
  goToEdit,
  openSubmitConfirm,
  openReturnToTaxpayerConfirm,
  openResubmitConfirm,
  openDeleteConfirm,
  openUploadModal,
  setRefreshCallback,
} = useClerkPropertyActions()

const activeTab = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const previewDoc = ref<PropertyDocument | null>(null)
const flagDocTarget = ref<PropertyDocument | null>(null)
const flaggingDocType = ref<string | null>(null)
const showReceivingSlip = ref(false)
const showDeficiencyNotice = ref(false)
const auditEntries = ref<AuditLog[]>([])
const auditLoading = ref(false)
const intakeScreening = ref<IntakeScreeningResult | null>(null)
const archivedNotices = ref<ArchivedNoticeItem[]>([])
const fastTracking = ref(false)

const tabs = ['Owner & Declarant', 'Property & Legal', 'Location', 'Technical & Photos', 'Documents', 'History & Audit']

const propertyId = computed(() => route.params.id as string)
const property = computed(() => propertyStore.getRegistrationById(propertyId.value))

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

const loadAutomationContext = async () => {
  if (!property.value) return
  if (property.value.status === 'Pending_Intake') {
    try {
      intakeScreening.value = await fetchIntakeScreeningApi(property.value.id)
    } catch {
      intakeScreening.value = null
    }
  } else {
    intakeScreening.value = null
  }

  if (property.value.status !== 'Draft') {
    try {
      archivedNotices.value = await fetchApplicationNoticesApi(property.value.id)
    } catch {
      archivedNotices.value = []
    }
  } else {
    archivedNotices.value = []
  }
}

const handleFastTrack = async () => {
  if (!property.value) return
  fastTracking.value = true
  try {
    await propertyStore.fastTrackApplication(property.value.id)
    toast.success(`${property.value.intakeRef} passed automated screening and was forwarded to the Municipal Assessor.`)
    await loadProperty()
  } catch (e) {
    toast.error(parseApiError(e).message, 'Fast-Track Blocked')
  } finally {
    fastTracking.value = false
  }
}

const openArchivedNotice = async (notice: ArchivedNoticeItem) => {
  try {
    const html = await fetchArchivedNoticeHtmlApi(notice.url)
    const popup = window.open('', '_blank', 'width=900,height=720')
    if (popup) {
      popup.document.open()
      popup.document.write(html)
      popup.document.close()
    } else {
      toast.error('Pop-up blocked by browser. Allow pop-ups to view archived notices.')
    }
  } catch (e) {
    toast.error(parseApiError(e).message || 'Could not load archived notice.')
  }
}

const loadProperty = async () => {
  loading.value = true
  loadError.value = null
  try {
    await propertyStore.fetchRegistrationById(propertyId.value)
    void loadAudit()
    void loadAutomationContext()
  } catch (e) {
    loadError.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  setRefreshCallback(async () => {
    if (!propertyStore.getRegistrationById(propertyId.value)) {
      router.push('/clerk/registrations')
      return
    }
    await loadProperty()
  })
  void loadProperty()
})

onUnmounted(() => {
  setRefreshCallback(null)
})

const onViewDocument = (doc: PropertyDocument) => {
  previewDoc.value = { ...doc, previewUrl: undefined }
}

const confirmFlagDocument = async (reason: string) => {
  if (!property.value || !flagDocTarget.value) return
  const doc = flagDocTarget.value
  flaggingDocType.value = doc.type
  try {
    await verifyDocumentApi(property.value.id, doc.type, 'Rejected', reason)
    toast.success(`${doc.type} flagged for taxpayer replacement.`)
    flagDocTarget.value = null
    await loadProperty()
  } catch (e) {
    toast.error(parseApiError(e).message, 'Unable to Flag Document')
  } finally {
    flaggingDocType.value = null
  }
}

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

const flaggedDocCount = computed(
  () => visibleDocuments.value.filter((d) => d.uploadStatus === 'Rejected').length,
)

const canUploadDocs = computed(
  () => property.value?.status === 'Returned' || property.value?.status === 'Draft',
)

const canUploadPhotos = computed(() => {
  const s = property.value?.status
  if (s === 'Draft' || s === 'Returned') return true
  if (s === 'Active') {
    const aStatus = property.value?.assessmentSummary?.status
    return !aStatus || aStatus === 'Draft' || aStatus === 'Returned'
  }
  return false
})

const areaLabel = computed(() =>
  formatAreaDisplay(property.value?.property?.totalArea, property.value?.property?.areaUnit),
)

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
