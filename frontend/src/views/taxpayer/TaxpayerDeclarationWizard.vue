<template>
  <div class="min-h-full bg-gray-100 dark:bg-gray-900">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 pt-5 pb-10 space-y-5">
      <!-- Loading Edit Target -->
      <div
        v-if="loadingEdit"
        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-8 space-y-4 animate-pulse"
      >
        <div class="h-6 w-1/3 bg-gray-200 dark:bg-gray-700 rounded" />
        <div class="h-4 w-2/3 bg-gray-100 dark:bg-gray-700/60 rounded" />
        <div class="h-48 bg-gray-100 dark:bg-gray-700/60 rounded-xl" />
      </div>

      <!-- Post-Submission Confirmation Screen -->
      <div
        v-else-if="submittedApplication"
        class="bg-white dark:bg-gray-800 rounded-2xl border border-emerald-200 dark:border-emerald-800 shadow-sm p-6 sm:p-8 space-y-6 text-center"
      >
        <div class="w-16 h-16 mx-auto rounded-full bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700 dark:text-emerald-300 flex items-center justify-center">
          <CheckCircleIcon class="w-10 h-10" />
        </div>
        <div class="space-y-2">
          <span class="inline-block px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200">
            Submission Received
          </span>
          <h1 class="text-2xl font-bold text-primary-900 dark:text-white">
            Your Property Declaration Has Been Submitted
          </h1>
          <p class="text-sm text-gray-600 dark:text-gray-300 max-w-lg mx-auto">
            Please keep your reference number for tracking your application with the Municipal Assessor's Office of Magarao.
          </p>
        </div>

        <div class="inline-block px-6 py-4 rounded-xl bg-primary-50 dark:bg-primary-950/40 border border-primary-200 dark:border-primary-800">
          <span class="block text-xs uppercase tracking-wider text-primary-700 dark:text-primary-300 font-semibold">
            Application Reference Number
          </span>
          <span class="block text-2xl font-mono font-extrabold text-primary-900 dark:text-white mt-1">
            {{ submittedApplication.intakeRef }}
          </span>
        </div>

        <div class="max-w-lg mx-auto text-left p-4 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 space-y-2 text-xs sm:text-sm text-gray-700 dark:text-gray-300">
          <p class="font-bold text-gray-900 dark:text-white">What happens next:</p>
          <ol class="list-decimal list-inside space-y-1.5">
            <li>An <strong>Assessment Clerk</strong> will review your submitted information and uploaded supporting documents for completeness.</li>
            <li>If any document is unclear or additional information is needed, you will be notified in your portal and can upload replacements online.</li>
            <li>Once intake checks pass, your declaration will be forwarded to the <strong>Municipal Assessor</strong> for final verification and official PIN assignment.</li>
          </ol>
        </div>

        <div class="flex flex-wrap justify-center gap-3 pt-2">
          <router-link
            :to="{ name: 'TaxpayerDeclarationDetail', params: { id: submittedApplication.id } }"
            class="px-5 py-2.5 text-sm font-semibold text-white bg-primary-800 hover:bg-primary-900 rounded-xl transition shadow-sm"
          >
            Track Application Status
          </router-link>
          <router-link
            to="/taxpayer/declarations"
            class="px-5 py-2.5 text-sm font-medium text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700 rounded-xl transition"
          >
            Back to My Declarations
          </router-link>
        </div>
      </div>

      <!-- Read-Only Guard if Already Submitted -->
      <div
        v-else-if="lockedApplication"
        class="bg-white dark:bg-gray-800 rounded-xl border border-amber-300 dark:border-amber-700 shadow-sm p-6 sm:p-8 space-y-4"
      >
        <div class="flex items-start justify-between gap-3 flex-wrap">
          <div>
            <h2 class="text-lg font-bold text-gray-900 dark:text-white">
              Declaration {{ lockedApplication.intakeRef }} Is Currently Locked
            </h2>
            <p class="text-sm text-gray-600 dark:text-gray-300 mt-1">
              You can only edit details or upload documents while a declaration is in <strong>Draft</strong> or <strong>Returned</strong> status.
            </p>
          </div>
          <StatusBadge :status="lockedApplication.status" size="md" />
        </div>
        <div class="flex gap-3 pt-1">
          <router-link
            :to="{ name: 'TaxpayerDeclarationDetail', params: { id: lockedApplication.id } }"
            class="px-4 py-2 text-sm font-semibold text-white bg-primary-800 hover:bg-primary-900 rounded-lg"
          >
            Track Submission Status
          </router-link>
          <router-link
            to="/taxpayer/declarations"
            class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600 rounded-lg"
          >
            My Declarations
          </router-link>
        </div>
      </div>

      <template v-else>
        <!-- Header -->
        <header class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm px-5 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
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
              <span
                v-if="editingRef"
                class="text-xs font-mono font-bold px-2 py-0.5 rounded bg-primary-50 dark:bg-primary-900/40 text-primary-800 dark:text-primary-300"
              >
                {{ editingRef }}
              </span>
              <span v-else class="text-xs px-2 py-0.5 rounded bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">
                New Online Draft
              </span>
              <StatusBadge :status="editingStatus || 'Draft'" />
            </div>
            <h1 class="text-xl sm:text-2xl font-bold text-primary-900 dark:text-white tracking-tight">
              {{ editingStatus === 'Returned' ? 'Update &amp; Resubmit Property Declaration' : 'Online Property Declaration' }}
            </h1>
            <p class="text-xs sm:text-sm text-gray-600 dark:text-gray-400">
              Complete each step and upload your required supporting documents. You can save your progress anytime.
            </p>
          </div>
        </header>

        <!-- Compact Document Summary Bar -->
        <DocumentSummaryBar :summary="docSummary" @open="openDocumentDrawer()" />

        <!-- Returned Remarks Banner -->
        <div
          v-if="editingStatus === 'Returned' && editingRemarks"
          role="alert"
          class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 text-sm text-amber-950 dark:text-amber-200 flex flex-col sm:flex-row sm:items-start justify-between gap-3"
        >
          <div class="space-y-1">
            <p class="font-bold text-xs uppercase tracking-wide text-amber-800 dark:text-amber-300 flex items-center gap-1.5">
              <ExclamationTriangleIcon class="w-4 h-4" />
              Requested Corrections from Assessor's Office
            </p>
            <p class="whitespace-pre-wrap text-xs sm:text-sm">{{ editingRemarks }}</p>
          </div>
          <button
            v-if="rejectedDocs.length > 0"
            type="button"
            class="px-3 py-1.5 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-lg whitespace-nowrap self-start"
            @click="openDocumentDrawer(rejectedDocs[0]?.type)"
          >
            Replace {{ rejectedDocs.length }} Flagged Doc{{ rejectedDocs.length === 1 ? '' : 's' }}
          </button>
        </div>

        <!-- 5-Step Progress Stepper -->
        <nav
          aria-label="Declaration steps"
          class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm px-4 py-3.5 sm:px-5"
        >
          <div class="md:hidden space-y-2.5">
            <div class="flex items-center justify-between text-xs font-bold text-primary-900 dark:text-white">
              <span>Step {{ currentStep + 1 }} of {{ steps.length }}: {{ steps[currentStep].title }}</span>
              <span>{{ Math.round(((currentStep + 1) / steps.length) * 100) }}%</span>
            </div>
            <div class="w-full h-1.5 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
              <div
                class="h-full bg-primary-700 transition-all"
                :style="{ width: `${((currentStep + 1) / steps.length) * 100}%` }"
              />
            </div>
          </div>

          <ol class="hidden md:grid grid-cols-5 gap-2">
            <li v-for="(step, idx) in steps" :key="step.key">
              <button
                type="button"
                :disabled="!canJumpToStep(idx)"
                :aria-current="currentStep === idx ? 'step' : undefined"
                class="w-full flex items-start gap-2.5 p-2 rounded-lg text-left transition disabled:cursor-not-allowed"
                :class="
                  currentStep === idx
                    ? 'bg-primary-50/80 dark:bg-primary-950/40 ring-1 ring-primary-200 dark:ring-primary-800'
                    : canJumpToStep(idx)
                      ? 'hover:bg-gray-50 dark:hover:bg-gray-700/50'
                      : 'opacity-60'
                "
                @click="jumpToStep(idx)"
              >
                <span
                  :class="[
                    'w-7 h-7 rounded-full flex items-center justify-center font-bold text-xs flex-shrink-0 mt-0.5',
                    currentStep === idx
                      ? 'bg-primary-800 text-white ring-4 ring-primary-100 dark:ring-primary-900/50'
                      : idx < currentStep
                        ? 'bg-emerald-600 text-white'
                        : 'bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300',
                  ]"
                >
                  <span v-if="idx < currentStep">✓</span>
                  <span v-else>{{ idx + 1 }}</span>
                </span>
                <span class="min-w-0">
                  <span class="block text-xs font-bold truncate text-gray-900 dark:text-white">{{ step.shortTitle }}</span>
                  <span class="block text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ step.subtitle }}</span>
                </span>
              </button>
            </li>
          </ol>
        </nav>

        <!-- Error Banner -->
        <div
          v-if="stepError"
          role="alert"
          class="p-4 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 flex items-start justify-between gap-3 text-sm text-red-800 dark:text-red-200"
        >
          <span>{{ stepError }}</span>
          <button type="button" class="text-xs font-semibold underline flex-shrink-0" @click="stepError = ''">
            Dismiss
          </button>
        </div>

        <form class="space-y-5" @submit.prevent="handleNextStep">
          <!-- STEP 1: Declaration Type -->
          <div
            v-if="currentStep === 0"
            class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm divide-y divide-gray-200 dark:divide-gray-700"
          >
            <div class="px-5 sm:px-7 py-4">
              <h2 class="text-base sm:text-lg font-bold text-primary-900 dark:text-white">
                1. Select Declaration Type
              </h2>
              <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                Choose whether your land has a registered title and whether you are also declaring a building or structure.
              </p>
            </div>

            <section class="p-5 sm:px-7 space-y-4">
              <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                  Land Ownership Status <span class="text-red-600">*</span>
                </h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                  This determines which supporting documents are required for your declaration.
                </p>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <label
                  v-for="opt in titleTypeOptions"
                  :key="opt.value"
                  class="p-4 rounded-xl border cursor-pointer transition space-y-1.5"
                  :class="
                    formData.titleType === opt.value
                      ? 'bg-primary-50/70 dark:bg-primary-950/30 border-primary-600 ring-1 ring-primary-600'
                      : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 hover:border-gray-300'
                  "
                >
                  <div class="flex items-center gap-2">
                    <input
                      v-model="formData.titleType"
                      type="radio"
                      name="taxpayerTitleType"
                      :value="opt.value"
                      class="text-primary-700 focus:ring-primary-500"
                    />
                    <span class="font-bold text-sm text-gray-900 dark:text-white">{{ opt.label }}</span>
                  </div>
                  <p class="text-xs text-gray-600 dark:text-gray-300 leading-relaxed">{{ opt.description }}</p>
                  <p class="text-[11px] text-gray-500 dark:text-gray-400 italic">{{ opt.example }}</p>
                </label>
              </div>
            </section>

            <section class="p-5 sm:px-7 space-y-4">
              <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                  Building / Improvement (Optional)
                </h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                  Does this land parcel have an existing house, commercial building, or permanent improvement to declare?
                </p>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label
                  class="p-4 rounded-xl border cursor-pointer transition flex items-start gap-3"
                  :class="
                    formData.propertyKind === 'Land'
                      ? 'bg-primary-50/70 dark:bg-primary-950/30 border-primary-600 ring-1 ring-primary-600'
                      : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 hover:border-gray-300'
                  "
                >
                  <input
                    v-model="formData.propertyKind"
                    type="radio"
                    name="taxpayerPropertyKind"
                    value="Land"
                    class="mt-0.5 text-primary-700 focus:ring-primary-500"
                  />
                  <div>
                    <span class="block text-sm font-bold text-gray-900 dark:text-white">No — Land Only (Vacant Parcel)</span>
                    <span class="block text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                      No building fields or building documents will be required.
                    </span>
                  </div>
                </label>

                <label
                  class="p-4 rounded-xl border cursor-pointer transition flex items-start gap-3"
                  :class="
                    formData.propertyKind === 'Land with Improvements'
                      ? 'bg-primary-50/70 dark:bg-primary-950/30 border-primary-600 ring-1 ring-primary-600'
                      : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 hover:border-gray-300'
                  "
                >
                  <input
                    v-model="formData.propertyKind"
                    type="radio"
                    name="taxpayerPropertyKind"
                    value="Land with Improvements"
                    class="mt-0.5 text-primary-700 focus:ring-primary-500"
                  />
                  <div>
                    <span class="block text-sm font-bold text-gray-900 dark:text-white">Yes — Include Building / Improvement</span>
                    <span class="block text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                      Adds building fields on Step 3 and building/improvement documents on Step 4.
                    </span>
                  </div>
                </label>
              </div>
            </section>

            <section class="p-5 sm:px-7 space-y-3">
              <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                  Tax Exemption Claim (Optional)
                </h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                  Check only if you are formally claiming statutory real property tax exemption under RA 7160 Sec. 234.
                </p>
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
                    Claim Statutory Tax Exemption (RA 7160 Sec. 234)
                  </span>
                  <span class="block text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    Adds the conditional <strong>Tax Exemption Supporting Document</strong> requirement on Step 4.
                  </span>
                </div>
              </label>

              <div
                v-if="formData.taxExempt"
                class="space-y-3 p-4 rounded-xl bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800"
              >
                <p class="text-xs text-amber-900 dark:text-amber-200">
                  <strong>Note:</strong> Claiming exemption during filing does <em>not</em> automatically exempt the property. Final taxability is determined by the Municipal Assessor upon verification.
                </p>
                <div>
                  <label
                    for="taxpayer-exemption-notes"
                    class="block text-xs font-semibold text-gray-900 dark:text-gray-100 mb-1"
                  >
                    Legal Basis &amp; Exemption Claim Notes <span class="text-red-600">*</span>
                  </label>
                  <textarea
                    id="taxpayer-exemption-notes"
                    v-model="formData.exemptionNotes"
                    rows="3"
                    required
                    placeholder="Specify legal basis under RA 7160 Sec. 234 (e.g., Religious/Charitable/Educational ADE use, Registered Cooperative, Government property) and supporting document details."
                    class="w-full px-3.5 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500 resize-y"
                  />
                </div>
              </div>
            </section>
          </div>

          <!-- STEP 2: Applicant & Relationship -->
          <div
            v-if="currentStep === 1"
            class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm divide-y divide-gray-200 dark:divide-gray-700"
          >
            <div class="px-5 sm:px-7 py-4">
              <h2 class="text-base sm:text-lg font-bold text-primary-900 dark:text-white">
                2. Applicant &amp; Declarant Information
              </h2>
              <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                Your verified taxpayer profile is filled in automatically. Let us know if you are filing personally or as a representative.
              </p>
            </div>

            <section class="p-5 sm:px-7 space-y-3">
              <div class="flex items-center justify-between gap-2">
                <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                  Verified Property Owner Profile
                </h3>
                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200">
                  Verified Account
                </span>
              </div>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-4 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 text-xs">
                <div>
                  <span class="text-gray-500 block">Registered Name</span>
                  <strong class="text-sm text-gray-900 dark:text-white">{{ ownerDisplayName }}</strong>
                </div>
                <div>
                  <span class="text-gray-500 block">Owner Type / TIN</span>
                  <strong class="text-sm text-gray-900 dark:text-white">
                    {{ taxpayerProfile?.ownerType || 'Individual' }} · {{ taxpayerProfile?.tin || 'Not provided' }}
                  </strong>
                </div>
                <div>
                  <span class="text-gray-500 block">Contact Number &amp; Email</span>
                  <span class="text-gray-800 dark:text-gray-200">
                    {{ taxpayerProfile?.contact || '—' }} · {{ taxpayerProfile?.email || authStore.currentUser?.email || '—' }}
                  </span>
                </div>
                <div>
                  <span class="text-gray-500 block">Mailing Address</span>
                  <span class="text-gray-800 dark:text-gray-200">{{ taxpayerProfile?.address || '—' }}</span>
                </div>
              </div>
            </section>

            <section class="p-5 sm:px-7 space-y-4">
              <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                  Who Is Filing This Declaration? <span class="text-red-600">*</span>
                </h3>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <label
                  class="p-3.5 rounded-xl border flex items-start gap-3 transition"
                  :class="
                    isNonIndividualOwner
                      ? 'bg-gray-50 dark:bg-gray-900/40 border-gray-200 dark:border-gray-700 opacity-50 cursor-not-allowed'
                      : formData.isOwnerDeclarant
                        ? 'bg-primary-50/70 dark:bg-primary-950/30 border-primary-600 ring-1 ring-primary-600 cursor-pointer'
                        : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 cursor-pointer'
                  "
                >
                  <input
                    type="radio"
                    name="portalDeclarantMode"
                    :checked="formData.isOwnerDeclarant"
                    :disabled="isNonIndividualOwner"
                    class="mt-0.5 text-primary-700 focus:ring-primary-500"
                    @change="formData.isOwnerDeclarant = true"
                  />
                  <div>
                    <span class="block text-sm font-semibold text-gray-900 dark:text-white">I am the Registered Owner / Claimant</span>
                    <span class="block text-xs text-gray-500 dark:text-gray-400 mt-0.5">Filing personally — no SPA needed.</span>
                  </div>
                </label>

                <label
                  class="p-3.5 rounded-xl border flex items-start gap-3 cursor-pointer transition"
                  :class="
                    !formData.isOwnerDeclarant
                      ? 'bg-amber-50/70 dark:bg-amber-950/30 border-amber-400 ring-1 ring-amber-400'
                      : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700'
                  "
                >
                  <input
                    type="radio"
                    name="portalDeclarantMode"
                    :checked="!formData.isOwnerDeclarant"
                    class="mt-0.5 text-primary-700 focus:ring-primary-500"
                    @change="formData.isOwnerDeclarant = false"
                  />
                  <div>
                    <span class="block text-sm font-semibold text-gray-900 dark:text-white">Representative / Heir / Administrator / Officer</span>
                    <span class="block text-xs text-gray-500 dark:text-gray-400 mt-0.5">Requires a Special Power of Attorney (SPA) or Authorization.</span>
                  </div>
                </label>
              </div>

              <div
                v-if="!formData.isOwnerDeclarant"
                class="p-4 rounded-xl bg-amber-50/60 dark:bg-amber-950/20 border border-amber-200 dark:border-amber-800 space-y-4"
              >
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <FormSelect
                    v-model="formData.declarantCapacity"
                    label="Relationship / Capacity"
                    :options="nonOwnerCapacities"
                    required
                  />
                  <FormInput
                    v-model="formData.declarantName"
                    label="Representative Full Name"
                    placeholder="Full name of authorized person"
                    required
                  />
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <FormInput
                    v-model="formData.declarantContact"
                    label="Representative Contact Number"
                    placeholder="09XX-XXX-XXXX"
                    :error="formData.declarantContact.trim() && !declarantContactValid ? 'Enter a valid Philippine mobile or landline number (7–15 digits).' : undefined"
                    required
                  />
                  <FormInput
                    v-model="formData.declarantAddress"
                    label="Representative Mailing Address"
                    placeholder="Complete residential or office address"
                    required
                  />
                </div>
              </div>
            </section>
          </div>

          <!-- STEP 3: Property, Location & Boundaries -->
          <div
            v-if="currentStep === 2"
            class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm divide-y divide-gray-200 dark:divide-gray-700"
          >
            <div class="px-5 sm:px-7 py-4">
              <h2 class="text-base sm:text-lg font-bold text-primary-900 dark:text-white">
                3. Property, Location &amp; Boundaries
              </h2>
              <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                Provide accurate details from your title, survey plan, or prior tax declaration. Official PIN and ARP are assigned by the Assessor's Office.
              </p>
            </div>

            <!-- Title & Parcel Identification -->
            <section class="p-5 sm:px-7 space-y-4">
              <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                {{ formData.titleType === 'Untitled' ? 'Untitled Parcel Details' : `Title Details (${formData.titleType})` }}
              </h3>

              <div v-if="formData.titleType !== 'Untitled'" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <FormInput
                  v-model="formData.titleNumber"
                  :label="`${formData.titleType} Number`"
                  :placeholder="formData.titleType === 'OCT' ? 'e.g. OCT-080-2023001234' : 'e.g. TCT-080-2023001234'"
                  hint="Found at the top right of your Certificate of Title."
                  required
                />
                <FormInput
                  v-model="formData.titleDate"
                  label="Date of Title Issuance (Optional)"
                  type="date"
                  :max="todayIso"
                  :error="formData.titleDate && formData.titleDate > todayIso ? 'Date cannot be in the future.' : undefined"
                />
              </div>

              <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <FormInput
                  v-model="formData.surveyNumber"
                  label="Survey / Plan Number"
                  placeholder="e.g. Psd-05-012345 (if available)"
                />
                <FormInput
                  v-model="formData.cadastralLotNo"
                  label="Lot Number"
                  placeholder="e.g. Lot 12-A"
                  hint="Parcel lot number from your survey or title."
                />
                <FormInput
                  v-model="formData.blockNo"
                  label="Block Number"
                  placeholder="Optional"
                />
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <FormSelect
                  v-model="formData.landClassification"
                  label="Property Classification"
                  :options="landClassifications"
                  required
                />
                <FormSelect
                  v-model="formData.actualUse"
                  label="Actual Property Use (Optional)"
                  :options="actualUseOptions"
                  hint="How the land is currently used."
                />
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <FormInput
                  v-model="formData.totalArea"
                  label="Land Area"
                  type="number"
                  :step="formData.areaUnit === 'hectares' ? '0.0001' : '0.01'"
                  :min="formData.areaUnit === 'hectares' ? '0.0001' : '0.01'"
                  :placeholder="formData.areaUnit === 'hectares' ? 'e.g. 1.5000' : 'e.g. 250.00'"
                  :hint="areaSqmHint"
                  :error="formData.totalArea !== '' && Number(formData.totalArea) <= 0 ? 'Land Area must be greater than zero.' : undefined"
                  required
                />
                <FormSelect
                  v-model="formData.areaUnit"
                  label="Area Unit"
                  :options="['sq.m', 'hectares']"
                  required
                />
              </div>
            </section>

            <!-- Conditional Building / Improvement Section -->
            <section v-if="formData.propertyKind === 'Land with Improvements'" class="p-5 sm:px-7 space-y-4">
              <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                Building / Improvement Details
              </h3>
              <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-start">
                <FormSelect
                  v-model="formData.buildingClassification"
                  label="Classification"
                  :options="buildingClassificationOptions"
                  placeholder="Select classification"
                />
                <FormSelect
                  v-model="formData.buildingActualUse"
                  label="Actual Use"
                  :options="buildingActualUseOptions"
                  placeholder="Select actual use"
                />
                <FormSelect
                  v-model="formData.buildingType"
                  label="Structural Type"
                  :options="buildingStructuralTypeOptions"
                  placeholder="Select structural type"
                />
                <FormInput
                  v-model="formData.buildingArea"
                  label="Total Floor Area (all storeys) (sq.m)"
                  type="number"
                  min="0.01"
                  step="0.01"
                  placeholder="e.g. 200"
                  hint="Enter the combined floor area, not only the ground-floor footprint."
                  :error="formData.buildingArea !== '' && Number(formData.buildingArea) <= 0 ? 'Floor area must be greater than zero.' : undefined"
                />
              </div>
              <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-start">
                <FormInput
                  v-model="formData.floors"
                  label="Number of Storeys"
                  type="number"
                  min="1"
                  step="1"
                  placeholder="e.g. 2"
                  :error="formData.floors !== '' && (Number(formData.floors) < 1 || !Number.isInteger(Number(formData.floors))) ? 'Must be a whole number of at least 1.' : undefined"
                />
                <FormInput
                  v-model="formData.yearBuilt"
                  label="Year Built"
                  type="number"
                  min="1800"
                  :max="currentYear"
                  step="1"
                  :placeholder="`e.g. ${currentYear - 5}`"
                  :hint="buildingAgeHint"
                  :error="yearBuiltError"
                />
              </div>
            </section>

            <!-- Optional Plants / Trees Section -->
            <section class="p-5 sm:px-7 space-y-4">
              <div class="flex items-center justify-between gap-2 flex-wrap">
                <div class="flex items-center gap-2">
                  <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                    Plants / Trees
                  </h3>
                  <span
                    class="text-[11px] font-medium px-2 py-0.5 rounded"
                    :class="
                      formData.plantsTrees.length > 0
                        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200'
                        : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'
                    "
                  >
                    {{ formData.plantsTrees.length > 0 ? `${formData.plantsTrees.length} item${formData.plantsTrees.length === 1 ? '' : 's'}` : 'Optional' }}
                  </span>
                </div>
                <button
                  type="button"
                  class="px-3 py-1.5 rounded-lg text-xs font-semibold text-emerald-800 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-700 hover:bg-emerald-50 dark:hover:bg-emerald-900/30 whitespace-nowrap transition"
                  @click="addPlantTreeItem"
                >
                  + Add Plant / Tree
                </button>
              </div>

              <div
                v-if="formData.plantsTrees.length === 0"
                class="p-3.5 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 text-xs text-gray-600 dark:text-gray-300"
              >
                No plants or trees declared. Optional — add fruit-bearing or timber trees/crops on your land if applicable.
              </div>

              <div v-else class="space-y-3">
                <div
                  v-for="(plant, pIdx) in formData.plantsTrees"
                  :key="pIdx"
                  class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900/40 p-4 space-y-4"
                >
                  <div class="flex items-center justify-between gap-2 flex-wrap">
                    <div class="flex items-center gap-2 flex-wrap">
                      <span class="px-2.5 py-0.5 rounded-full text-xs font-bold uppercase bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-200">
                        PLANTS/TREES #{{ pIdx + 1 }}
                      </span>
                      <span class="text-xs font-semibold text-emerald-700 dark:text-emerald-400">
                        {{ plantTreeDisplayName(plant) }} · {{ plant.ageBracket }}
                      </span>
                    </div>
                    <button
                      type="button"
                      class="text-xs font-semibold text-red-600 dark:text-red-400 hover:underline"
                      @click="removePlantTreeItem(pIdx)"
                    >
                      Remove Item
                    </button>
                  </div>

                  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-start">
                    <div class="grid grid-cols-1 gap-3" :class="plant.plantKind === 'Other' ? 'sm:grid-cols-2 lg:col-span-2' : 'lg:col-span-2'">
                      <FormSelect
                        :model-value="plant.plantKind"
                        label="Plant / Tree Species"
                        :options="plantSpeciesSelectOptions"
                        placeholder="Select species"
                        @update:model-value="onPlantKindSelected(plant, $event)"
                      />
                      <FormInput
                        v-if="plant.plantKind === 'Other'"
                        v-model="plant.customPlantKind"
                        label="Custom Plant / Tree Name"
                        placeholder="Enter plant/tree name"
                        :error="plant.plantKind === 'Other' && !String(plant.customPlantKind || '').trim() ? 'Enter the plant or tree name.' : undefined"
                      />
                    </div>

                    <div class="w-full">
                      <label class="block text-sm font-semibold text-gray-900 dark:text-gray-100 mb-1.5">
                        Age of Plant (Years)
                      </label>
                      <select
                        v-model="plant.ageBracket"
                        class="w-full px-3.5 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm font-bold text-emerald-700 dark:text-emerald-400 bg-white dark:bg-gray-900 focus:outline-none focus:ring-2 focus:ring-primary-500"
                      >
                        <option v-for="bracket in plantAgeBracketLabels" :key="bracket" :value="bracket">
                          {{ bracket }}
                        </option>
                      </select>
                    </div>

                    <FormSelect
                      :model-value="plant.bearingStatus"
                      label="Bearing Status"
                      :options="plantBearingStatuses"
                      placeholder="Select status"
                      @update:model-value="plant.bearingStatus = ($event as 'Bearing' | 'Non-bearing' | 'N/A') || 'Bearing'"
                    />
                  </div>

                  <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-start">
                    <FormInput
                      v-model="plant.quantity"
                      label="Quantity"
                      type="number"
                      min="1"
                      step="1"
                      placeholder="e.g. 50"
                      :error="plant.quantity !== '' && (Number(plant.quantity) < 1 || !Number.isInteger(Number(plant.quantity))) ? 'Quantity must be a whole number of at least 1.' : undefined"
                    />
                  </div>
                </div>

                <div class="p-3 rounded-lg bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 text-xs text-emerald-900 dark:text-emerald-200 flex flex-wrap items-center justify-between gap-2">
                  <span>
                    <strong>Optional Supporting Document:</strong> If you have an <em>Agricultural / Crop Certification (MAO / PCA / DENR)</em>, an optional upload slot has been enabled on Step 4.
                  </span>
                  <button
                    type="button"
                    class="font-semibold underline whitespace-nowrap"
                    @click="openDocumentDrawer('Agricultural / Crop Certification')"
                  >
                    Upload Crop Certification →
                  </button>
                </div>
              </div>
            </section>

            <!-- Location & Boundaries -->
            <section class="p-5 sm:px-7 space-y-4">
              <h3 class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                Property Location (Magarao, Camarines Sur)
              </h3>
              <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <FormSelect
                  v-model="formData.barangay"
                  label="Barangay"
                  :options="magaraoBarangays"
                  required
                />
                <FormInput
                  v-model="formData.street"
                  label="Street Address"
                  placeholder="e.g. Rizal Street"
                  hint="Provide Street or Sitio/Purok."
                />
                <FormInput
                  v-model="formData.sitioPurok"
                  label="Sitio / Purok / Zone"
                  placeholder="e.g. Zone 3 / Sitio Riverside"
                />
              </div>

              <div class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-3">
                <p class="text-xs font-bold uppercase tracking-wider text-primary-800 dark:text-primary-400">
                  Adjoining Boundaries (North, South, East, West) <span class="text-red-600">*</span>
                </p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <FormInput v-model="formData.northBoundary" label="North Boundary" placeholder="e.g. Municipal Road / Lot 10" required />
                  <FormInput v-model="formData.southBoundary" label="South Boundary" placeholder="e.g. Creek / Lot 14" required />
                  <FormInput v-model="formData.eastBoundary" label="East Boundary" placeholder="e.g. Provincial Highway" required />
                  <FormInput v-model="formData.westBoundary" label="West Boundary" placeholder="e.g. Lot 11 (Neighbor Name)" required />
                </div>
              </div>
            </section>
          </div>

          <!-- STEP 4: Supporting Documents -->
          <div
            v-if="currentStep === 3"
            class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm divide-y divide-gray-200 dark:divide-gray-700"
          >
            <div class="px-5 sm:px-7 py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div>
                <h2 class="text-base sm:text-lg font-bold text-primary-900 dark:text-white">
                  4. Upload Supporting Documents
                </h2>
                <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                  Upload clear photos or PDF scans (max 10 MB each). Only documents matching your selected declaration type are shown.
                </p>
              </div>
              <button
                type="button"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold text-white bg-primary-800 hover:bg-primary-900 shadow-sm transition self-start sm:self-center whitespace-nowrap"
                @click="openDocumentDrawer()"
              >
                <FolderOpenIcon class="w-4 h-4" />
                <span>Open Document Uploader</span>
              </button>
            </div>

            <section class="p-5 sm:px-7 space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div
                  v-for="doc in docSummary.visibleDocs"
                  :key="doc.type"
                  class="p-3.5 rounded-xl border flex flex-col justify-between gap-2.5"
                  :class="
                    doc.uploadStatus === 'Rejected'
                      ? 'border-red-300 dark:border-red-800 bg-red-50/40 dark:bg-red-950/20'
                      : doc.uploadStatus === 'Uploaded' || doc.uploadStatus === 'Verified'
                        ? 'border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/20 dark:bg-emerald-950/10'
                        : 'border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/40'
                  "
                >
                  <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                      <div class="flex items-center gap-1.5 flex-wrap">
                        <p class="text-sm font-semibold text-gray-900 dark:text-white">
                          {{ getDocumentDisplayMeta(doc.type, formData.titleType).displayName }}
                        </p>
                        <span
                          class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase"
                          :class="
                            requiredDocsForCurrent.includes(doc.type)
                              ? 'bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-200'
                              : 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200'
                          "
                        >
                          {{ requiredDocsForCurrent.includes(doc.type) ? 'Required' : 'Conditional' }}
                        </span>
                      </div>
                      <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                        {{ getDocumentDisplayMeta(doc.type, formData.titleType).shortDescription }}
                      </p>
                      <p v-if="doc.fileName" class="text-xs font-medium text-gray-800 dark:text-gray-200 truncate mt-1">
                        {{ doc.fileName }} ({{ formatFileSize(doc.fileSize) }})
                      </p>
                    </div>
                    <StatusBadge
                      :status="doc.uploadStatus"
                      :label="formatDocumentStatusLabel(doc.uploadStatus, { applicationStatus: editingStatus })"
                    />
                  </div>

                  <p
                    v-if="doc.uploadStatus === 'Rejected' && doc.rejectionRemarks"
                    class="text-xs text-red-800 dark:text-red-200 bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 rounded-lg px-2.5 py-1.5"
                  >
                    <strong>Correction needed:</strong> {{ doc.rejectionRemarks }}
                  </p>

                  <div class="flex items-center justify-end gap-2">
                    <button
                      v-if="isDocumentViewable(doc)"
                      type="button"
                      class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold text-primary-800 dark:text-primary-300 hover:bg-primary-50"
                      @click="quickPreviewDoc = { ...doc, previewUrl: undefined }"
                    >
                      <EyeIcon class="w-3.5 h-3.5" />
                      <span>Preview</span>
                    </button>
                    <button
                      type="button"
                      class="px-3 py-1 rounded-lg text-xs font-semibold transition"
                      :class="
                        doc.uploadStatus === 'Rejected'
                          ? 'bg-red-600 hover:bg-red-700 text-white'
                          : doc.fileName
                            ? 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-100 hover:bg-gray-200'
                            : 'bg-primary-800 hover:bg-primary-900 text-white'
                      "
                      @click="openDocumentDrawer(doc.type)"
                    >
                      {{ doc.uploadStatus === 'Rejected' ? 'Replace Flagged File' : doc.fileName ? 'Replace / Manage' : 'Upload File' }}
                    </button>
                  </div>
                </div>
              </div>
            </section>
          </div>

          <!-- STEP 5: Review, Attestation & Submit -->
          <div
            v-if="currentStep === 4"
            class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm divide-y divide-gray-200 dark:divide-gray-700"
          >
            <div class="px-5 sm:px-7 py-4">
              <h2 class="text-base sm:text-lg font-bold text-primary-900 dark:text-white">
                5. Review &amp; Submit Declaration
              </h2>
              <p class="text-xs sm:text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                Double-check all information and uploaded documents before submitting to the Municipal Assessor's Office.
              </p>
            </div>

            <section class="p-5 sm:px-7 space-y-4">
              <!-- Missing Blockers -->
              <div
                v-if="submissionBlockers.length > 0"
                role="alert"
                class="p-4 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 space-y-2"
              >
                <p class="text-xs font-bold uppercase tracking-wide text-red-800 dark:text-red-300">
                  Please Complete These Required Items Before Submitting
                </p>
                <ul class="space-y-1.5 text-xs text-red-900 dark:text-red-200">
                  <li v-for="(b, idx) in submissionBlockers" :key="idx" class="flex items-center justify-between gap-2">
                    <span>• {{ b.message }}</span>
                    <button
                      type="button"
                      class="px-2.5 py-1 rounded text-[11px] font-semibold bg-white dark:bg-gray-800 text-red-700 dark:text-red-300 border border-red-300 dark:border-red-700"
                      @click="resolveBlocker(b)"
                    >
                      {{ b.actionLabel }}
                    </button>
                  </li>
                </ul>
              </div>

              <!-- Summary Grid -->
              <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 space-y-1.5">
                  <div class="flex items-center justify-between pb-1.5 border-b border-gray-100 dark:border-gray-700">
                    <span class="font-bold text-sm text-primary-900 dark:text-white">Declaration &amp; Owner</span>
                    <button type="button" class="font-semibold text-primary-800 dark:text-primary-400 hover:underline" @click="currentStep = 0">Edit</button>
                  </div>
                  <p><span class="text-gray-500">Type:</span> <strong>{{ formData.titleType }}</strong> · {{ formData.propertyKind }}</p>
                  <p><span class="text-gray-500">Owner:</span> {{ ownerDisplayName }}</p>
                  <p><span class="text-gray-500">Filing Mode:</span> {{ formData.isOwnerDeclarant ? 'Owner Filing Personally' : `${formData.declarantCapacity}: ${formData.declarantName}` }}</p>
                </div>

                <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 space-y-1.5">
                  <div class="flex items-center justify-between pb-1.5 border-b border-gray-100 dark:border-gray-700">
                    <span class="font-bold text-sm text-primary-900 dark:text-white">Property &amp; Location</span>
                    <button type="button" class="font-semibold text-primary-800 dark:text-primary-400 hover:underline" @click="currentStep = 2">Edit</button>
                  </div>
                  <p v-if="formData.titleType !== 'Untitled'"><span class="text-gray-500">Title No.:</span> {{ formData.titleNumber || '—' }}</p>
                  <p><span class="text-gray-500">Classification &amp; Area:</span> {{ formData.landClassification || '—' }} · {{ formatAreaDisplay(formData.totalArea, formData.areaUnit) || '—' }}</p>
                  <p><span class="text-gray-500">Location:</span> {{ [formData.street, formData.sitioPurok, formData.barangay ? `Brgy. ${formData.barangay}` : '', 'Magarao'].filter(Boolean).join(', ') }}</p>
                  <p><span class="text-gray-500">Boundaries:</span> N: {{ formData.northBoundary || '—' }} · S: {{ formData.southBoundary || '—' }} · E: {{ formData.eastBoundary || '—' }} · W: {{ formData.westBoundary || '—' }}</p>
                  <p v-if="formData.propertyKind === 'Land with Improvements'" class="pt-1 border-t border-gray-100 dark:border-gray-700 text-primary-800 dark:text-primary-300">
                    <strong>Building:</strong>
                    {{ formData.buildingType || 'Unspecified structural type' }}
                    <template v-if="formData.buildingClassification"> · {{ formData.buildingClassification }}</template>
                    <template v-if="formData.buildingActualUse"> ({{ formData.buildingActualUse }})</template>
                    <template v-if="formData.buildingArea"> · {{ formData.buildingArea }} sq.m</template>
                    <template v-if="formData.floors"> · {{ formData.floors }} storey{{ Number(formData.floors) === 1 ? '' : 's' }}</template>
                    <template v-if="formData.yearBuilt"> · Built {{ formData.yearBuilt }} ({{ buildingAgeHint }})</template>
                  </p>
                  <p v-if="formData.plantsTrees.length > 0" class="pt-1 border-t border-gray-100 dark:border-gray-700 text-emerald-800 dark:text-emerald-300">
                    <strong>Plants / Trees:</strong>
                    {{ formData.plantsTrees.map((p) => `${plantTreeDisplayName(p)} (${p.ageBracket}, ${p.bearingStatus}) × ${p.quantity}`).join('; ') }}
                  </p>
                </div>
              </div>

              <!-- Documents Review List -->
              <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 space-y-2">
                <div class="flex items-center justify-between pb-1.5 border-b border-gray-100 dark:border-gray-700">
                  <span class="font-bold text-sm text-primary-900 dark:text-white">
                    Supporting Documents ({{ docSummary.requiredSatisfied }}/{{ docSummary.totalRequired }} Required Uploaded)
                  </span>
                  <button type="button" class="text-xs font-semibold text-primary-800 dark:text-primary-400 hover:underline" @click="openDocumentDrawer()">
                    Manage Documents
                  </button>
                </div>
                <div class="divide-y divide-gray-100 dark:divide-gray-700/70">
                  <div
                    v-for="doc in docSummary.visibleDocs"
                    :key="doc.type"
                    class="py-2 flex items-center justify-between gap-2 text-xs"
                  >
                    <div class="min-w-0">
                      <span class="font-semibold text-gray-900 dark:text-white">
                        {{ getDocumentDisplayMeta(doc.type, formData.titleType).displayName }}
                      </span>
                      <span v-if="doc.fileName" class="block text-gray-500 dark:text-gray-400 truncate">{{ doc.fileName }}</span>
                    </div>
                    <StatusBadge
                      :status="doc.uploadStatus"
                      :label="formatDocumentStatusLabel(doc.uploadStatus, { applicationStatus: editingStatus })"
                    />
                  </div>
                </div>
              </div>

              <!-- Correction Note when Resubmitting a Returned Application -->
              <div v-if="editingStatus === 'Returned'" class="space-y-1.5">
                <label for="taxpayer-correction-note" class="block text-sm font-semibold text-gray-900 dark:text-gray-100">
                  Summary of Corrections / Replacements Made <span class="text-red-600">*</span>
                </label>
                <textarea
                  id="taxpayer-correction-note"
                  v-model="correctionNotes"
                  rows="3"
                  placeholder="Briefly describe the updated details or clearer documents you uploaded..."
                  class="w-full px-3.5 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                />
              </div>

              <!-- Mandatory Accuracy Attestation -->
              <label
                class="flex items-start gap-3 p-4 rounded-xl border cursor-pointer transition text-xs sm:text-sm"
                :class="
                  attested
                    ? 'bg-emerald-50/70 dark:bg-emerald-950/30 border-emerald-300 dark:border-emerald-700 text-emerald-950 dark:text-emerald-100'
                    : 'bg-gray-50 dark:bg-gray-900/50 border-gray-200 dark:border-gray-700 text-gray-800 dark:text-gray-200'
                "
              >
                <input
                  v-model="attested"
                  type="checkbox"
                  class="mt-1 w-4 h-4 rounded border-gray-400 text-primary-700 focus:ring-primary-500"
                />
                <span>
                  I hereby certify that all property details and uploaded supporting documents in this declaration are true, complete, and accurate to the best of my knowledge, and understand that all records are subject to verification by the Municipal Assessor's Office of Magarao.
                  <span class="text-red-600 font-bold">*</span>
                </span>
              </label>
            </section>
          </div>

          <!-- Sticky Bottom Action Bar -->
          <div class="sticky bottom-3 z-20 bg-white/95 dark:bg-gray-800/95 backdrop-blur-sm rounded-xl border border-gray-200 dark:border-gray-700 shadow-lg px-4 py-3.5 sm:px-5 flex flex-wrap items-center justify-between gap-3">
            <button
              type="button"
              :disabled="currentStep === 0 || busy"
              class="inline-flex items-center gap-1.5 px-4 py-2 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 text-sm font-medium rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-40"
              @click="previousStep"
            >
              <ArrowLeftIcon class="w-4 h-4" />
              <span>Previous</span>
            </button>

            <div class="flex flex-wrap items-center gap-2">
              <button
                type="button"
                :disabled="busy"
                class="px-3.5 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 disabled:opacity-50 rounded-lg"
                @click="saveDraft(false)"
              >
                {{ savingDraft ? 'Saving...' : 'Save Draft' }}
              </button>
              <button
                type="button"
                :disabled="busy"
                class="px-3.5 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50 rounded-lg"
                @click="saveDraft(true)"
              >
                Save &amp; Exit
              </button>
              <button
                v-if="currentStep < steps.length - 1"
                type="submit"
                :disabled="busy"
                class="inline-flex items-center gap-1.5 px-5 py-2 bg-primary-800 hover:bg-primary-900 disabled:opacity-50 text-white text-sm font-semibold rounded-lg shadow-sm"
              >
                <span>{{ advancingStep ? 'Saving...' : 'Next' }}</span>
                <ArrowRightIcon v-if="!advancingStep" class="w-4 h-4" />
              </button>
              <button
                v-else
                type="button"
                :disabled="busy || submissionBlockers.length > 0 || !attested"
                class="inline-flex items-center gap-1.5 px-5 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-semibold rounded-lg shadow-sm"
                @click="submitOnlineDeclaration"
              >
                <CheckCircleIcon class="w-4 h-4" />
                <span>{{ submitting ? 'Submitting...' : editingStatus === 'Returned' ? 'Resubmit Declaration' : 'Submit Declaration' }}</span>
              </button>
            </div>
          </div>
        </form>
      </template>

      <!-- Shared Side-Window Document Management Drawer wired to Taxpayer Portal API -->
      <DocumentManagementDrawer
        v-model="documents"
        :open="documentDrawerOpen"
        :application-id="editingId || undefined"
        :reference-number="editingRef"
        :application-status="editingStatus || 'Draft'"
        :title-type="formData.titleType"
        :property-kind="formData.propertyKind"
        :has-plants-trees="formData.plantsTrees.length > 0"
        :tax-exempt="formData.taxExempt"
        :is-owner-declarant="formData.isOwnerDeclarant"
        :checklist-version="2"
        :initial-focus-type="drawerFocusDocType"
        :on-ensure-draft="ensureDraftForDrawer"
        :upload-handler="uploadMyDeclarationDocumentApi"
        :meta-handler="updateMyDeclarationDocumentMetaApi"
        :remove-handler="removeMyDeclarationDocumentApi"
        @close="documentDrawerOpen = false"
      />

      <DocumentPreviewModal
        :open="!!quickPreviewDoc"
        :document="quickPreviewDoc"
        @close="quickPreviewDoc = null"
      />
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  ArrowLeftIcon,
  ArrowRightIcon,
  CheckCircleIcon,
  ExclamationTriangleIcon,
  EyeIcon,
  FolderOpenIcon,
} from '@heroicons/vue/24/outline'
import FormInput from '@/components/forms/FormInput.vue'
import FormSelect from '@/components/forms/FormSelect.vue'
import StatusBadge from '@/components/common/StatusBadge.vue'
import DocumentSummaryBar from '@/components/registration/DocumentSummaryBar.vue'
import DocumentManagementDrawer from '@/components/registration/DocumentManagementDrawer.vue'
import DocumentPreviewModal from '@/components/review/DocumentPreviewModal.vue'
import { useAuthStore } from '@/stores/auth'
import type { PlantTreeDeclaration, PropertyApplication, PropertyDocument } from '@/stores/property'
import {
  createMyDeclarationDraftApi,
  fetchMyDeclarationApi,
  fetchMyDeclarationsApi,
  removeMyDeclarationDocumentApi,
  resubmitMyDeclarationApi,
  submitMyDeclarationApi,
  updateMyDeclarationApi,
  updateMyDeclarationDocumentMetaApi,
  uploadMyDeclarationDocumentApi,
  type TaxpayerProfileInfo,
} from '@/services/taxpayerDeclarationsApi'
import {
  DECLARANT_CAPACITIES,
  TITLE_TYPES,
  formatAreaDisplay,
  formatDocumentStatusLabel,
  getDocumentDisplayMeta,
  isNonIndividualOwnerType,
  isValidPhilippineContact,
  requiredDocumentTypesFor,
  toAreaSqm,
  todayIsoDate,
} from '@/constants/documents'
import {
  computeDocumentSummary,
  createEmptyDocuments,
  formatFileSize,
  isDocumentViewable,
  missingRequiredDocuments,
  rejectedDocumentsList,
} from '@/utils/documents'
import {
  actualUseOptions,
  buildingStructuralTypes,
  landClassifications,
  magaraoBarangays,
  plantAgeBracketLabels,
  plantBearingStatuses,
  plantSpeciesOptions,
} from '@/constants/assessment'
import { parseApiError } from '@/services/apiError'
import { useToast } from '@/composables/useToast'

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const toast = useToast()

const loadingEdit = ref(false)
const savingDraft = ref(false)
const advancingStep = ref(false)
const submitting = ref(false)
const editingId = ref<string | null>(null)
const editingRef = ref('')
const editingStatus = ref<PropertyApplication['status'] | null>(null)
const editingRemarks = ref('')
const lockedApplication = ref<PropertyApplication | null>(null)
const submittedApplication = ref<PropertyApplication | null>(null)
const taxpayerProfile = ref<TaxpayerProfileInfo | null>(null)
const stepError = ref('')
const correctionNotes = ref('')
const attested = ref(false)

const currentStep = ref(0)
const maxReachedStep = ref(0)
const documentDrawerOpen = ref(false)
const drawerFocusDocType = ref<string | null>(null)
const quickPreviewDoc = ref<PropertyDocument | null>(null)
const documents = ref<PropertyDocument[]>(createEmptyDocuments())

const busy = computed(() => savingDraft.value || advancingStep.value || submitting.value)
const todayIso = todayIsoDate()
const currentYear = new Date().getFullYear()
const nonOwnerCapacities = DECLARANT_CAPACITIES.filter((c) => c !== 'Owner')

const steps = [
  { key: 'type', title: 'Select Declaration Type', shortTitle: 'Declaration Type', subtitle: 'Land & building' },
  { key: 'applicant', title: 'Applicant & Declarant', shortTitle: 'Applicant', subtitle: 'Owner / representative' },
  { key: 'property', title: 'Property & Location', shortTitle: 'Property Details', subtitle: 'Area, barangay, bounds' },
  { key: 'documents', title: 'Supporting Documents', shortTitle: 'Documents', subtitle: 'Upload requirements' },
  { key: 'review', title: 'Review & Submit', shortTitle: 'Review & Submit', subtitle: 'Confirm & submit' },
] as const

const titleTypeOptions = [
  {
    value: 'TCT',
    label: 'Titled Land (TCT)',
    description: 'Transfer Certificate of Title issued after a transfer, sale, or subdivision.',
    example: 'Example: TCT-080-2023001234',
  },
  {
    value: 'OCT',
    label: 'Titled Land (OCT)',
    description: 'Original Certificate of Title issued as the first registered title for the parcel.',
    example: 'Example: OCT-080-2021000456',
  },
  {
    value: 'Untitled',
    label: 'Untitled Land',
    description: 'Parcel without a TCT or OCT, declared through Affidavit of Ownership & Survey Plan.',
    example: 'Example: Ancestral / possessed lot',
  },
] as const

const formData = ref({
  titleType: 'TCT',
  propertyKind: 'Land',
  isOwnerDeclarant: true,
  declarantCapacity: 'Authorized Representative',
  declarantName: '',
  declarantAddress: '',
  declarantContact: '',
  titleNumber: '',
  titleDate: '',
  surveyNumber: '',
  cadastralLotNo: '',
  blockNo: '',
  landClassification: '',
  actualUse: '',
  totalArea: '',
  areaUnit: 'sq.m',
  taxExempt: false,
  exemptionNotes: '',
  street: '',
  sitioPurok: '',
  barangay: '',
  northBoundary: '',
  southBoundary: '',
  eastBoundary: '',
  westBoundary: '',
  buildingClassification: '',
  buildingActualUse: '',
  buildingType: '',
  floors: '',
  buildingArea: '',
  yearBuilt: '',
  plantsTrees: [] as PlantTreeDeclaration[],
})

const isNonIndividualOwner = computed(() =>
  isNonIndividualOwnerType(taxpayerProfile.value?.ownerType),
)

const ownerDisplayName = computed(
  () =>
    taxpayerProfile.value?.displayName ||
    [taxpayerProfile.value?.firstName, taxpayerProfile.value?.lastName].filter(Boolean).join(' ') ||
    authStore.currentUser?.fullName ||
    'Verified Taxpayer',
)

const declarantContactValid = computed(() => isValidPhilippineContact(formData.value.declarantContact))

const areaSqmHint = computed(() => {
  if (formData.value.areaUnit !== 'hectares') return 'Size of the land parcel in square meters (sq.m).'
  const sqm = toAreaSqm(formData.value.totalArea, 'hectares')
  return sqm > 0
    ? `Equivalent: ${sqm.toLocaleString('en-PH', { maximumFractionDigits: 2 })} sq.m`
    : '1 hectare = 10,000 sq.m (up to 4 decimals).'
})

const buildingClassificationOptions = computed(() => {
  const current = formData.value.buildingClassification
  return current && !landClassifications.includes(current)
    ? [...landClassifications, current]
    : landClassifications
})

const buildingActualUseOptions = computed(() => {
  const current = formData.value.buildingActualUse
  return current && !actualUseOptions.includes(current)
    ? [...actualUseOptions, current]
    : actualUseOptions
})

const buildingStructuralTypeOptions = computed(() => {
  const current = formData.value.buildingType
  return current && !buildingStructuralTypes.includes(current)
    ? [...buildingStructuralTypes, current]
    : buildingStructuralTypes
})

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

const yearBuiltError = computed(() => {
  if (formData.value.yearBuilt === '') return undefined
  const yr = Number(formData.value.yearBuilt)
  if (!Number.isInteger(yr) || yr < 1800 || yr > currentYear) {
    return `Year Built must be a valid year between 1800 and ${currentYear}.`
  }
  return undefined
})

const buildingAgeYears = computed(() => {
  const yr = Number(formData.value.yearBuilt)
  if (!yr || !Number.isInteger(yr) || yr < 1800 || yr > currentYear) return 0
  return Math.max(0, currentYear - yr)
})

const buildingAgeHint = computed(
  () => `Age: ${buildingAgeYears.value} year${buildingAgeYears.value === 1 ? '' : 's'}`,
)

const plantSpeciesSelectOptions = [...plantSpeciesOptions, 'Other']

const addPlantTreeItem = () => {
  formData.value.plantsTrees.push({
    plantKind: 'Coconut',
    customPlantKind: '',
    ageBracket: '10-20 years',
    bearingStatus: 'Bearing',
    quantity: 50,
  })
}

const removePlantTreeItem = (index: number) => {
  formData.value.plantsTrees.splice(index, 1)
}

const onPlantKindSelected = (plant: PlantTreeDeclaration, value: string) => {
  plant.plantKind = value
  if (value !== 'Other') {
    plant.customPlantKind = ''
  }
}

const plantTreeDisplayName = (plant: PlantTreeDeclaration) =>
  plant.plantKind === 'Other'
    ? (plant.customPlantKind || '').trim() || 'Other'
    : plant.plantKind || 'Plant'

const requiredDocsForCurrent = computed(() =>
  requiredDocumentTypesFor(
    formData.value.titleType,
    formData.value.taxExempt,
    formData.value.isOwnerDeclarant,
    2,
    formData.value.propertyKind,
  ),
)

const docSummary = computed(() =>
  computeDocumentSummary(documents.value, {
    titleType: formData.value.titleType,
    propertyKind: formData.value.propertyKind,
    hasPlantsTrees: formData.value.plantsTrees.length > 0,
    taxExempt: formData.value.taxExempt,
    isOwnerDeclarant: formData.value.isOwnerDeclarant,
    checklistVersion: 2,
  }),
)

const missingRequiredDocs = computed(() =>
  missingRequiredDocuments(
    documents.value,
    formData.value.titleType,
    formData.value.taxExempt,
    formData.value.isOwnerDeclarant,
    2,
    formData.value.propertyKind,
  ),
)

const rejectedDocs = computed(() => rejectedDocumentsList(documents.value))

watch(
  () => formData.value.titleType,
  (t) => {
    if (t === 'Untitled') {
      formData.value.titleNumber = ''
      formData.value.titleDate = ''
    }
  },
)

watch(
  () => formData.value.propertyKind,
  (k) => {
    if (k === 'Land') {
      formData.value.buildingClassification = ''
      formData.value.buildingActualUse = ''
      formData.value.buildingType = ''
      formData.value.floors = ''
      formData.value.buildingArea = ''
      formData.value.yearBuilt = ''
    } else if (k === 'Land with Improvements') {
      if (!formData.value.buildingClassification && formData.value.landClassification) {
        formData.value.buildingClassification = formData.value.landClassification
      }
      if (!formData.value.buildingActualUse) {
        if (formData.value.actualUse) {
          formData.value.buildingActualUse = formData.value.actualUse
        } else if (
          formData.value.landClassification &&
          actualUseOptions.includes(formData.value.landClassification)
        ) {
          formData.value.buildingActualUse = formData.value.landClassification
        }
      }
    }
  },
)

watch(isNonIndividualOwner, (nonInd) => {
  if (nonInd) {
    formData.value.isOwnerDeclarant = false
  }
})

const openDocumentDrawer = (focusType?: string) => {
  drawerFocusDocType.value = focusType ?? null
  documentDrawerOpen.value = true
}

const buildPayload = () => ({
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
  property: {
    titleType: formData.value.titleType,
    titleNumber: formData.value.titleType === 'Untitled' ? null : formData.value.titleNumber.trim() || null,
    titleDate: formData.value.titleType === 'Untitled' ? null : formData.value.titleDate || null,
    propertyKind: formData.value.propertyKind,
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
  },
  technical: {
    northBoundary: formData.value.northBoundary.trim() || null,
    southBoundary: formData.value.southBoundary.trim() || null,
    eastBoundary: formData.value.eastBoundary.trim() || null,
    westBoundary: formData.value.westBoundary.trim() || null,
    buildingClassification:
      formData.value.propertyKind === 'Land with Improvements'
        ? formData.value.buildingClassification.trim() || null
        : null,
    buildingActualUse:
      formData.value.propertyKind === 'Land with Improvements'
        ? formData.value.buildingActualUse.trim() || null
        : null,
    buildingType:
      formData.value.propertyKind === 'Land with Improvements'
        ? formData.value.buildingType.trim() || null
        : null,
    floors:
      formData.value.propertyKind === 'Land with Improvements' && formData.value.floors !== ''
        ? Number(formData.value.floors)
        : null,
    buildingArea:
      formData.value.propertyKind === 'Land with Improvements' && formData.value.buildingArea !== ''
        ? Number(formData.value.buildingArea)
        : null,
    yearBuilt:
      formData.value.propertyKind === 'Land with Improvements' && formData.value.yearBuilt !== ''
        ? Number(formData.value.yearBuilt)
        : null,
    plantsTrees: formData.value.plantsTrees.map((p) => ({
      plantKind: p.plantKind,
      customPlantKind: p.plantKind === 'Other' ? (p.customPlantKind || '').trim() || null : null,
      ageBracket: p.ageBracket,
      bearingStatus: p.bearingStatus,
      quantity: Number(p.quantity) || 1,
    })),
  },
})

const validateStep = (idx: number): string | null => {
  if (idx === 0 && formData.value.taxExempt && !formData.value.exemptionNotes.trim()) {
    return 'Please specify the legal basis and notes for your tax exemption claim.'
  }

  if (idx === 1 && !formData.value.isOwnerDeclarant) {
    if (!formData.value.declarantName.trim()) return 'Representative full name is required.'
    if (!formData.value.declarantContact.trim() || !declarantContactValid.value) {
      return 'Enter a valid representative contact number (7–15 digits).'
    }
    if (!formData.value.declarantAddress.trim()) return 'Representative mailing address is required.'
  }

  if (idx === 2) {
    if (formData.value.titleType !== 'Untitled' && !formData.value.titleNumber.trim()) {
      return `${formData.value.titleType} Number is required for titled land.`
    }
    if (formData.value.titleDate && formData.value.titleDate > todayIso) {
      return 'Date of Title Issuance cannot be in the future.'
    }
    if (!formData.value.landClassification) return 'Please select a Property Classification.'
    if (!formData.value.totalArea || Number(formData.value.totalArea) <= 0) {
      return 'Land Area must be greater than zero.'
    }
    if (!formData.value.barangay) return 'Please select a Barangay in Magarao.'
    if (!formData.value.street.trim() && !formData.value.sitioPurok.trim()) {
      return 'Provide either a Street Address or a Sitio / Purok.'
    }
    if (
      !formData.value.northBoundary.trim() ||
      !formData.value.southBoundary.trim() ||
      !formData.value.eastBoundary.trim() ||
      !formData.value.westBoundary.trim()
    ) {
      return 'All four adjoining boundaries (North, South, East, West) are required.'
    }
    if (formData.value.propertyKind === 'Land with Improvements') {
      if (formData.value.floors !== '' && (Number(formData.value.floors) < 1 || !Number.isInteger(Number(formData.value.floors)))) {
        return 'Number of Storeys must be a whole number of at least 1.'
      }
      if (formData.value.buildingArea !== '' && Number(formData.value.buildingArea) <= 0) {
        return 'Total Floor Area must be greater than zero.'
      }
      if (yearBuiltError.value) {
        return yearBuiltError.value
      }
    }
    for (let i = 0; i < formData.value.plantsTrees.length; i++) {
      const p = formData.value.plantsTrees[i]
      if (!p.plantKind) return `Plants / Trees #${i + 1}: Please select a species.`
      if (p.plantKind === 'Other' && !(p.customPlantKind || '').trim()) {
        return `Plants / Trees #${i + 1}: Enter the custom plant / tree name.`
      }
      const qty = Number(p.quantity)
      if (!Number.isInteger(qty) || qty < 1) {
        return `Plants / Trees #${i + 1}: Quantity must be a whole number of at least 1.`
      }
    }
  }

  return null
}

interface Blocker {
  message: string
  actionLabel: string
  step?: number
  openDocs?: boolean
  focusDocType?: string
}

const submissionBlockers = computed<Blocker[]>(() => {
  const list: Blocker[] = []
  for (let i = 0; i <= 2; i++) {
    const err = validateStep(i)
    if (err) {
      list.push({ message: err, actionLabel: `Fix Step ${i + 1}`, step: i })
    }
  }
  if (missingRequiredDocs.value.length > 0) {
    const names = missingRequiredDocs.value.map(
      (t) => getDocumentDisplayMeta(t, formData.value.titleType).displayName,
    )
    list.push({
      message: `Upload required document(s): ${names.join(', ')}`,
      actionLabel: 'Upload Docs',
      openDocs: true,
      focusDocType: missingRequiredDocs.value[0],
    })
  }
  if (rejectedDocs.value.length > 0 && !missingRequiredDocs.value.some((t) => rejectedDocs.value.some((r) => r.type === t))) {
    list.push({
      message: `Replace flagged document(s): ${rejectedDocs.value.map((d) => getDocumentDisplayMeta(d.type, formData.value.titleType).displayName).join(', ')}`,
      actionLabel: 'Replace Docs',
      openDocs: true,
      focusDocType: rejectedDocs.value[0]?.type,
    })
  }
  if (editingStatus.value === 'Returned' && correctionNotes.value.trim().length < 3) {
    list.push({
      message: 'Enter a brief summary of corrections made.',
      actionLabel: 'Add Note',
      step: 4,
    })
  }
  return list
})

const resolveBlocker = (b: Blocker) => {
  if (b.openDocs) {
    openDocumentDrawer(b.focusDocType)
    return
  }
  if (typeof b.step === 'number') {
    currentStep.value = b.step
  }
}

const syncDocumentsFromApp = (app: PropertyApplication) => {
  const empty = createEmptyDocuments()
  if (!app.documents?.length) {
    documents.value = empty
    return
  }
  documents.value = empty.map((slot) => {
    const existing = app.documents!.find((d) => d.type === slot.type)
    return existing ? { ...slot, ...existing, previewUrl: undefined } : slot
  })
}

const ensureDraft = async (): Promise<boolean> => {
  advancingStep.value = true
  try {
    const payload = buildPayload()
    if (editingId.value) {
      const updated = await updateMyDeclarationApi(editingId.value, payload)
      editingRef.value = updated.intakeRef
      editingStatus.value = updated.status
      syncDocumentsFromApp(updated)
    } else {
      const created = await createMyDeclarationDraftApi(payload)
      editingId.value = created.id
      editingRef.value = created.intakeRef
      editingStatus.value = created.status
      syncDocumentsFromApp(created)
      toast.info(`Draft ${created.intakeRef} saved for document uploads.`)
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
  const ok = await ensureDraft()
  return ok ? editingId.value : null
}

const canJumpToStep = (idx: number) => idx <= maxReachedStep.value || !!editingId.value

const jumpToStep = async (idx: number) => {
  if (!canJumpToStep(idx)) return
  stepError.value = ''
  if (idx === 3 && !editingId.value) {
    const ok = await ensureDraft()
    if (!ok) return
  }
  currentStep.value = idx
}

const handleNextStep = async () => {
  stepError.value = ''
  const err = validateStep(currentStep.value)
  if (err) {
    stepError.value = err
    return
  }
  if (currentStep.value === 2) {
    const ok = await ensureDraft()
    if (!ok) return
  }
  if (currentStep.value < steps.length - 1) {
    currentStep.value++
    if (currentStep.value > maxReachedStep.value) {
      maxReachedStep.value = currentStep.value
    }
  }
}

const previousStep = () => {
  stepError.value = ''
  if (currentStep.value > 0) currentStep.value--
}

const saveDraft = async (exitAfter: boolean) => {
  stepError.value = ''
  savingDraft.value = true
  try {
    const payload = buildPayload()
    if (editingId.value) {
      const updated = await updateMyDeclarationApi(editingId.value, payload)
      editingRef.value = updated.intakeRef
      editingStatus.value = updated.status
      toast.success(`Draft ${updated.intakeRef} saved.`)
    } else {
      const created = await createMyDeclarationDraftApi(payload)
      editingId.value = created.id
      editingRef.value = created.intakeRef
      editingStatus.value = created.status
      syncDocumentsFromApp(created)
      toast.success(`Draft ${created.intakeRef} created.`)
    }
    if (exitAfter) {
      router.push('/taxpayer/declarations')
    }
  } catch (e) {
    stepError.value = parseApiError(e).message
    toast.error(stepError.value, 'Save Failed')
  } finally {
    savingDraft.value = false
  }
}

const submitOnlineDeclaration = async () => {
  stepError.value = ''
  if (submissionBlockers.value.length > 0 || !attested.value) {
    stepError.value = 'Please complete all required fields, upload required documents, and confirm accuracy.'
    return
  }

  submitting.value = true
  try {
    const payload = buildPayload()
    if (!editingId.value) {
      const created = await createMyDeclarationDraftApi(payload)
      editingId.value = created.id
    } else {
      await updateMyDeclarationApi(editingId.value, payload)
    }

    const result =
      editingStatus.value === 'Returned'
        ? await resubmitMyDeclarationApi(editingId.value, correctionNotes.value.trim(), true)
        : await submitMyDeclarationApi(editingId.value, true)

    submittedApplication.value = result
    toast.success(`Declaration ${result.intakeRef} submitted to the Municipal Assessor's Office.`)
  } catch (e) {
    stepError.value = parseApiError(e).message
    toast.error(stepError.value, 'Submission Failed')
  } finally {
    submitting.value = false
  }
}

const hydrateFromApplication = (app: PropertyApplication) => {
  if (app.status !== 'Draft' && app.status !== 'Returned') {
    lockedApplication.value = app
    return
  }

  editingId.value = app.id
  editingRef.value = app.intakeRef
  editingStatus.value = app.status
  editingRemarks.value = app.remarks || ''
  maxReachedStep.value = steps.length - 1

  if (app.taxpayer) {
    taxpayerProfile.value = {
      id: app.taxpayer.id || app.taxpayerId || '',
      ownerType: app.taxpayer.ownerType || 'Individual',
      corporateName: app.taxpayer.corporateName,
      lastName: app.taxpayer.lastName,
      firstName: app.taxpayer.firstName,
      middleName: app.taxpayer.middleName,
      suffix: app.taxpayer.suffix,
      displayName: app.taxpayer.displayName,
      tin: app.taxpayer.tin,
      address: app.taxpayer.address,
      contact: app.taxpayer.contact,
      email: app.taxpayer.email,
    }
  }

  formData.value.isOwnerDeclarant = isNonIndividualOwnerType(taxpayerProfile.value?.ownerType)
    ? false
    : (app.isOwnerDeclarant ?? true)
  formData.value.declarantCapacity =
    app.declarantCapacity && app.declarantCapacity !== 'Owner'
      ? app.declarantCapacity
      : 'Authorized Representative'
  formData.value.declarantName = app.declarantName || ''
  formData.value.declarantAddress = app.declarantAddress || ''
  formData.value.declarantContact = app.declarantContact || ''

  if (app.property) {
    formData.value.titleType =
      app.property.titleType && (TITLE_TYPES as readonly string[]).includes(app.property.titleType)
        ? app.property.titleType
        : 'TCT'
    formData.value.titleNumber = app.property.titleNumber || ''
    formData.value.titleDate = app.property.titleDate || ''
    formData.value.propertyKind = app.property.propertyKind || 'Land'
    formData.value.landClassification = app.property.landClassification || app.propertyType || ''
    formData.value.actualUse = app.property.actualUse || ''
    formData.value.totalArea = app.property.totalArea || ''
    formData.value.areaUnit = app.property.areaUnit || 'sq.m'
    formData.value.surveyNumber = app.property.surveyNumber || ''
    formData.value.cadastralLotNo = app.property.cadastralLotNo || ''
    formData.value.blockNo = app.property.blockNo || ''
  }

  if (app.location) {
    formData.value.street = app.location.street || ''
    formData.value.sitioPurok = app.location.sitioPurok || ''
    formData.value.barangay = app.location.barangay || app.barangay || ''
  }

  if (app.technical) {
    formData.value.northBoundary = app.technical.northBoundary || ''
    formData.value.southBoundary = app.technical.southBoundary || ''
    formData.value.eastBoundary = app.technical.eastBoundary || ''
    formData.value.westBoundary = app.technical.westBoundary || ''
    formData.value.buildingClassification = app.technical.buildingClassification || ''
    formData.value.buildingActualUse = app.technical.buildingActualUse || ''
    formData.value.buildingType = normalizeStructuralTypeOption(app.technical.buildingType)
    formData.value.floors = app.technical.floors || ''
    formData.value.buildingArea = app.technical.buildingArea || ''
    formData.value.yearBuilt = app.technical.yearBuilt != null && app.technical.yearBuilt !== '' ? String(app.technical.yearBuilt) : ''
    formData.value.plantsTrees = Array.isArray(app.technical.plantsTrees)
      ? app.technical.plantsTrees.map((p) => ({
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

onMounted(async () => {
  const editId = route.query.edit as string | undefined
  const stepQuery = route.query.step as string | undefined

  loadingEdit.value = true
  try {
    if (editId) {
      const app = await fetchMyDeclarationApi(editId)
      hydrateFromApplication(app)
      if (stepQuery && !lockedApplication.value) {
        const parsed = parseInt(stepQuery, 10)
        if (!Number.isNaN(parsed) && parsed >= 0 && parsed < steps.length) {
          currentStep.value = parsed
        }
      }
    } else {
      const listRes = await fetchMyDeclarationsApi({ per_page: 1 })
      taxpayerProfile.value = listRes.taxpayer
    }
  } catch (e) {
    toast.error(parseApiError(e).message, 'Could not load declaration')
    if (editId) router.push('/taxpayer/declarations')
  } finally {
    loadingEdit.value = false
  }
})
</script>
