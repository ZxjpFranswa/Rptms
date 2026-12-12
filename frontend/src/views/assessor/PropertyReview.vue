<template>
  <div class="p-4 sm:p-6">
    <!-- Loading Skeleton -->
    <div v-if="loading" class="max-w-7xl mx-auto space-y-4 animate-pulse" aria-busy="true">
      <div class="h-8 w-1/3 bg-gray-200 dark:bg-gray-700 rounded-lg" />
      <div class="h-24 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700" />
      <div class="h-96 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700" />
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
    <div v-else-if="property" class="max-w-7xl mx-auto space-y-5">
      <!-- Top Header Card -->
      <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 sm:p-6">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
          <div class="space-y-1.5">
            <router-link
              :to="property.status === 'Active' ? '/assessor/property-registry' : '/assessor/applications'"
              class="text-sm font-medium text-primary-700 dark:text-primary-400 hover:underline"
            >
              {{ property.status === 'Active' ? '← Back to Property Registry' : '← Back to Applications' }}
            </router-link>
            <div class="flex items-center gap-2.5 flex-wrap mt-1">
              <h2 class="text-2xl font-bold text-gray-900 dark:text-white font-mono">
                {{ property.intakeRef }}
              </h2>
              <StatusBadge :status="property.status" size="md" />
              <StatusBadge :status="property.verificationStatus || 'Unverified'" />
              <span
                v-if="property.submissionChannel === 'taxpayer_portal'"
                class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-teal-50 text-teal-800 dark:bg-teal-900/40 dark:text-teal-200 border border-teal-200 dark:border-teal-800"
              >
                Online Taxpayer Portal
              </span>
              <span
                v-if="property.docsApprovedAt"
                class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200 border border-emerald-200 dark:border-emerald-800"
              >
                ✓ Docs Pre-Approved{{ property.docsApprovedByName ? ` by ${property.docsApprovedByName}` : '' }}
              </span>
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
            <p class="text-sm text-gray-600 dark:text-gray-400">
              <strong class="text-gray-900 dark:text-white">{{ property.taxpayerName }}</strong>
              · {{ property.property?.titleType || 'Property' }} · {{ property.property?.propertyKind || 'Land' }}
              <template v-if="!isStage1DocReview">
                ({{ property.propertyType }}) · Brgy. {{ property.barangay || 'Missing' }}
              </template>
              <template v-if="property.assessmentSummary">
                · AV: <strong class="font-mono text-emerald-700 dark:text-emerald-400">{{ peso(property.assessmentSummary.totalAssessedValue) }}</strong>
              </template>
            </p>
          </div>

          <div class="flex flex-wrap gap-2 flex-shrink-0">
            <button
              v-if="property.status === 'Returned' || property.status === 'Rejected'"
              type="button"
              class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-amber-800 dark:text-amber-200 bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 hover:bg-amber-100 rounded-lg transition"
              @click="showDeficiencyNotice = true"
            >
              <PrinterIcon class="w-4 h-4" />
              {{ property.status === 'Rejected' ? 'Print Rejection Notice' : 'Print Deficiency Notice' }}
            </button>
            <button
              v-if="property.status === 'Under_Review' || property.status === 'On_Hold'"
              type="button"
              class="px-3.5 py-2 text-sm font-semibold text-white bg-primary-700 hover:bg-primary-800 rounded-lg transition"
              @click="activeTab = 4"
            >
              Jump to Decision →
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

      <!-- Stage 1 Taxpayer Document Pre-Review Banner -->
      <div
        v-if="isStage1DocReview"
        class="p-4 rounded-xl bg-teal-50 dark:bg-teal-950/40 border border-teal-300 dark:border-teal-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
      >
        <div class="space-y-0.5">
          <p class="text-sm font-bold text-teal-950 dark:text-teal-200 flex items-center gap-2">
            <DocumentCheckIcon class="w-5 h-5 text-teal-700 dark:text-teal-300 flex-shrink-0" />
            <span>Stage 1 — Taxpayer Document Pre-Review</span>
          </p>
          <p class="text-xs text-teal-900 dark:text-teal-100">
            Submitted directly from the Taxpayer Portal. Inspect the uploaded supporting documents side-by-side, then
            <strong>Approve for Clerk Encoding</strong>, <strong>Return to Taxpayer</strong> for replacement scans, or <strong>Reject</strong> below.
          </p>
        </div>
        <button
          type="button"
          class="px-3.5 py-2 text-xs font-semibold text-white bg-teal-700 hover:bg-teal-800 rounded-lg whitespace-nowrap self-start sm:self-center transition"
          @click="scrollToStage1Decision"
        >
          Make Decision ↓
        </button>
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

      <!-- Duplicate Conflict Warning Banner (Stage 2 / Encoded Records) -->
      <div
        v-if="!isStage1DocReview && duplicateCheck && duplicateCheck.matches.length > 0"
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

      <!-- ====================================================================== -->
      <!-- STAGE 1 WORKSPACE: TAXPAYER DOCUMENT PRE-REVIEW                        -->
      <!-- ====================================================================== -->
      <template v-if="isStage1DocReview">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
          <div
            role="tablist"
            aria-label="Taxpayer document review sections"
            class="flex border-b border-gray-200 dark:border-gray-700 overflow-x-auto"
          >
            <button
              v-for="(tab, index) in stage1Tabs"
              :key="tab"
              type="button"
              role="tab"
              :aria-selected="activeTab === index"
              :class="[
                'px-5 py-3.5 text-sm font-semibold transition border-b-2 whitespace-nowrap',
                activeTab === index
                  ? 'text-teal-700 dark:text-teal-400 border-teal-700 dark:border-teal-400'
                  : 'text-gray-600 dark:text-gray-400 border-transparent hover:text-gray-900 dark:hover:text-white',
              ]"
              @click="activeTab = index"
            >
              {{ tab }}
            </button>
          </div>

          <div class="p-5 sm:p-6">
            <!-- Stage 1 Tab 0: Side-by-Side Documents & Cross-Check -->
            <div v-if="activeTab === 0" class="space-y-5">
              <!-- Compact Owner & Declaration Snapshot Strip -->
              <div class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 text-xs">
                <div>
                  <span class="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Declared Owner</span>
                  <strong class="text-gray-900 dark:text-white">{{ property.taxpayerName }}</strong>
                </div>
                <div>
                  <span class="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Owner Type / TIN</span>
                  <span class="text-gray-800 dark:text-gray-200 font-medium">
                    {{ property.taxpayer?.ownerType || 'Individual' }} · {{ property.taxpayer?.tin || 'No TIN' }}
                  </span>
                </div>
                <div>
                  <span class="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Title Type</span>
                  <strong class="text-gray-900 dark:text-white">{{ property.property?.titleType || '—' }}</strong>
                </div>
                <div>
                  <span class="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Property Kind</span>
                  <span class="text-gray-800 dark:text-gray-200 font-medium">
                    {{ property.property?.propertyKind || 'Land' }}
                    <template v-if="effectiveBuildingCount > 0"> ({{ effectiveBuildingCount }} bldg{{ effectiveBuildingCount === 1 ? '' : 's' }})</template>
                  </span>
                </div>
                <div>
                  <span class="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Plants / Trees</span>
                  <span class="text-gray-800 dark:text-gray-200 font-medium">
                    {{ effectivePlantsTreesCount > 0 ? `${effectivePlantsTreesCount} declared` : 'None' }}
                  </span>
                </div>
                <div>
                  <span class="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Filing Mode</span>
                  <span class="text-gray-800 dark:text-gray-200 font-medium">
                    {{ (property.isOwnerDeclarant ?? true) ? 'Owner Personally' : `${property.declarantCapacity || 'Rep.'}: ${property.declarantName || '—'}` }}
                  </span>
                </div>
              </div>

              <!-- Split-Screen Document Checklist (Left) + Inline Viewer (Right) -->
              <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                <div class="lg:col-span-5 space-y-3">
                  <div class="flex items-center justify-between gap-2 flex-wrap">
                    <div>
                      <h3 class="text-sm font-bold text-gray-900 dark:text-white">
                        Submitted Documents ({{ uploadedDocCount }} uploaded)
                      </h3>
                      <p class="text-[11px] text-gray-500 dark:text-gray-400">
                        Click a document to preview it on the right. Flag unclear scans before returning.
                      </p>
                    </div>
                    <button
                      v-if="unverifiedUploadedCount > 0"
                      type="button"
                      :disabled="verifyingAll"
                      class="px-2.5 py-1.5 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-lg transition"
                      @click="handleVerifyAllUploaded"
                    >
                      {{ verifyingAll ? 'Verifying...' : `✓ Verify All (${unverifiedUploadedCount})` }}
                    </button>
                  </div>

                  <div class="space-y-2.5">
                    <div
                      v-for="doc in visibleDocuments"
                      :key="doc.type"
                      class="rounded-xl transition cursor-pointer"
                      :class="
                        selectedDocType === doc.type
                          ? 'ring-2 ring-teal-600 dark:ring-teal-400 ring-offset-1 dark:ring-offset-gray-800'
                          : ''
                      "
                      @click="selectPreviewDocument(doc)"
                    >
                      <DocumentRow
                        :document="doc"
                        :title-type="property.property?.titleType"
                        :building-count="effectiveBuildingCount"
                        :plants-trees-count="effectivePlantsTreesCount"
                        :required="requiredList.includes(doc.type)"
                        :show-verify="true"
                        reject-label="Flag"
                        :busy="verifyingDocType === doc.type"
                        @view="selectPreviewDocument"
                        @verify="verifyDocument"
                        @reject="openRejectDocModal"
                      />
                    </div>
                  </div>
                </div>

                <div class="lg:col-span-7 lg:sticky lg:top-4">
                  <InlineDocumentPreview
                    :document="selectedPreviewDoc"
                    :display-title="selectedPreviewDocTitle"
                    :show-actions="true"
                    reject-label="Flag"
                    :busy="!!selectedPreviewDoc && verifyingDocType === selectedPreviewDoc.type"
                    @expand="onViewDocument"
                    @verify="verifyDocument"
                    @reject="openRejectDocModal"
                  />
                </div>
              </div>
            </div>

            <!-- Stage 1 Tab 1: Owner & Declaration Details -->
            <div v-if="activeTab === 1" class="space-y-6">
              <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <section class="p-5 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/40 dark:bg-gray-900/30 space-y-4">
                  <h3 class="text-sm font-bold uppercase tracking-wide text-primary-800 dark:text-primary-400">
                    Registered Owner &amp; Declarant
                  </h3>
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <InfoField label="Owner Type" :value="property.taxpayer?.ownerType || 'Individual'" />
                    <InfoField label="Declared Owner Name" :value="property.taxpayerName" missing />
                    <InfoField label="TIN" :value="property.taxpayer?.tin" />
                    <InfoField label="Contact Number" :value="property.taxpayer?.contact" missing />
                    <InfoField label="Email Address" :value="property.taxpayer?.email" />
                    <InfoField label="Mailing Address" :value="property.taxpayer?.address" colspan missing />
                  </div>
                  <div class="pt-3 border-t border-gray-200 dark:border-gray-700 space-y-3">
                    <h4 class="text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                      Declarant / Person Filing
                    </h4>
                    <p v-if="property.isOwnerDeclarant ?? !property.declarantName" class="text-sm text-gray-700 dark:text-gray-300">
                      Declared personally by the verified registered owner.
                    </p>
                    <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                      <InfoField label="Declarant Capacity" :value="property.declarantCapacity" missing />
                      <InfoField label="Declarant Full Name" :value="property.declarantName || property.representativeName" missing />
                      <InfoField label="Declarant Contact" :value="property.declarantContact || property.representativeContact" missing />
                      <InfoField label="Declarant Address" :value="property.declarantAddress" missing />
                    </div>
                  </div>
                </section>

                <section class="p-5 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/40 dark:bg-gray-900/30 space-y-4">
                  <h3 class="text-sm font-bold uppercase tracking-wide text-primary-800 dark:text-primary-400">
                    Taxpayer Declaration Type (Pre-Encoding)
                  </h3>
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <InfoField label="Ownership / Title Type" :value="property.property?.titleType" missing />
                    <InfoField label="Property Kind" :value="property.property?.propertyKind || 'Land'" />
                    <InfoField
                      label="Declared Buildings"
                      :value="effectiveBuildingCount > 0 ? `${effectiveBuildingCount} building(s)` : 'None'"
                    />
                    <InfoField
                      label="Declared Plants / Trees"
                      :value="effectivePlantsTreesCount > 0 ? `${effectivePlantsTreesCount} species / group(s)` : 'None'"
                    />
                    <InfoField
                      label="Submitted Online At"
                      :value="formatDateTime(property.taxpayerSubmittedAt || property.submittedAt)"
                    />
                    <InfoField
                      label="Tax Exemption Claim"
                      :value="property.taxExempt ? 'Claimed (Pending Verification)' : 'None (Standard Taxable)'"
                    />
                    <InfoField
                      v-if="property.taxExempt"
                      label="Exemption Legal Basis & Notes"
                      :value="property.exemptionNotes"
                      colspan
                      missing
                    />
                  </div>
                  <p class="text-xs text-gray-500 dark:text-gray-400 pt-2 border-t border-gray-200 dark:border-gray-700">
                    Detailed parcel specifications (BLGF PIN, title number, barangay, lot area, boundaries, buildings, and appraisal) will be encoded by the <strong>Assessment Clerk</strong> once you approve these documents.
                  </p>
                </section>
              </div>
            </div>

            <!-- Stage 1 Tab 2: History & Audit -->
            <div v-if="activeTab === 2" class="space-y-6">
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
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Stage 1 Municipal Assessor Decision Card (Always Accessible Below) -->
        <section
          ref="stage1DecisionRef"
          class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 sm:p-6 space-y-5"
        >
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
              <h3 class="text-lg font-bold text-gray-900 dark:text-white">
                Municipal Assessor Document Decision
              </h3>
              <p class="text-xs text-gray-600 dark:text-gray-400">
                Approve these documents to route this filing to the Assessment Clerk for encoding &amp; appraisal, Return to the taxpayer for corrections, or Reject permanently.
              </p>
            </div>
          </div>

          <!-- Stage 1 Pre-Check Strip -->
          <div class="p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs font-semibold">
            <div :class="missingRequiredDocs.length === 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'">
              {{ missingRequiredDocs.length === 0 ? `✓ All ${requiredList.length} required document(s) uploaded` : `✗ Missing required: ${missingRequiredDocs.join(', ')}` }}
            </div>
            <div :class="rejectedDocs.length === 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-red-700 dark:text-red-400'">
              {{ rejectedDocs.length === 0 ? '✓ Zero flagged / rejected documents' : `✗ Flagged docs: ${rejectedDocs.map((d) => d.type).join(', ')}` }}
            </div>
            <div class="text-teal-700 dark:text-teal-300">
              ✓ Approving automatically marks uploaded docs Verified
            </div>
          </div>

          <!-- Remarks -->
          <div>
            <label
              for="stage1-decision-remarks"
              class="block text-sm font-semibold text-gray-900 dark:text-gray-100 mb-1.5"
            >
              Assessor Remarks
              <span v-if="stage1Decision.action === 'return' || stage1Decision.action === 'reject'" class="text-red-600">*</span>
            </label>
            <textarea
              id="stage1-decision-remarks"
              v-model="stage1Decision.remarks"
              placeholder="Optional encoding notes for the Clerk (if approving), or specific deficiencies / rejection reason (required if returning or rejecting)..."
              class="w-full px-4 py-3 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-600"
              rows="3"
            />
          </div>

          <!-- 3 Stage 1 Action Buttons -->
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <button
              type="button"
              :class="[
                'px-4 py-3 text-sm font-semibold rounded-lg transition border-2',
                stage1Decision.action === 'approve_docs'
                  ? 'bg-emerald-600 text-white border-emerald-700 shadow-sm'
                  : 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-800 dark:text-emerald-200 border-emerald-200 dark:border-emerald-800 hover:bg-emerald-100',
              ]"
              @click="stage1Decision.action = 'approve_docs'"
            >
              ✓ Approve for Clerk Encoding
            </button>
            <button
              type="button"
              :class="[
                'px-4 py-3 text-sm font-semibold rounded-lg transition border-2',
                stage1Decision.action === 'return'
                  ? 'bg-amber-600 text-white border-amber-700 shadow-sm'
                  : 'bg-amber-50 dark:bg-amber-950/30 text-amber-900 dark:text-amber-200 border-amber-200 dark:border-amber-800 hover:bg-amber-100',
              ]"
              @click="stage1Decision.action = 'return'"
            >
              ↩ Return to Taxpayer
            </button>
            <button
              type="button"
              :class="[
                'px-4 py-3 text-sm font-semibold rounded-lg transition border-2',
                stage1Decision.action === 'reject'
                  ? 'bg-red-600 text-white border-red-700 shadow-sm'
                  : 'bg-red-50 dark:bg-red-950/30 text-red-800 dark:text-red-200 border-red-200 dark:border-red-800 hover:bg-red-100',
              ]"
              @click="stage1Decision.action = 'reject'"
            >
              ✕ Reject Submission
            </button>
          </div>

          <!-- Stage 1 Confirmation Panels -->
          <div
            v-if="stage1Decision.action === 'approve_docs'"
            class="p-4 bg-emerald-50 dark:bg-emerald-950/30 rounded-xl border border-emerald-200 dark:border-emerald-800 space-y-3"
          >
            <p v-if="!canApproveStage1Docs" class="text-xs font-semibold text-red-700 dark:text-red-300">
              Cannot approve for encoding while required documents are missing or any document is flagged/rejected.
            </p>
            <p class="text-sm text-emerald-900 dark:text-emerald-200">
              Approving verifies the submitted documents and forwards this declaration directly to the <strong>Assessment Clerk</strong> for property encoding, BLGF PIN assignment, and appraisal.
            </p>
            <button
              type="button"
              :disabled="!canApproveStage1Docs || submittingDecision"
              class="w-full px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-lg disabled:opacity-50 disabled:cursor-not-allowed transition"
              @click="confirmStage1Decision"
            >
              {{ submittingDecision ? 'Approving & Forwarding to Clerk...' : 'Confirm Approve & Forward to Assessment Clerk' }}
            </button>
          </div>

          <div
            v-if="stage1Decision.action === 'return'"
            class="p-4 bg-amber-50 dark:bg-amber-950/30 rounded-xl border border-amber-200 dark:border-amber-800 space-y-3"
          >
            <p class="text-sm text-amber-900 dark:text-amber-200">
              Returns this submission directly to the <strong>Taxpayer</strong> with your remarks above and generates a Deficiency Notice. When the taxpayer uploads replacement files and resubmits, it returns directly to your queue.
            </p>
            <button
              type="button"
              :disabled="stage1Decision.remarks.trim().length < 3 || submittingDecision"
              class="w-full px-4 py-2.5 bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-lg disabled:opacity-50 disabled:cursor-not-allowed transition"
              @click="confirmStage1Decision"
            >
              {{ submittingDecision ? 'Returning to Taxpayer...' : 'Confirm Return to Taxpayer' }}
            </button>
          </div>

          <div
            v-if="stage1Decision.action === 'reject'"
            class="p-4 bg-red-50 dark:bg-red-950/30 rounded-xl border border-red-200 dark:border-red-800 space-y-3"
          >
            <p class="text-sm text-red-900 dark:text-red-200">
              Permanently closes this submission as <strong>Rejected</strong>, notifies the taxpayer with your reason above, and archives a Rejection Notice. It will not enter the Assessment Clerk queue.
            </p>
            <button
              type="button"
              :disabled="stage1Decision.remarks.trim().length < 3 || submittingDecision"
              class="w-full px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-lg disabled:opacity-50 disabled:cursor-not-allowed transition"
              @click="confirmStage1Decision"
            >
              {{ submittingDecision ? 'Rejecting Submission...' : 'Confirm Reject Submission' }}
            </button>
          </div>
        </section>
      </template>

      <!-- ====================================================================== -->
      <!-- STAGE 2 WORKSPACE: REDESIGNED 5-TAB ENCODED PACKET & FINAL TD REVIEW   -->
      <!-- ====================================================================== -->
      <div
        v-else
        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden"
      >
        <div
          role="tablist"
          aria-label="Registration review sections"
          class="flex border-b border-gray-200 dark:border-gray-700 overflow-x-auto"
        >
          <button
            v-for="(tab, index) in stage2Tabs"
            :key="tab.key"
            type="button"
            role="tab"
            :aria-selected="activeTab === index"
            :class="[
              'px-5 py-3.5 text-sm font-semibold transition border-b-2 whitespace-nowrap flex items-center gap-2',
              activeTab === index
                ? 'text-primary-700 dark:text-primary-400 border-primary-700 dark:border-primary-400'
                : 'text-gray-600 dark:text-gray-400 border-transparent hover:text-gray-900 dark:hover:text-white',
            ]"
            @click="activeTab = index"
          >
            <span>{{ tab.label }}</span>
            <span
              v-if="tab.badge"
              class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
              :class="tab.badgeClass"
            >
              {{ tab.badge }}
            </span>
          </button>
        </div>

        <div class="p-5 sm:p-7">
          <!-- Tab 0: Consolidated Overview (Owner, Property, Location, Technical & Photos) -->
          <div v-if="activeTab === 0" class="space-y-6">
            <!-- Quick Review Strip -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
              <div class="p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/40">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Assigned BLGF PIN</p>
                <p class="text-sm font-mono font-bold text-gray-900 dark:text-white mt-0.5">
                  {{ property.property?.pin || 'Not assigned' }}
                </p>
              </div>
              <div class="p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/40">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Title &amp; Lot Area</p>
                <p class="text-sm font-bold text-gray-900 dark:text-white mt-0.5">
                  {{ property.property?.titleType || '—' }} · {{ areaDisplay || '—' }}
                </p>
              </div>
              <div class="p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/40">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Documents</p>
                <p
                  class="text-sm font-bold mt-0.5"
                  :class="unverifiedRequired.length === 0 && rejectedDocs.length === 0 ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-300'"
                >
                  {{ verifiedRequiredCount }}/{{ requiredList.length }} Required Verified
                </p>
              </div>
              <div class="p-3.5 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/40">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Assessed Value</p>
                <p class="text-sm font-mono font-bold text-emerald-700 dark:text-emerald-400 mt-0.5">
                  {{ property.assessmentSummary ? peso(property.assessmentSummary.totalAssessedValue) : 'Pending Appraisal' }}
                </p>
              </div>
            </div>

            <!-- Card 1 & 2 Grid: Owner & Declarant + Property & Legal -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
              <!-- Owner & Declarant Card -->
              <section class="p-5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800/80 space-y-4">
                <div class="flex items-center justify-between gap-2 pb-2 border-b border-gray-100 dark:border-gray-700">
                  <h3 class="text-sm font-bold uppercase tracking-wide text-primary-800 dark:text-primary-400">
                    1. Owner &amp; Declarant Information
                  </h3>
                  <span
                    class="px-2 py-0.5 rounded-full text-[10px] font-semibold"
                    :class="property.priorRecordSearchConfirmed ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'"
                  >
                    {{ property.priorRecordSearchConfirmed ? '✓ Prior Check Confirmed' : 'Prior Check Unattested' }}
                  </span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <InfoField label="Owner Type" :value="property.taxpayer?.ownerType || 'Individual'" />
                  <InfoField label="Declared Owner Name" :value="property.taxpayerName" missing />
                  <InfoField label="TIN" :value="property.taxpayer?.tin" />
                  <InfoField label="Contact Number" :value="property.taxpayer?.contact" missing />
                  <InfoField label="Email Address" :value="property.taxpayer?.email" />
                  <InfoField label="Mailing Address" :value="property.taxpayer?.address" colspan missing />
                </div>

                <div class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-2.5">
                  <h4 class="text-[11px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    Declarant / Person Filing
                  </h4>
                  <p v-if="property.isOwnerDeclarant ?? !property.declarantName" class="text-xs text-gray-700 dark:text-gray-300">
                    Declared personally by the registered owner.
                  </p>
                  <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <InfoField label="Declarant Capacity" :value="property.declarantCapacity" missing />
                    <InfoField label="Declarant Full Name" :value="property.declarantName || property.representativeName" missing />
                    <InfoField label="Declarant Contact" :value="property.declarantContact || property.representativeContact" missing />
                    <InfoField label="Declarant Address" :value="property.declarantAddress" missing />
                  </div>
                </div>
              </section>

              <!-- Property & Legal Card -->
              <section class="p-5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800/80 space-y-4">
                <div class="flex items-center justify-between gap-2 pb-2 border-b border-gray-100 dark:border-gray-700">
                  <h3 class="text-sm font-bold uppercase tracking-wide text-primary-800 dark:text-primary-400">
                    2. Property &amp; Legal Details
                  </h3>
                  <button
                    type="button"
                    class="text-xs font-semibold text-primary-700 dark:text-primary-400 hover:underline"
                    @click="activeTab = 1"
                  >
                    Verify vs. Documents →
                  </button>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <InfoField label="BLGF PIN" :value="property.property?.pin" missing />
                  <InfoField label="ARP / Previous TD Number" :value="property.property?.arpNumber" />
                  <InfoField label="Ownership / Title Type" :value="property.property?.titleType" />
                  <InfoField label="Title / Patent Number" :value="property.property?.titleNumber" />
                  <InfoField label="Title Issuance Date" :value="property.property?.titleDate" />
                  <InfoField label="Property Kind" :value="property.property?.propertyKind || 'Land'" />
                  <InfoField label="Declared Classification" :value="property.property?.landClassification || property.propertyType" missing />
                  <InfoField label="Total Area" :value="areaDisplay" missing />
                  <InfoField label="Survey / Plan Number" :value="property.property?.surveyNumber" />
                  <InfoField
                    label="Cadastral Lot / Block"
                    :value="[property.property?.cadastralLotNo ? `Lot ${property.property.cadastralLotNo}` : '', property.property?.blockNo ? `Block ${property.property.blockNo}` : ''].filter(Boolean).join(', ')"
                  />
                  <InfoField
                    label="Exemption Claim"
                    :value="property.taxExempt ? `${(property.exemptionClaimStatus || 'Pending_Review').replace(/_/g, ' ')} — Official Taxability remains Taxable until Assessment` : 'None (Taxable)'"
                    colspan
                  />
                  <InfoField
                    v-if="property.taxExempt"
                    label="Statutory Exemption Basis / Notes"
                    :value="property.exemptionNotes"
                    colspan
                    missing
                  />
                </div>
              </section>
            </div>

            <!-- Card 3: Location, Boundaries & Field Verification -->
            <section class="p-5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800/80 space-y-5">
              <h3 class="text-sm font-bold uppercase tracking-wide text-primary-800 dark:text-primary-400 pb-2 border-b border-gray-100 dark:border-gray-700">
                3. Location, Adjoining Boundaries &amp; Field Verification
              </h3>
              <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <InfoField label="Barangay" :value="property.location?.barangay || property.barangay" missing />
                <InfoField label="Street Address" :value="property.location?.street" />
                <InfoField label="Sitio / Purok" :value="property.location?.sitioPurok" />
                <InfoField
                  label="Municipality / Province"
                  :value="[property.location?.municipality, property.location?.province, property.location?.zip].filter(Boolean).join(', ')"
                />
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 p-4 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700">
                <InfoField label="North Boundary" :value="property.technical?.northBoundary" />
                <InfoField label="South Boundary" :value="property.technical?.southBoundary" />
                <InfoField label="East Boundary" :value="property.technical?.eastBoundary" />
                <InfoField label="West Boundary" :value="property.technical?.westBoundary" />
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <InfoField label="PIN Status" :value="property.technical?.pinStatus || 'Pending'" />
                <InfoField label="Tax Map / Section Ref" :value="property.technical?.mappingReference" />
                <InfoField label="Ocular Inspection Date" :value="property.technical?.ocularInspectionDate" />
                <InfoField label="Boundaries Verified" :value="property.technical?.boundariesVerified ? 'Yes' : 'No'" />
                <InfoField
                  v-if="property.technical?.technicalVerificationNotes"
                  label="Technical Verification Notes"
                  :value="property.technical?.technicalVerificationNotes"
                  colspan
                />
              </div>
            </section>

            <!-- Card 4: Buildings & Plants / Trees (When Present) -->
            <section
              v-if="property.property?.propertyKind === 'Land with Improvements' || property.technical?.plantsTrees?.length"
              class="p-5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800/80 space-y-5"
            >
              <h3 class="text-sm font-bold uppercase tracking-wide text-primary-800 dark:text-primary-400 pb-2 border-b border-gray-100 dark:border-gray-700">
                4. Improvements (Buildings &amp; Plants / Trees)
              </h3>

              <div v-if="property.property?.propertyKind === 'Land with Improvements'" class="space-y-3">
                <h4 class="text-xs font-bold uppercase tracking-wide text-purple-800 dark:text-purple-300">
                  Buildings ({{ property.technical?.buildings?.length || effectiveBuildingCount }})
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
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                      <InfoField label="Classification" :value="bldg.classification || property.property?.landClassification" />
                      <InfoField label="Actual Use" :value="bldg.actualUse || property.property?.actualUse" />
                      <InfoField label="Structural Type" :value="bldg.structuralType" />
                      <InfoField label="Total Floor Area" :value="bldg.buildingArea ? `${bldg.buildingArea} sq.m` : ''" />
                      <InfoField label="Storeys" :value="bldg.floors != null && bldg.floors !== '' ? String(bldg.floors) : ''" />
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
                <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                  <InfoField label="Classification" :value="property.technical?.buildingClassification || property.property?.landClassification" />
                  <InfoField label="Actual Use" :value="property.technical?.buildingActualUse || property.property?.actualUse" />
                  <InfoField label="Structural Type" :value="property.technical?.buildingType" />
                  <InfoField label="Total Floor Area" :value="property.technical?.buildingArea ? `${property.technical.buildingArea} sq.m` : ''" />
                  <InfoField label="Storeys" :value="property.technical?.floors" />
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

              <div v-if="property.technical?.plantsTrees?.length" class="space-y-3">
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
            </section>

            <!-- Card 5: Site / Land Photos -->
            <section class="p-5 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800/80">
              <LandPhotosGallery
                :application-id="property.id"
                :can-upload="property.status === 'Under_Review' || property.status === 'On_Hold'"
              />
            </section>
          </div>

          <!-- Tab 1: Supporting Documents & Side-by-Side Split Preview -->
          <div v-if="activeTab === 1" class="space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
              <div>
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">Supporting Documents &amp; Cross-Check</h3>
                <p class="text-xs text-gray-600 dark:text-gray-400">
                  Click any document on the left to inspect it side-by-side against the encoded property facts. Use <strong>Override / Reject</strong> only if you find a discrepancy.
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

            <!-- Compact Encoded Data Cross-Check Bar -->
            <div class="p-3.5 rounded-xl bg-primary-50/60 dark:bg-primary-950/30 border border-primary-200 dark:border-primary-800 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 text-xs">
              <div>
                <span class="block text-[10px] font-bold uppercase tracking-wide text-primary-700 dark:text-primary-300">Owner</span>
                <strong class="text-gray-900 dark:text-white truncate block">{{ property.taxpayerName }}</strong>
              </div>
              <div>
                <span class="block text-[10px] font-bold uppercase tracking-wide text-primary-700 dark:text-primary-300">Title No.</span>
                <strong class="font-mono text-gray-900 dark:text-white truncate block">
                  {{ property.property?.titleType || '—' }} {{ property.property?.titleNumber || '' }}
                </strong>
              </div>
              <div>
                <span class="block text-[10px] font-bold uppercase tracking-wide text-primary-700 dark:text-primary-300">BLGF PIN</span>
                <strong class="font-mono text-gray-900 dark:text-white truncate block">{{ property.property?.pin || '—' }}</strong>
              </div>
              <div>
                <span class="block text-[10px] font-bold uppercase tracking-wide text-primary-700 dark:text-primary-300">Barangay</span>
                <strong class="text-gray-900 dark:text-white truncate block">{{ property.location?.barangay || property.barangay || '—' }}</strong>
              </div>
              <div>
                <span class="block text-[10px] font-bold uppercase tracking-wide text-primary-700 dark:text-primary-300">Lot Area</span>
                <strong class="text-gray-900 dark:text-white truncate block">{{ areaDisplay || '—' }}</strong>
              </div>
              <div>
                <span class="block text-[10px] font-bold uppercase tracking-wide text-primary-700 dark:text-primary-300">Survey / Lot</span>
                <strong class="text-gray-900 dark:text-white truncate block">
                  {{ [property.property?.surveyNumber, property.property?.cadastralLotNo ? `Lot ${property.property.cadastralLotNo}` : ''].filter(Boolean).join(' · ') || '—' }}
                </strong>
              </div>
            </div>

            <!-- Split-Screen Layout -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
              <div class="lg:col-span-5 space-y-2.5">
                <div
                  v-for="doc in visibleDocuments"
                  :key="doc.type"
                  class="rounded-xl transition cursor-pointer"
                  :class="
                    selectedDocType === doc.type
                      ? 'ring-2 ring-primary-600 dark:ring-primary-400 ring-offset-1 dark:ring-offset-gray-800'
                      : ''
                  "
                  @click="selectPreviewDocument(doc)"
                >
                  <DocumentRow
                    :document="doc"
                    :title-type="property.property?.titleType"
                    :building-count="effectiveBuildingCount"
                    :plants-trees-count="effectivePlantsTreesCount"
                    :required="requiredList.includes(doc.type)"
                    :show-verify="property.status === 'Under_Review' || property.status === 'On_Hold'"
                    :review-by-exception="true"
                    :busy="verifyingDocType === doc.type"
                    @view="selectPreviewDocument"
                    @verify="verifyDocument"
                    @reject="openRejectDocModal"
                  />
                </div>
              </div>

              <div class="lg:col-span-7 lg:sticky lg:top-4">
                <InlineDocumentPreview
                  :document="selectedPreviewDoc"
                  :display-title="selectedPreviewDocTitle"
                  :show-actions="property.status === 'Under_Review' || property.status === 'On_Hold'"
                  :review-by-exception="true"
                  :busy="!!selectedPreviewDoc && verifyingDocType === selectedPreviewDoc.type"
                  @expand="onViewDocument"
                  @verify="verifyDocument"
                  @reject="openRejectDocModal"
                />
              </div>
            </div>
          </div>

          <!-- Tab 2: Appraisal & Valuation (Embedded AssessmentPanel) -->
          <div v-if="activeTab === 2" class="space-y-4">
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
              :default-area-unit="property.property?.areaUnit || 'sq.m'"
              :default-declared-area="Number(property.property?.totalArea ?? 0)"
              :default-buildings="property.technical?.buildings ?? []"
              :default-plants-trees="property.technical?.plantsTrees ?? []"
              :tax-exempt="!!property.taxExempt"
              :exemption-claim-status="property.exemptionClaimStatus"
              :exemption-notes="property.exemptionNotes ?? null"
              @changed="loadPropertyQuiet"
            />
          </div>

          <!-- Tab 3: Chronological Decision & Audit History -->
          <div v-if="activeTab === 3" class="space-y-6">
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

                  <!-- Human-Readable Field & Document Change Details -->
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

                        <div v-if="row.kind === 'changed'" class="flex items-center gap-1.5 flex-wrap text-xs">
                          <span class="px-1.5 py-0.5 rounded bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 line-through break-words">
                            {{ row.before }}
                          </span>
                          <span class="text-gray-400" aria-hidden="true">→</span>
                          <span class="px-1.5 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-200 font-semibold break-words">
                            {{ row.after }}
                          </span>
                        </div>

                        <p
                          v-else-if="row.kind === 'removed'"
                          class="inline-block px-1.5 py-0.5 rounded bg-red-50 dark:bg-red-950/40 text-red-700 dark:text-red-300 line-through break-words"
                        >
                          {{ row.before }}
                        </p>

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

          <!-- Tab 4: Stage 2 Assessor Decision, Valuation Recap & 1-Step TD Issuance -->
          <div v-if="activeTab === 4" class="space-y-6">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">Municipal Assessor Decision &amp; Tax Declaration Sign-Off</h3>

            <div
              v-if="property.status !== 'Under_Review' && property.status !== 'On_Hold'"
              class="p-4 bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 rounded-xl text-sm text-gray-700 dark:text-gray-300 space-y-1"
            >
              <p class="font-semibold">
                This registration is not currently awaiting final Assessor sign-off (status: {{ formatStatusDisplay(property.status) }}).
              </p>
              <p v-if="property.status === 'Pending_Intake'" class="text-xs text-indigo-700 dark:text-indigo-300">
                Documents were approved in Stage 1 and the filing is currently with the Assessment Clerk for property encoding, BLGF PIN assignment, and appraisal.
              </p>
              <p v-if="property.status === 'Returned'" class="text-xs text-amber-700 dark:text-amber-300">
                Returned to {{ property.returnTarget === 'taxpayer' ? 'Taxpayer (for replacement documents)' : 'Assessment Clerk (for encoding / appraisal correction)' }}.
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
                  This filing is currently On Hold. Resume review before approving, or Return to Clerk directly below.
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
                      {{ unverifiedRequired.length === 0 ? '✓ Required documents verified' : `✗ Unverified required docs: ${unverifiedRequired.join(', ')}` }}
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
                      @click="activeTab = 2"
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
                      @click="activeTab = 2"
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
                  placeholder="Enter clear decision remarks, hold justification, or correction instructions for the Assessment Clerk..."
                  class="w-full px-4 py-3 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-600"
                  rows="4"
                />
              </div>

              <!-- Stage 2 Action Selector (Approve / Hold / Return to Clerk — No Reject) -->
              <div
                class="grid grid-cols-1 gap-3"
                :class="property.status === 'Under_Review' ? 'sm:grid-cols-3' : 'sm:grid-cols-1'"
              >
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
                  Return to Clerk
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
                <p class="text-sm text-emerald-900 dark:text-emerald-200">
                  Approving establishes the official Property Master Record with the confirmed BLGF PIN and issues the official Tax Declaration.
                </p>
                <button
                  type="button"
                  class="w-full px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-lg disabled:opacity-50 disabled:cursor-not-allowed transition"
                  :disabled="!canApprove || submittingDecision"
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
        :title="`Flag / Reject Document: ${rejectDocTarget?.type || ''}`"
        :message="
          isStage1DocReview
            ? 'Specify why this uploaded document needs correction so the taxpayer knows exactly what replacement file to upload.'
            : 'Specify why this document is rejected so the Assessment Clerk knows exactly what replacement is required.'
        "
        confirm-label="Flag Document"
        confirm-variant="danger"
        :loading="!!verifyingDocType"
        require-reason
        reason-label="Flag / Rejection Reason"
        reason-placeholder="e.g. Scan is illegible, title page cut off, name mismatch with registered owner..."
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
import { DocumentCheckIcon, PrinterIcon } from '@heroicons/vue/24/outline'
import {
  usePropertyStore,
  type DuplicateCheckResult,
  type PropertyDocument,
} from '@/stores/property'
import type { AuditLog } from '@/stores/audit'
import InfoField from '@/components/review/InfoField.vue'
import DocumentRow from '@/components/review/DocumentRow.vue'
import InlineDocumentPreview from '@/components/review/InlineDocumentPreview.vue'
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
  isDocumentViewable,
  mergeDocumentsFromServer,
  rejectedDocumentsList,
  unverifiedRequiredDocuments,
} from '@/utils/documents'
import {
  formatAreaDisplay,
  getDocumentDisplayMeta,
  isValidPinFormat,
  requiredDocumentTypesFor,
  toAreaSqm,
  todayIsoDate,
} from '@/constants/documents'
import { verifyAllDocumentsApi, verifyDocumentApi } from '@/services/documentsApi'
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
const verifyingAll = ref(false)
const submittingDecision = ref(false)
const rejectDocTarget = ref<PropertyDocument | null>(null)
const previewDoc = ref<PropertyDocument | null>(null)
const selectedDocType = ref<string | null>(null)
const showDeficiencyNotice = ref(false)
const duplicateCheck = ref<DuplicateCheckResult | null>(null)
const suggestingPin = ref(false)
const auditEntries = ref<AuditLog[]>([])
const auditLoading = ref(false)
const overrideIdentifiers = ref(false)
const stage1DecisionRef = ref<HTMLElement | null>(null)

const propertyId = computed(() => route.params.id as string)
const property = computed(() => propertyStore.getRegistrationById(propertyId.value))
const isStage1DocReview = computed(() => property.value?.status === 'Pending_Assessor_Review')

const stage1Tabs = [
  'Documents & Split Preview',
  'Owner & Declaration',
  'History & Audit',
]

const stage2Tabs = computed(() => [
  { key: 'overview', label: 'Overview (Owner & Property)', badge: '', badgeClass: '' },
  {
    key: 'documents',
    label: 'Documents & Split Preview',
    badge: `${verifiedRequiredCount.value}/${requiredList.value.length}`,
    badgeClass:
      unverifiedRequired.value.length === 0 && rejectedDocs.value.length === 0
        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200'
        : 'bg-amber-100 text-amber-900 dark:bg-amber-900/50 dark:text-amber-200',
  },
  { key: 'appraisal', label: 'Appraisal & Valuation', badge: '', badgeClass: '' },
  { key: 'history', label: 'History & Audit', badge: '', badgeClass: '' },
  { key: 'decision', label: 'Decision & Sign-Off', badge: '', badgeClass: '' },
])

const stage1Decision = ref({
  action: null as null | 'approve_docs' | 'return' | 'reject',
  remarks: '',
})

const decision = ref({
  action: null as null | 'approve' | 'hold' | 'return',
  remarks: '',
  pin: '',
  arpNumber: '',
  mappingReference: '',
  ocularInspectionDate: '',
  boundariesVerified: false,
})

const todayIso = todayIsoDate()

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

const uploadedDocCount = computed(
  () => visibleDocuments.value.filter((d) => !!d.fileName && d.uploadStatus !== 'Pending').length,
)

const unverifiedUploadedCount = computed(
  () => visibleDocuments.value.filter((d) => !!d.fileName && d.uploadStatus === 'Uploaded').length,
)

const missingRequiredDocs = computed(() =>
  requiredList.value.filter((type) => {
    const doc = visibleDocuments.value.find((d) => d.type === type)
    return !doc || doc.uploadStatus === 'Pending' || doc.uploadStatus === 'Rejected'
  }),
)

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

const selectedPreviewDoc = computed<PropertyDocument | null>(() => {
  if (!visibleDocuments.value.length) return null
  if (selectedDocType.value) {
    const exact = visibleDocuments.value.find((d) => d.type === selectedDocType.value)
    if (exact) return exact
  }
  return (
    visibleDocuments.value.find((d) => isDocumentViewable(d)) ??
    visibleDocuments.value[0] ??
    null
  )
})

const selectedPreviewDocTitle = computed(() => {
  if (!selectedPreviewDoc.value) return ''
  return getDocumentDisplayMeta(selectedPreviewDoc.value.type, property.value?.property?.titleType, {
    buildingCount: effectiveBuildingCount.value,
    plantsTreesCount: effectivePlantsTreesCount.value,
  }).displayName
})

const selectPreviewDocument = (doc: PropertyDocument) => {
  selectedDocType.value = doc.type
}

const canApproveStage1Docs = computed(
  () => missingRequiredDocs.value.length === 0 && rejectedDocs.value.length === 0,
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

const formatStatusDisplay = (status: string) => {
  if (status === 'Pending_Assessor_Review') return 'Pending Assessor Review'
  if (status === 'Pending_Intake') return 'For Clerk Encoding'
  return status.replace(/_/g, ' ')
}

const scrollToStage1Decision = () => {
  stage1DecisionRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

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

const runDuplicateCheck = async () => {
  if (!property.value || property.value.status === 'Pending_Assessor_Review') {
    duplicateCheck.value = null
    return
  }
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
    if (isStage1DocReview.value) return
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
    activeTab.value = 0
    decision.value.pin = app.property?.pin || ''
    decision.value.arpNumber = app.property?.arpNumber || ''
    decision.value.mappingReference = app.technical?.mappingReference || ''
    decision.value.ocularInspectionDate = app.technical?.ocularInspectionDate || ''
    decision.value.boundariesVerified = !!app.technical?.boundariesVerified
    overrideIdentifiers.value = !decision.value.pin.trim() || !isValidPinFormat(decision.value.pin)

    const mergedDocs = visibleDocuments.value
    const firstViewable = mergedDocs.find((d) => isDocumentViewable(d)) ?? mergedDocs[0]
    selectedDocType.value = firstViewable?.type ?? null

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

const handleVerifyAllUploaded = async () => {
  if (!property.value) return
  verifyingAll.value = true
  try {
    const res = await verifyAllDocumentsApi(
      property.value.id,
      'Verified by Municipal Assessor during Stage 1 document review',
    )
    await propertyStore.fetchRegistrationById(property.value.id)
    void loadAudit()
    toast.success(`Verified ${res.verifiedCount} uploaded document${res.verifiedCount === 1 ? '' : 's'}.`)
  } catch (e) {
    toast.error(parseApiError(e).message, 'Batch Verification Failed')
  } finally {
    verifyingAll.value = false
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
    toast.warning(`${doc.type} flagged as Rejected.`)
  } catch (e) {
    toast.error(parseApiError(e).message, 'Flag Failed')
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

const confirmStage1Decision = async () => {
  if (!property.value || !stage1Decision.value.action) return
  const id = property.value.id
  const refNo = property.value.intakeRef
  submittingDecision.value = true

  try {
    if (stage1Decision.value.action === 'approve_docs') {
      await propertyStore.assessorApproveDocuments(
        id,
        stage1Decision.value.remarks.trim() || undefined,
      )
      toast.success(`Documents approved for ${refNo} — forwarded to the Assessment Clerk for encoding.`)
      void propertyStore.fetchSummary()
      router.push('/assessor/applications')
    } else if (stage1Decision.value.action === 'return') {
      if (stage1Decision.value.remarks.trim().length < 3) return
      await propertyStore.assessorReturn(id, stage1Decision.value.remarks.trim())
      toast.warning(`Submission ${refNo} returned to the taxpayer for document corrections.`)
      void propertyStore.fetchSummary()
      void loadAudit()
      showDeficiencyNotice.value = true
    } else if (stage1Decision.value.action === 'reject') {
      if (stage1Decision.value.remarks.trim().length < 3) return
      await propertyStore.assessorReject(id, stage1Decision.value.remarks.trim())
      toast.error(`Submission ${refNo} rejected and closed.`)
      void propertyStore.fetchSummary()
      void loadAudit()
      showDeficiencyNotice.value = true
    }
  } catch (e) {
    toast.error(parseApiError(e).message, 'Decision Failed')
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
    }
  } catch (e) {
    toast.error(parseApiError(e).message, 'Decision Failed')
  } finally {
    submittingDecision.value = false
  }
}

const formatDateTime = (iso?: string | null) => {
  if (!iso) return '—'
  return new Date(iso).toLocaleString('en-PH', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  })
}

// Human-readable Audit Trail formatters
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
  return_target: 'Returned To',
  docs_approved_at: 'Docs Approved At',
  docs_approved_by: 'Docs Approved By',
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
  Pending_Assessor_Review: 'Pending Assessor Review',
  Pending_Intake: 'For Clerk Encoding',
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
    .replace(/\bPending_Assessor_Review\b/g, 'Pending Assessor Review')
    .replace(/\bPending_Intake\b/g, 'For Clerk Encoding')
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
