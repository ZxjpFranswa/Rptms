<template>
  <div class="min-h-full bg-gray-100 dark:bg-gray-900">
    <div class="max-w-5xl mx-auto px-4 sm:px-6 pt-5 pb-8 space-y-5">
      <!-- Loading Edit Target -->
      <div
        v-if="loadingEdit"
        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 space-y-4 animate-pulse"
      >
        <div class="h-6 w-1/3 bg-gray-200 dark:bg-gray-700 rounded" />
        <div class="h-4 w-2/3 bg-gray-100 dark:bg-gray-700/60 rounded" />
        <div class="h-48 bg-gray-100 dark:bg-gray-700/60 rounded-xl" />
      </div>

      <!-- Read-Only Guard for Locked Registrations -->
      <div
        v-else-if="lockedApplication"
        class="bg-white dark:bg-gray-800 rounded-xl border border-amber-300 dark:border-amber-700 shadow-sm p-6 sm:p-8 space-y-4"
      >
        <div class="flex items-start justify-between gap-4 flex-wrap">
          <div>
            <h2 class="text-xl font-bold text-gray-900 dark:text-white">
              Registration {{ lockedApplication.intakeRef }} Is Read-Only
            </h2>
            <p class="text-sm text-gray-600 dark:text-gray-300 mt-1">
              <template v-if="lockedApplication.status === 'Pending_Assessor_Review'">
                This online taxpayer declaration is currently in Stage 1 document review with the <strong>Municipal Assessor</strong> and will unlock for Clerk encoding once approved.
              </template>
              <template v-else-if="lockedApplication.status === 'Returned' && lockedApplication.returnTarget === 'taxpayer'">
                This declaration was returned by the Municipal Assessor to the <strong>Taxpayer</strong> for document replacements and is read-only until resubmitted and approved.
              </template>
              <template v-else>
                Only <strong>Draft</strong>, <strong>For Clerk Encoding</strong>, and <strong>Clerk-Returned</strong> registrations can be modified.
                This record is currently locked with status:
              </template>
            </p>
          </div>
          <StatusBadge :status="lockedApplication.status" size="md" />
        </div>
        <div class="flex flex-wrap gap-3 pt-2">
          <router-link
            :to="{ name: 'ClerkPropertyDetail', params: { id: lockedApplication.id } }"
            class="px-4 py-2 text-sm font-semibold text-white bg-primary-800 hover:bg-primary-900 rounded-lg transition"
          >
            View Registration Details
          </router-link>
          <router-link
            to="/clerk/registrations"
            class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition"
          >
            Back to Registration Queue
          </router-link>
        </div>
      </div>

      <template v-else>
        <!-- Clean Page Header -->
        <header
          class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
        >
          <div class="space-y-1 min-w-0">
            <div class="flex items-center gap-2.5 flex-wrap">
              <router-link
                to="/clerk/registrations"
                class="inline-flex items-center gap-1 text-xs font-semibold text-primary-800 dark:text-primary-400 hover:underline"
              >
                <ArrowLeftIcon class="w-3.5 h-3.5" />
                <span>Back to Queue</span>
              </router-link>
              <span class="text-gray-300 dark:text-gray-600" aria-hidden="true">/</span>
              <span
                v-if="editingRef"
                class="text-xs font-mono font-bold px-2 py-0.5 rounded-md bg-primary-50 dark:bg-primary-900/40 text-primary-800 dark:text-primary-300 border border-primary-200/70 dark:border-primary-800"
              >
                {{ editingRef }}
              </span>
              <span
                v-else
                class="text-xs font-medium px-2 py-0.5 rounded-md bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300"
              >
                New Draft
              </span>
              <StatusBadge :status="editingStatus || 'Draft'" />
            </div>

            <h1 class="text-xl sm:text-2xl font-bold text-primary-900 dark:text-white tracking-tight">
              {{ isEditMode ? 'Edit Property Registration' : 'New Property Registration' }}
            </h1>
            <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-400">
              {{
                editingStatus === 'Returned'
                  ? 'Review Assessor remarks, update flagged fields or returned documents, and resubmit.'
                  : 'Encode taxpayer-submitted registration details and manage requirements side by side.'
              }}
            </p>
          </div>

          <div class="flex items-center gap-2 flex-wrap flex-shrink-0 self-start sm:self-center">
            <button
              type="button"
              class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-lg border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-200 bg-amber-50 dark:bg-amber-950/40 hover:bg-amber-100 dark:hover:bg-amber-900/50 transition"
              @click="openOcrModal()"
            >
              <SparklesIcon class="w-4 h-4 text-amber-600 dark:text-amber-400" />
              <span>Scan Document (OCR)</span>
            </button>
            <button
              type="button"
              class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-lg border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 transition"
              @click="openDocumentDrawer()"
            >
              <FolderOpenIcon class="w-4 h-4 text-primary-700 dark:text-primary-400" />
              <span>Documents</span>
              <span
                class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                :class="
                  docSummary.returnedCount > 0
                    ? 'bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-200'
                    : docSummary.requiredPending > 0
                      ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200'
                      : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200'
                "
              >
                {{ docSummary.requiredSatisfied }}/{{ docSummary.totalRequired }}
              </span>
            </button>
          </div>
        </header>

        <!-- Compact Document Summary Indicator -->
        <DocumentSummaryBar :summary="docSummary" @open="openDocumentDrawer()" />

        <!-- Stage 1 Assessor Document Pre-Approval Banner (for Assessor-approved online filings) -->
        <div
          v-if="editingStatus === 'Pending_Intake' && editingDocsApprovedAt"
          class="p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-300 dark:border-emerald-800 text-sm text-emerald-950 dark:text-emerald-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
        >
          <div class="space-y-1">
            <p class="font-bold text-xs uppercase tracking-wide text-emerald-800 dark:text-emerald-300 flex items-center gap-1.5">
              <CheckCircleIcon class="w-4 h-4" />
              Documents Pre-Approved by Municipal Assessor
            </p>
            <p class="text-xs text-emerald-900 dark:text-emerald-200">
              Approved by <strong>{{ editingDocsApprovedByName || 'Municipal Assessor' }}</strong> on
              <strong>{{ new Date(editingDocsApprovedAt).toLocaleString('en-PH', { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) }}</strong>.
              Encode the property details, BLGF PIN, field verification, and Appraisal below, then submit for final Tax Declaration sign-off.
            </p>
            <p v-if="editingRemarks" class="text-xs italic text-emerald-800 dark:text-emerald-300">
              Assessor note: "{{ editingRemarks }}"
            </p>
          </div>
        </div>

        <!-- Assessor Return Remarks Banner -->
        <div
          v-if="editingStatus === 'Returned' && editingRemarks"
          role="alert"
          class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 text-sm text-amber-950 dark:text-amber-200 flex flex-col sm:flex-row sm:items-start justify-between gap-3"
        >
          <div class="space-y-1">
            <p class="font-bold text-xs uppercase tracking-wide text-amber-800 dark:text-amber-300 flex items-center gap-1.5">
              <ExclamationTriangleIcon class="w-4 h-4" />
              Assessor Remarks Requiring Correction
            </p>
            <p class="whitespace-pre-wrap text-xs sm:text-sm">{{ editingRemarks }}</p>
          </div>
          <button
            v-if="rejectedDocs.length > 0"
            type="button"
            class="px-3 py-1.5 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-lg transition self-start whitespace-nowrap"
            @click="openDocumentDrawer(rejectedDocs[0]?.type)"
          >
            Fix {{ rejectedDocs.length }} Returned Doc{{ rejectedDocs.length === 1 ? '' : 's' }}
          </button>
        </div>

        <!-- Enhanced Horizontal Progress Stepper -->
        <nav
          aria-label="Registration progress"
          class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm px-4 py-3.5 sm:px-5"
        >
          <!-- Mobile / Compact Stepper -->
          <div class="lg:hidden space-y-3">
            <div class="flex items-center justify-between text-xs">
              <span class="font-bold text-primary-900 dark:text-white">
                Step {{ currentStep + 1 }} of {{ stepConfigs.length }}: {{ stepConfigs[currentStep].title }}
              </span>
              <span class="font-semibold text-gray-500 dark:text-gray-400">
                {{ Math.round(((currentStep + 1) / stepConfigs.length) * 100) }}%
              </span>
            </div>
            <div class="w-full h-1.5 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
              <div
                class="h-full bg-primary-700 transition-all duration-300"
                :style="{ width: `${((currentStep + 1) / stepConfigs.length) * 100}%` }"
              />
            </div>
            <div class="flex gap-1.5 overflow-x-auto pb-1">
              <button
                v-for="(step, idx) in stepConfigs"
                :key="step.key"
                type="button"
                :disabled="!canJumpToStep(idx)"
                :class="[
                  'inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition focus:outline-none focus:ring-2 focus:ring-primary-500',
                  currentStep === idx
                    ? 'bg-primary-800 text-white'
                    : stepHasWarning(idx)
                      ? 'bg-amber-50 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800'
                      : canJumpToStep(idx)
                        ? 'bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200'
                        : 'bg-gray-50 dark:bg-gray-800 text-gray-400 cursor-not-allowed',
                ]"
                @click="jumpToStep(idx)"
              >
                <span>{{ idx + 1 }}. {{ step.shortTitle }}</span>
                <ExclamationCircleIcon
                  v-if="stepHasWarning(idx) && currentStep !== idx"
                  class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400"
                />
                <CheckCircleIcon
                  v-else-if="isStepCompleted(idx)"
                  class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400"
                />
              </button>
            </div>
          </div>

          <!-- Desktop 7-Step Horizontal Stepper -->
          <ol class="hidden lg:grid grid-cols-7 gap-1.5">
            <li v-for="(step, index) in stepConfigs" :key="step.key" class="relative flex items-center">
              <button
                type="button"
                :disabled="!canJumpToStep(index)"
                :aria-current="currentStep === index ? 'step' : undefined"
                :title="stepIssueMessage(index) || step.description"
                class="w-full flex items-start gap-2.5 p-2 rounded-lg text-left transition focus:outline-none focus:ring-2 focus:ring-primary-500 disabled:cursor-not-allowed"
                :class="[
                  currentStep === index
                    ? 'bg-primary-50/80 dark:bg-primary-950/40 ring-1 ring-primary-200 dark:ring-primary-800'
                    : canJumpToStep(index)
                      ? 'hover:bg-gray-50 dark:hover:bg-gray-700/50'
                      : 'opacity-65',
                ]"
                @click="jumpToStep(index)"
              >
                <span
                  :class="[
                    'w-7 h-7 rounded-full flex items-center justify-center font-bold text-xs flex-shrink-0 mt-0.5 transition',
                    currentStep === index
                      ? 'bg-primary-800 text-white ring-4 ring-primary-100 dark:ring-primary-900/50'
                      : stepHasWarning(index)
                        ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/60 dark:text-amber-200 ring-2 ring-amber-300 dark:ring-amber-700'
                        : isStepCompleted(index)
                          ? 'bg-emerald-600 text-white'
                          : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300',
                  ]"
                >
                  <ExclamationCircleIcon v-if="stepHasWarning(index) && currentStep !== index" class="w-4 h-4" />
                  <span v-else-if="isStepCompleted(index)">✓</span>
                  <span v-else>{{ index + 1 }}</span>
                </span>
                <span class="min-w-0 flex-1">
                  <span
                    class="block text-xs font-bold leading-tight truncate"
                    :class="
                      currentStep === index
                        ? 'text-primary-900 dark:text-primary-300'
                        : stepHasWarning(index)
                          ? 'text-amber-800 dark:text-amber-300'
                          : 'text-gray-800 dark:text-gray-200'
                    "
                  >
                    {{ step.shortTitle }}
                  </span>
                  <span class="block text-[11px] text-gray-500 dark:text-gray-400 truncate mt-0.5">
                    {{ stepHasWarning(index) ? 'Missing info' : step.description }}
                  </span>
                </span>
              </button>
            </li>
          </ol>
        </nav>

        <!-- Step Validation Alert Banner -->
        <div
          v-if="stepError"
          role="alert"
          class="p-4 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 flex items-start justify-between gap-3 text-sm text-red-800 dark:text-red-200"
        >
          <div class="flex items-start gap-2.5">
            <ExclamationCircleIcon class="w-5 h-5 text-red-600 dark:text-red-400 flex-shrink-0 mt-0.5" />
            <span>{{ stepError }}</span>
          </div>
          <button
            type="button"
            class="text-xs font-semibold text-red-700 dark:text-red-300 hover:underline flex-shrink-0"
            @click="stepError = ''"
          >
            Dismiss
          </button>
        </div>

        <!-- Wizard Form Content -->
        <form class="space-y-5" @submit.prevent="handleNextStep">
          <!-- ============================================================ -->
          <!-- STEP 1: Owner & Declarant Information                        -->
          <!-- ============================================================ -->
          <div
            v-if="currentStep === 0"
            class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm divide-y divide-gray-200 dark:divide-gray-700"
          >
            <div class="px-5 sm:px-7 py-4">
              <h2 class="text-base sm:text-lg font-bold text-primary-900 dark:text-white">
                1. Owner &amp; Declarant Information
              </h2>
              <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                Check prior records first, link or encode the declared owner, and specify who is filing.
              </p>
            </div>

            <!-- Section 1A: Prior Record Search -->
            <section class="p-5 sm:px-7 space-y-3">
              <div class="flex items-center justify-between gap-2 flex-wrap">
                <div>
                  <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                    Pre-Registration Record Search (BLGF Intake Check)
                  </h3>
                  <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    Verify the parcel is not already registered or pending review before encoding a new filing.
                  </p>
                </div>
                <span v-if="searchingPrior" class="text-xs font-medium text-primary-700 dark:text-primary-400">
                  Checking registry...
                </span>
              </div>

              <div class="relative">
                <MagnifyingGlassIcon class="w-4 h-4 text-gray-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input
                  v-model="priorSearchQuery"
                  type="search"
                  placeholder="Search existing records by PIN, Title No., Survey No., Lot No., or Owner Name..."
                  class="w-full pl-9 pr-3.5 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                />
              </div>

              <div
                v-if="priorMatches.length > 0 || priorPendingMatches.length > 0"
                class="rounded-lg border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-950/40 p-3 space-y-2.5"
              >
                <div v-if="priorMatches.length > 0" class="space-y-1.5">
                  <p class="text-xs font-bold text-amber-900 dark:text-amber-200">
                    Existing Official Property Record(s) Found:
                  </p>
                  <ul class="space-y-1 text-xs text-amber-950 dark:text-amber-100">
                    <li v-for="pm in priorMatches" :key="pm.id" class="flex items-center justify-between gap-2">
                      <span>
                        <strong class="font-mono">{{ pm.pin }}</strong> · {{ pm.declaredOwnerName }} · Brgy. {{ pm.barangay }}
                        <span v-if="pm.titleNumber"> · {{ pm.titleType }} {{ pm.titleNumber }}</span>
                      </span>
                      <StatusBadge :status="pm.recordStatus" />
                    </li>
                  </ul>
                </div>

                <div v-if="priorPendingMatches.length > 0" class="space-y-1.5 pt-2 border-t border-amber-200 dark:border-amber-800">
                  <p class="text-xs font-bold text-amber-900 dark:text-amber-200">
                    In-Progress Registration Filing(s) Found:
                  </p>
                  <ul class="space-y-1 text-xs text-amber-950 dark:text-amber-100">
                    <li v-for="pa in priorPendingMatches" :key="pa.id" class="flex items-center justify-between gap-2">
                      <span>
                        <strong class="font-mono">{{ pa.intakeRef }}</strong> · {{ pa.taxpayerName }} · Brgy. {{ pa.barangay || '—' }}
                        <span v-if="pa.property?.titleNumber"> · {{ pa.property.titleType }} {{ pa.property.titleNumber }}</span>
                      </span>
                      <StatusBadge :status="pa.status" />
                    </li>
                  </ul>
                </div>
              </div>
              <p
                v-else-if="priorSearchQuery.trim().length >= 2 && !searchingPrior"
                class="text-xs text-emerald-700 dark:text-emerald-400 font-medium"
              >
                No existing official property records or pending filings matched "{{ priorSearchQuery.trim() }}".
              </p>

              <label
                class="flex items-start gap-2.5 p-3 rounded-lg border cursor-pointer transition text-xs"
                :class="
                  formData.priorRecordSearchConfirmed
                    ? 'bg-emerald-50/70 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800 text-emerald-950 dark:text-emerald-100'
                    : 'bg-gray-50 dark:bg-gray-900/50 border-gray-200 dark:border-gray-700 text-gray-800 dark:text-gray-200'
                "
              >
                <input
                  v-model="formData.priorRecordSearchConfirmed"
                  type="checkbox"
                  class="mt-0.5 w-4 h-4 rounded border-gray-400 text-primary-700 focus:ring-primary-500"
                />
                <span>
                  I confirm that prior Property Registry and pending application records were checked and this parcel is not already registered.
                  <span v-if="editingChecklistVersion >= 2" class="text-red-600 font-bold">*</span>
                </span>
              </label>
            </section>

            <!-- Section 1B: Declared Owner / Taxpayer -->
            <section class="p-5 sm:px-7 space-y-4">
              <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                  Declared Owner / Taxpayer Details
                </h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                  Link an existing taxpayer record if available to prevent duplicate owner profiles.
                </p>
              </div>

              <!-- Existing Owner Search & Link -->
              <div class="p-3.5 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 space-y-2.5">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                  <label for="owner-lookup" class="text-xs font-semibold text-gray-700 dark:text-gray-300">
                    Lookup Existing Owner (Name, Corporate Name, TIN, or Contact)
                  </label>
                  <span v-if="searchingOwners" class="text-xs text-primary-700 dark:text-primary-400">Searching...</span>
                </div>

                <input
                  id="owner-lookup"
                  v-model="ownerSearchQuery"
                  type="search"
                  placeholder="Type at least 2 characters to search existing owners..."
                  class="w-full px-3.5 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                />

                <div
                  v-if="ownerLocked && linkedTaxpayer"
                  class="p-3 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                >
                  <div class="text-xs sm:text-sm">
                    <p class="font-bold text-emerald-950 dark:text-emerald-200">
                      Linked Owner: {{ linkedTaxpayer.displayName || `${linkedTaxpayer.lastName}, ${linkedTaxpayer.firstName}` }}
                    </p>
                    <p class="text-xs text-emerald-800 dark:text-emerald-300 mt-0.5">
                      {{ linkedTaxpayer.ownerType || 'Individual' }} · TIN: {{ linkedTaxpayer.tin || 'N/A' }} · {{ linkedTaxpayer.contact }}
                    </p>
                    <p v-if="linkedTaxpayerIsShared" class="text-[11px] text-emerald-900 dark:text-emerald-300 mt-1">
                      Shared across multiple filings. Unlink to assign a different owner profile.
                    </p>
                    <p
                      v-if="!formData.contact.trim() || !formData.address.trim()"
                      class="text-[11px] text-amber-800 dark:text-amber-300 font-semibold mt-1"
                    >
                      This existing owner profile is missing a contact number or mailing address. Unlink or update the owner record before submitting.
                    </p>
                  </div>
                  <button
                    type="button"
                    class="px-3 py-1.5 text-xs font-semibold text-emerald-900 dark:text-emerald-200 border border-emerald-300 dark:border-emerald-700 rounded-lg hover:bg-emerald-100 dark:hover:bg-emerald-900/50 self-start sm:self-auto"
                    @click="unlinkExistingOwner"
                  >
                    Unlink / New Owner
                  </button>
                </div>

                <div
                  v-else-if="ownerMatches.length > 0"
                  class="divide-y divide-gray-200 dark:divide-gray-700 rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 overflow-hidden"
                >
                  <div
                    v-for="match in ownerMatches"
                    :key="match.id"
                    class="p-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 hover:bg-gray-50 dark:hover:bg-gray-700/40"
                  >
                    <div class="text-xs min-w-0">
                      <p class="font-semibold text-gray-900 dark:text-white truncate">
                        {{ match.displayName || `${match.lastName}, ${match.firstName}` }}
                      </p>
                      <p class="text-gray-500 dark:text-gray-400 truncate">
                        {{ match.ownerType || 'Individual' }} · TIN: {{ match.tin || 'None' }} · {{ match.contact }}
                      </p>
                    </div>
                    <button
                      type="button"
                      class="px-3 py-1.5 text-xs font-semibold text-white bg-primary-800 hover:bg-primary-900 rounded-lg self-start sm:self-auto whitespace-nowrap"
                      @click="selectExistingOwner(match)"
                    >
                      Use Owner
                    </button>
                  </div>
                </div>
                <p
                  v-else-if="ownerSearchQuery.trim().length >= 2 && !searchingOwners"
                  class="text-xs text-gray-500 dark:text-gray-400"
                >
                  No existing owner matched "{{ ownerSearchQuery.trim() }}". Encode the new owner below.
                </p>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <FormSelect
                  v-model="formData.ownerType"
                  label="Owner Type"
                  :options="OWNER_TYPES"
                  :disabled="ownerLocked"
                  required
                />
                <FormInput
                  v-model="formData.tin"
                  label="TIN (Tax Identification Number)"
                  placeholder="Optional (e.g. 123-456-789-000)"
                  hint="Optional; 9 or 12 digits."
                  :error="formData.tin.trim() && !tinFormatValid ? 'TIN must contain 9 or 12 digits (e.g. 123-456-789-000).' : undefined"
                  :disabled="ownerLocked"
                />
              </div>

              <div v-if="isNonIndividualOwner">
                <FormInput
                  v-model="formData.corporateName"
                  label="Organization / Entity / Estate Name"
                  placeholder="e.g. Magarao Agricultural Cooperative, Inc."
                  :disabled="ownerLocked"
                  required
                />
              </div>
              <div v-else class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
                <FormInput
                  v-model="formData.lastName"
                  label="Last Name"
                  placeholder="Dela Cruz"
                  :disabled="ownerLocked"
                  required
                />
                <FormInput
                  v-model="formData.firstName"
                  label="First Name"
                  placeholder="Juan"
                  :disabled="ownerLocked"
                  required
                />
                <FormInput
                  v-model="formData.middleName"
                  label="Middle Name"
                  placeholder="Optional"
                  :disabled="ownerLocked"
                />
                <FormInput
                  v-model="formData.suffix"
                  label="Suffix"
                  placeholder="Jr., Sr., III"
                  :disabled="ownerLocked"
                />
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <FormInput
                  v-model="formData.contact"
                  label="Contact Number"
                  placeholder="09XX-XXX-XXXX or (054) XXX-XXXX"
                  :error="formData.contact.trim() && !contactFormatValid ? 'Enter a valid Philippine mobile or landline number (7–15 digits).' : undefined"
                  :disabled="ownerLocked"
                  required
                />
                <FormInput
                  v-model="formData.email"
                  label="Email Address"
                  type="email"
                  placeholder="Optional (leave blank if unavailable)"
                  :disabled="ownerLocked"
                />
              </div>

              <FormInput
                v-model="formData.address"
                label="Owner Mailing / Residential Address"
                placeholder="House/Lot No., Street/Sitio, Barangay, Municipality, Province"
                :disabled="ownerLocked"
                required
              />
            </section>

            <!-- Section 1C: Declarant / Filing Capacity -->
            <section class="p-5 sm:px-7 space-y-4">
              <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                  Declarant / Person Filing
                </h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                  Indicate whether the registered owner is filing personally or through an authorized representative.
                </p>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label
                  :class="[
                    'p-3.5 rounded-xl border flex items-start gap-3 transition',
                    isNonIndividualOwner
                      ? 'bg-gray-50 dark:bg-gray-900/40 border-gray-200 dark:border-gray-700 opacity-50 cursor-not-allowed'
                      : formData.isOwnerDeclarant
                        ? 'bg-primary-50/70 dark:bg-primary-950/30 border-primary-500 ring-1 ring-primary-500 cursor-pointer'
                        : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 hover:border-gray-300 cursor-pointer',
                  ]"
                >
                  <input
                    type="radio"
                    name="declarantMode"
                    :checked="formData.isOwnerDeclarant"
                    :disabled="isNonIndividualOwner"
                    class="mt-0.5 text-primary-700 focus:ring-primary-500"
                    @change="formData.isOwnerDeclarant = true"
                  />
                  <div>
                    <span class="block text-sm font-semibold text-gray-900 dark:text-white">
                      Owner is filing personally
                    </span>
                    <span class="block text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                      No Special Power of Attorney (SPA) required.
                    </span>
                  </div>
                </label>

                <label
                  :class="[
                    'p-3.5 rounded-xl border flex items-start gap-3 cursor-pointer transition',
                    !formData.isOwnerDeclarant
                      ? 'bg-amber-50/70 dark:bg-amber-950/30 border-amber-400 ring-1 ring-amber-400'
                      : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 hover:border-gray-300',
                  ]"
                >
                  <input
                    type="radio"
                    name="declarantMode"
                    :checked="!formData.isOwnerDeclarant"
                    class="mt-0.5 text-primary-700 focus:ring-primary-500"
                    @change="formData.isOwnerDeclarant = false"
                  />
                  <div>
                    <span class="block text-sm font-semibold text-gray-900 dark:text-white">
                      Representative / Administrator / Officer
                    </span>
                    <span class="block text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                      Adds Authorization (SPA) to required documents.
                    </span>
                  </div>
                </label>
              </div>

              <p v-if="isNonIndividualOwner" class="text-xs text-amber-800 dark:text-amber-300 font-medium">
                Non-individual owners (<strong>{{ formData.ownerType }}</strong>) must file through a natural-person declarant with Authorization / SPA / Board Resolution.
              </p>

              <div
                v-if="!formData.isOwnerDeclarant"
                class="p-4 rounded-xl bg-amber-50/60 dark:bg-amber-950/20 border border-amber-200 dark:border-amber-800 space-y-4"
              >
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <FormSelect
                    v-model="formData.declarantCapacity"
                    label="Declarant Capacity / Relationship"
                    :options="nonOwnerCapacities"
                    required
                  />
                  <FormInput
                    v-model="formData.declarantName"
                    label="Declarant Full Name"
                    placeholder="Full name of person filing"
                    required
                  />
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <FormInput
                    v-model="formData.declarantContact"
                    label="Declarant Contact Number"
                    placeholder="09XX-XXX-XXXX"
                    :error="formData.declarantContact.trim() && !declarantContactFormatValid ? 'Enter a valid Philippine mobile or landline number (7–15 digits).' : undefined"
                    required
                  />
                  <FormInput
                    v-model="formData.declarantAddress"
                    label="Declarant Address"
                    placeholder="Complete mailing address of declarant"
                    required
                  />
                </div>
                <div class="flex items-center justify-between gap-2 flex-wrap pt-1 text-xs text-amber-900 dark:text-amber-200">
                  <span>
                    <strong>Authorization (SPA)</strong> has been added to the required document checklist.
                  </span>
                  <button
                    type="button"
                    class="font-semibold underline hover:text-amber-950 dark:hover:text-amber-100"
                    @click="openDocumentDrawer('Authorization (SPA)')"
                  >
                    Upload SPA in Drawer →
                  </button>
                </div>
              </div>
            </section>
          </div>

          <!-- ============================================================ -->
          <!-- STEP 2: Location Information                                 -->
          <!-- ============================================================ -->
          <div
            v-if="currentStep === 1"
            class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm divide-y divide-gray-200 dark:divide-gray-700"
          >
            <div class="px-5 sm:px-7 py-4">
              <h2 class="text-base sm:text-lg font-bold text-primary-900 dark:text-white">
                2. Location Information
              </h2>
              <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                Provide a Street Address, a Sitio / Purok (for rural parcels), or both, and select the Magarao barangay first so PIN suggestions and duplicate checks use the right barangay.
              </p>
            </div>

            <div v-if="duplicateCheck && duplicateCheck.matches.length > 0" class="px-5 sm:px-7 py-4">
              <div
                role="alert"
                :class="[
                  'p-4 rounded-xl border text-sm space-y-1.5',
                  duplicateCheck.hasBlocking
                    ? 'bg-red-50 dark:bg-red-950/40 border-red-300 dark:border-red-800 text-red-900 dark:text-red-200'
                    : 'bg-amber-50 dark:bg-amber-950/40 border-amber-300 dark:border-amber-800 text-amber-900 dark:text-amber-200',
                ]"
              >
                <p class="font-bold">
                  {{
                    duplicateCheck.hasBlocking
                      ? 'Blocking Duplicate Property Conflict Detected'
                      : 'Potential Duplicate Parcel Match Found in Selected Barangay'
                  }}
                </p>
                <ul class="list-disc list-inside text-xs space-y-1">
                  <li v-for="(m, idx) in duplicateCheck.matches" :key="idx">
                    {{ m.message }} (Owner: {{ m.taxpayerName }}, Brgy. {{ m.barangay }})
                  </li>
                </ul>
              </div>
            </div>

            <section class="p-5 sm:px-7 space-y-4">
              <div class="flex items-center gap-2">
                <MapPinIcon class="w-4 h-4 text-primary-700 dark:text-primary-400" />
                <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                  Street / Sitio &amp; Barangay
                </h3>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <FormInput
                  v-model="formData.street"
                  label="Street Address"
                  placeholder="e.g. Rizal Street (optional if Sitio/Purok provided)"
                />
                <FormInput
                  v-model="formData.sitioPurok"
                  label="Sitio / Purok / Zone"
                  placeholder="e.g. Sitio Riverside / Zone 3"
                />
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <FormSelect
                  v-model="formData.barangay"
                  label="Barangay"
                  :options="magaraoBarangays"
                  required
                />
                <FormInput
                  v-model="formData.municipality"
                  label="Municipality"
                  :disabled="true"
                  required
                />
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <FormInput
                  v-model="formData.province"
                  label="Province"
                  :disabled="true"
                  required
                />
                <FormInput
                  v-model="formData.zip"
                  label="ZIP Code"
                  :disabled="true"
                  required
                />
              </div>
            </section>
          </div>

          <!-- ============================================================ -->
          <!-- STEP 3: Property & Legal Identification (Redesigned Groups)  -->
          <!-- ============================================================ -->
          <div
            v-if="currentStep === 2"
            class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm divide-y divide-gray-200 dark:divide-gray-700"
          >
            <div class="px-5 sm:px-7 py-4">
              <h2 class="text-base sm:text-lg font-bold text-primary-900 dark:text-white">
                3. Property &amp; Legal Identification
              </h2>
              <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                Encode property identifiers, ownership title details, classification, and any statutory tax exemption claim.
              </p>
            </div>

            <!-- Live Duplicate Detection Alert -->
            <div
              v-if="duplicateCheck && duplicateCheck.matches.length > 0"
              class="px-5 sm:px-7 py-4"
            >
              <div
                role="alert"
                :class="[
                  'p-4 rounded-xl border text-sm space-y-1.5',
                  duplicateCheck.hasBlocking
                    ? 'bg-red-50 dark:bg-red-950/40 border-red-300 dark:border-red-800 text-red-900 dark:text-red-200'
                    : 'bg-amber-50 dark:bg-amber-950/40 border-amber-300 dark:border-amber-800 text-amber-900 dark:text-amber-200',
                ]"
              >
                <p class="font-bold flex items-center gap-1.5">
                  <ExclamationTriangleIcon class="w-4 h-4 flex-shrink-0" />
                  <span>
                    {{
                      duplicateCheck.hasBlocking
                        ? 'Blocking Duplicate Property Conflict Detected'
                        : 'Potential Duplicate Property Match Found'
                    }}
                  </span>
                </p>
                <ul class="list-disc list-inside text-xs space-y-1">
                  <li v-for="(m, idx) in duplicateCheck.matches" :key="idx">
                    {{ m.message }} (Owner: {{ m.taxpayerName }}, Brgy. {{ m.barangay }})
                  </li>
                </ul>
              </div>
            </div>

            <!-- Group 3A: Property Identifiers -->
            <section class="p-5 sm:px-7 space-y-4">
              <div class="flex items-start justify-between gap-3 flex-wrap">
                <div class="flex items-center gap-2">
                  <IdentificationIcon class="w-4 h-4 text-primary-700 dark:text-primary-400 flex-shrink-0" />
                  <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                    Property Identifiers
                  </h3>
                </div>
                <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-900/50 text-amber-900 dark:text-amber-200">
                  Required before submission
                </span>
              </div>
              <p class="text-xs text-gray-500 dark:text-gray-400 -mt-2">
                The next available BLGF PIN is generated automatically from the selected barangay (editable if this parcel already has a Tax Map PIN). The Municipal Assessor confirms this PIN upon final approval.
              </p>
              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                  <FormInput
                    v-model="formData.pin"
                    label="PIN (Property Identification Number)"
                    placeholder="Auto-generated from Barangay (e.g. 026-20-0001-001-01)"
                    hint="BLGF numeric format: 026-20-BBBB-SSS-PP (Camarines Sur: 026, Magarao: 20)."
                    :error="formData.pin.trim() && !pinFormatValid ? 'PIN must match numeric BLGF format (e.g. 026-20-0001-001-01).' : undefined"
                    required
                  />
                  <div class="flex items-center justify-between gap-2 text-[11px]">
                    <span v-if="suggestingPin" class="text-primary-700 dark:text-primary-400 font-medium">
                      Generating next BLGF PIN...
                    </span>
                    <span
                      v-else-if="formData.barangay && formData.pin.trim() && formData.pin.trim() === lastAutoAssignedPin"
                      class="text-emerald-700 dark:text-emerald-400 font-medium"
                    >
                      Auto-assigned next available BLGF PIN
                    </span>
                    <span v-else-if="formData.barangay" class="text-gray-500 dark:text-gray-400">
                      Editable if parcel has an existing Tax Map PIN
                    </span>
                    <span v-else class="text-gray-400">
                      Select a Barangay on Step 2 to auto-assign PIN
                    </span>
                    <span v-if="formData.barangay" class="text-emerald-700 dark:text-emerald-400 font-medium">
                      Brgy. {{ formData.barangay }}
                    </span>
                  </div>
                </div>
                <FormInput
                  v-model="formData.arpNumber"
                  label="ARP / Previous TD Number"
                  placeholder="Optional (if previously declared)"
                  hint="Enter only if replacing or referencing a prior Tax Declaration."
                />
              </div>
            </section>

            <!-- Group 3B: Ownership and Legal Information -->
            <section class="p-5 sm:px-7 space-y-4">
              <div class="flex items-center gap-2">
                <DocumentTextIcon class="w-4 h-4 text-primary-700 dark:text-primary-400 flex-shrink-0" />
                <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                  Ownership &amp; Legal Information
                </h3>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <FormSelect
                  v-model="formData.titleType"
                  label="Ownership / Title Type"
                  :options="TITLE_TYPES"
                  hint="TCT = Transfer Certificate of Title · OCT = Original Certificate of Title"
                  required
                />
                <FormInput
                  v-if="formData.titleType !== 'Untitled'"
                  v-model="formData.titleNumber"
                  label="Title / Patent Number"
                  :placeholder="formData.titleType === 'OCT' ? 'e.g. OCT-080-2023001234' : 'e.g. TCT-080-2023001234'"
                  required
                />
                <FormInput
                  v-if="formData.titleType !== 'Untitled'"
                  v-model="formData.titleDate"
                  label="Date of Title Issuance"
                  type="date"
                  :max="todayIso"
                  :error="formData.titleDate && formData.titleDate > todayIso ? 'Date of Title Issuance cannot be in the future.' : undefined"
                />
              </div>

              <!-- Dynamic Untitled Land Guidance -->
              <div
                v-if="formData.titleType === 'Untitled'"
                class="p-3.5 rounded-xl bg-primary-50/70 dark:bg-primary-950/30 border border-primary-200 dark:border-primary-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-primary-900 dark:text-primary-200"
              >
                <div class="flex items-start gap-2">
                  <InformationCircleIcon class="w-4 h-4 flex-shrink-0 mt-0.5 text-primary-700 dark:text-primary-400" />
                  <div>
                    <p class="font-semibold">Untitled Property (without TCT/OCT)</p>
                    <p class="text-primary-800 dark:text-primary-300 mt-0.5">
                      Title Number and Issuance Date are not required. Required documents:
                      <strong>Affidavit of Ownership and Possession</strong> and <strong>Approved Survey Plan / Lot Plan</strong>
                      (with DENR/CENRO Certification, Barangay Certification, and Deed of Conveyance as conditional).
                    </p>
                  </div>
                </div>
                <button
                  type="button"
                  class="px-3 py-1.5 rounded-lg font-semibold text-primary-800 dark:text-primary-200 bg-white dark:bg-gray-800 border border-primary-300 dark:border-primary-700 hover:bg-primary-100 dark:hover:bg-primary-900/40 whitespace-nowrap self-start sm:self-center"
                  @click="openDocumentDrawer('Affidavit')"
                >
                  View Checklist
                </button>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <FormInput
                  v-model="formData.surveyNumber"
                  label="Survey / Plan Number"
                  placeholder="e.g. Psd-05-012345"
                />
                <FormInput
                  v-model="formData.cadastralLotNo"
                  label="Cadastral Lot Number"
                  placeholder="e.g. Lot 12-A"
                />
                <FormInput
                  v-model="formData.blockNo"
                  label="Block Number"
                  placeholder="Optional"
                />
              </div>
            </section>

            <!-- Group 3C: Property Classification & Area -->
            <section class="p-5 sm:px-7 space-y-4">
              <div class="flex items-center gap-2">
                <BuildingOffice2Icon class="w-4 h-4 text-primary-700 dark:text-primary-400 flex-shrink-0" />
                <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                  Property Classification &amp; Area
                </h3>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <FormSelect
                  v-model="formData.landClassification"
                  label="Declared Classification"
                  :options="landClassificationOptions"
                  required
                />
                <FormSelect
                  v-model="formData.actualUse"
                  label="Declared Actual Use (Optional)"
                  :options="registrationActualUseOptions"
                  hint="Final actual use is confirmed during Appraisal & Assessment."
                />
              </div>

              <div
                v-if="formData.actualUse === 'Special - Government / Religious (Exempt)' && !formData.taxExempt"
                class="p-3 rounded-lg bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 text-xs text-amber-900 dark:text-amber-200"
              >
                <strong>Advisory:</strong> You selected an Exempt actual use category. If formally claiming exemption under RA 7160 Sec. 234, enable the <em>Tax Exemption Claim</em> option below.
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <FormInput
                  v-model="formData.totalArea"
                  label="Total Area"
                  type="number"
                  :step="formData.areaUnit === 'hectares' ? '0.0001' : '0.01'"
                  :min="formData.areaUnit === 'hectares' ? '0.0001' : '0.01'"
                  :placeholder="formData.areaUnit === 'hectares' ? 'e.g. 1.7500' : 'e.g. 250.50'"
                  :hint="areaSqmHint"
                  :error="formData.totalArea !== '' && Number(formData.totalArea) <= 0 ? 'Total Area must be a positive number.' : undefined"
                  required
                />
                <FormSelect
                  :model-value="formData.areaUnit"
                  label="Area Unit"
                  :options="['sq.m', 'hectares']"
                  required
                  @update:model-value="handleAreaUnitChange"
                />
              </div>
            </section>

            <!-- Group 3D: Tax Exemption -->
            <section class="p-5 sm:px-7 space-y-3">
              <div class="flex items-center gap-2">
                <ShieldCheckIcon class="w-4 h-4 text-primary-700 dark:text-primary-400 flex-shrink-0" />
                <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                  Tax Exemption
                </h3>
              </div>

              <label
                class="flex items-start gap-3 p-3.5 rounded-xl border cursor-pointer transition"
                :class="
                  formData.taxExempt
                    ? 'bg-amber-50/70 dark:bg-amber-950/30 border-amber-300 dark:border-amber-700'
                    : 'bg-gray-50/70 dark:bg-gray-900/40 border-gray-200 dark:border-gray-700 hover:border-gray-300'
                "
              >
                <input
                  v-model="formData.taxExempt"
                  type="checkbox"
                  class="mt-0.5 w-4 h-4 border-gray-300 rounded text-primary-700 focus:ring-2 focus:ring-primary-500"
                />
                <div>
                  <span class="block text-sm font-semibold text-gray-900 dark:text-gray-100">
                    Tax Exemption Claim (RA 7160 Sec. 234)
                  </span>
                  <span class="block text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    Check only if the declarant is formally claiming statutory real property tax exemption.
                  </span>
                </div>
              </label>

              <div
                v-if="formData.taxExempt"
                class="space-y-3 p-4 rounded-xl bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800"
              >
                <p class="text-xs text-amber-900 dark:text-amber-200">
                  <strong>Important:</strong> Recording an exemption claim during intake does <em>not</em> automatically exempt this property from tax. Official taxability initializes as <strong>Taxable</strong> pending Appraisal &amp; Assessment determination.
                </p>
                <div>
                  <label
                    for="exemption-notes"
                    class="block text-sm font-semibold text-gray-900 dark:text-gray-100 mb-1.5"
                  >
                    Statutory Basis &amp; Exemption Claim Notes <span class="text-red-600">*</span>
                  </label>
                  <textarea
                    id="exemption-notes"
                    v-model="formData.exemptionNotes"
                    rows="3"
                    required
                    placeholder="Specify legal basis under RA 7160 Sec. 234 (e.g. Government-owned property, Charitable/Religious/Educational ADE use, Registered Cooperative) and supporting document reference."
                    class="w-full px-3.5 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500 resize-y"
                  />
                </div>
                <div class="flex items-center justify-between gap-2 flex-wrap text-xs text-amber-800 dark:text-amber-300">
                  <span>An <strong>Exemption Document</strong> has been added to required documents.</span>
                  <button
                    type="button"
                    class="font-semibold underline"
                    @click="openDocumentDrawer('Exemption Document')"
                  >
                    Upload in Drawer →
                  </button>
                </div>
              </div>
            </section>
          </div>

          <!-- ============================================================ -->
          <!-- STEP 4: Technical, Mapping & Ocular Inspection               -->
          <!-- ============================================================ -->
          <div
            v-if="currentStep === 3"
            class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm divide-y divide-gray-200 dark:divide-gray-700"
          >
            <div class="px-5 sm:px-7 py-4">
              <h2 class="text-base sm:text-lg font-bold text-primary-900 dark:text-white">
                4. Technical, Mapping &amp; Ocular Inspection
              </h2>
              <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                Record adjoining boundaries, TMCR tax-map plotting reference, and ocular inspection findings. Add Buildings or Plants/Trees during Appraisal on Step 5.
              </p>
            </div>

            <!-- Section 4A: Adjoining Boundaries -->
            <section class="p-5 sm:px-7 space-y-4">
              <div class="flex items-center justify-between gap-2 flex-wrap">
                <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                  Adjoining Property Boundaries
                </h3>
                <span
                  class="text-[11px] font-semibold px-2 py-0.5 rounded"
                  :class="
                    boundariesRequired
                      ? 'bg-red-50 text-red-700 dark:bg-red-900/40 dark:text-red-300'
                      : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'
                  "
                >
                  {{ boundariesRequired ? 'All 4 sides required' : 'Optional' }}
                </span>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <FormInput
                  v-model="formData.northBoundary"
                  label="North Boundary"
                  placeholder="e.g. Lot 10 / Municipal Road"
                  :required="boundariesRequired"
                />
                <FormInput
                  v-model="formData.southBoundary"
                  label="South Boundary"
                  placeholder="e.g. Creek / Lot 14"
                  :required="boundariesRequired"
                />
                <FormInput
                  v-model="formData.eastBoundary"
                  label="East Boundary"
                  placeholder="e.g. Provincial Highway"
                  :required="boundariesRequired"
                />
                <FormInput
                  v-model="formData.westBoundary"
                  label="West Boundary"
                  placeholder="e.g. Lot 11 (Pedro Santos)"
                  :required="boundariesRequired"
                />
              </div>
            </section>

            <!-- Section 4B: Tax Mapping & Ocular Inspection (Clerk Field Verification) -->
            <section class="p-5 sm:px-7 space-y-4">
              <div class="flex items-center justify-between gap-2 flex-wrap">
                <div>
                  <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                    Tax Mapping &amp; Ocular Inspection (Clerk Verification)
                  </h3>
                  <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    Record TMCR tax-map plotting reference and site/ocular inspection findings for the Municipal Assessor's review.
                  </p>
                </div>
                <span
                  class="text-[11px] font-semibold px-2 py-0.5 rounded"
                  :class="
                    ocularVerificationRequired
                      ? 'bg-red-50 text-red-700 dark:bg-red-900/40 dark:text-red-300'
                      : 'bg-primary-50 dark:bg-primary-900/40 text-primary-800 dark:text-primary-300'
                  "
                >
                  {{ ocularVerificationRequired ? 'Required before submission' : 'Optional (Legacy)' }}
                </span>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <FormInput
                  v-model="formData.mappingReference"
                  label="Tax Map / TMCR Section Reference"
                  placeholder="e.g. TMCR Brgy. 0001 · Sec. 001 · Parcel 04"
                  hint="Barangay Tax Map Control Roll reference confirming no overlap."
                  :required="ocularVerificationRequired"
                />
                <FormInput
                  v-model="formData.ocularInspectionDate"
                  label="Ocular Inspection Date"
                  type="date"
                  :max="todayIso"
                  :error="formData.ocularInspectionDate && formData.ocularInspectionDate > todayIso ? 'Ocular inspection date cannot be in the future.' : undefined"
                  hint="Date physical property & improvements were inspected."
                  :required="ocularVerificationRequired"
                />
              </div>

              <label
                class="flex items-start gap-2.5 p-3 rounded-lg border cursor-pointer transition text-xs"
                :class="
                  formData.boundariesVerified
                    ? 'bg-emerald-50/70 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800 text-emerald-950 dark:text-emerald-100'
                    : 'bg-gray-50 dark:bg-gray-900/50 border-gray-200 dark:border-gray-700 text-gray-800 dark:text-gray-200'
                "
              >
                <input
                  v-model="formData.boundariesVerified"
                  type="checkbox"
                  class="mt-0.5 w-4 h-4 rounded border-gray-400 text-primary-700 focus:ring-primary-500"
                />
                <span>
                  I confirm parcel boundaries, actual land use, and any improvements were checked against the Tax Map / ocular inspection.
                  <span v-if="ocularVerificationRequired" class="text-red-600 font-bold">*</span>
                </span>
              </label>

              <div>
                <label
                  for="technical-verification-notes"
                  class="block text-sm font-semibold text-gray-900 dark:text-gray-100 mb-1.5"
                >
                  Field Inspection &amp; Tax Mapping Notes (Optional)
                </label>
                <textarea
                  id="technical-verification-notes"
                  v-model="formData.technicalVerificationNotes"
                  rows="2"
                  placeholder="Optional road frontage, topography, building condition, or witness notes from ocular inspection..."
                  class="w-full px-3.5 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500 resize-y"
                />
              </div>
            </section>
          </div>

          <!-- ============================================================ -->
          <!-- STEP 5: Appraisal & Valuation (Land + Buildings + Plants)    -->
          <!-- ============================================================ -->
          <div
            v-if="currentStep === 4"
            class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm divide-y divide-gray-200 dark:divide-gray-700"
          >
            <div class="px-5 sm:px-7 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div>
                <h2 class="text-base sm:text-lg font-bold text-primary-900 dark:text-white">
                  5. Appraisal &amp; Valuation
                </h2>
                <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                  Appraise the land parcel and add any Buildings or Plants/Trees directly here. Required supporting documents on Step 6 update automatically from your saved items.
                </p>
              </div>
              <button
                v-if="editingId"
                type="button"
                :disabled="syncingWizardAssessment"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-semibold text-primary-800 dark:text-primary-200 bg-primary-50 dark:bg-primary-900/40 border border-primary-200 dark:border-primary-800 hover:bg-primary-100 disabled:opacity-50 whitespace-nowrap self-start sm:self-center transition"
                @click="handleForceSyncAssessment"
              >
                <span>{{ syncingWizardAssessment ? 'Syncing...' : '↻ Sync Land from Step 3' }}</span>
              </button>
            </div>

            <div class="p-4 sm:p-6">
              <div
                v-if="syncingWizardAssessment || !editingId"
                class="p-8 text-center space-y-2 text-sm text-gray-500 dark:text-gray-400"
              >
                <p class="font-semibold text-gray-700 dark:text-gray-200">
                  {{ syncingWizardAssessment ? 'Preparing Appraisal Draft from Property Details...' : 'Initializing registration draft...' }}
                </p>
                <p class="text-xs">
                  Carrying over parcel area, classification, and any pre-declared buildings or plants/trees into the valuation table.
                </p>
              </div>
              <AssessmentPanel
                v-else
                ref="assessmentPanelRef"
                :key="assessmentPanelKey"
                :application-id="editingId"
                role="clerk"
                :embedded-in-wizard="true"
                :barangay="formData.barangay"
                :default-pin="formData.pin"
                :default-arp="formData.arpNumber"
                :default-classification="formData.landClassification || 'Residential'"
                :default-actual-use="formData.actualUse"
                :default-area="toAreaSqm(formData.totalArea, formData.areaUnit)"
                :default-buildings="formData.buildings"
                :default-plants-trees="formData.plantsTrees"
                :tax-exempt="formData.taxExempt"
                :exemption-notes="formData.exemptionNotes"
                @changed="handleAssessmentPanelChanged"
                @items-changed="handleAssessmentItemsChanged"
                @open-document="openDocumentDrawer"
                @edit-step="jumpToStep"
              />
            </div>
          </div>

          <!-- ============================================================ -->
          <!-- STEP 6: Documents (Side-Window Drawer Integrated Hub)        -->
          <!-- ============================================================ -->
          <div
            v-if="currentStep === 5"
            class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm divide-y divide-gray-200 dark:divide-gray-700"
          >
            <div class="px-5 sm:px-7 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div>
                <h2 class="text-base sm:text-lg font-bold text-primary-900 dark:text-white">
                  6. Supporting Documents &amp; Site Photos
                </h2>
                <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                  Manage uploads, replacements, previews, and reference numbers in the side-window Document Manager.
                </p>
              </div>
              <button
                type="button"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold text-white bg-primary-800 hover:bg-primary-900 shadow-sm transition self-start sm:self-center whitespace-nowrap"
                @click="openDocumentDrawer()"
              >
                <FolderOpenIcon class="w-4 h-4" />
                <span>Open Document Drawer</span>
              </button>
            </div>

            <!-- Compact Interactive Checklist Overview -->
            <section class="p-5 sm:px-7 space-y-4">
              <div class="flex items-center justify-between gap-2 flex-wrap">
                <div>
                  <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                    Required Documents Checklist ({{ docSummary.requiredSatisfied }}/{{ docSummary.totalRequired }} Ready)
                  </h3>
                  <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    Click any item to upload, preview, or replace directly inside the side-window drawer.
                  </p>
                </div>
                <span
                  v-if="missingRequiredDocs.length === 0"
                  class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 dark:text-emerald-400"
                >
                  <CheckCircleIcon class="w-4 h-4" />
                  All required documents uploaded
                </span>
                <span
                  v-else
                  class="inline-flex items-center gap-1 text-xs font-semibold text-amber-700 dark:text-amber-300"
                >
                  <ExclamationTriangleIcon class="w-4 h-4" />
                  {{ missingRequiredDocs.length }} required item{{ missingRequiredDocs.length === 1 ? '' : 's' }} pending/returned
                </span>
              </div>

              <!-- Clerk Counter / Online Document Verification Bar -->
              <div
                v-if="editingId && unverifiedUploadedDocs.length > 0"
                class="p-3.5 rounded-xl bg-indigo-50/90 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
              >
                <div class="text-xs text-indigo-950 dark:text-indigo-200">
                  <p class="font-bold">
                    {{ unverifiedUploadedDocs.length }} uploaded document{{ unverifiedUploadedDocs.length === 1 ? '' : 's' }} awaiting Clerk verification
                  </p>
                  <p class="text-indigo-800 dark:text-indigo-300 mt-0.5">
                    Preview online taxpayer uploads and verify authenticity before submitting to the Municipal Assessor. Counter uploads are verified automatically.
                  </p>
                </div>
                <button
                  type="button"
                  :disabled="verifyingAllDocs"
                  class="px-3.5 py-2 rounded-lg text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 whitespace-nowrap self-start sm:self-center shadow-sm transition"
                  @click="handleVerifyAllDocs"
                >
                  {{ verifyingAllDocs ? 'Verifying...' : `✓ Verify All Uploaded (${unverifiedUploadedDocs.length})` }}
                </button>
              </div>
              <div
                v-else-if="docSummary.uploadedTotal > 0 && unverifiedUploadedDocs.length === 0 && rejectedDocs.length === 0"
                class="p-3 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 text-xs text-emerald-900 dark:text-emerald-200 flex items-center gap-2"
              >
                <CheckCircleIcon class="w-4 h-4 text-emerald-600 dark:text-emerald-400 flex-shrink-0" />
                <span>
                  <strong>All {{ docSummary.uploadedTotal }} uploaded document{{ docSummary.uploadedTotal === 1 ? '' : 's' }} are Clerk-verified</strong> and ready for Municipal Assessor review-by-exception.
                </span>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div
                  v-for="group in groupedRequiredDocItems"
                  :key="group.baseType"
                  class="p-3.5 rounded-xl border flex flex-col justify-between gap-2.5 transition"
                  :class="
                    group.overallStatus === 'Rejected'
                      ? 'border-red-300 dark:border-red-800 bg-red-50/40 dark:bg-red-950/20'
                      : group.uploadedCount > 0
                        ? 'border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/20 dark:bg-emerald-950/10'
                        : 'border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/40'
                  "
                >
                  <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0 space-y-1">
                      <div class="flex items-center gap-1.5 flex-wrap">
                        <p class="text-sm font-semibold text-gray-900 dark:text-white leading-snug">
                          {{ getDocumentDisplayMeta(group.baseType, formData.titleType, { buildingCount: 1, plantsTreesCount: 1 }).displayName }}
                        </p>
                        <span
                          v-if="group.itemLabelPrefix !== 'File' && group.requiredCount > 1"
                          class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-purple-100 text-purple-800 dark:bg-purple-900/50 dark:text-purple-200"
                        >
                          {{ group.uploadedCount }}/{{ group.requiredCount }} {{ group.itemLabelPrefix.toLowerCase() }}s
                        </span>
                        <span
                          v-else-if="group.uploadedCount > 1"
                          class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200"
                        >
                          {{ group.uploadedCount }} files
                        </span>
                      </div>
                      <template v-if="group.docs.some((d) => d.fileName)">
                        <div
                          v-for="fileDoc in group.docs.filter((d) => d.fileName)"
                          :key="fileDoc.type"
                          class="flex items-center justify-between gap-2 text-xs text-gray-600 dark:text-gray-300"
                        >
                          <p class="truncate min-w-0" :title="fileDoc.fileName">
                            <strong v-if="group.requiredCount > 1 || group.uploadedCount > 1" class="text-[11px] text-primary-700 dark:text-primary-400 mr-1">
                              #{{ documentSlotIndex(fileDoc.type) ?? 1 }}
                            </strong>
                            {{ fileDoc.fileName }}
                            <span v-if="fileDoc.fileSize" class="text-gray-400"> ({{ formatFileSize(fileDoc.fileSize) }})</span>
                          </p>
                          <div
                            v-if="group.uploadedCount > 1"
                            class="flex items-center gap-1.5 flex-shrink-0"
                          >
                            <button
                              v-if="isDocumentViewable(fileDoc)"
                              type="button"
                              class="text-[11px] font-semibold text-primary-800 dark:text-primary-300 hover:underline"
                              @click="quickPreviewDoc = { ...fileDoc, previewUrl: undefined }"
                            >
                              Preview
                            </button>
                            <button
                              v-if="editingId && fileDoc.uploadStatus !== 'Rejected'"
                              type="button"
                              :disabled="!!verifyingDocType"
                              class="text-[11px] font-semibold text-amber-800 dark:text-amber-300 hover:underline disabled:opacity-50"
                              @click="flagDocTarget = fileDoc"
                            >
                              Flag
                            </button>
                          </div>
                        </div>
                      </template>
                      <p v-else class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        No file attached yet
                      </p>
                    </div>
                    <StatusBadge
                      :status="group.overallStatus"
                      :label="
                        group.requiredCount > 1 && group.uploadedCount > 0 && group.uploadedCount < group.requiredCount && group.rejectedCount === 0
                          ? `${group.uploadedCount}/${group.requiredCount} Uploaded`
                          : formatDocumentStatusLabel(group.overallStatus, { applicationStatus: editingStatus })
                      "
                    />
                  </div>

                  <p
                    v-if="group.docs.some((d) => d.uploadStatus === 'Rejected' && d.rejectionRemarks)"
                    class="text-xs text-red-800 dark:text-red-200 bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 rounded-lg px-2.5 py-1.5"
                  >
                    <strong>Returned reason:</strong>
                    {{ group.docs.find((d) => d.uploadStatus === 'Rejected' && d.rejectionRemarks)?.rejectionRemarks }}
                  </p>

                  <div class="flex items-center justify-end gap-1.5 flex-wrap pt-0.5">
                    <button
                      v-if="group.docs.find((d) => isDocumentViewable(d))"
                      type="button"
                      class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold text-primary-800 dark:text-primary-300 hover:bg-primary-50 dark:hover:bg-primary-900/30 transition"
                      @click="quickPreviewDoc = { ...group.docs.find((d) => isDocumentViewable(d))!, previewUrl: undefined }"
                    >
                      <EyeIcon class="w-3.5 h-3.5" />
                      <span>Preview</span>
                    </button>
                    <button
                      v-if="editingId && group.docs.some((d) => d.fileName && d.uploadStatus === 'Uploaded')"
                      type="button"
                      :disabled="!!verifyingDocType"
                      class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 transition"
                      @click="handleVerifyGroupDocs(group.docs)"
                    >
                      <span>{{ verifyingDocType && group.docs.some((d) => d.type === verifyingDocType) ? '...' : '✓ Verify' }}</span>
                    </button>
                    <button
                      v-if="editingId && group.docs.filter((d) => d.fileName && d.uploadStatus !== 'Rejected').length === 1"
                      type="button"
                      :disabled="!!verifyingDocType"
                      class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs font-semibold text-amber-800 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 hover:bg-amber-100 disabled:opacity-50 transition"
                      @click="flagDocTarget = group.docs.find((d) => d.fileName && d.uploadStatus !== 'Rejected') || null"
                    >
                      <span>Flag</span>
                    </button>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 px-3 py-1 rounded-lg text-xs font-semibold transition"
                      :class="
                        group.overallStatus === 'Rejected'
                          ? 'bg-red-600 hover:bg-red-700 text-white'
                          : group.uploadedCount > 0
                            ? 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-100 hover:bg-gray-200 dark:hover:bg-gray-600'
                            : 'bg-primary-800 hover:bg-primary-900 text-white'
                      "
                      @click="openDocumentDrawer(group.baseType)"
                    >
                      <span>
                        {{
                          group.overallStatus === 'Rejected'
                            ? 'Replace in Drawer'
                            : group.supportsMultipleFiles && group.uploadedCount > 0
                              ? 'Add / Manage'
                              : group.uploadedCount > 0
                                ? 'Manage'
                                : 'Upload in Drawer'
                        }}
                      </span>
                    </button>
                  </div>
                </div>
              </div>

              <!-- Building & Plants/Trees Supporting Documents (Auto-provided from Step 5 items) -->
              <div
                v-if="groupedImprovementDocItems.length > 0"
                class="pt-4 border-t border-gray-200 dark:border-gray-700 space-y-3"
              >
                <div class="flex items-center justify-between gap-2 flex-wrap">
                  <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                      {{ improvementSupportingTitle }}
                    </h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                      Automatically provided for the Buildings and/or Plants/Trees added on Step 5.
                    </p>
                  </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                  <div
                    v-for="group in groupedImprovementDocItems"
                    :key="group.baseType"
                    class="p-3.5 rounded-xl border flex flex-col justify-between gap-2.5 transition"
                    :class="
                      group.overallStatus === 'Rejected'
                        ? 'border-red-300 dark:border-red-800 bg-red-50/40 dark:bg-red-950/20'
                        : group.uploadedCount > 0
                          ? 'border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/20 dark:bg-emerald-950/10'
                          : group.itemLabelPrefix === 'Plants/Trees'
                            ? 'border-emerald-200/80 dark:border-emerald-800/60 bg-emerald-50/30 dark:bg-emerald-950/15'
                            : 'border-purple-200/80 dark:border-purple-800/60 bg-purple-50/25 dark:bg-purple-950/15'
                    "
                  >
                    <div class="flex items-start justify-between gap-2">
                      <div class="min-w-0 space-y-1">
                        <div class="flex items-center gap-1.5 flex-wrap">
                          <p class="text-sm font-semibold text-gray-900 dark:text-white leading-snug">
                            {{ getDocumentDisplayMeta(group.baseType, formData.titleType, { buildingCount: 1, plantsTreesCount: 1 }).displayName }}
                          </p>
                          <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold uppercase bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200">
                            Supporting
                          </span>
                          <span
                            v-if="group.itemLabelPrefix !== 'File' && group.docs.length > 1"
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
                            v-else-if="group.uploadedCount > 1"
                            class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200"
                          >
                            {{ group.uploadedCount }} files
                          </span>
                        </div>
                        <p class="text-[11px] text-gray-500 dark:text-gray-400">
                          {{ getDocumentDisplayMeta(group.baseType, formData.titleType, { buildingCount: 1, plantsTreesCount: 1 }).shortDescription }}
                        </p>
                        <template v-if="group.docs.some((d) => d.fileName)">
                          <div
                            v-for="fileDoc in group.docs.filter((d) => d.fileName)"
                            :key="fileDoc.type"
                            class="flex items-center justify-between gap-2 text-xs text-gray-600 dark:text-gray-300"
                          >
                            <p class="truncate min-w-0" :title="fileDoc.fileName">
                              <strong v-if="group.docs.length > 1 || group.uploadedCount > 1" class="text-[11px] text-primary-700 dark:text-primary-400 mr-1">
                                #{{ documentSlotIndex(fileDoc.type) ?? 1 }}
                              </strong>
                              {{ fileDoc.fileName }}
                              <span v-if="fileDoc.fileSize" class="text-gray-400"> ({{ formatFileSize(fileDoc.fileSize) }})</span>
                            </p>
                            <div
                              v-if="group.uploadedCount > 1"
                              class="flex items-center gap-1.5 flex-shrink-0"
                            >
                              <button
                                v-if="isDocumentViewable(fileDoc)"
                                type="button"
                                class="text-[11px] font-semibold text-primary-800 dark:text-primary-300 hover:underline"
                                @click="quickPreviewDoc = { ...fileDoc, previewUrl: undefined }"
                              >
                                Preview
                              </button>
                              <button
                                v-if="editingId && fileDoc.uploadStatus !== 'Rejected'"
                                type="button"
                                :disabled="!!verifyingDocType"
                                class="text-[11px] font-semibold text-amber-800 dark:text-amber-300 hover:underline disabled:opacity-50"
                                @click="flagDocTarget = fileDoc"
                              >
                                Flag
                              </button>
                            </div>
                          </div>
                        </template>
                        <p v-else class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                          No file attached yet
                        </p>
                      </div>
                      <StatusBadge
                        :status="group.overallStatus"
                        :label="
                          group.docs.length > 1 && group.uploadedCount > 0 && group.uploadedCount < group.docs.length && group.rejectedCount === 0
                            ? `${group.uploadedCount}/${group.docs.length} Uploaded`
                            : formatDocumentStatusLabel(group.overallStatus, { applicationStatus: editingStatus })
                        "
                      />
                    </div>

                    <p
                      v-if="group.docs.some((d) => d.uploadStatus === 'Rejected' && d.rejectionRemarks)"
                      class="text-xs text-red-800 dark:text-red-200 bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 rounded-lg px-2.5 py-1.5"
                    >
                      <strong>Returned reason:</strong>
                      {{ group.docs.find((d) => d.uploadStatus === 'Rejected' && d.rejectionRemarks)?.rejectionRemarks }}
                    </p>

                    <div class="flex items-center justify-end gap-1.5 flex-wrap pt-0.5">
                      <button
                        v-if="group.docs.find((d) => isDocumentViewable(d))"
                        type="button"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold text-primary-800 dark:text-primary-300 hover:bg-primary-50 dark:hover:bg-primary-900/30 transition"
                        @click="quickPreviewDoc = { ...group.docs.find((d) => isDocumentViewable(d))!, previewUrl: undefined }"
                      >
                        <EyeIcon class="w-3.5 h-3.5" />
                        <span>Preview</span>
                      </button>
                      <button
                        v-if="editingId && group.docs.some((d) => d.fileName && d.uploadStatus === 'Uploaded')"
                        type="button"
                        :disabled="!!verifyingDocType"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 transition"
                        @click="handleVerifyGroupDocs(group.docs)"
                      >
                        <span>{{ verifyingDocType && group.docs.some((d) => d.type === verifyingDocType) ? '...' : '✓ Verify' }}</span>
                      </button>
                      <button
                        v-if="editingId && group.docs.filter((d) => d.fileName && d.uploadStatus !== 'Rejected').length === 1"
                        type="button"
                        :disabled="!!verifyingDocType"
                        class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs font-semibold text-amber-800 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 hover:bg-amber-100 disabled:opacity-50 transition"
                        @click="flagDocTarget = group.docs.find((d) => d.fileName && d.uploadStatus !== 'Rejected') || null"
                      >
                        <span>Flag</span>
                      </button>
                      <button
                        type="button"
                        class="inline-flex items-center gap-1 px-3 py-1 rounded-lg text-xs font-semibold transition"
                        :class="
                          group.overallStatus === 'Rejected'
                            ? 'bg-red-600 hover:bg-red-700 text-white'
                            : group.uploadedCount > 0
                              ? 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-100 hover:bg-gray-200 dark:hover:bg-gray-600'
                              : 'bg-primary-800 hover:bg-primary-900 text-white'
                        "
                        @click="openDocumentDrawer(group.baseType)"
                      >
                        <span>
                          {{
                            group.overallStatus === 'Rejected'
                              ? 'Replace in Drawer'
                              : group.supportsMultipleFiles && group.uploadedCount > 0
                                ? 'Add / Manage'
                                : group.uploadedCount > 0
                                  ? 'Manage'
                                  : 'Upload in Drawer'
                          }}
                        </span>
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Conditional / Supporting Documents strip -->
              <div class="pt-2 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs text-gray-600 dark:text-gray-400 border-t border-gray-100 dark:border-gray-700">
                <span>
                  Conditional documents attached:
                  <strong class="text-gray-900 dark:text-white">{{ uploadedOptionalDocCount }}</strong>
                  of {{ conditionalDocCount }}
                  <template v-if="formData.propertyKind === 'Land with Improvements'">
                    · Includes Building / Improvement documents
                  </template>
                  <template v-if="formData.plantsTrees.length > 0">
                    · Includes Plants / Trees certification
                  </template>
                </span>
                <button
                  type="button"
                  class="font-semibold text-primary-800 dark:text-primary-400 hover:underline self-start sm:self-auto"
                  @click="openDocumentDrawer()"
                >
                  View all {{ docSummary.visibleDocs.length }} applicable documents →
                </button>
              </div>
            </section>

            <!-- Integrated Site / Ocular Photos (Optional) -->
            <section class="p-5 sm:px-7">
              <LandPhotosGallery v-if="editingId" :application-id="editingId" :can-upload="true" />
              <div
                v-else
                class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs"
              >
                <div>
                  <p class="font-semibold text-gray-900 dark:text-white">Optional Site / Land Photos</p>
                  <p class="text-gray-500 dark:text-gray-400 mt-0.5">
                    Save this registration as a draft to attach site or ocular photos.
                  </p>
                </div>
                <button
                  type="button"
                  :disabled="busy"
                  class="px-3 py-1.5 font-semibold text-white bg-primary-800 hover:bg-primary-900 disabled:opacity-50 rounded-lg self-start sm:self-center"
                  @click="saveDraft(false)"
                >
                  Save Draft to Enable Photos
                </button>
              </div>
            </section>
          </div>

          <!-- ============================================================ -->
          <!-- STEP 7: Comprehensive Review & Submit                        -->
          <!-- ============================================================ -->
          <div
            v-if="currentStep === 6"
            class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm divide-y divide-gray-200 dark:divide-gray-700"
          >
            <div class="px-5 sm:px-7 py-4">
              <h2 class="text-base sm:text-lg font-bold text-primary-900 dark:text-white">
                7. Review &amp; Submit Complete Packet
              </h2>
              <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                Confirm property details, BLGF PIN, Clerk-verified documents, and computed appraisal before submitting to the Municipal Assessor for final approval and Tax Declaration issuance.
              </p>
            </div>

            <!-- Pre-Submission Readiness & Actionable Issues -->
            <section class="p-5 sm:px-7 space-y-4">
              <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50 space-y-3">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                  <p class="text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300 flex items-center gap-1.5">
                    <ClipboardDocumentCheckIcon class="w-4 h-4 text-primary-700 dark:text-primary-400" />
                    Pre-Submission Readiness Check
                  </p>
                  <span
                    class="text-xs font-bold px-2.5 py-0.5 rounded-full"
                    :class="
                      readyForSubmission
                        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200'
                        : 'bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-200'
                    "
                  >
                    {{ readyForSubmission ? 'Ready to Submit' : `${submissionBlockers.length} Item(s) Need Attention` }}
                  </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 text-xs">
                  <div :class="pinAssignedValid ? 'text-emerald-700 dark:text-emerald-400 font-semibold' : 'text-red-700 dark:text-red-400 font-semibold'">
                    {{ pinAssignedValid ? `✓ BLGF PIN assigned (${formData.pin.trim()})` : '✗ BLGF PIN required' }}
                  </div>
                  <div :class="missingRequiredDocs.length === 0 && unverifiedRequiredDocs.length === 0 ? 'text-emerald-700 dark:text-emerald-400 font-semibold' : 'text-red-700 dark:text-red-400 font-semibold'">
                    {{
                      missingRequiredDocs.length > 0
                        ? `✗ ${missingRequiredDocs.length} required doc(s) missing/returned`
                        : unverifiedRequiredDocs.length > 0
                          ? `✗ ${unverifiedRequiredDocs.length} required doc(s) not Clerk-verified`
                          : '✓ Required documents uploaded & verified'
                    }}
                  </div>
                  <div :class="wizardAssessmentValid && !appraisalNeedsResync ? 'text-emerald-700 dark:text-emerald-400 font-semibold' : 'text-red-700 dark:text-red-400 font-semibold'">
                    {{
                      appraisalNeedsResync
                        ? '✗ Appraisal out of sync with property details'
                        : wizardAssessmentValid
                          ? '✓ Appraisal & valuation saved'
                          : '✗ Appraisal draft incomplete'
                    }}
                  </div>
                  <div :class="!duplicateCheck?.hasBlocking ? 'text-emerald-700 dark:text-emerald-400 font-semibold' : 'text-red-700 dark:text-red-400 font-semibold'">
                    {{ !duplicateCheck?.hasBlocking ? '✓ No blocking duplicates' : '✗ Blocking duplicate conflict' }}
                  </div>
                  <div :class="locationComplete ? 'text-emerald-700 dark:text-emerald-400 font-semibold' : 'text-red-700 dark:text-red-400 font-semibold'">
                    {{ locationComplete ? '✓ Location hierarchy complete' : '✗ Incomplete property location' }}
                  </div>
                  <div :class="boundariesComplete ? 'text-emerald-700 dark:text-emerald-400 font-semibold' : 'text-red-700 dark:text-red-400 font-semibold'">
                    {{ boundariesComplete ? '✓ Adjoining boundaries complete' : '✗ Missing N/S/E/W boundaries' }}
                  </div>
                  <div :class="ocularVerificationComplete ? 'text-emerald-700 dark:text-emerald-400 font-semibold' : 'text-red-700 dark:text-red-400 font-semibold'">
                    {{ ocularVerificationComplete ? '✓ Tax mapping & ocular verified' : '✗ Tax mapping & ocular required' }}
                  </div>
                </div>
              </div>

              <!-- Actionable Blockers List -->
              <div
                v-if="submissionBlockers.length > 0"
                role="alert"
                class="p-4 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 space-y-2"
              >
                <p class="text-xs font-bold uppercase tracking-wide text-red-800 dark:text-red-300">
                  Items That Must Be Corrected Before Submission
                </p>
                <ul class="space-y-2 text-xs text-red-900 dark:text-red-200">
                  <li
                    v-for="(blocker, idx) in submissionBlockers"
                    :key="idx"
                    class="flex items-center justify-between gap-2 flex-wrap"
                  >
                    <span>• {{ blocker.message }}</span>
                    <button
                      type="button"
                      class="px-2.5 py-1 rounded-md text-[11px] font-semibold bg-white dark:bg-gray-800 text-red-700 dark:text-red-300 border border-red-300 dark:border-red-700 hover:bg-red-100 dark:hover:bg-red-900/40"
                      @click="resolveBlocker(blocker)"
                    >
                      {{ blocker.actionLabel }}
                    </button>
                  </li>
                </ul>
              </div>

              <!-- Returned Document Correction Notices -->
              <div
                v-if="rejectedDocs.length > 0"
                class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-300 dark:border-amber-800 space-y-2.5"
              >
                <div class="flex items-center justify-between gap-2 flex-wrap">
                  <p class="text-xs font-bold uppercase tracking-wide text-amber-900 dark:text-amber-300">
                    Document Correction Notices ({{ rejectedDocs.length }})
                  </p>
                  <button
                    type="button"
                    class="text-xs font-semibold text-red-700 dark:text-red-300 hover:underline"
                    @click="openDocumentDrawer(rejectedDocs[0]?.type)"
                  >
                    Open Documents Drawer to Replace →
                  </button>
                </div>
                <ul class="space-y-1.5 text-xs text-amber-950 dark:text-amber-200">
                  <li v-for="rd in rejectedDocs" :key="rd.type">
                    <strong>{{ getDocumentDisplayMeta(rd.type, formData.titleType).displayName }}:</strong>
                    {{ rd.rejectionRemarks || 'Replacement required.' }}
                  </li>
                </ul>
              </div>

              <!-- Duplicate Warnings / Blocking Summary -->
              <div
                v-if="duplicateCheck && duplicateCheck.matches.length > 0"
                role="alert"
                :class="[
                  'p-4 rounded-xl border text-xs space-y-1.5',
                  duplicateCheck.hasBlocking
                    ? 'bg-red-50 dark:bg-red-950/40 border-red-300 dark:border-red-800 text-red-900 dark:text-red-200'
                    : 'bg-amber-50 dark:bg-amber-950/40 border-amber-300 dark:border-amber-800 text-amber-900 dark:text-amber-200',
                ]"
              >
                <p class="font-bold">
                  {{ duplicateCheck.hasBlocking ? 'Blocking Duplicate Conflict(s)' : 'Potential Duplicate Advisory Match(es)' }}
                </p>
                <ul class="list-disc list-inside space-y-0.5">
                  <li v-for="(m, idx) in duplicateCheck.matches" :key="idx">
                    {{ m.message }} (Owner: {{ m.taxpayerName }}, Brgy. {{ m.barangay }})
                  </li>
                </ul>
              </div>
            </section>

            <!-- Comprehensive Summary Cards -->
            <section class="p-5 sm:px-7 space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                <!-- 1. Owner & Declarant -->
                <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 space-y-2">
                  <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-700 pb-2">
                    <span class="font-bold text-primary-900 dark:text-white text-sm">1. Owner &amp; Declarant</span>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 text-xs font-semibold text-primary-800 dark:text-primary-400 hover:underline"
                      @click="currentStep = 0"
                    >
                      <PencilSquareIcon class="w-3.5 h-3.5" />
                      <span>Edit</span>
                    </button>
                  </div>
                  <p class="text-xs"><span class="text-gray-500">Owner:</span> <strong class="text-gray-900 dark:text-white">{{ ownerSummaryName || '—' }}</strong></p>
                  <p class="text-xs"><span class="text-gray-500">Type / TIN:</span> {{ formData.ownerType }} · {{ formData.tin || 'None' }}</p>
                  <p class="text-xs"><span class="text-gray-500">Contact / Email:</span> {{ formData.contact || '—' }} · {{ formData.email || 'None' }}</p>
                  <p class="text-xs"><span class="text-gray-500">Address:</span> {{ formData.address || '—' }}</p>
                  <p v-if="!formData.isOwnerDeclarant" class="text-xs text-amber-800 dark:text-amber-300 pt-1.5 border-t border-gray-100 dark:border-gray-700">
                    <strong>Declarant ({{ formData.declarantCapacity }}):</strong> {{ formData.declarantName }} · {{ formData.declarantContact }}
                  </p>
                </div>

                <!-- 2. Location -->
                <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 space-y-2">
                  <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-700 pb-2">
                    <span class="font-bold text-primary-900 dark:text-white text-sm">2. Location</span>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 text-xs font-semibold text-primary-800 dark:text-primary-400 hover:underline"
                      @click="currentStep = 1"
                    >
                      <PencilSquareIcon class="w-3.5 h-3.5" />
                      <span>Edit</span>
                    </button>
                  </div>
                  <p class="text-xs text-gray-800 dark:text-gray-200">
                    {{ [formData.street, formData.sitioPurok, formData.barangay ? `Brgy. ${formData.barangay}` : '', formData.municipality, formData.province, formData.zip].filter(Boolean).join(', ') || '—' }}
                  </p>
                </div>

                <!-- 3. Property & Legal -->
                <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 space-y-2">
                  <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-700 pb-2">
                    <span class="font-bold text-primary-900 dark:text-white text-sm">3. Property &amp; Legal</span>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 text-xs font-semibold text-primary-800 dark:text-primary-400 hover:underline"
                      @click="currentStep = 2"
                    >
                      <PencilSquareIcon class="w-3.5 h-3.5" />
                      <span>Edit</span>
                    </button>
                  </div>
                  <p class="text-xs"><span class="text-gray-500">PIN / ARP:</span> <strong class="font-mono">{{ formData.pin || 'Missing (Required)' }}</strong> · {{ formData.arpNumber || '—' }}</p>
                  <p class="text-xs"><span class="text-gray-500">Title:</span> {{ formData.titleType || '—' }} {{ formData.titleNumber ? `(${formData.titleNumber})` : '' }} {{ formData.titleDate ? `· ${formData.titleDate}` : '' }}</p>
                  <p class="text-xs"><span class="text-gray-500">Survey / Lot / Block:</span> {{ [formData.surveyNumber, formData.cadastralLotNo, formData.blockNo].filter(Boolean).join(' · ') || '—' }}</p>
                  <p class="text-xs"><span class="text-gray-500">Kind / Class:</span> {{ formData.propertyKind }} · {{ formData.landClassification || '—' }}</p>
                  <p class="text-xs"><span class="text-gray-500">Total Area:</span> {{ formatAreaDisplay(formData.totalArea, formData.areaUnit) || '—' }}</p>
                  <p class="text-xs"><span class="text-gray-500">Exemption Claim:</span> {{ formData.taxExempt ? 'Submitted (Taxable pending Assessment)' : 'None (Taxable)' }}</p>
                </div>

                <!-- 4. Technical & Ocular -->
                <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 space-y-2">
                  <div class="flex items-center justify-between border-b border-gray-100 dark:border-gray-700 pb-2">
                    <span class="font-bold text-primary-900 dark:text-white text-sm">4. Technical &amp; Ocular</span>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 text-xs font-semibold text-primary-800 dark:text-primary-400 hover:underline"
                      @click="currentStep = 3"
                    >
                      <PencilSquareIcon class="w-3.5 h-3.5" />
                      <span>Edit</span>
                    </button>
                  </div>
                  <p class="text-xs">
                    <span class="text-gray-500">N:</span> {{ formData.northBoundary || '—' }} ·
                    <span class="text-gray-500">S:</span> {{ formData.southBoundary || '—' }} ·
                    <span class="text-gray-500">E:</span> {{ formData.eastBoundary || '—' }} ·
                    <span class="text-gray-500">W:</span> {{ formData.westBoundary || '—' }}
                  </p>
                  <div
                    v-if="formData.mappingReference || formData.ocularInspectionDate || formData.boundariesVerified"
                    class="text-xs text-gray-700 dark:text-gray-300 pt-1.5 border-t border-gray-100 dark:border-gray-700 space-y-0.5"
                  >
                    <p v-if="formData.mappingReference"><span class="text-gray-500">Tax Map Ref:</span> {{ formData.mappingReference }}</p>
                    <p v-if="formData.ocularInspectionDate"><span class="text-gray-500">Ocular Date:</span> {{ formData.ocularInspectionDate }}</p>
                    <p v-if="formData.boundariesVerified" class="text-emerald-700 dark:text-emerald-400 font-semibold">✓ Boundaries &amp; site verified</p>
                  </div>
                </div>
              </div>

              <!-- 5. Appraisal & Valuation Summary -->
              <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 space-y-3">
                <div class="flex items-center justify-between gap-2 border-b border-gray-100 dark:border-gray-700 pb-2">
                  <span class="font-bold text-primary-900 dark:text-white text-sm">
                    5. Appraisal &amp; Valuation Summary
                  </span>
                  <button
                    type="button"
                    class="inline-flex items-center gap-1 text-xs font-semibold text-primary-800 dark:text-primary-400 hover:underline"
                    @click="jumpToStep(4)"
                  >
                    <PencilSquareIcon class="w-3.5 h-3.5" />
                    <span>Edit Appraisal</span>
                  </button>
                </div>

                <div v-if="wizardAssessment" class="space-y-3">
                  <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    <div class="p-3 rounded-lg bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700">
                      <p class="text-gray-500 dark:text-gray-400">Total Market Value</p>
                      <p class="text-base font-bold font-mono text-gray-900 dark:text-white mt-0.5">
                        ₱{{ Number(wizardAssessment.total_market_value || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                      </p>
                    </div>
                    <div class="p-3 rounded-lg bg-emerald-50/60 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800">
                      <p class="text-emerald-800 dark:text-emerald-300">Total Assessed Value</p>
                      <p class="text-base font-bold font-mono text-emerald-900 dark:text-emerald-200 mt-0.5">
                        ₱{{ Number(wizardAssessment.total_assessed_value || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                      </p>
                    </div>
                    <div class="p-3 rounded-lg bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700">
                      <p class="text-gray-500 dark:text-gray-400">Est. Annual RPT (Basic + SEF)</p>
                      <p class="text-base font-bold font-mono text-primary-900 dark:text-primary-300 mt-0.5">
                        ₱{{ Number(wizardAssessment.tax_summary?.total_annual_tax || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
                      </p>
                    </div>
                  </div>
                  <p class="text-xs text-gray-600 dark:text-gray-300">
                    Items: <strong>{{ wizardAssessment.items?.length ?? 0 }}</strong> ·
                    Taxability: <strong>{{ wizardAssessment.taxability_status || 'Taxable' }}</strong> ·
                    Effectivity: <strong>Q{{ wizardAssessment.effective_quarter }} {{ wizardAssessment.effective_year }}</strong>
                  </p>
                  <div v-if="formData.propertyKind === 'Land with Improvements' && formData.buildings.length > 0" class="text-xs text-primary-800 dark:text-primary-300 pt-2 border-t border-gray-100 dark:border-gray-700 space-y-1">
                    <p><strong>Building{{ formData.buildings.length === 1 ? ' / Improvement' : `s / Improvements (${formData.buildings.length})` }}:</strong></p>
                    <p v-for="(bldg, bIdx) in formData.buildings" :key="bIdx" class="text-gray-700 dark:text-gray-300">
                      • <strong>#{{ bIdx + 1 }}:</strong>
                      {{ bldg.structuralType || 'Unspecified structural type' }}
                      <template v-if="bldg.classification"> · {{ bldg.classification }}</template>
                      <template v-if="bldg.actualUse"> ({{ bldg.actualUse }})</template>
                      <template v-if="bldg.buildingArea"> · {{ bldg.buildingArea }} sq.m</template>
                      <template v-if="bldg.floors"> · {{ bldg.floors }} storey{{ Number(bldg.floors) === 1 ? '' : 's' }}</template>
                      <template v-if="bldg.yearBuilt"> · Built {{ bldg.yearBuilt }} ({{ buildingAgeHintFor(bldg) }})</template>
                    </p>
                  </div>
                  <div v-if="formData.plantsTrees.length > 0" class="text-xs text-emerald-800 dark:text-emerald-300 pt-2 border-t border-gray-100 dark:border-gray-700 space-y-0.5">
                    <p><strong>Plants / Trees ({{ formData.plantsTrees.length }}):</strong></p>
                    <p v-for="(plant, idx) in formData.plantsTrees" :key="idx" class="text-gray-700 dark:text-gray-300">
                      • {{ plantTreeDisplayName(plant) }} ({{ plant.ageBracket }}, {{ plant.bearingStatus }}) × {{ plant.quantity }}
                    </p>
                  </div>
                  <p
                    v-if="wizardUnpricedCustomPlantsCount > 0"
                    class="text-xs text-amber-800 dark:text-amber-200 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 rounded-lg px-3 py-2"
                  >
                    <strong>Note:</strong> {{ wizardUnpricedCustomPlantsCount }} custom ("Other") plant/tree item{{ wizardUnpricedCustomPlantsCount === 1 ? '' : 's' }} will be priced by the Municipal Assessor during review before final Tax Declaration issuance.
                  </p>
                </div>
                <p v-else class="text-xs text-red-700 dark:text-red-300 font-medium">
                  No appraisal draft saved yet. Open Step 5 (Appraisal &amp; Valuation) and save the computation before submitting.
                </p>
              </div>

              <!-- 6. Uploaded & Required Documents Summary -->
              <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 space-y-3">
                <div class="flex items-center justify-between gap-2 border-b border-gray-100 dark:border-gray-700 pb-2">
                  <span class="font-bold text-primary-900 dark:text-white text-sm">
                    6. Supporting Documents ({{ docSummary.uploadedTotal }} Uploaded · {{ docSummary.requiredSatisfied }}/{{ docSummary.totalRequired }} Required)
                  </span>
                  <div class="flex items-center gap-3">
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 text-xs font-semibold text-primary-800 dark:text-primary-400 hover:underline"
                      @click="jumpToStep(5)"
                    >
                      <PencilSquareIcon class="w-3.5 h-3.5" />
                      <span>Verify Step 6</span>
                    </button>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 text-xs font-semibold text-primary-800 dark:text-primary-400 hover:underline"
                      @click="openDocumentDrawer()"
                    >
                      <FolderOpenIcon class="w-3.5 h-3.5" />
                      <span>Manage Documents</span>
                    </button>
                  </div>
                </div>

                <div class="divide-y divide-gray-100 dark:divide-gray-700/70">
                  <div
                    v-for="doc in reviewDocumentRows"
                    :key="doc.type"
                    class="py-2 flex items-center justify-between gap-3 text-xs"
                  >
                    <div class="min-w-0 flex-1">
                      <span class="font-semibold text-gray-900 dark:text-white">
                        {{ getDocumentDisplayMeta(doc.type, formData.titleType, { buildingCount: effectiveBuildingCount, plantsTreesCount: formData.plantsTrees.length }).displayName }}
                      </span>
                      <span
                        v-if="requiredDocsForCurrent.includes(doc.type)"
                        class="ml-1.5 text-[10px] font-bold uppercase text-red-700 dark:text-red-400"
                      >
                        Required
                      </span>
                      <span
                        v-else
                        class="ml-1.5 text-[10px] font-semibold uppercase text-blue-700 dark:text-blue-400"
                      >
                        Supporting
                      </span>
                      <p v-if="doc.fileName" class="text-gray-500 dark:text-gray-400 truncate">
                        {{ doc.fileName }}
                        <template v-if="doc.fileSize"> · {{ formatFileSize(doc.fileSize) }}</template>
                      </p>
                    </div>
                    <div class="flex items-center gap-2 flex-shrink-0">
                      <StatusBadge
                        :status="doc.uploadStatus"
                        :label="formatDocumentStatusLabel(doc.uploadStatus, { applicationStatus: editingStatus })"
                      />
                      <button
                        v-if="isDocumentViewable(doc)"
                        type="button"
                        class="text-primary-800 dark:text-primary-400 font-semibold hover:underline"
                        @click="quickPreviewDoc = { ...doc, previewUrl: undefined }"
                      >
                        Preview
                      </button>
                      <button
                        v-else
                        type="button"
                        class="text-amber-700 dark:text-amber-400 font-semibold hover:underline"
                        @click="openDocumentDrawer(doc.type)"
                      >
                        Upload
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Returned Resubmission Note -->
              <div v-if="editingStatus === 'Returned'" class="space-y-1.5 pt-2">
                <label
                  for="clerk-correction-notes"
                  class="block text-sm font-semibold text-gray-900 dark:text-gray-100"
                >
                  Clerk Correction Note <span class="text-red-600">*</span>
                </label>
                <textarea
                  id="clerk-correction-notes"
                  v-model="correctionNotes"
                  rows="3"
                  placeholder="Describe what fields or documents were corrected in response to the Assessor's remarks..."
                  class="w-full px-3.5 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                />
              </div>
            </section>
          </div>

          <!-- Persistent Sticky Bottom Action Bar -->
          <div
            class="sticky bottom-3 z-20 bg-white/95 dark:bg-gray-800/95 backdrop-blur-sm rounded-xl border border-gray-200 dark:border-gray-700 shadow-lg px-4 py-3.5 sm:px-5 flex flex-wrap items-center justify-between gap-3"
          >
            <button
              type="button"
              :disabled="currentStep === 0 || busy"
              class="inline-flex items-center gap-1.5 px-4 py-2 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 text-sm font-medium rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-40 disabled:cursor-not-allowed transition"
              @click="previousStep"
            >
              <ArrowLeftIcon class="w-4 h-4" />
              <span>Previous</span>
            </button>

            <div class="flex flex-wrap items-center gap-2">
              <button
                type="button"
                :disabled="busy"
                class="px-3.5 py-2 text-sm text-gray-700 dark:text-gray-200 font-medium bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 disabled:opacity-50 rounded-lg transition"
                @click="saveDraft(false)"
              >
                {{ savingDraft ? 'Saving...' : 'Save Draft' }}
              </button>
              <button
                type="button"
                :disabled="busy"
                class="px-3.5 py-2 text-sm text-gray-700 dark:text-gray-200 font-medium border border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50 rounded-lg transition"
                @click="saveDraft(true)"
              >
                Save &amp; Exit
              </button>
              <button
                v-if="currentStep < stepConfigs.length - 1"
                type="submit"
                :disabled="busy"
                class="inline-flex items-center gap-1.5 px-5 py-2 bg-primary-800 hover:bg-primary-900 disabled:opacity-50 text-white text-sm font-semibold rounded-lg shadow-sm transition"
              >
                <span>{{ advancingStep ? 'Saving Draft...' : 'Next' }}</span>
                <ArrowRightIcon v-if="!advancingStep" class="w-4 h-4" />
              </button>
              <button
                v-else
                type="button"
                :disabled="busy || !readyForSubmission"
                class="inline-flex items-center gap-1.5 px-5 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-semibold rounded-lg shadow-sm transition"
                @click="openSubmitConfirm"
              >
                <CheckCircleIcon class="w-4 h-4" />
                <span>{{ editingStatus === 'Returned' ? 'Resubmit Complete Packet' : 'Submit Complete Packet to Assessor' }}</span>
              </button>
            </div>
          </div>
        </form>
      </template>

      <!-- Side-Window Document Management Drawer -->
      <DocumentManagementDrawer
        v-model="documents"
        :open="documentDrawerOpen"
        :application-id="editingId || undefined"
        :reference-number="editingRef"
        :application-status="editingStatus || 'Draft'"
        :title-type="formData.titleType"
        :property-kind="formData.propertyKind"
        :has-plants-trees="formData.plantsTrees.length > 0"
        :building-count="effectiveBuildingCount"
        :plants-trees-count="formData.plantsTrees.length"
        :tax-exempt="formData.taxExempt"
        :is-owner-declarant="formData.isOwnerDeclarant"
        :checklist-version="editingChecklistVersion"
        :allow-ocr="true"
        :allow-modify-verified="['Draft', 'Pending_Intake', 'Returned'].includes(editingStatus || 'Draft')"
        :initial-focus-type="drawerFocusDocType"
        :on-ensure-draft="ensureDraftForDrawer"
        @close="closeDocumentDrawer"
        @scan-document="handleScanUploadedDocument"
      />

      <!-- Client-Side OCR Document Scanner Modal -->
      <OcrScanModal
        :open="ocrModalOpen"
        mode="clerk"
        :current-values="ocrCurrentValues"
        :owner-locked="ownerLocked"
        :available-slots="ocrAvailableSlots"
        :initial-file="ocrInitialFile"
        :already-attached="ocrAlreadyAttached"
        @close="closeOcrModal"
        @apply="handleApplyOcr"
      />

      <!-- Quick Document Preview (from Step 5 or Step 7 summaries) -->
      <DocumentPreviewModal
        :open="!!quickPreviewDoc"
        :document="quickPreviewDoc"
        @close="quickPreviewDoc = null"
      />

      <ConfirmDialog
        :open="!!flagDocTarget"
        title="Flag Document for Replacement"
        :message="`Flag ${flagDocTarget?.type || 'this document'} (${flagDocTarget?.fileName || ''}) with a specific reason so a clear, valid replacement can be uploaded.`"
        confirm-label="Flag Document"
        confirm-variant="warning"
        :loading="!!verifyingDocType"
        require-reason
        reason-label="Reason for Flagging Document"
        reason-placeholder="e.g. Scan is blurred/cut off, title number is unreadable, or signature is missing..."
        @confirm="confirmFlagDoc"
        @cancel="flagDocTarget = null"
      />

      <ConfirmDialog
        :open="showSubmitConfirm"
        :title="editingStatus === 'Returned' ? 'Confirm Complete Packet Resubmission?' : 'Submit Complete Registration & Appraisal Packet?'"
        :message="
          editingStatus === 'Returned'
            ? 'This will forward the corrected property record, verified documents, and updated appraisal back to the Municipal Assessor for review and Tax Declaration issuance.'
            : 'This will submit the property registration, assigned BLGF PIN, Clerk-verified documents, and computed appraisal together to the Municipal Assessor for final approval and Tax Declaration issuance.'
        "
        :confirm-label="editingStatus === 'Returned' ? 'Resubmit Complete Packet' : 'Submit to Assessor'"
        :loading="submitting"
        @confirm="submitRegistration"
        @cancel="showSubmitConfirm = false"
      />

      <ReceivingSlipModal
        :open="!!submittedReceiptApp"
        :application="submittedReceiptApp"
        @close="finishAfterReceipt"
      />
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, watch, onMounted, computed } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import {
  ArrowLeftIcon,
  ArrowRightIcon,
  BuildingOffice2Icon,
  CheckCircleIcon,
  ClipboardDocumentCheckIcon,
  DocumentTextIcon,
  ExclamationCircleIcon,
  ExclamationTriangleIcon,
  EyeIcon,
  FolderOpenIcon,
  IdentificationIcon,
  InformationCircleIcon,
  MagnifyingGlassIcon,
  MapPinIcon,
  PencilSquareIcon,
  ShieldCheckIcon,
  SparklesIcon,
} from '@heroicons/vue/24/outline'
import FormInput from '@/components/forms/FormInput.vue'
import FormSelect from '@/components/forms/FormSelect.vue'
import AssessmentPanel from '@/components/assessment/AssessmentPanel.vue'
import LandPhotosGallery from '@/components/assessment/LandPhotosGallery.vue'
import StatusBadge from '@/components/common/StatusBadge.vue'
import ConfirmDialog from '@/components/clerk/ConfirmDialog.vue'
import ReceivingSlipModal from '@/components/registration/ReceivingSlipModal.vue'
import DocumentSummaryBar from '@/components/registration/DocumentSummaryBar.vue'
import DocumentManagementDrawer from '@/components/registration/DocumentManagementDrawer.vue'
import DocumentPreviewModal from '@/components/review/DocumentPreviewModal.vue'
import OcrScanModal, {
  type OcrApplyPayload,
  type OcrAttachSlotOption,
} from '@/components/registration/OcrScanModal.vue'
import {
  fetchDocumentRawBlob,
  uploadDocumentApi,
  verifyAllDocumentsApi,
  verifyDocumentApi,
} from '@/services/documentsApi'
import {
  fetchAssessmentApi,
  syncAssessmentFromRegistrationApi,
  type Assessment,
} from '@/services/assessmentsApi'
import {
  computeDocumentSummary,
  createEmptyDocuments,
  formatFileSize,
  groupDocumentsByBaseType,
  isDocumentViewable,
  mergeDocumentsFromServer,
  missingRequiredDocuments,
  rejectedDocumentsList,
} from '@/utils/documents'
import {
  BUILDING_CONDITIONAL_DOCUMENT_TYPES,
  DECLARANT_CAPACITIES,
  OWNER_TYPES,
  PLANTS_TREES_CONDITIONAL_DOCUMENT_TYPES,
  TITLE_TYPES,
  baseDocumentType,
  documentSlotIndex,
  formatAreaDisplay,
  formatDocumentStatusLabel,
  getDocumentDisplayMeta,
  isNonIndividualOwnerType,
  isValidPhilippineContact,
  isValidPinFormat,
  isValidTinFormat,
  requiredDocumentTypesFor,
  toAreaSqm,
  todayIsoDate,
} from '@/constants/documents'
import type {
  BuildingDeclaration,
  DuplicateCheckResult,
  PlantTreeDeclaration,
  PropertyApplication,
  PropertyDocument,
} from '@/stores/property'
import { usePropertyStore } from '@/stores/property'
import { useTaxpayerStore, type Taxpayer } from '@/stores/taxpayer'
import { checkDuplicatesApi, fetchApplicationsPaginated, suggestPinApi } from '@/services/applicationsApi'
import { fetchPropertiesPaginated, type PropertyMasterRecord } from '@/services/propertiesApi'
import { parseApiError } from '@/services/apiError'
import {
  actualUseOptions,
  buildingStructuralTypes,
  landClassifications,
  magaraoBarangays,
} from '@/constants/assessment'
import { useToast } from '@/composables/useToast'

const router = useRouter()
const route = useRoute()
const propertyStore = usePropertyStore()
const taxpayerStore = useTaxpayerStore()
const toast = useToast()

const editingId = ref<string | null>(null)
const editingStatus = ref<PropertyApplication['status'] | null>(null)
const editingRemarks = ref('')
const editingDocsApprovedAt = ref<string | null>(null)
const editingDocsApprovedByName = ref<string | null>(null)
const editingChecklistVersion = ref<number>(2)
const lockedApplication = ref<PropertyApplication | null>(null)
const loadingEdit = ref(false)
const savingDraft = ref(false)
const advancingStep = ref(false)
const submitting = ref(false)
const showSubmitConfirm = ref(false)
const submittedReceiptApp = ref<PropertyApplication | null>(null)
const stepError = ref('')
const correctionNotes = ref('')

// Side-Window Document Drawer state
const documentDrawerOpen = ref(false)
const drawerFocusDocType = ref<string | null>(null)
const quickPreviewDoc = ref<PropertyDocument | null>(null)

const openDocumentDrawer = (focusType?: string) => {
  drawerFocusDocType.value = focusType ?? null
  documentDrawerOpen.value = true
}

const closeDocumentDrawer = () => {
  documentDrawerOpen.value = false
  drawerFocusDocType.value = null
}

// OCR Scanner Modal state
const ocrModalOpen = ref(false)
const ocrInitialFile = ref<File | null>(null)
const ocrAlreadyAttached = ref(false)

const openOcrModal = (file: File | null = null, alreadyAttached = false) => {
  ocrInitialFile.value = file
  ocrAlreadyAttached.value = alreadyAttached
  ocrModalOpen.value = true
}

const closeOcrModal = () => {
  ocrModalOpen.value = false
  ocrInitialFile.value = null
  ocrAlreadyAttached.value = false
}

const ocrCurrentValues = computed<Record<string, string | number | boolean>>(() => ({
  ownerType: formData.value.ownerType,
  corporateName: formData.value.corporateName,
  lastName: formData.value.lastName,
  firstName: formData.value.firstName,
  middleName: formData.value.middleName,
  suffix: formData.value.suffix,
  tin: formData.value.tin,
  contact: formData.value.contact,
  email: formData.value.email,
  address: formData.value.address,
  barangay: formData.value.barangay,
  street: formData.value.street,
  sitioPurok: formData.value.sitioPurok,
  pin: formData.value.pin,
  arpNumber: formData.value.arpNumber,
  titleType: formData.value.titleType,
  titleNumber: formData.value.titleNumber,
  titleDate: formData.value.titleDate,
  surveyNumber: formData.value.surveyNumber,
  cadastralLotNo: formData.value.cadastralLotNo,
  blockNo: formData.value.blockNo,
  propertyKind: formData.value.propertyKind,
  landClassification: formData.value.landClassification,
  actualUse: formData.value.actualUse,
  totalArea: formData.value.totalArea,
  areaUnit: formData.value.areaUnit,
  northBoundary: formData.value.northBoundary,
  southBoundary: formData.value.southBoundary,
  eastBoundary: formData.value.eastBoundary,
  westBoundary: formData.value.westBoundary,
  buildingClassification: formData.value.buildings[0]?.classification ?? '',
  buildingActualUse: formData.value.buildings[0]?.actualUse ?? '',
  buildingType: formData.value.buildings[0]?.structuralType ?? '',
  floors: formData.value.buildings[0]?.floors ?? '',
  buildingArea: formData.value.buildings[0]?.buildingArea ?? '',
  yearBuilt: formData.value.buildings[0]?.yearBuilt ?? '',
}))

const ocrAvailableSlots = computed<OcrAttachSlotOption[]>(() =>
  docSummary.value.visibleDocs
    .filter(
      (d) =>
        d.uploadStatus !== 'Verified' ||
        ['Draft', 'Pending_Intake', 'Returned'].includes(editingStatus.value || 'Draft'),
    )
    .map((d) => ({
      type: d.type,
      label: getDocumentDisplayMeta(d.type, formData.value.titleType).displayName,
      required: requiredDocsForCurrent.value.includes(d.type),
    })),
)

const handleScanUploadedDocument = async (doc: PropertyDocument) => {
  if (!doc.downloadUrl) {
    toast.error('Cannot load this uploaded document for OCR.')
    return
  }
  try {
    const blob = await fetchDocumentRawBlob(doc.downloadUrl)
    const file = new File([blob], doc.fileName || `${doc.type}.png`, {
      type: blob.type || doc.mimeType || 'application/octet-stream',
    })
    closeDocumentDrawer()
    openOcrModal(file, true)
  } catch (e) {
    toast.error(parseApiError(e).message || 'Could not load document for OCR scanning.')
  }
}

const handleApplyOcr = async (payload: OcrApplyPayload) => {
  const v = payload.values
  let appliedCount = 0

  const setIfPresent = <K extends keyof typeof formData.value>(
    key: K,
    val: string | undefined,
  ) => {
    if (val === undefined) return
    ;(formData.value as Record<string, unknown>)[key as string] = val
    appliedCount++
  }

  if (!ownerLocked.value) {
    if (v.ownerType) setIfPresent('ownerType', v.ownerType)
    if (v.corporateName) setIfPresent('corporateName', v.corporateName)
    if (v.lastName) setIfPresent('lastName', v.lastName)
    if (v.firstName) setIfPresent('firstName', v.firstName)
    if (v.middleName) setIfPresent('middleName', v.middleName)
    if (v.suffix) setIfPresent('suffix', v.suffix)
    if (v.tin) setIfPresent('tin', v.tin)
    if (v.contact) setIfPresent('contact', v.contact)
    if (v.email) setIfPresent('email', v.email)
    if (v.address) setIfPresent('address', v.address)
  }

  setIfPresent('barangay', v.barangay)
  setIfPresent('street', v.street)
  setIfPresent('sitioPurok', v.sitioPurok)
  setIfPresent('pin', v.pin)
  setIfPresent('arpNumber', v.arpNumber)
  setIfPresent('titleType', v.titleType)
  setIfPresent('titleNumber', v.titleNumber)
  setIfPresent('titleDate', v.titleDate)
  setIfPresent('surveyNumber', v.surveyNumber)
  setIfPresent('cadastralLotNo', v.cadastralLotNo)
  setIfPresent('blockNo', v.blockNo)
  setIfPresent('landClassification', v.landClassification)
  setIfPresent('actualUse', v.actualUse)
  setIfPresent('totalArea', v.totalArea)
  setIfPresent('areaUnit', v.areaUnit)
  setIfPresent('northBoundary', v.northBoundary)
  setIfPresent('southBoundary', v.southBoundary)
  setIfPresent('eastBoundary', v.eastBoundary)
  setIfPresent('westBoundary', v.westBoundary)

  const hasBuildingValues = Boolean(
    v.propertyKind === 'Land with Improvements' ||
      v.buildingClassification ||
      v.buildingActualUse ||
      v.buildingType ||
      v.floors ||
      v.buildingArea ||
      v.yearBuilt,
  )
  if (hasBuildingValues && formData.value.propertyKind !== 'Land with Improvements') {
    formData.value.propertyKind = 'Land with Improvements'
    if (v.propertyKind) appliedCount++
  } else if (v.propertyKind) {
    setIfPresent('propertyKind', v.propertyKind)
  }
  if (hasBuildingValues) {
    if (formData.value.buildings.length === 0) {
      formData.value.buildings.push(createDefaultBuilding())
    }
    const primary = formData.value.buildings[0]
    if (v.buildingClassification !== undefined) {
      primary.classification = v.buildingClassification
      appliedCount++
    }
    if (v.buildingActualUse !== undefined) {
      primary.actualUse = v.buildingActualUse
      appliedCount++
    }
    if (v.buildingType) {
      primary.structuralType = normalizeStructuralTypeOption(v.buildingType)
      appliedCount++
    }
    if (v.floors !== undefined) {
      primary.floors = v.floors
      appliedCount++
    }
    if (v.buildingArea !== undefined) {
      primary.buildingArea = v.buildingArea
      appliedCount++
    }
    if (v.yearBuilt !== undefined) {
      primary.yearBuilt = v.yearBuilt
      appliedCount++
    }
  }

  let attachedLabel = ''
  if (payload.attachFile && payload.attachSlotType) {
    try {
      const appId = await ensureDraftForDrawer()
      if (appId) {
        const uploaded = await uploadDocumentApi(appId, payload.attachSlotType, payload.attachFile)
        const idx = documents.value.findIndex((d) => d.type === payload.attachSlotType)
        if (idx >= 0) {
          documents.value[idx] = { ...documents.value[idx], ...uploaded, previewUrl: undefined }
        } else {
          documents.value.push({ ...uploaded, previewUrl: undefined })
        }
        attachedLabel = getDocumentDisplayMeta(payload.attachSlotType, formData.value.titleType).displayName
      }
    } catch (e) {
      toast.error(parseApiError(e).message || 'Fields applied, but attaching the scanned file failed.')
    }
  }

  if (appliedCount > 0 && attachedLabel) {
    toast.success(`Applied ${appliedCount} OCR field${appliedCount === 1 ? '' : 's'} and attached file to ${attachedLabel}.`)
  } else if (appliedCount > 0) {
    toast.success(`Applied ${appliedCount} OCR-extracted field${appliedCount === 1 ? '' : 's'}. Review each step before submitting.`)
  } else if (attachedLabel) {
    toast.success(`Attached scanned document to ${attachedLabel}.`)
  }
}

const busy = computed(() => savingDraft.value || advancingStep.value || submitting.value)
const isEditMode = computed(() => !!editingId.value)
const editingRef = computed(() => {
  if (!editingId.value) return ''
  return propertyStore.getRegistrationById(editingId.value)?.intakeRef ?? ''
})

const currentStep = ref(0)
const maxReachedStep = ref(0)

const stepConfigs = [
  { key: 'owner', title: 'Owner & Declarant Information', shortTitle: 'Owner & Declarant', description: 'Identity & filing capacity' },
  { key: 'location', title: 'Location Information', shortTitle: 'Location', description: 'Street, sitio & barangay' },
  { key: 'property', title: 'Property, Legal & PIN', shortTitle: 'Property & PIN', description: 'BLGF PIN, title & land' },
  { key: 'technical', title: 'Technical, Mapping & Ocular', shortTitle: 'Technical & Ocular', description: 'Boundaries, map & site' },
  { key: 'appraisal', title: 'Appraisal & Valuation', shortTitle: 'Appraisal', description: 'Land, bldgs, plants & SMV' },
  { key: 'documents', title: 'Documents & Verification', shortTitle: 'Documents', description: 'Upload & Clerk verify' },
  { key: 'review', title: 'Review & Submit Packet', shortTitle: 'Review & Submit', description: 'Verify packet & submit' },
] as const

// Embedded Appraisal & Valuation state (Step 5)
const assessmentPanelRef = ref<{ saveDraft: () => Promise<boolean> } | null>(null)
const wizardAssessment = ref<Assessment | null>(null)
const syncingWizardAssessment = ref(false)
const assessmentPanelKey = ref(0)
const lastSyncedAppraisalSignature = ref<string | null>(null)

// Clerk Document Verification state (Step 6)
const verifyingAllDocs = ref(false)
const verifyingDocType = ref<string | null>(null)
const flagDocTarget = ref<PropertyDocument | null>(null)

const todayIso = todayIsoDate()
const currentYear = new Date().getFullYear()

// Pre-Registration Prior Record Search
const priorSearchQuery = ref('')
const priorMatches = ref<PropertyMasterRecord[]>([])
const priorPendingMatches = ref<PropertyApplication[]>([])
const searchingPrior = ref(false)

// Owner Search & Linking
const ownerSearchQuery = ref('')
const ownerMatches = ref<Taxpayer[]>([])
const searchingOwners = ref(false)
const linkedTaxpayer = ref<Taxpayer | null>(null)
const linkedTaxpayerIsShared = ref(false)
const ownerLocked = computed(() => !!linkedTaxpayer.value)

// Duplicate Detection & Automatic BLGF PIN Assignment
const duplicateCheck = ref<DuplicateCheckResult | null>(null)
const suggestingPin = ref(false)
const lastAutoAssignedPin = ref<string | null>(null)
let pinRequestSeq = 0

const autoAssignPinForBarangay = async (barangay: string, force = false) => {
  const trimmedBarangay = barangay.trim()
  if (!trimmedBarangay) return
  const currentPin = formData.value.pin.trim()
  const pinIsAutoOrEmpty = !currentPin || currentPin === lastAutoAssignedPin.value
  if (!force && !pinIsAutoOrEmpty) return

  const reqId = ++pinRequestSeq
  suggestingPin.value = true
  try {
    const suggestion = await suggestPinApi(trimmedBarangay)
    if (reqId !== pinRequestSeq) return
    const latestPin = formData.value.pin.trim()
    if (!force && latestPin && latestPin !== lastAutoAssignedPin.value) return
    formData.value.pin = suggestion.pin
    lastAutoAssignedPin.value = suggestion.pin
  } catch {
    // Non-fatal: clerk can still enter the Tax Map PIN manually
  } finally {
    if (reqId === pinRequestSeq) {
      suggestingPin.value = false
    }
  }
}

const documents = ref<PropertyDocument[]>(createEmptyDocuments())

const nonOwnerCapacities = DECLARANT_CAPACITIES.filter((c) => c !== 'Owner')

const formData = ref({
  // Step 1
  priorRecordSearchConfirmed: false,
  ownerType: 'Individual',
  corporateName: '',
  lastName: '',
  firstName: '',
  middleName: '',
  suffix: '',
  tin: '',
  address: '',
  contact: '',
  email: '',
  isOwnerDeclarant: true,
  declarantCapacity: 'Authorized Representative',
  declarantName: '',
  declarantAddress: '',
  declarantContact: '',
  // Step 2 (Location)
  street: '',
  sitioPurok: '',
  barangay: '',
  municipality: 'Magarao',
  province: 'Camarines Sur',
  zip: '4403',
  // Step 3 (Property & Legal)
  pin: '',
  arpNumber: '',
  titleType: 'TCT',
  titleNumber: '',
  titleDate: '',
  surveyNumber: '',
  cadastralLotNo: '',
  blockNo: '',
  propertyKind: 'Land',
  landClassification: '',
  actualUse: '',
  totalArea: '',
  areaUnit: 'sq.m',
  taxExempt: false,
  exemptionNotes: '',
  // Step 4
  northBoundary: '',
  southBoundary: '',
  eastBoundary: '',
  westBoundary: '',
  mappingReference: '',
  ocularInspectionDate: '',
  boundariesVerified: false,
  technicalVerificationNotes: '',
  buildings: [] as BuildingDeclaration[],
  plantsTrees: [] as PlantTreeDeclaration[],
})

const pinFormatValid = computed(() => isValidPinFormat(formData.value.pin))
const pinAssignedValid = computed(() => !!formData.value.pin.trim() && pinFormatValid.value)
const tinFormatValid = computed(() => isValidTinFormat(formData.value.tin))
const contactFormatValid = computed(() => isValidPhilippineContact(formData.value.contact))
const declarantContactFormatValid = computed(() =>
  isValidPhilippineContact(formData.value.declarantContact),
)
const isNonIndividualOwner = computed(() => isNonIndividualOwnerType(formData.value.ownerType))
const boundariesRequired = computed(
  () => editingChecklistVersion.value >= 2 || formData.value.titleType === 'Untitled',
)
const boundariesComplete = computed(() => {
  if (!boundariesRequired.value) return true
  return (
    !!formData.value.northBoundary.trim() &&
    !!formData.value.southBoundary.trim() &&
    !!formData.value.eastBoundary.trim() &&
    !!formData.value.westBoundary.trim()
  )
})
const ocularVerificationRequired = computed(() => editingChecklistVersion.value >= 2)
const ocularVerificationComplete = computed(() => {
  if (!ocularVerificationRequired.value) return true
  return (
    !!formData.value.mappingReference.trim() &&
    !!formData.value.ocularInspectionDate &&
    formData.value.ocularInspectionDate <= todayIso &&
    formData.value.boundariesVerified
  )
})
const areaSqmHint = computed(() => {
  if (formData.value.areaUnit !== 'hectares') return 'Enter land area in square meters (sq.m).'
  const sqm = toAreaSqm(formData.value.totalArea, 'hectares')
  return sqm > 0
    ? `Equivalent: ${sqm.toLocaleString('en-PH', { maximumFractionDigits: 2 })} sq.m`
    : 'Enter up to 4 decimals (0.0001 ha = 1 sq.m). Automatically converted for Appraisal.'
})

const handleAreaUnitChange = (nextUnit: string) => {
  const prevUnit = formData.value.areaUnit
  formData.value.areaUnit = nextUnit
  if (prevUnit === nextUnit) return
  const raw = Number(formData.value.totalArea)
  if (!Number.isFinite(raw) || raw <= 0) return
  if (prevUnit === 'sq.m' && nextUnit === 'hectares') {
    const converted = Number((raw / 10000).toFixed(4))
    if (converted > 0) formData.value.totalArea = String(converted)
  } else if (prevUnit === 'hectares' && nextUnit === 'sq.m') {
    formData.value.totalArea = String(Number((raw * 10000).toFixed(2)))
  }
}

const appraisalSourceSignature = computed(() =>
  JSON.stringify({
    barangay: formData.value.barangay,
    pin: formData.value.pin.trim(),
    arpNumber: formData.value.arpNumber.trim(),
    landClassification: formData.value.landClassification,
    actualUse: formData.value.actualUse,
    totalArea: String(formData.value.totalArea ?? ''),
    areaUnit: formData.value.areaUnit,
    taxExempt: formData.value.taxExempt,
  }),
)

const appraisalNeedsResync = computed(
  () =>
    !!wizardAssessment.value &&
    lastSyncedAppraisalSignature.value !== null &&
    lastSyncedAppraisalSignature.value !== appraisalSourceSignature.value,
)

const effectiveBuildingCount = computed(() =>
  formData.value.propertyKind === 'Land with Improvements'
    ? Math.max(1, formData.value.buildings.length)
    : 0,
)

const docSummary = computed(() =>
  computeDocumentSummary(documents.value, {
    titleType: formData.value.titleType,
    propertyKind: formData.value.propertyKind,
    hasPlantsTrees: formData.value.plantsTrees.length > 0,
    buildingCount: effectiveBuildingCount.value,
    plantsTreesCount: formData.value.plantsTrees.length,
    taxExempt: formData.value.taxExempt,
    isOwnerDeclarant: formData.value.isOwnerDeclarant,
    checklistVersion: editingChecklistVersion.value,
  }),
)

const requiredDocsForCurrent = computed(() =>
  requiredDocumentTypesFor(
    formData.value.titleType,
    formData.value.taxExempt,
    formData.value.isOwnerDeclarant,
    editingChecklistVersion.value,
    formData.value.propertyKind,
    effectiveBuildingCount.value,
  ),
)

const requiredBaseTypes = computed(() => new Set(requiredDocsForCurrent.value.map(baseDocumentType)))

const requiredDocItems = computed(() =>
  docSummary.value.visibleDocs.filter(
    (d) => requiredDocsForCurrent.value.includes(d.type) || requiredBaseTypes.value.has(baseDocumentType(d.type)),
  ),
)

const groupedRequiredDocItems = computed(() =>
  groupDocumentsByBaseType(requiredDocItems.value, requiredDocsForCurrent.value),
)

const improvementSupportingBaseTypes = new Set<string>([
  ...BUILDING_CONDITIONAL_DOCUMENT_TYPES,
  ...PLANTS_TREES_CONDITIONAL_DOCUMENT_TYPES,
])

const improvementSupportingDocItems = computed(() =>
  docSummary.value.visibleDocs.filter((d) =>
    improvementSupportingBaseTypes.has(baseDocumentType(d.type)),
  ),
)

const groupedImprovementDocItems = computed(() =>
  groupDocumentsByBaseType(improvementSupportingDocItems.value, requiredDocsForCurrent.value),
)

const improvementSupportingTitle = computed(() => {
  const hasBldg = effectiveBuildingCount.value > 0
  const hasPlants = formData.value.plantsTrees.length > 0
  if (hasBldg && hasPlants) return 'Building & Plants / Trees Supporting Documents'
  if (hasBldg) return 'Additional Building Supporting Documents'
  return 'Plants / Trees Supporting Documents'
})

const conditionalDocCount = computed(
  () =>
    docSummary.value.visibleDocs.filter(
      (d) => !requiredDocsForCurrent.value.includes(d.type) && !requiredBaseTypes.value.has(baseDocumentType(d.type)),
    ).length,
)

const uploadedOptionalDocCount = computed(
  () =>
    docSummary.value.visibleDocs.filter(
      (d) =>
        !requiredDocsForCurrent.value.includes(d.type) &&
        !requiredBaseTypes.value.has(baseDocumentType(d.type)) &&
        (d.uploadStatus === 'Uploaded' || d.uploadStatus === 'Verified'),
    ).length,
)

const reviewDocumentRows = computed(() =>
  docSummary.value.visibleDocs.filter(
    (d) =>
      requiredDocsForCurrent.value.includes(d.type) ||
      d.uploadStatus !== 'Pending' ||
      (PLANTS_TREES_CONDITIONAL_DOCUMENT_TYPES as readonly string[]).includes(baseDocumentType(d.type)),
  ),
)

const missingRequiredDocs = computed(() =>
  missingRequiredDocuments(
    documents.value,
    formData.value.titleType,
    formData.value.taxExempt,
    formData.value.isOwnerDeclarant,
    editingChecklistVersion.value,
    formData.value.propertyKind,
    effectiveBuildingCount.value,
  ),
)

const rejectedDocs = computed(() => rejectedDocumentsList(documents.value))

const unverifiedUploadedDocs = computed(() =>
  docSummary.value.visibleDocs.filter((d) => !!d.fileName && d.uploadStatus === 'Uploaded'),
)

const unverifiedRequiredDocs = computed(() =>
  requiredDocsForCurrent.value.filter((reqType) => {
    const doc = documents.value.find((d) => d.type === reqType)
    return !!doc && !!doc.fileName && doc.uploadStatus === 'Uploaded'
  }),
)

const wizardAssessmentError = computed<string | null>(() => {
  const a = wizardAssessment.value
  if (!a) return 'Save the Appraisal & Valuation computation on Step 5 before submitting.'
  if (!Array.isArray(a.items) || a.items.length === 0) {
    return 'At least one valuation item (Land) is required in the appraisal.'
  }
  for (const item of a.items) {
    if (item.item_type === 'Land' && Number(item.area_sqm) <= 0) {
      return 'Land parcel area must be greater than zero in the appraisal.'
    }
    if (item.item_type === 'Building') {
      const details = item.details || {}
      const storeys = Number(details.number_of_storeys ?? 0)
      const yr = Number(details.year_built ?? 0)
      const dep = Number(details.depreciation_pct ?? 0)
      if (
        !details.structural_type ||
        Number(item.area_sqm) <= 0 ||
        Number(item.unit_value) <= 0 ||
        storeys < 1 ||
        yr < 1800 ||
        yr > currentYear ||
        dep < 0 ||
        dep > 80
      ) {
        return 'Complete each Building item (structural type, area, unit value, storeys, year built, depreciation) on Step 5.'
      }
    }
    if (
      item.item_type === 'Plants/Trees' &&
      String(item.details?.plant_kind || '').toLowerCase() === 'other' &&
      !String(item.details?.custom_plant_kind || '').trim()
    ) {
      return 'Enter the custom plant/tree species name on Step 5 before submitting.'
    }
  }
  return null
})

const wizardAssessmentValid = computed(() => !wizardAssessmentError.value)

const wizardUnpricedCustomPlantsCount = computed(() =>
  (wizardAssessment.value?.items ?? []).filter(
    (item) =>
      item.item_type === 'Plants/Trees' &&
      String(item.details?.plant_kind || '').toLowerCase() === 'other' &&
      Number(item.unit_value) <= 0,
  ).length,
)

const refreshWizardAssessment = async () => {
  if (!editingId.value) {
    wizardAssessment.value = null
    lastSyncedAppraisalSignature.value = null
    return
  }
  try {
    wizardAssessment.value = await fetchAssessmentApi(editingId.value)
    if (wizardAssessment.value && lastSyncedAppraisalSignature.value === null) {
      lastSyncedAppraisalSignature.value = appraisalSourceSignature.value
    }
  } catch {
    wizardAssessment.value = null
  }
}

const syncImprovementsFromApp = (app: PropertyApplication) => {
  formData.value.propertyKind = app.property?.propertyKind || 'Land'
  const tech = app.technical
  if (tech) {
    if (Array.isArray(tech.buildings) && tech.buildings.length > 0) {
      formData.value.buildings = tech.buildings.map((b) => ({
        classification: b.classification || '',
        actualUse: b.actualUse || '',
        structuralType: normalizeStructuralTypeOption(b.structuralType),
        floors: b.floors != null && b.floors !== '' ? String(b.floors) : '',
        buildingArea: b.buildingArea != null && b.buildingArea !== '' ? String(b.buildingArea) : '',
        yearBuilt: b.yearBuilt != null && b.yearBuilt !== '' ? String(b.yearBuilt) : '',
      }))
    } else {
      formData.value.buildings = []
    }
    formData.value.plantsTrees = Array.isArray(tech.plantsTrees)
      ? tech.plantsTrees.map((p) => ({
          plantKind: p.plantKind || 'Coconut',
          customPlantKind: p.customPlantKind || '',
          ageBracket: p.ageBracket || '10-20 years',
          bearingStatus: (p.bearingStatus as 'Bearing' | 'Non-bearing' | 'N/A') || 'Bearing',
          quantity: p.quantity ?? 1,
        }))
      : []
  }
  syncDocumentsFromApp(app)
}

const handleAssessmentItemsChanged = (live: {
  buildings: BuildingDeclaration[]
  plantsTrees: PlantTreeDeclaration[]
}) => {
  formData.value.buildings = live.buildings
  formData.value.propertyKind = live.buildings.length > 0 ? 'Land with Improvements' : 'Land'
  formData.value.plantsTrees = live.plantsTrees
}

const handleAssessmentPanelChanged = async () => {
  await refreshWizardAssessment()
  if (editingId.value) {
    try {
      const freshApp = await propertyStore.fetchRegistrationById(editingId.value)
      syncImprovementsFromApp(freshApp)
    } catch {
      // non-fatal; documents & review still fall back to current state
    }
  }
  if (wizardAssessment.value) {
    lastSyncedAppraisalSignature.value = appraisalSourceSignature.value
  }
}

const ensureWizardAssessment = async (forceSync = false) => {
  if (!editingId.value) return
  syncingWizardAssessment.value = true
  try {
    wizardAssessment.value = await syncAssessmentFromRegistrationApi(editingId.value, forceSync)
    lastSyncedAppraisalSignature.value = appraisalSourceSignature.value
    assessmentPanelKey.value++
    if (forceSync) {
      toast.success('Land appraisal item synchronized from Step 3 Property Details.')
    }
  } catch (e) {
    toast.error(parseApiError(e).message || 'Unable to sync appraisal from property details.')
  } finally {
    syncingWizardAssessment.value = false
  }
}

const handleForceSyncAssessment = async () => {
  const ok = await ensureDraftApplication()
  if (!ok) return
  await ensureWizardAssessment(true)
}

const handleVerifyGroupDocs = async (groupDocs: PropertyDocument[]) => {
  if (!editingId.value) return
  const targets = groupDocs.filter((d) => d.fileName && d.uploadStatus === 'Uploaded')
  if (targets.length === 0) return
  verifyingDocType.value = targets[0].type
  try {
    for (const doc of targets) {
      const updated = await verifyDocumentApi(editingId.value, doc.type, 'Verified')
      const idx = documents.value.findIndex((d) => d.type === doc.type)
      if (idx >= 0) documents.value[idx] = { ...documents.value[idx], ...updated, previewUrl: undefined }
    }
    toast.success(`Verified ${targets.length} document${targets.length === 1 ? '' : 's'}.`)
  } catch (e) {
    toast.error(parseApiError(e).message, 'Verification Failed')
  } finally {
    verifyingDocType.value = null
  }
}

const handleVerifyAllDocs = async () => {
  if (!editingId.value) return
  verifyingAllDocs.value = true
  try {
    const res = await verifyAllDocumentsApi(editingId.value)
    if (Array.isArray(res.documents) && res.documents.length > 0) {
      documents.value = mergeDocumentsFromServer(res.documents)
    } else {
      const refreshed = await propertyStore.fetchRegistrationById(editingId.value)
      syncDocumentsFromApp(refreshed)
    }
    toast.success(`Verified ${res.verifiedCount} uploaded document${res.verifiedCount === 1 ? '' : 's'}.`)
  } catch (e) {
    toast.error(parseApiError(e).message, 'Batch Verification Failed')
  } finally {
    verifyingAllDocs.value = false
  }
}

const confirmFlagDoc = async (reason: string) => {
  if (!editingId.value || !flagDocTarget.value) return
  const doc = flagDocTarget.value
  verifyingDocType.value = doc.type
  try {
    const updated = await verifyDocumentApi(editingId.value, doc.type, 'Rejected', reason)
    const idx = documents.value.findIndex((d) => d.type === doc.type)
    if (idx >= 0) documents.value[idx] = { ...documents.value[idx], ...updated, previewUrl: undefined }
    flagDocTarget.value = null
    toast.success(`${doc.type} flagged for replacement.`)
  } catch (e) {
    toast.error(parseApiError(e).message, 'Unable to Flag Document')
  } finally {
    verifyingDocType.value = null
  }
}

const locationComplete = computed(
  () =>
    !!formData.value.barangay &&
    (!!formData.value.street.trim() || !!formData.value.sitioPurok.trim()),
)

const ownerSummaryName = computed(() => {
  if (isNonIndividualOwner.value) {
    return formData.value.corporateName.trim()
  }
  const last = formData.value.lastName.trim()
  const given = [
    formData.value.firstName.trim(),
    formData.value.middleName.trim(),
    formData.value.suffix.trim(),
  ]
    .filter(Boolean)
    .join(' ')
  if (last && given) return `${last}, ${given}`
  return last || given
})

const landClassificationOptions = computed(() => {
  const current = formData.value.landClassification
  return current && !landClassifications.includes(current)
    ? [...landClassifications, current]
    : landClassifications
})

const registrationActualUseOptions = computed(() => {
  const current = formData.value.actualUse
  return current && !actualUseOptions.includes(current)
    ? [...actualUseOptions, current]
    : actualUseOptions
})

const createDefaultBuilding = (): BuildingDeclaration => {
  const defaultClass = formData.value.landClassification || ''
  const defaultUse =
    formData.value.actualUse ||
    (defaultClass && actualUseOptions.includes(defaultClass) ? defaultClass : '')
  return {
    classification: defaultClass,
    actualUse: defaultUse,
    structuralType: '',
    floors: '',
    buildingArea: '',
    yearBuilt: '',
  }
}

const normalizeStructuralTypeOption = (raw?: string | null): string => {
  const trimmed = (raw || '').trim()
  if (!trimmed) return ''
  if (buildingStructuralTypes.includes(trimmed)) return trimmed
  const lower = trimmed.toLowerCase()
  if (lower.includes('semi')) return 'Type II - Semi-Concrete'
  if (lower === 'concrete' || lower.includes('reinforced') || lower === 'steel') return 'Type I - Reinforced Concrete'
  if (lower.includes('wood') || lower.includes('timber')) return 'Type III - Strong Wood'
  if (lower.includes('light') || lower.includes('nipa') || lower.includes('bamboo')) {
    return 'Type IV - Light Materials / Nipa / Bamboo'
  }
  return trimmed
}

const buildingAgeYearsFor = (bldg: BuildingDeclaration) => {
  const yr = Number(bldg.yearBuilt)
  if (!yr || !Number.isInteger(yr) || yr < 1800 || yr > currentYear) return 0
  return Math.max(0, currentYear - yr)
}

const buildingAgeHintFor = (bldg: BuildingDeclaration) => {
  const age = buildingAgeYearsFor(bldg)
  return `Age: ${age} year${age === 1 ? '' : 's'}`
}

const addPlantTreeItem = () => {
  formData.value.plantsTrees.push({
    plantKind: '',
    customPlantKind: '',
    ageBracket: '10-20 years',
    bearingStatus: 'Bearing',
    quantity: '',
  })
}

const plantTreeDisplayName = (plant: PlantTreeDeclaration) =>
  plant.plantKind === 'Other'
    ? (plant.customPlantKind || '').trim() || 'Other'
    : plant.plantKind || 'Select species'

// Debounced Pre-Registration Registry + Pending Application Lookup
let priorTimer: ReturnType<typeof setTimeout> | null = null
watch(priorSearchQuery, (q) => {
  if (priorTimer) clearTimeout(priorTimer)
  if (q.trim().length < 2) {
    priorMatches.value = []
    priorPendingMatches.value = []
    return
  }
  priorTimer = setTimeout(async () => {
    searchingPrior.value = true
    try {
      const [propsRes, pendingRes] = await Promise.all([
        fetchPropertiesPaginated({ search: q.trim(), per_page: 5 }),
        fetchApplicationsPaginated({
          search: q.trim(),
          status: 'Draft,Pending_Assessor_Review,Pending_Intake,Under_Review,On_Hold,Returned',
          per_page: 5,
        }),
      ])
      priorMatches.value = propsRes.data
      priorPendingMatches.value = pendingRes.data.filter((a) => a.id !== editingId.value)
    } catch {
      priorMatches.value = []
      priorPendingMatches.value = []
    } finally {
      searchingPrior.value = false
    }
  }, 350)
})

// Debounced Owner Search
let ownerTimer: ReturnType<typeof setTimeout> | null = null
watch(ownerSearchQuery, (q) => {
  if (ownerTimer) clearTimeout(ownerTimer)
  if (ownerLocked.value || q.trim().length < 2) {
    ownerMatches.value = []
    return
  }
  ownerTimer = setTimeout(async () => {
    searchingOwners.value = true
    try {
      ownerMatches.value = await taxpayerStore.search(q)
    } catch {
      ownerMatches.value = []
    } finally {
      searchingOwners.value = false
    }
  }, 300)
})

const selectExistingOwner = (tp: Taxpayer) => {
  linkedTaxpayer.value = tp
  linkedTaxpayerIsShared.value = false
  ownerMatches.value = []
  ownerSearchQuery.value = ''
  formData.value.ownerType = tp.ownerType || 'Individual'
  formData.value.corporateName = tp.corporateName || ''
  formData.value.lastName = tp.lastName || ''
  formData.value.firstName = tp.firstName || ''
  formData.value.middleName = tp.middleName || ''
  formData.value.suffix = tp.suffix || ''
  formData.value.tin = tp.tin || ''
  formData.value.address = tp.address || ''
  formData.value.contact = tp.contact || ''
  formData.value.email = tp.email || ''
  toast.info(`Linked existing owner: ${tp.displayName || tp.lastName}`)
}

const unlinkExistingOwner = () => {
  linkedTaxpayer.value = null
  linkedTaxpayerIsShared.value = false
}

// Debounced Duplicate Property Check
let dupTimer: ReturnType<typeof setTimeout> | null = null
const runDuplicateCheck = async () => {
  const hasAny =
    formData.value.pin.trim() ||
    formData.value.arpNumber.trim() ||
    formData.value.surveyNumber.trim() ||
    (formData.value.titleType !== 'Untitled' && formData.value.titleNumber.trim()) ||
    (formData.value.barangay && formData.value.cadastralLotNo.trim())
  if (!hasAny) {
    duplicateCheck.value = null
    return
  }
  try {
    duplicateCheck.value = await checkDuplicatesApi({
      excludeApplicationId: editingId.value || undefined,
      pin: formData.value.pin.trim() || undefined,
      arpNumber: formData.value.arpNumber.trim() || undefined,
      titleType: formData.value.titleType,
      titleNumber: formData.value.titleNumber.trim() || undefined,
      surveyNumber: formData.value.surveyNumber.trim() || undefined,
      barangay: formData.value.barangay || undefined,
      cadastralLotNo: formData.value.cadastralLotNo.trim() || undefined,
      blockNo: formData.value.blockNo.trim() || undefined,
    })
  } catch {
    // non-fatal during draft entry
  }
}

watch(
  () => [
    formData.value.pin,
    formData.value.arpNumber,
    formData.value.titleType,
    formData.value.titleNumber,
    formData.value.surveyNumber,
    formData.value.barangay,
    formData.value.cadastralLotNo,
    formData.value.blockNo,
  ],
  () => {
    if (dupTimer) clearTimeout(dupTimer)
    dupTimer = setTimeout(() => void runDuplicateCheck(), 450)
  },
)

watch(
  () => formData.value.taxExempt,
  (exempt) => {
    if (!exempt) formData.value.exemptionNotes = ''
  },
)

watch(
  () => formData.value.ownerType,
  (type) => {
    if (isNonIndividualOwnerType(type)) {
      formData.value.isOwnerDeclarant = false
      if (!formData.value.declarantCapacity || formData.value.declarantCapacity === 'Owner') {
        if (type === 'Corporation') formData.value.declarantCapacity = 'Corporate Officer'
        else if (type === 'Estate / Heirs') formData.value.declarantCapacity = 'Administrator'
        else if (type === 'Co-Ownership') formData.value.declarantCapacity = 'Co-Owner'
        else formData.value.declarantCapacity = 'Authorized Representative'
      }
      if (!ownerLocked.value) {
        formData.value.lastName = ''
        formData.value.firstName = ''
        formData.value.middleName = ''
        formData.value.suffix = ''
      }
    } else if (!ownerLocked.value) {
      formData.value.corporateName = ''
    }
  },
)

watch(
  () => formData.value.barangay,
  (nextBarangay) => {
    if (!nextBarangay) {
      if (formData.value.pin.trim() && formData.value.pin.trim() === lastAutoAssignedPin.value) {
        formData.value.pin = ''
        lastAutoAssignedPin.value = null
      }
      return
    }
    void autoAssignPinForBarangay(nextBarangay)
  },
)

watch(currentStep, (step) => {
  if (step === 2 && formData.value.barangay && !formData.value.pin.trim()) {
    void autoAssignPinForBarangay(formData.value.barangay)
  }
})

watch(
  () => formData.value.titleType,
  (type) => {
    if (type === 'Untitled') {
      formData.value.titleNumber = ''
      formData.value.titleDate = ''
    }
  },
)

const buildPayload = () => {
  const normalizedBuildings =
    formData.value.propertyKind === 'Land with Improvements'
      ? formData.value.buildings.map((b) => ({
          classification: b.classification.trim() || null,
          actualUse: b.actualUse.trim() || null,
          structuralType: b.structuralType.trim() || null,
          floors: b.floors !== '' && b.floors !== null ? Number(b.floors) : null,
          buildingArea: b.buildingArea !== '' && b.buildingArea !== null ? Number(b.buildingArea) : null,
          yearBuilt: b.yearBuilt !== '' && b.yearBuilt !== null ? Number(b.yearBuilt) : null,
        }))
      : []
  const primaryBuilding = normalizedBuildings[0] ?? null

  return {
    taxpayerId: ownerLocked.value ? (linkedTaxpayer.value?.id || null) : null,
    taxpayerName: ownerSummaryName.value,
    propertyType: formData.value.landClassification || 'Residential',
    barangay: formData.value.barangay || null,
    taxExempt: formData.value.taxExempt,
    exemptionNotes: formData.value.taxExempt ? formData.value.exemptionNotes.trim() : '',
    isOwnerDeclarant: isNonIndividualOwner.value ? false : formData.value.isOwnerDeclarant,
    declarantCapacity:
      !isNonIndividualOwner.value && formData.value.isOwnerDeclarant
        ? 'Owner'
        : formData.value.declarantCapacity,
    declarantName:
      !isNonIndividualOwner.value && formData.value.isOwnerDeclarant
        ? null
        : formData.value.declarantName.trim() || null,
    declarantAddress:
      !isNonIndividualOwner.value && formData.value.isOwnerDeclarant
        ? null
        : formData.value.declarantAddress.trim() || null,
    declarantContact:
      !isNonIndividualOwner.value && formData.value.isOwnerDeclarant
        ? null
        : formData.value.declarantContact.trim() || null,
    representativeName:
      !isNonIndividualOwner.value && formData.value.isOwnerDeclarant
        ? null
        : formData.value.declarantName.trim() || null,
    representativeContact:
      !isNonIndividualOwner.value && formData.value.isOwnerDeclarant
        ? null
        : formData.value.declarantContact.trim() || null,
    priorRecordSearchConfirmed: formData.value.priorRecordSearchConfirmed,
    taxpayer: {
      ownerType: formData.value.ownerType,
      corporateName: isNonIndividualOwner.value ? formData.value.corporateName.trim() || null : null,
      lastName: isNonIndividualOwner.value ? '' : formData.value.lastName.trim(),
      firstName: isNonIndividualOwner.value ? '' : formData.value.firstName.trim(),
      middleName: isNonIndividualOwner.value ? null : formData.value.middleName.trim() || null,
      suffix: isNonIndividualOwner.value ? null : formData.value.suffix.trim() || null,
      tin: formData.value.tin.trim() || null,
      address: formData.value.address.trim(),
      contact: formData.value.contact.trim(),
      email: formData.value.email.trim() || null,
    },
    property: {
      pin: formData.value.pin.trim() || null,
      arpNumber: formData.value.arpNumber.trim() || null,
      titleType: formData.value.titleType || null,
      titleNumber: formData.value.titleType === 'Untitled' ? null : formData.value.titleNumber.trim() || null,
      titleDate: formData.value.titleType === 'Untitled' ? null : formData.value.titleDate || null,
      propertyKind: formData.value.propertyKind || 'Land',
      landClassification: formData.value.landClassification || null,
      actualUse: formData.value.actualUse || null,
      totalArea: formData.value.totalArea === '' ? 0 : Number(formData.value.totalArea),
      areaUnit: formData.value.areaUnit,
      surveyNumber: formData.value.surveyNumber.trim() || null,
      cadastralLotNo: formData.value.cadastralLotNo.trim() || null,
      blockNo: formData.value.blockNo.trim() || null,
    },
    location: {
      street: formData.value.street.trim() || null,
      sitioPurok: formData.value.sitioPurok.trim() || null,
      barangay: formData.value.barangay || null,
      municipality: formData.value.municipality,
      province: formData.value.province,
      zip: formData.value.zip,
    },
    technical: {
      northBoundary: formData.value.northBoundary.trim() || null,
      southBoundary: formData.value.southBoundary.trim() || null,
      eastBoundary: formData.value.eastBoundary.trim() || null,
      westBoundary: formData.value.westBoundary.trim() || null,
      mappingReference: formData.value.mappingReference.trim() || null,
      ocularInspectionDate: formData.value.ocularInspectionDate || null,
      boundariesVerified: formData.value.boundariesVerified,
      technicalVerificationNotes: formData.value.technicalVerificationNotes.trim() || null,
      buildingClassification: primaryBuilding?.classification ?? null,
      buildingActualUse: primaryBuilding?.actualUse ?? null,
      buildingType: primaryBuilding?.structuralType ?? null,
      floors: primaryBuilding?.floors ?? null,
      buildingArea: primaryBuilding?.buildingArea ?? null,
      yearBuilt: primaryBuilding?.yearBuilt ?? null,
      buildings: normalizedBuildings,
      declaredBuildingCount:
        formData.value.propertyKind === 'Land with Improvements'
          ? Math.max(1, formData.value.buildings.length)
          : 0,
      plantsTrees: formData.value.plantsTrees
        .filter((p) => p.plantKind.trim() !== '' && Number.isInteger(Number(p.quantity)) && Number(p.quantity) >= 1)
        .map((p) => ({
          plantKind: p.plantKind.trim(),
          customPlantKind: p.plantKind === 'Other' ? (p.customPlantKind || '').trim() || null : null,
          ageBracket: p.ageBracket,
          bearingStatus: p.bearingStatus,
          quantity: Number(p.quantity),
        })),
      declaredPlantsTreesCount: formData.value.plantsTrees.length,
    },
  }
}

const validateStep = (stepIdx: number): string | null => {
  if (stepIdx === 0) {
    if (editingChecklistVersion.value >= 2 && !formData.value.priorRecordSearchConfirmed) {
      return 'Please confirm that prior Property Registry and pending application records were checked.'
    }
    if (!isNonIndividualOwner.value) {
      if (!formData.value.lastName.trim() || !formData.value.firstName.trim()) {
        return 'Owner first name and last name are required.'
      }
    } else if (!formData.value.corporateName.trim()) {
      return 'Organization / entity name is required.'
    }
    if (!ownerLocked.value && formData.value.tin.trim() && !tinFormatValid.value) {
      return 'TIN must contain 9 or 12 digits (e.g. 123-456-789 or 123-456-789-000).'
    }
    if (!formData.value.contact.trim()) return 'Owner contact number is required.'
    if (!ownerLocked.value && !contactFormatValid.value) {
      return 'Owner contact number must be a valid Philippine mobile or landline number (7–15 digits).'
    }
    if (!formData.value.address.trim()) return 'Owner mailing address is required.'

    if (isNonIndividualOwner.value && formData.value.isOwnerDeclarant) {
      return `Non-individual owners (${formData.value.ownerType}) require a natural-person declarant.`
    }
    if (!formData.value.isOwnerDeclarant) {
      if (!formData.value.declarantName.trim()) return 'Declarant / representative full name is required.'
      if (!formData.value.declarantContact.trim()) return 'Declarant / representative contact number is required.'
      if (!declarantContactFormatValid.value) {
        return 'Declarant contact number must be a valid Philippine mobile or landline number (7–15 digits).'
      }
      if (!formData.value.declarantAddress.trim()) return 'Declarant / representative address is required.'
    }
  }

  if (stepIdx === 1) {
    if (!formData.value.barangay) return 'Please select a valid Magarao barangay.'
    if (!formData.value.street.trim() && !formData.value.sitioPurok.trim()) {
      return 'Provide either a Street Address or a Sitio / Purok.'
    }
    if (duplicateCheck.value?.hasBlocking) {
      return 'Resolve the blocking duplicate property conflict before proceeding.'
    }
  }

  if (stepIdx === 2) {
    if (!formData.value.pin.trim()) {
      return 'Select a Barangay on Step 2 or enter a valid BLGF PIN before proceeding.'
    }
    if (!pinFormatValid.value) {
      return 'PIN must match numeric BLGF format (e.g. 026-20-0001-001-01).'
    }
    if (formData.value.titleType !== 'Untitled' && !formData.value.titleNumber.trim()) {
      return `Title / Patent Number is required for ${formData.value.titleType} properties.`
    }
    if (formData.value.titleDate && formData.value.titleDate > todayIso) {
      return 'Date of Title Issuance cannot be in the future.'
    }
    if (!formData.value.landClassification) return 'Please select a Declared Classification.'
    if (!formData.value.totalArea || Number(formData.value.totalArea) <= 0) {
      return 'Total Area must be a positive number.'
    }
    if (formData.value.taxExempt && !formData.value.exemptionNotes.trim()) {
      return 'Please specify the statutory exemption basis and notes.'
    }
    if (duplicateCheck.value?.hasBlocking) {
      return 'Resolve the blocking duplicate property conflict before proceeding.'
    }
  }

  if (stepIdx === 3) {
    if (boundariesRequired.value && !boundariesComplete.value) {
      return 'All four adjoining boundaries (North, South, East, West) are required before submission.'
    }
    if (formData.value.ocularInspectionDate && formData.value.ocularInspectionDate > todayIso) {
      return 'Ocular Inspection Date cannot be in the future.'
    }
    if (ocularVerificationRequired.value) {
      if (!formData.value.mappingReference.trim()) {
        return 'Tax Map / TMCR Section Reference is required before proceeding.'
      }
      if (!formData.value.ocularInspectionDate) {
        return 'Ocular Inspection Date is required before proceeding.'
      }
      if (!formData.value.boundariesVerified) {
        return 'Please confirm that parcel boundaries, actual land use, and improvements were checked against the Tax Map / ocular inspection.'
      }
    }
  }

  return null
}

const stepIssueMessage = (idx: number): string | null => {
  if (idx <= 3) return validateStep(idx)
  if (idx === 4 && (appraisalNeedsResync.value || wizardAssessmentError.value)) {
    return appraisalNeedsResync.value
      ? 'Property details changed — re-sync Appraisal on Step 5 before submitting.'
      : wizardAssessmentError.value
  }
  if (idx === 5) {
    if (missingRequiredDocs.value.length > 0) {
      return `Missing / returned required documents: ${missingRequiredDocs.value.join(', ')}`
    }
    if (unverifiedRequiredDocs.value.length > 0) {
      return `Unverified required documents: ${unverifiedRequiredDocs.value.join(', ')}`
    }
  }
  return null
}

const isStepVisited = (idx: number) => idx < currentStep.value || (isEditMode.value && idx < stepConfigs.length - 1)

const stepHasWarning = (idx: number): boolean => {
  if (!isStepVisited(idx) && idx !== 5) return false
  if (idx === 5 && !isStepVisited(idx) && docSummary.value.returnedCount === 0) return false
  return !!stepIssueMessage(idx)
}

const isStepCompleted = (idx: number): boolean => {
  if (idx >= currentStep.value && !isEditMode.value) return false
  if (idx === stepConfigs.length - 1) return false
  return !stepIssueMessage(idx) && (idx < currentStep.value || idx <= maxReachedStep.value)
}

interface SubmissionBlocker {
  message: string
  actionLabel: string
  step?: number
  openDocs?: boolean
  focusDocType?: string
}

const submissionBlockers = computed<SubmissionBlocker[]>(() => {
  const list: SubmissionBlocker[] = []
  for (let s = 0; s <= 3; s++) {
    const err = validateStep(s)
    if (err) {
      list.push({
        message: `Step ${s + 1} (${stepConfigs[s].shortTitle}): ${err}`,
        actionLabel: `Fix Step ${s + 1}`,
        step: s,
      })
    }
  }
  if (appraisalNeedsResync.value) {
    list.push({
      message: 'Step 5 (Appraisal): Property details changed after the appraisal was saved — re-sync and review Appraisal before submitting.',
      actionLabel: 'Re-Sync Appraisal',
      step: 4,
    })
  } else if (wizardAssessmentError.value) {
    list.push({
      message: `Step 5 (Appraisal): ${wizardAssessmentError.value}`,
      actionLabel: 'Open Appraisal',
      step: 4,
    })
  }
  if (missingRequiredDocs.value.length > 0) {
    const names = missingRequiredDocs.value.map(
      (t) => getDocumentDisplayMeta(t, formData.value.titleType).displayName,
    )
    list.push({
      message: `Step 6 (Documents): Required document(s) missing or returned: ${names.join(', ')}`,
      actionLabel: 'Open Documents',
      openDocs: true,
      focusDocType: missingRequiredDocs.value[0],
    })
  }
  if (unverifiedRequiredDocs.value.length > 0) {
    const names = unverifiedRequiredDocs.value.map(
      (t) => getDocumentDisplayMeta(t, formData.value.titleType).displayName,
    )
    list.push({
      message: `Step 6 (Documents): Required document(s) pending Clerk verification: ${names.join(', ')}`,
      actionLabel: 'Verify Documents',
      step: 5,
    })
  }
  const extraRejectedDocs = rejectedDocs.value.filter(
    (doc) => !missingRequiredDocs.value.includes(doc.type),
  )
  if (extraRejectedDocs.length > 0) {
    const names = extraRejectedDocs.map(
      (d) => getDocumentDisplayMeta(d.type, formData.value.titleType).displayName,
    )
    list.push({
      message: `Step 6 (Documents): Supporting document(s) returned for correction: ${names.join(', ')}`,
      actionLabel: 'Fix Documents',
      openDocs: true,
      focusDocType: extraRejectedDocs[0].type,
    })
  }
  if (duplicateCheck.value?.hasBlocking && !list.some((b) => b.message.toLowerCase().includes('duplicate'))) {
    list.push({
      message: 'Resolve blocking duplicate property conflict(s) before submitting.',
      actionLabel: 'Review Identifiers',
      step: 2,
    })
  }
  if (editingStatus.value === 'Returned' && correctionNotes.value.trim().length < 3) {
    list.push({
      message: 'Enter a Clerk Correction Note describing the fixes made.',
      actionLabel: 'Add Note',
      step: 6,
    })
  }
  return list
})

const readyForSubmission = computed(() => submissionBlockers.value.length === 0)

const resolveBlocker = (blocker: SubmissionBlocker) => {
  if (blocker.openDocs) {
    openDocumentDrawer(blocker.focusDocType)
    return
  }
  if (typeof blocker.step === 'number') {
    void jumpToStep(blocker.step)
  }
}

const validateCurrentStep = (): string | null => validateStep(currentStep.value)

const validateAllSteps = (): { step: number; message: string } | null => {
  for (let s = 0; s <= 3; s++) {
    const err = validateStep(s)
    if (err) return { step: s, message: err }
  }
  return null
}

const syncDocumentsFromApp = (app: PropertyApplication) => {
  documents.value = mergeDocumentsFromServer(app.documents)
}

const ensureDraftApplication = async (): Promise<boolean> => {
  const payload = buildPayload()
  advancingStep.value = true
  try {
    if (editingId.value) {
      const updated = await propertyStore.patchRegistration(editingId.value, payload)
      editingStatus.value = updated.status
      editingChecklistVersion.value = updated.checklistVersion ?? 2
      syncDocumentsFromApp(updated)
    } else {
      const reg = await propertyStore.addRegistration(payload, true)
      editingId.value = reg.id
      editingStatus.value = reg.status
      editingChecklistVersion.value = reg.checklistVersion ?? 2
      syncDocumentsFromApp(reg)
      toast.info(`Draft ${reg.intakeRef} initialized for document uploads.`)
    }
    return true
  } catch (e) {
    stepError.value = parseApiError(e).message
    toast.error(stepError.value, 'Could not save draft')
    return false
  } finally {
    advancingStep.value = false
  }
}

const ensureDraftForDrawer = async (): Promise<string | null> => {
  if (editingId.value) return editingId.value
  const ok = await ensureDraftApplication()
  return ok ? editingId.value : null
}

const saveActiveAppraisalDraft = async (): Promise<boolean> => {
  if (!assessmentPanelRef.value) return true
  advancingStep.value = true
  try {
    const saved = await assessmentPanelRef.value.saveDraft()
    if (!saved) return false
    await handleAssessmentPanelChanged()
    return true
  } finally {
    advancingStep.value = false
  }
}

const handleNextStep = async () => {
  stepError.value = ''
  const err = validateCurrentStep()
  if (err) {
    stepError.value = err
    return
  }

  if (currentStep.value === 3) {
    const ok = await ensureDraftApplication()
    if (!ok) return
  }

  if (currentStep.value === 4) {
    const ok = await saveActiveAppraisalDraft()
    if (!ok) return
    if (wizardAssessmentError.value) {
      stepError.value = wizardAssessmentError.value
      return
    }
  }

  if (currentStep.value === 5) {
    const ok = await ensureDraftApplication()
    if (!ok) return
  }

  if (currentStep.value < stepConfigs.length - 1) {
    currentStep.value++
    if (currentStep.value > maxReachedStep.value) {
      maxReachedStep.value = currentStep.value
    }
    if (currentStep.value === 4) {
      await ensureWizardAssessment(appraisalNeedsResync.value)
    } else if (currentStep.value === 6) {
      await refreshWizardAssessment()
      void runDuplicateCheck()
    }
  }
}

const previousStep = async () => {
  stepError.value = ''
  if (currentStep.value === 4) {
    const ok = await saveActiveAppraisalDraft()
    if (!ok) return
  }
  if (currentStep.value > 0) currentStep.value--
}

const canJumpToStep = (idx: number) =>
  idx <= maxReachedStep.value || (isEditMode.value && idx < stepConfigs.length)

const jumpToStep = async (idx: number) => {
  if (!canJumpToStep(idx)) return
  stepError.value = ''
  if (currentStep.value === 4 && idx !== 4) {
    const ok = await saveActiveAppraisalDraft()
    if (!ok) return
  }
  const leavingEditableDetails = currentStep.value <= 3 && idx >= 4
  if (leavingEditableDetails || ((idx === 4 || idx === 5) && !editingId.value)) {
    const ok = await ensureDraftApplication()
    if (!ok) return
  }
  currentStep.value = idx
  if (idx === 4) {
    await ensureWizardAssessment(appraisalNeedsResync.value)
  } else if (idx === 6) {
    await refreshWizardAssessment()
    void runDuplicateCheck()
  }
}

const loadFromProperty = (app: PropertyApplication) => {
  const isTaxpayerReturned = app.status === 'Returned' && app.returnTarget === 'taxpayer'
  if (
    isTaxpayerReturned ||
    (app.status !== 'Draft' && app.status !== 'Pending_Intake' && app.status !== 'Returned')
  ) {
    lockedApplication.value = app
    return
  }

  editingId.value = app.id
  editingStatus.value = app.status
  editingRemarks.value = app.remarks || ''
  editingDocsApprovedAt.value = app.docsApprovedAt ?? null
  editingDocsApprovedByName.value = app.docsApprovedByName ?? null
  editingChecklistVersion.value = app.checklistVersion ?? 1
  lastAutoAssignedPin.value = null
  maxReachedStep.value = stepConfigs.length - 1

  const t = app.taxpayer
  if (t) {
    if (app.taxpayerId && app.taxpayerIsShared) {
      linkedTaxpayer.value = {
        id: app.taxpayerId,
        ownerType: t.ownerType,
        corporateName: t.corporateName,
        lastName: t.lastName,
        firstName: t.firstName,
        middleName: t.middleName,
        suffix: t.suffix,
        displayName: t.displayName,
        tin: t.tin,
        address: t.address,
        contact: t.contact,
        email: t.email,
      }
      linkedTaxpayerIsShared.value = true
    } else {
      linkedTaxpayer.value = null
      linkedTaxpayerIsShared.value = false
    }
    formData.value.ownerType = t.ownerType || 'Individual'
    formData.value.corporateName = t.corporateName || ''
    formData.value.lastName = t.lastName || ''
    formData.value.firstName = t.firstName || ''
    formData.value.middleName = t.middleName || ''
    formData.value.suffix = t.suffix || ''
    formData.value.tin = t.tin || ''
    formData.value.address = t.address || ''
    formData.value.contact = t.contact || ''
    formData.value.email = t.email || ''
  }

  formData.value.priorRecordSearchConfirmed = !!app.priorRecordSearchConfirmed
  formData.value.isOwnerDeclarant = isNonIndividualOwnerType(formData.value.ownerType)
    ? false
    : (app.isOwnerDeclarant ?? !app.representativeName)
  formData.value.declarantCapacity =
    app.declarantCapacity && app.declarantCapacity !== 'Owner'
      ? app.declarantCapacity
      : 'Authorized Representative'
  formData.value.declarantName = app.declarantName || app.representativeName || ''
  formData.value.declarantAddress = app.declarantAddress || ''
  formData.value.declarantContact = app.declarantContact || app.representativeContact || ''

  const p = app.property
  if (p) {
    formData.value.pin = p.pin || ''
    formData.value.arpNumber = p.arpNumber || ''
    formData.value.titleType =
      p.titleType && (TITLE_TYPES as readonly string[]).includes(p.titleType)
        ? p.titleType
        : 'TCT'
    formData.value.titleNumber = p.titleNumber || ''
    formData.value.titleDate = p.titleDate || ''
    formData.value.propertyKind = p.propertyKind || 'Land'
    formData.value.landClassification = p.landClassification || app.propertyType || ''
    formData.value.actualUse = p.actualUse || ''
    formData.value.totalArea = p.totalArea || ''
    formData.value.areaUnit = p.areaUnit || 'sq.m'
    formData.value.surveyNumber = p.surveyNumber || ''
    formData.value.cadastralLotNo = p.cadastralLotNo || ''
    formData.value.blockNo = p.blockNo || ''
  } else {
    formData.value.landClassification = app.propertyType || ''
  }

  formData.value.taxExempt = !!app.taxExempt
  formData.value.exemptionNotes = app.exemptionNotes || ''

  const loc = app.location
  if (loc) {
    formData.value.street = loc.street || ''
    formData.value.sitioPurok = loc.sitioPurok || ''
    formData.value.barangay = loc.barangay || app.barangay || ''
    formData.value.municipality = loc.municipality || 'Magarao'
    formData.value.province = loc.province || 'Camarines Sur'
    formData.value.zip = loc.zip || '4403'
  } else {
    formData.value.barangay = app.barangay || ''
  }

  const tech = app.technical
  if (tech) {
    formData.value.northBoundary = tech.northBoundary || ''
    formData.value.southBoundary = tech.southBoundary || ''
    formData.value.eastBoundary = tech.eastBoundary || ''
    formData.value.westBoundary = tech.westBoundary || ''
    formData.value.mappingReference = tech.mappingReference || ''
    formData.value.ocularInspectionDate = tech.ocularInspectionDate || ''
    formData.value.boundariesVerified = !!tech.boundariesVerified
    formData.value.technicalVerificationNotes = tech.technicalVerificationNotes || ''
    const targetBuildingCount =
      formData.value.propertyKind === 'Land with Improvements'
        ? Math.max(1, Number(tech.declaredBuildingCount ?? 0))
        : 0
    if (Array.isArray(tech.buildings) && tech.buildings.length > 0) {
      formData.value.buildings = tech.buildings.map((b) => ({
        classification: b.classification || '',
        actualUse: b.actualUse || '',
        structuralType: normalizeStructuralTypeOption(b.structuralType),
        floors: b.floors != null && b.floors !== '' ? String(b.floors) : '',
        buildingArea: b.buildingArea != null && b.buildingArea !== '' ? String(b.buildingArea) : '',
        yearBuilt: b.yearBuilt != null && b.yearBuilt !== '' ? String(b.yearBuilt) : '',
      }))
    } else if (
      formData.value.propertyKind === 'Land with Improvements' ||
      tech.buildingType ||
      tech.buildingArea
    ) {
      formData.value.buildings = [
        {
          classification: tech.buildingClassification || '',
          actualUse: tech.buildingActualUse || '',
          structuralType: normalizeStructuralTypeOption(tech.buildingType),
          floors: tech.floors || '',
          buildingArea: tech.buildingArea || '',
          yearBuilt: tech.yearBuilt != null && tech.yearBuilt !== '' ? String(tech.yearBuilt) : '',
        },
      ]
    } else {
      formData.value.buildings = []
    }
    while (formData.value.buildings.length < targetBuildingCount) {
      formData.value.buildings.push(createDefaultBuilding())
    }

    formData.value.plantsTrees = Array.isArray(tech.plantsTrees)
      ? tech.plantsTrees.map((p) => ({
          plantKind: p.plantKind || 'Coconut',
          customPlantKind: p.customPlantKind || '',
          ageBracket: p.ageBracket || '10-20 years',
          bearingStatus: (p.bearingStatus as 'Bearing' | 'Non-bearing' | 'N/A') || 'Bearing',
          quantity: p.quantity ?? 1,
        }))
      : []
    const targetPlantsCount = Math.max(0, Number(tech.declaredPlantsTreesCount ?? 0))
    while (formData.value.plantsTrees.length < targetPlantsCount) {
      addPlantTreeItem()
    }
  }

  syncDocumentsFromApp(app)
  lastSyncedAppraisalSignature.value = appraisalSourceSignature.value
  if (formData.value.barangay && !formData.value.pin.trim()) {
    void autoAssignPinForBarangay(formData.value.barangay)
  }
  void runDuplicateCheck()
  void refreshWizardAssessment()
}

onMounted(async () => {
  const editId = route.query.edit as string | undefined
  const step = route.query.step as string | undefined
  if (editId) {
    loadingEdit.value = true
    try {
      const app = await propertyStore.fetchRegistrationById(editId)
      loadFromProperty(app)
      if (step && !lockedApplication.value) {
        const stepIndex = parseInt(step, 10)
        if (!Number.isNaN(stepIndex) && stepIndex >= 0 && stepIndex < stepConfigs.length) {
          currentStep.value = stepIndex
          if (stepIndex === 4) {
            await ensureWizardAssessment(false)
          }
        }
      }
    } catch (e) {
      toast.error(parseApiError(e).message, 'Failed to load registration')
      router.push('/clerk/registrations')
    } finally {
      loadingEdit.value = false
    }
  }
})

const saveDraft = async (exitAfter: boolean) => {
  stepError.value = ''
  savingDraft.value = true
  try {
    if (currentStep.value === 4 && assessmentPanelRef.value && editingId.value) {
      const ok = await assessmentPanelRef.value.saveDraft()
      if (!ok) return
      await handleAssessmentPanelChanged()
      toast.success(`Draft ${editingRef.value || ''} appraisal saved.`.trim())
      if (exitAfter) {
        router.push('/clerk/registrations')
      }
      return
    }
    const payload = buildPayload()
    if (editingId.value) {
      const updated = await propertyStore.patchRegistration(editingId.value, payload)
      editingStatus.value = updated.status
      toast.success(`Draft ${updated.intakeRef} saved.`)
    } else {
      const reg = await propertyStore.addRegistration(payload, true)
      editingId.value = reg.id
      editingStatus.value = reg.status
      editingChecklistVersion.value = reg.checklistVersion ?? 2
      syncDocumentsFromApp(reg)
      toast.success(`Draft ${reg.intakeRef} created.`)
    }
    if (exitAfter) {
      router.push('/clerk/registrations')
    }
  } catch (e) {
    stepError.value = parseApiError(e).message
    toast.error(stepError.value, 'Save Failed')
  } finally {
    savingDraft.value = false
  }
}

const openSubmitConfirm = () => {
  stepError.value = ''
  const firstError = validateAllSteps()
  if (firstError) {
    stepError.value = firstError.message
    currentStep.value = firstError.step
    return
  }
  if (appraisalNeedsResync.value) {
    stepError.value = 'Property details changed after the appraisal was saved. Re-sync and review Appraisal on Step 5 before submitting.'
    void jumpToStep(4)
    return
  }
  if (wizardAssessmentError.value) {
    stepError.value = wizardAssessmentError.value
    void jumpToStep(4)
    return
  }
  if (missingRequiredDocs.value.length > 0) {
    stepError.value = `Upload (or replace rejected) required documents: ${missingRequiredDocs.value.join(', ')}.`
    openDocumentDrawer(missingRequiredDocs.value[0])
    return
  }
  if (unverifiedRequiredDocs.value.length > 0) {
    stepError.value = `Verify all required documents on Step 6 before submitting: ${unverifiedRequiredDocs.value.join(', ')}.`
    currentStep.value = 5
    return
  }
  if (editingStatus.value === 'Returned' && correctionNotes.value.trim().length < 3) {
    stepError.value = 'Please enter a Clerk Correction Note describing what was fixed before resubmitting.'
    return
  }
  showSubmitConfirm.value = true
}

const submitRegistration = async () => {
  submitting.value = true
  stepError.value = ''
  try {
    const payload = buildPayload()
    let submitted: PropertyApplication

    if (editingId.value) {
      await propertyStore.patchRegistration(editingId.value, payload)
      if (editingStatus.value === 'Returned') {
        submitted = await propertyStore.resubmitApplication(editingId.value, correctionNotes.value.trim())
        toast.success(`Application ${submitted.intakeRef} corrected and resubmitted for review.`)
      } else {
        submitted = await propertyStore.submitDraft(editingId.value)
        toast.success(`Registration ${submitted.intakeRef} submitted for Municipal Assessor review.`)
      }
    } else {
      const reg = await propertyStore.addRegistration(payload, true)
      editingId.value = reg.id
      submitted = await propertyStore.submitDraft(reg.id)
      toast.success(`Registration ${submitted.intakeRef} submitted for Municipal Assessor review.`)
    }

    showSubmitConfirm.value = false
    submittedReceiptApp.value = submitted
    void propertyStore.fetchSummary()
  } catch (e) {
    showSubmitConfirm.value = false
    stepError.value = parseApiError(e).message
    toast.error(stepError.value, 'Submission Failed')
  } finally {
    submitting.value = false
  }
}

const finishAfterReceipt = () => {
  submittedReceiptApp.value = null
  router.push('/clerk/dashboard')
}
</script>
