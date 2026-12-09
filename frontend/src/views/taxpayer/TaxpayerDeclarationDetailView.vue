<template>
  <div class="p-4 sm:p-6 max-w-5xl mx-auto space-y-5">
    <!-- Loading -->
    <div
      v-if="loading"
      class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 animate-pulse space-y-4"
    >
      <div class="h-6 w-1/3 bg-gray-200 dark:bg-gray-700 rounded" />
      <div class="h-4 w-2/3 bg-gray-100 dark:bg-gray-700/60 rounded" />
      <div class="h-40 bg-gray-100 dark:bg-gray-700/60 rounded-xl" />
    </div>

    <!-- Error -->
    <div
      v-else-if="loadError || !declaration"
      role="alert"
      class="bg-white dark:bg-gray-800 rounded-xl border border-red-200 dark:border-red-800 p-6 space-y-3"
    >
      <p class="font-bold text-red-800 dark:text-red-300">{{ loadError || 'Declaration not found.' }}</p>
      <router-link
        to="/taxpayer/declarations"
        class="inline-flex items-center gap-1 text-sm font-semibold text-primary-800 dark:text-primary-400 hover:underline"
      >
        ← Back to My Declarations
      </router-link>
    </div>

    <template v-else>
      <!-- Top Header -->
      <header class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="space-y-1">
          <div class="flex items-center gap-2 flex-wrap">
            <router-link
              to="/taxpayer/declarations"
              class="inline-flex items-center gap-1 text-xs font-semibold text-primary-800 dark:text-primary-400 hover:underline"
            >
              <ArrowLeftIcon class="w-3.5 h-3.5" />
              <span>My Declarations</span>
            </router-link>
            <span class="text-gray-300 dark:text-gray-600">/</span>
            <span class="font-mono text-xs font-bold px-2 py-0.5 rounded bg-primary-50 dark:bg-primary-900/40 text-primary-800 dark:text-primary-300">
              {{ declaration.intakeRef }}
            </span>
            <StatusBadge
              :status="declaration.status"
              :label="friendlyStatusLabel(declaration.status, declaration.returnTarget)"
              size="md"
            />
          </div>
          <h1 class="text-xl sm:text-2xl font-bold text-primary-900 dark:text-white">
            {{ declaration.property?.titleType || 'Property' }} Declaration{{ declaration.barangay ? ` — Brgy. ${declaration.barangay}` : '' }}
          </h1>
          <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ declaration.property?.propertyKind || 'Land' }}
            <template v-if="declaration.property?.landClassification"> · {{ declaration.property.landClassification }}</template>
            <template v-if="declaration.propertyRecord?.pin">
              · <strong class="font-mono text-emerald-700 dark:text-emerald-400">Official PIN: {{ declaration.propertyRecord.pin }}</strong>
            </template>
            <template v-if="declaration.assessmentSummary?.tdNumber">
              · <strong class="font-mono text-primary-700 dark:text-primary-400">TD No.: {{ declaration.assessmentSummary.tdNumber }}</strong>
            </template>
          </p>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
          <button
            v-if="canModify"
            type="button"
            class="inline-flex items-center gap-1.5 px-4 py-2 text-xs sm:text-sm font-semibold text-white bg-primary-800 hover:bg-primary-900 rounded-lg shadow-sm transition"
            @click="openDrawer()"
          >
            <FolderOpenIcon class="w-4 h-4" />
            <span>{{ docSummary.returnedCount > 0 ? 'Replace Flagged Docs' : 'Upload / Manage Docs' }}</span>
          </button>
          <router-link
            v-if="canModify"
            :to="{ path: '/taxpayer/declarations/new', query: { edit: declaration.id } }"
            class="px-3.5 py-2 text-xs sm:text-sm font-semibold text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700 rounded-lg transition"
          >
            Edit Details
          </router-link>
        </div>
      </header>

      <!-- Contextual Status Guidance Banner -->
      <div
        v-if="declaration.status === 'Returned' && declaration.returnTarget !== 'clerk'"
        role="alert"
        class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 space-y-2 text-sm text-amber-950 dark:text-amber-200"
      >
        <p class="font-bold flex items-center gap-1.5 text-amber-900 dark:text-amber-300">
          <ExclamationTriangleIcon class="w-5 h-5" />
          Action Required: Corrections Requested by Municipal Assessor
        </p>
        <p v-if="declaration.remarks" class="whitespace-pre-wrap text-xs sm:text-sm">{{ declaration.remarks }}</p>
        <p class="text-xs text-amber-800 dark:text-amber-300">
          Upload clearer replacement files below, enter a brief note describing your fix, and click <strong>Resubmit to Municipal Assessor</strong>.
        </p>
      </div>

      <div
        v-else-if="declaration.status === 'Returned' && declaration.returnTarget === 'clerk'"
        class="p-4 rounded-xl bg-blue-50 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-800 text-xs sm:text-sm text-blue-900 dark:text-blue-200"
      >
        <strong>Internal Office Update:</strong>
        The Municipal Assessor asked the Assessment Clerk to update encoded property details for this declaration. No action is needed from you at this time.
      </div>

      <div
        v-else-if="declaration.status === 'Pending_Assessor_Review'"
        class="p-4 rounded-xl bg-teal-50 dark:bg-teal-950/30 border border-teal-200 dark:border-teal-800 text-xs sm:text-sm text-teal-900 dark:text-teal-200"
      >
        <strong>Under Municipal Assessor Document Review:</strong>
        Your declaration and supporting documents have been sent directly to the Municipal Assessor. Once approved, your filing will proceed to the Assessment Clerk for property encoding and appraisal.
      </div>

      <div
        v-else-if="declaration.status === 'Pending_Intake' || declaration.status === 'Under_Review' || declaration.status === 'On_Hold'"
        class="p-4 rounded-xl bg-blue-50 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-800 text-xs sm:text-sm text-blue-900 dark:text-blue-200"
      >
        <strong>{{ declaration.status === 'Pending_Intake' ? 'Documents Approved — For Clerk Encoding:' : 'Awaiting Office Review:' }}</strong>
        {{
          declaration.status === 'Pending_Intake'
            ? 'Your supporting documents were approved by the Municipal Assessor and forwarded to the Assessment Clerk for property encoding, BLGF PIN assignment, and appraisal.'
            : declaration.status === 'On_Hold'
              ? `Your declaration is temporarily on hold for field/record verification.${declaration.holdReason ? ` Reason: ${declaration.holdReason}` : ''}`
              : 'Your property encoding and appraisal are complete and now awaiting final Municipal Assessor sign-off and Tax Declaration issuance.'
        }}
      </div>

      <div
        v-else-if="declaration.status === 'Rejected'"
        role="alert"
        class="p-4 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-300 dark:border-red-800 space-y-1.5 text-xs sm:text-sm text-red-900 dark:text-red-200"
      >
        <p class="font-bold text-red-800 dark:text-red-300">Declaration Rejected by Municipal Assessor</p>
        <p class="whitespace-pre-wrap">{{ declaration.remarks || 'No rejection reason was provided.' }}</p>
      </div>

      <div
        v-else-if="declaration.status === 'Active'"
        class="p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 text-xs sm:text-sm text-emerald-900 dark:text-emerald-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
      >
        <div class="space-y-1">
          <p>
            <strong>Approved &amp; Active:</strong>
            Your property declaration has been approved by the Municipal Assessor.
            <span v-if="declaration.propertyRecord?.pin"> Official PIN: <strong class="font-mono">{{ declaration.propertyRecord.pin }}</strong>.</span>
          </p>
          <p v-if="declaration.assessmentSummary?.tdNumber" class="text-xs text-emerald-800 dark:text-emerald-300">
            Tax Declaration No.: <strong class="font-mono">{{ declaration.assessmentSummary.tdNumber }}</strong> ·
            Assessed Value:
            <strong class="font-mono">
              ₱{{ Number(declaration.assessmentSummary.totalAssessedValue ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
            </strong> ·
            Taxability: <strong>{{ declaration.assessmentSummary.taxabilityStatus || 'Taxable' }}</strong>
            <template v-if="declaration.assessmentSummary.effectiveYear">
              (Effective Q{{ declaration.assessmentSummary.effectiveQuarter ?? 1 }} {{ declaration.assessmentSummary.effectiveYear }})
            </template>
          </p>
        </div>
        <router-link
          v-if="declaration.assessmentSummary?.tdNumber && declaration.assessmentSummary.taxabilityStatus !== 'Exempt'"
          to="/taxpayer/portal"
          class="px-3.5 py-2 text-xs font-semibold text-white bg-emerald-700 hover:bg-emerald-800 rounded-lg whitespace-nowrap self-start sm:self-center transition"
        >
          View My RPT Dues →
        </router-link>
      </div>

      <!-- Compact Document Summary Bar -->
      <DocumentSummaryBar v-if="canModify" :summary="docSummary" @open="openDrawer()" />

      <!-- Inline Resubmit / Submit Box when Draft or Returned -->
      <div
        v-if="canModify"
        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 space-y-4"
      >
        <div class="flex items-center justify-between gap-2 flex-wrap">
          <h2 class="text-sm font-bold text-primary-900 dark:text-white">
            {{ declaration.status === 'Returned' ? 'Resubmit Corrected Declaration' : 'Ready to Submit This Draft?' }}
          </h2>
          <span
            v-if="missingRequired.length > 0"
            class="text-xs font-semibold text-red-700 dark:text-red-400"
          >
            Missing / Flagged: {{ missingRequired.map((t) => displayMetaFor(t).displayName).join(', ') }}
          </span>
        </div>

        <div v-if="submitError" role="alert" class="p-3 rounded-lg bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 text-xs text-red-800 dark:text-red-200">
          {{ submitError }}
        </div>

        <div v-if="declaration.status === 'Returned'" class="space-y-1">
          <label for="detail-correction-notes" class="block text-xs font-semibold text-gray-800 dark:text-gray-200">
            Describe the Corrections / Replacement Documents Uploaded <span class="text-red-600">*</span>
          </label>
          <textarea
            id="detail-correction-notes"
            v-model="correctionNotes"
            rows="2"
            placeholder="e.g. Uploaded a clearer scan of the Certified True Copy of TCT and updated survey plan..."
            class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
          />
        </div>

        <label class="flex items-start gap-2.5 text-xs text-gray-700 dark:text-gray-300 cursor-pointer">
          <input v-model="attested" type="checkbox" class="mt-0.5 w-4 h-4 rounded border-gray-400 text-primary-700 focus:ring-primary-500" />
          <span>I confirm that all submitted information and uploaded documents are accurate and authentic.</span>
        </label>

        <div class="flex flex-wrap gap-2 justify-end">
          <button
            type="button"
            :disabled="submitting || !attested || missingRequired.length > 0 || (declaration.status === 'Returned' && correctionNotes.trim().length < 3)"
            class="px-5 py-2 text-sm font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed rounded-lg shadow-sm transition"
            @click="handleSubmitOrResubmit"
          >
            {{ submitting ? 'Submitting...' : declaration.status === 'Returned' ? 'Resubmit to Municipal Assessor' : 'Submit to Municipal Assessor' }}
          </button>
        </div>
      </div>

      <!-- Supporting Documents List -->
      <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 space-y-3">
        <div class="flex items-center justify-between gap-2 flex-wrap">
          <h2 class="text-base font-bold text-primary-900 dark:text-white">
            Supporting Documents ({{ docSummary.uploadedTotal }} Uploaded)
          </h2>
          <button
            v-if="canModify"
            type="button"
            class="text-xs font-semibold text-primary-800 dark:text-primary-400 hover:underline"
            @click="openDrawer()"
          >
            Open Document Drawer →
          </button>
        </div>

        <div class="space-y-2.5">
          <div
            v-for="group in groupedVisibleDocs"
            :key="group.baseType"
            class="p-3.5 rounded-xl border flex flex-col gap-2.5"
            :class="
              group.overallStatus === 'Rejected'
                ? 'border-red-300 dark:border-red-800 bg-red-50/30 dark:bg-red-950/20'
                : 'border-gray-200 dark:border-gray-700'
            "
          >
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
              <div class="min-w-0 space-y-1">
                <div class="flex items-center gap-2 flex-wrap">
                  <span class="font-semibold text-sm text-gray-900 dark:text-white">
                    {{ baseDisplayMetaFor(group.baseType).displayName }}
                  </span>
                  <span
                    class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase"
                    :class="
                      group.requiredCount > 0
                        ? 'bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-200'
                        : 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200'
                    "
                  >
                    {{ group.requiredCount > 0 ? 'Required' : 'Conditional' }}
                  </span>
                  <span
                    v-if="group.supportsMultipleFiles && group.itemLabelPrefix !== 'File' && group.docs.length > 1"
                    class="px-1.5 py-0.5 rounded text-[10px] font-bold"
                    :class="
                      group.itemLabelPrefix === 'Plants/Trees'
                        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200'
                        : 'bg-purple-100 text-purple-800 dark:bg-purple-900/50 dark:text-purple-200'
                    "
                  >
                    {{ group.uploadedCount }}/{{ group.docs.length }} {{ group.itemLabelPrefix === 'Plants/Trees' ? 'plants/trees' : `${group.itemLabelPrefix.toLowerCase()}s` }}
                  </span>
                  <span
                    v-else-if="group.supportsMultipleFiles && group.uploadedCount > 0"
                    class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200"
                  >
                    {{ group.uploadedCount }} file{{ group.uploadedCount === 1 ? '' : 's' }}
                  </span>
                </div>
                <p v-if="!group.docs.some((d) => d.fileName)" class="text-xs text-gray-500 dark:text-gray-400">
                  No file uploaded yet
                </p>
              </div>

              <div class="flex items-center gap-2 flex-shrink-0">
                <StatusBadge
                  :status="group.overallStatus"
                  :label="groupStatusLabel(group)"
                />
                <button
                  v-if="canModify"
                  type="button"
                  class="px-3 py-1 text-xs font-semibold rounded-lg"
                  :class="
                    group.overallStatus === 'Rejected'
                      ? 'bg-red-600 hover:bg-red-700 text-white'
                      : 'bg-primary-800 hover:bg-primary-900 text-white'
                  "
                  @click="openDrawer(group.baseType)"
                >
                  {{
                    group.overallStatus === 'Rejected'
                      ? 'Replace'
                      : group.overallStatus === 'Verified'
                        ? 'Add File'
                        : group.supportsMultipleFiles && group.uploadedCount > 0
                          ? 'Add / Manage'
                          : group.uploadedCount > 0
                            ? 'Update'
                            : 'Upload'
                  }}
                </button>
              </div>
            </div>

            <!-- Uploaded / Flagged files inside the card -->
            <div v-if="group.docs.some((d) => d.fileName || d.uploadStatus === 'Rejected')" class="space-y-1.5">
              <div
                v-for="fileDoc in group.docs.filter((d) => d.fileName || d.uploadStatus === 'Rejected')"
                :key="fileDoc.type"
                class="px-3 py-2 rounded-lg bg-gray-50 dark:bg-gray-900/50 border border-gray-200/80 dark:border-gray-700 flex items-center justify-between gap-2 text-xs"
              >
                <div class="min-w-0 space-y-0.5">
                  <p class="text-gray-800 dark:text-gray-200 truncate">
                    <strong v-if="group.supportsMultipleFiles && (group.requiredCount > 1 || group.uploadedCount > 1)" class="text-primary-700 dark:text-primary-400 mr-1">
                      {{ group.itemLabelPrefix }} #{{ documentSlotIndex(fileDoc.type) ?? 1 }}:
                    </strong>
                    {{ fileDoc.fileName || 'No file uploaded' }}
                    <template v-if="fileDoc.fileSize"> · {{ formatFileSize(fileDoc.fileSize) }}</template>
                    <template v-if="fileDoc.uploadedAt"> · Uploaded {{ formatShortUploadDate(fileDoc.uploadedAt) }}</template>
                  </p>
                  <p
                    v-if="fileDoc.uploadStatus === 'Rejected' && fileDoc.rejectionRemarks"
                    class="text-xs text-red-800 dark:text-red-200 font-medium"
                  >
                    Correction requested: {{ fileDoc.rejectionRemarks }}
                  </p>
                </div>
                <button
                  v-if="isDocumentViewable(fileDoc)"
                  type="button"
                  class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-primary-800 dark:text-primary-300 hover:bg-primary-50 dark:hover:bg-primary-900/40 rounded-lg flex-shrink-0"
                  @click="previewDoc = { ...fileDoc, previewUrl: undefined }"
                >
                  <EyeIcon class="w-4 h-4" />
                  <span>Preview</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Declaration Summary & Encoded Property Details + Status History -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 space-y-3 text-xs">
          <h2 class="text-base font-bold text-primary-900 dark:text-white">Declaration Summary</h2>
          <div class="grid grid-cols-2 gap-3">
            <InfoField label="Ownership / Title Type" :value="declaration.property?.titleType" />
            <InfoField
              label="Property Kind"
              :value="
                declaration.property?.propertyKind === 'Land with Improvements'
                  ? `Land with Improvements (${effectiveBuildingCount} building${effectiveBuildingCount === 1 ? '' : 's'})`
                  : declaration.property?.propertyKind
              "
            />
            <InfoField
              label="Plants / Trees Declared"
              :value="
                effectivePlantsTreesCount > 0
                  ? `${effectivePlantsTreesCount} species / group${effectivePlantsTreesCount === 1 ? '' : 's'}`
                  : 'None'
              "
            />
            <InfoField
              label="Filing Mode"
              :value="
                declaration.isOwnerDeclarant ?? true
                  ? 'Registered Owner'
                  : `${declaration.declarantCapacity || 'Representative'}: ${declaration.declarantName || '—'}`
              "
            />
            <InfoField
              label="Tax Exemption Claim"
              :value="declaration.taxExempt ? 'Claimed (Pending Assessor Verification)' : 'None'"
            />
          </div>

          <div
            v-if="hasEncodedPropertyDetails"
            class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-3"
          >
            <h3 class="text-xs font-bold uppercase tracking-wide text-primary-800 dark:text-primary-400">
              Encoded Property Details
            </h3>
            <div class="grid grid-cols-2 gap-3">
              <InfoField v-if="declaration.property?.titleType !== 'Untitled' && declaration.property?.titleNumber" label="Title Number" :value="declaration.property?.titleNumber" />
              <InfoField v-if="declaration.property?.landClassification" label="Classification" :value="declaration.property?.landClassification" />
              <InfoField v-if="Number(declaration.property?.totalArea || 0) > 0" label="Land Area" :value="formatAreaDisplay(declaration.property?.totalArea, declaration.property?.areaUnit)" />
              <InfoField v-if="declaration.barangay" label="Barangay" :value="declaration.barangay" />
              <InfoField v-if="declaration.property?.cadastralLotNo || declaration.property?.surveyNumber" label="Lot / Survey No." :value="[declaration.property?.cadastralLotNo, declaration.property?.surveyNumber].filter(Boolean).join(' · ')" />
              <InfoField
                v-if="declaration.technical?.northBoundary || declaration.technical?.southBoundary || declaration.technical?.eastBoundary || declaration.technical?.westBoundary"
                label="Boundaries (N/S/E/W)"
                :value="[declaration.technical?.northBoundary, declaration.technical?.southBoundary, declaration.technical?.eastBoundary, declaration.technical?.westBoundary].filter(Boolean).join(' / ')"
                colspan
              />
            </div>
          </div>
          <p
            v-else
            class="pt-3 border-t border-gray-100 dark:border-gray-700 text-gray-500 dark:text-gray-400"
          >
            Property details (title number, area, barangay, boundaries, buildings, and plants/trees) will appear here once your supporting documents are approved by the Municipal Assessor and encoded by the Assessment Clerk.
          </p>

          <div
            v-if="declaration.property?.propertyKind === 'Land with Improvements' && (declaration.technical?.buildings?.length || declaration.technical?.buildingType || declaration.technical?.buildingArea)"
            class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-2.5"
          >
            <h3 class="text-xs font-bold uppercase tracking-wide text-primary-800 dark:text-primary-400">
              Building / Improvement Information
              <template v-if="declaration.technical?.buildings?.length">
                ({{ declaration.technical.buildings.length }})
              </template>
            </h3>
            <div v-if="declaration.technical?.buildings?.length" class="space-y-2.5">
              <div
                v-for="(bldg, bIdx) in declaration.technical.buildings"
                :key="bIdx"
                class="p-3 rounded-lg border border-purple-200 dark:border-purple-800/70 bg-purple-50/30 dark:bg-purple-950/20 space-y-2"
              >
                <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-purple-100 text-purple-800 dark:bg-purple-900/60 dark:text-purple-200">
                  BUILDING #{{ bIdx + 1 }}
                </span>
                <div class="grid grid-cols-2 gap-3">
                  <InfoField label="Classification" :value="bldg.classification || declaration.property?.landClassification" />
                  <InfoField label="Actual Use" :value="bldg.actualUse || declaration.property?.actualUse" />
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
            <div v-else class="grid grid-cols-2 gap-3">
              <InfoField label="Classification" :value="declaration.technical?.buildingClassification || declaration.property?.landClassification" />
              <InfoField label="Actual Use" :value="declaration.technical?.buildingActualUse || declaration.property?.actualUse" />
              <InfoField label="Structural Type" :value="declaration.technical?.buildingType" />
              <InfoField
                label="Total Floor Area (all storeys)"
                :value="declaration.technical?.buildingArea ? `${declaration.technical.buildingArea} sq.m` : ''"
              />
              <InfoField label="Number of Storeys" :value="declaration.technical?.floors" />
              <InfoField
                label="Year Built"
                :value="
                  declaration.technical?.yearBuilt
                    ? `${declaration.technical.yearBuilt} (Age: ${Math.max(0, new Date().getFullYear() - Number(declaration.technical.yearBuilt))} yr${Math.max(0, new Date().getFullYear() - Number(declaration.technical.yearBuilt)) === 1 ? '' : 's'})`
                    : ''
                "
              />
            </div>
          </div>

          <div
            v-if="declaration.technical?.plantsTrees?.length"
            class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-2"
          >
            <h3 class="text-xs font-bold uppercase tracking-wide text-emerald-800 dark:text-emerald-400">
              Plants / Trees ({{ declaration.technical.plantsTrees.length }})
            </h3>
            <ul class="space-y-1.5 text-xs">
              <li
                v-for="(plant, idx) in declaration.technical.plantsTrees"
                :key="idx"
                class="p-2.5 rounded-lg border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/40 dark:bg-emerald-950/20 flex items-center justify-between gap-2 flex-wrap"
              >
                <span class="font-semibold text-gray-900 dark:text-white">
                  {{ plant.plantKind === 'Other' ? (plant.customPlantKind || 'Other') : plant.plantKind }}
                  <span class="font-normal text-gray-600 dark:text-gray-300">
                    · {{ plant.ageBracket }} · {{ plant.bearingStatus }}
                  </span>
                </span>
                <span class="font-bold text-emerald-800 dark:text-emerald-300">Qty: {{ plant.quantity }}</span>
              </li>
            </ul>
          </div>
        </section>

        <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 space-y-3">
          <h2 class="text-base font-bold text-primary-900 dark:text-white">Application Status History</h2>
          <StatusHistoryTimeline :items="declaration.statusHistory" />
        </section>
      </div>

      <!-- Shared Side-Window Document Drawer -->
      <DocumentManagementDrawer
        v-model="localDocuments"
        :open="drawerOpen"
        :application-id="declaration.id"
        :reference-number="declaration.intakeRef"
        :application-status="declaration.status"
        :title-type="declaration.property?.titleType || 'TCT'"
        :property-kind="declaration.property?.propertyKind || 'Land'"
        :has-plants-trees="effectivePlantsTreesCount > 0"
        :building-count="effectiveBuildingCount"
        :plants-trees-count="effectivePlantsTreesCount"
        :tax-exempt="!!declaration.taxExempt"
        :is-owner-declarant="declaration.isOwnerDeclarant ?? true"
        :checklist-version="declaration.checklistVersion ?? 2"
        :required-override="declaration.requiredDocuments"
        :readonly="!canModify"
        :initial-focus-type="drawerFocusType"
        :upload-handler="uploadMyDeclarationDocumentApi"
        :meta-handler="updateMyDeclarationDocumentMetaApi"
        :remove-handler="removeMyDeclarationDocumentApi"
        @close="closeDrawerAndRefresh"
      />

      <DocumentPreviewModal :open="!!previewDoc" :document="previewDoc" @close="previewDoc = null" />
    </template>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import {
  ArrowLeftIcon,
  ExclamationTriangleIcon,
  EyeIcon,
  FolderOpenIcon,
} from '@heroicons/vue/24/outline'
import type { PropertyApplication, PropertyDocument } from '@/stores/property'
import {
  fetchMyDeclarationApi,
  removeMyDeclarationDocumentApi,
  resubmitMyDeclarationApi,
  submitMyDeclarationApi,
  updateMyDeclarationDocumentMetaApi,
  uploadMyDeclarationDocumentApi,
} from '@/services/taxpayerDeclarationsApi'
import {
  documentSlotIndex,
  formatAreaDisplay,
  formatDocumentStatusLabel,
  getDocumentDisplayMeta,
} from '@/constants/documents'
import {
  computeDocumentSummary,
  createEmptyDocuments,
  formatFileSize,
  formatShortUploadDate,
  groupDocumentsByBaseType,
  isDocumentViewable,
  mergeDocumentsFromServer,
  missingRequiredDocuments,
  type DocumentCardGroup,
} from '@/utils/documents'
import { parseApiError } from '@/services/apiError'
import { useToast } from '@/composables/useToast'
import StatusBadge from '@/components/common/StatusBadge.vue'
import InfoField from '@/components/review/InfoField.vue'
import StatusHistoryTimeline from '@/components/registration/StatusHistoryTimeline.vue'
import DocumentSummaryBar from '@/components/registration/DocumentSummaryBar.vue'
import DocumentManagementDrawer from '@/components/registration/DocumentManagementDrawer.vue'
import DocumentPreviewModal from '@/components/review/DocumentPreviewModal.vue'

const route = useRoute()
const toast = useToast()

const loading = ref(true)
const loadError = ref('')
const declaration = ref<PropertyApplication | null>(null)
const localDocuments = ref<PropertyDocument[]>(createEmptyDocuments())
const drawerOpen = ref(false)
const drawerFocusType = ref<string | null>(null)
const previewDoc = ref<PropertyDocument | null>(null)
const correctionNotes = ref('')
const attested = ref(false)
const submitting = ref(false)
const submitError = ref('')

const canModify = computed(
  () =>
    declaration.value?.status === 'Draft' ||
    (declaration.value?.status === 'Returned' && declaration.value?.returnTarget !== 'clerk'),
)

const hasEncodedPropertyDetails = computed(() => {
  const d = declaration.value
  if (!d) return false
  return Boolean(
    d.barangay ||
      d.property?.titleNumber ||
      d.property?.landClassification ||
      Number(d.property?.totalArea || 0) > 0 ||
      d.property?.cadastralLotNo ||
      d.property?.surveyNumber ||
      d.technical?.northBoundary ||
      d.technical?.southBoundary ||
      d.technical?.eastBoundary ||
      d.technical?.westBoundary,
  )
})

const effectiveBuildingCount = computed(() => {
  if (declaration.value?.property?.propertyKind !== 'Land with Improvements') return 0
  return Math.max(
    1,
    Number(declaration.value?.technical?.declaredBuildingCount ?? 0),
    declaration.value?.technical?.buildings?.length ?? 0,
  )
})

const effectivePlantsTreesCount = computed(() =>
  Math.max(
    Number(declaration.value?.technical?.declaredPlantsTreesCount ?? 0),
    declaration.value?.technical?.plantsTrees?.length ?? 0,
  ),
)

const displayMetaFor = (type: string) =>
  getDocumentDisplayMeta(type, declaration.value?.property?.titleType, {
    buildingCount: effectiveBuildingCount.value,
    plantsTreesCount: effectivePlantsTreesCount.value,
  })

const baseDisplayMetaFor = (baseType: string) =>
  getDocumentDisplayMeta(baseType, declaration.value?.property?.titleType, {
    buildingCount: 1,
    plantsTreesCount: 1,
  })

const groupStatusLabel = (group: DocumentCardGroup): string => {
  if (group.rejectedCount > 0) {
    return formatDocumentStatusLabel('Rejected', { applicationStatus: declaration.value?.status })
  }
  if (group.supportsMultipleFiles && group.itemLabelPrefix !== 'File' && group.docs.length > 1) {
    const targetTotal = group.requiredCount > 1 ? group.requiredCount : group.docs.length
    if (group.verifiedCount >= targetTotal && group.verifiedCount === group.uploadedCount) {
      return formatDocumentStatusLabel('Verified', { applicationStatus: declaration.value?.status })
    }
    if (group.uploadedCount > 0) {
      return `${group.uploadedCount}/${targetTotal} Uploaded`
    }
    return formatDocumentStatusLabel('Pending', { applicationStatus: declaration.value?.status })
  }
  if (group.supportsMultipleFiles && group.uploadedCount > 1) {
    if (group.verifiedCount === group.uploadedCount) {
      return `${group.uploadedCount} Accepted`
    }
    return `${group.uploadedCount} Files Uploaded`
  }
  return formatDocumentStatusLabel(group.overallStatus, { applicationStatus: declaration.value?.status })
}

const docSummary = computed(() =>
  computeDocumentSummary(localDocuments.value, {
    titleType: declaration.value?.property?.titleType,
    propertyKind: declaration.value?.property?.propertyKind ?? 'Land',
    hasPlantsTrees: effectivePlantsTreesCount.value > 0,
    buildingCount: effectiveBuildingCount.value,
    plantsTreesCount: effectivePlantsTreesCount.value,
    taxExempt: !!declaration.value?.taxExempt,
    isOwnerDeclarant: declaration.value?.isOwnerDeclarant ?? true,
    checklistVersion: declaration.value?.checklistVersion ?? 2,
    requiredOverride: declaration.value?.requiredDocuments,
  }),
)

const groupedVisibleDocs = computed(() =>
  groupDocumentsByBaseType(docSummary.value.visibleDocs, docSummary.value.requiredTypes),
)

const missingRequired = computed(() =>
  missingRequiredDocuments(
    localDocuments.value,
    declaration.value?.property?.titleType,
    !!declaration.value?.taxExempt,
    declaration.value?.isOwnerDeclarant ?? true,
    declaration.value?.checklistVersion ?? 2,
    declaration.value?.property?.propertyKind ?? 'Land',
    effectiveBuildingCount.value,
  ),
)

const syncDocs = (app: PropertyApplication) => {
  localDocuments.value = mergeDocumentsFromServer(app.documents)
}

const loadDeclaration = async () => {
  loading.value = true
  loadError.value = ''
  try {
    const app = await fetchMyDeclarationApi(route.params.id as string)
    declaration.value = app
    syncDocs(app)
  } catch (e) {
    loadError.value = parseApiError(e).message || 'Could not load declaration.'
  } finally {
    loading.value = false
  }
}

const openDrawer = (focusType?: string) => {
  drawerFocusType.value = focusType ?? null
  drawerOpen.value = true
}

const closeDrawerAndRefresh = async () => {
  drawerOpen.value = false
  drawerFocusType.value = null
  try {
    const fresh = await fetchMyDeclarationApi(route.params.id as string)
    declaration.value = fresh
    syncDocs(fresh)
  } catch {
    // Keep optimistic local document state if silent refresh fails
  }
}

const handleSubmitOrResubmit = async () => {
  if (!declaration.value) return
  submitError.value = ''
  submitting.value = true
  try {
    const updated =
      declaration.value.status === 'Returned'
        ? await resubmitMyDeclarationApi(declaration.value.id, correctionNotes.value.trim(), true)
        : await submitMyDeclarationApi(declaration.value.id, true)
    declaration.value = updated
    syncDocs(updated)
    correctionNotes.value = ''
    attested.value = false
    toast.success(`Declaration ${updated.intakeRef} submitted to the Assessor's Office.`)
  } catch (e) {
    submitError.value = parseApiError(e).message
    toast.error(submitError.value, 'Submission Failed')
  } finally {
    submitting.value = false
  }
}

const friendlyStatusLabel = (status: string, returnTarget?: string | null): string => {
  switch (status) {
    case 'Pending_Assessor_Review':
      return 'Under Assessor Document Review'
    case 'Pending_Intake':
      return 'Documents Approved — For Clerk Encoding'
    case 'Under_Review':
      return 'Final Assessor Review'
    case 'On_Hold':
      return 'On Hold (Verification)'
    case 'Returned':
      return returnTarget === 'clerk' ? 'Office Updating Encoded Details' : 'Returned for Correction'
    case 'Active':
      return 'Approved & Active'
    default:
      return status.replace(/_/g, ' ')
  }
}

onMounted(() => {
  void loadDeclaration()
})
</script>
