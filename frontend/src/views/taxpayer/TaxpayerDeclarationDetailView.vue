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
            <StatusBadge :status="declaration.status" :label="friendlyStatusLabel(declaration.status)" size="md" />
          </div>
          <h1 class="text-xl sm:text-2xl font-bold text-primary-900 dark:text-white">
            {{ declaration.property?.titleType || 'Property' }} Declaration — Brgy. {{ declaration.barangay || 'Magarao' }}
          </h1>
          <p class="text-xs text-gray-500 dark:text-gray-400">
            {{ declaration.property?.propertyKind || 'Land' }} · {{ declaration.propertyType }}
            <template v-if="declaration.propertyRecord?.pin">
              · <strong class="font-mono text-emerald-700 dark:text-emerald-400">Official PIN: {{ declaration.propertyRecord.pin }}</strong>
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
        v-if="declaration.status === 'Returned'"
        role="alert"
        class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 space-y-2 text-sm text-amber-950 dark:text-amber-200"
      >
        <p class="font-bold flex items-center gap-1.5 text-amber-900 dark:text-amber-300">
          <ExclamationTriangleIcon class="w-5 h-5" />
          Action Required: Corrections Requested by Assessor's Office
        </p>
        <p v-if="declaration.remarks" class="whitespace-pre-wrap text-xs sm:text-sm">{{ declaration.remarks }}</p>
        <p class="text-xs text-amber-800 dark:text-amber-300">
          Upload clearer replacement files below, enter a brief note describing your fix, and click <strong>Resubmit to Assessor's Office</strong>.
        </p>
      </div>

      <div
        v-else-if="declaration.status === 'Pending_Intake' || declaration.status === 'Under_Review' || declaration.status === 'On_Hold'"
        class="p-4 rounded-xl bg-blue-50 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-800 text-xs sm:text-sm text-blue-900 dark:text-blue-200"
      >
        <strong>Awaiting Office Review:</strong>
        {{
          declaration.status === 'Pending_Intake'
            ? 'Your online declaration and documents are currently queued for initial Assessment Clerk intake verification.'
            : declaration.status === 'On_Hold'
              ? `Your declaration is temporarily on hold for field/record verification.${declaration.holdReason ? ` Reason: ${declaration.holdReason}` : ''}`
              : 'Your declaration passed clerk intake and is now under Municipal Assessor review for final verification and PIN assignment.'
        }}
      </div>

      <div
        v-else-if="declaration.status === 'Active'"
        class="p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 text-xs sm:text-sm text-emerald-900 dark:text-emerald-200"
      >
        <strong>Approved &amp; Active:</strong>
        Your property declaration has been approved by the Municipal Assessor.
        <span v-if="declaration.propertyRecord?.pin"> Official PIN: <strong class="font-mono">{{ declaration.propertyRecord.pin }}</strong>.</span>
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
            Missing / Flagged: {{ missingRequired.map((t) => getDocumentDisplayMeta(t, declaration?.property?.titleType).displayName).join(', ') }}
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
            {{ submitting ? 'Submitting...' : declaration.status === 'Returned' ? 'Resubmit to Assessor’s Office' : 'Submit to Assessor’s Office' }}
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
            v-for="doc in docSummary.visibleDocs"
            :key="doc.type"
            class="p-3.5 rounded-xl border flex flex-col sm:flex-row sm:items-center justify-between gap-3"
            :class="
              doc.uploadStatus === 'Rejected'
                ? 'border-red-300 dark:border-red-800 bg-red-50/30 dark:bg-red-950/20'
                : 'border-gray-200 dark:border-gray-700'
            "
          >
            <div class="min-w-0 space-y-1">
              <div class="flex items-center gap-2 flex-wrap">
                <span class="font-semibold text-sm text-gray-900 dark:text-white">
                  {{ getDocumentDisplayMeta(doc.type, declaration.property?.titleType).displayName }}
                </span>
                <span
                  class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase"
                  :class="
                    docSummary.requiredTypes.includes(doc.type)
                      ? 'bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-200'
                      : 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200'
                  "
                >
                  {{ docSummary.requiredTypes.includes(doc.type) ? 'Required' : 'Conditional' }}
                </span>
              </div>
              <p class="text-xs text-gray-600 dark:text-gray-300 truncate">
                {{ doc.fileName || 'No file uploaded yet' }}
                <template v-if="doc.fileSize"> · {{ formatFileSize(doc.fileSize) }}</template>
                <template v-if="doc.uploadedAt"> · Uploaded {{ formatShortUploadDate(doc.uploadedAt) }}</template>
              </p>
              <p
                v-if="doc.uploadStatus === 'Rejected' && doc.rejectionRemarks"
                class="text-xs text-red-800 dark:text-red-200 font-medium"
              >
                Correction requested: {{ doc.rejectionRemarks }}
              </p>
            </div>

            <div class="flex items-center gap-2 flex-shrink-0">
              <StatusBadge
                :status="doc.uploadStatus"
                :label="formatDocumentStatusLabel(doc.uploadStatus, { applicationStatus: declaration.status })"
              />
              <button
                v-if="isDocumentViewable(doc)"
                type="button"
                class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-primary-800 dark:text-primary-300 hover:bg-primary-50 dark:hover:bg-primary-900/40 rounded-lg"
                @click="previewDoc = { ...doc, previewUrl: undefined }"
              >
                <EyeIcon class="w-4 h-4" />
                <span>Preview</span>
              </button>
              <button
                v-if="canModify && doc.uploadStatus !== 'Verified'"
                type="button"
                class="px-3 py-1 text-xs font-semibold rounded-lg"
                :class="
                  doc.uploadStatus === 'Rejected'
                    ? 'bg-red-600 hover:bg-red-700 text-white'
                    : 'bg-primary-800 hover:bg-primary-900 text-white'
                "
                @click="openDrawer(doc.type)"
              >
                {{ doc.uploadStatus === 'Rejected' ? 'Replace' : doc.fileName ? 'Update' : 'Upload' }}
              </button>
            </div>
          </div>
        </div>
      </section>

      <!-- Property & Technical Summary + Status History -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-5 space-y-3 text-xs">
          <h2 class="text-base font-bold text-primary-900 dark:text-white">Submitted Property Information</h2>
          <div class="grid grid-cols-2 gap-3">
            <InfoField label="Title Type" :value="declaration.property?.titleType" />
            <InfoField v-if="declaration.property?.titleType !== 'Untitled'" label="Title Number" :value="declaration.property?.titleNumber" />
            <InfoField label="Property Kind" :value="declaration.property?.propertyKind" />
            <InfoField label="Classification" :value="declaration.property?.landClassification || declaration.propertyType" />
            <InfoField label="Land Area" :value="formatAreaDisplay(declaration.property?.totalArea, declaration.property?.areaUnit)" />
            <InfoField label="Barangay" :value="declaration.barangay" />
            <InfoField label="Lot / Survey No." :value="[declaration.property?.cadastralLotNo, declaration.property?.surveyNumber].filter(Boolean).join(' · ')" />
            <InfoField
              label="Boundaries (N/S/E/W)"
              :value="[declaration.technical?.northBoundary, declaration.technical?.southBoundary, declaration.technical?.eastBoundary, declaration.technical?.westBoundary].filter(Boolean).join(' / ')"
              colspan
            />
          </div>

          <div
            v-if="declaration.property?.propertyKind === 'Land with Improvements'"
            class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-2.5"
          >
            <h3 class="text-xs font-bold uppercase tracking-wide text-primary-800 dark:text-primary-400">
              Building / Improvement Information
            </h3>
            <div class="grid grid-cols-2 gap-3">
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
        :has-plants-trees="(declaration.technical?.plantsTrees?.length ?? 0) > 0"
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
  formatAreaDisplay,
  formatDocumentStatusLabel,
  getDocumentDisplayMeta,
} from '@/constants/documents'
import {
  computeDocumentSummary,
  createEmptyDocuments,
  formatFileSize,
  formatShortUploadDate,
  isDocumentViewable,
  missingRequiredDocuments,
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
  () => declaration.value?.status === 'Draft' || declaration.value?.status === 'Returned',
)

const docSummary = computed(() =>
  computeDocumentSummary(localDocuments.value, {
    titleType: declaration.value?.property?.titleType,
    propertyKind: declaration.value?.property?.propertyKind ?? 'Land',
    hasPlantsTrees: (declaration.value?.technical?.plantsTrees?.length ?? 0) > 0,
    taxExempt: !!declaration.value?.taxExempt,
    isOwnerDeclarant: declaration.value?.isOwnerDeclarant ?? true,
    checklistVersion: declaration.value?.checklistVersion ?? 2,
    requiredOverride: declaration.value?.requiredDocuments,
  }),
)

const missingRequired = computed(() =>
  missingRequiredDocuments(
    localDocuments.value,
    declaration.value?.property?.titleType,
    !!declaration.value?.taxExempt,
    declaration.value?.isOwnerDeclarant ?? true,
    declaration.value?.checklistVersion ?? 2,
    declaration.value?.property?.propertyKind ?? 'Land',
  ),
)

const syncDocs = (app: PropertyApplication) => {
  const empty = createEmptyDocuments()
  localDocuments.value = empty.map((slot) => {
    const found = app.documents?.find((d) => d.type === slot.type)
    return found ? { ...slot, ...found, previewUrl: undefined } : slot
  })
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

const friendlyStatusLabel = (status: string): string => {
  switch (status) {
    case 'Pending_Intake':
      return 'Pending Clerk Intake'
    case 'Under_Review':
      return 'Under Assessor Review'
    case 'On_Hold':
      return 'On Hold (Verification)'
    case 'Returned':
      return 'Returned for Correction'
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
