<template>
  <div class="p-4 sm:p-6 max-w-4xl mx-auto space-y-6">
    <!-- Loading -->
    <div v-if="loading" class="space-y-4 animate-pulse" aria-busy="true">
      <div class="h-24 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700" />
      <div class="h-56 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700" />
    </div>

    <!-- Error -->
    <div
      v-else-if="loadError"
      role="alert"
      class="bg-white dark:bg-gray-800 rounded-xl border border-red-200 dark:border-red-800 p-6 text-center space-y-3"
    >
      <p class="font-bold text-red-700 dark:text-red-300">Unable to load verification status</p>
      <p class="text-sm text-gray-600 dark:text-gray-400">{{ loadError }}</p>
      <button
        type="button"
        class="px-4 py-2 text-sm font-semibold text-white bg-primary-700 hover:bg-primary-800 rounded-lg"
        @click="loadStatus"
      >
        Retry
      </button>
    </div>

    <template v-else>
      <!-- Status Banner -->
      <div
        :class="[
          'rounded-2xl border p-6 shadow-sm space-y-3',
          bannerClasses,
        ]"
      >
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <p class="text-xs font-bold uppercase tracking-wider opacity-80">
              Taxpayer Portal Identity Verification
            </p>
            <h2 class="text-2xl font-bold mt-1">{{ bannerTitle }}</h2>
          </div>
          <StatusBadge :status="effectiveStatus" size="md" />
        </div>
        <p class="text-sm leading-relaxed opacity-90">{{ bannerDescription }}</p>

        <div class="flex flex-wrap gap-3 pt-2">
          <router-link
            v-if="authStore.isVerifiedTaxpayer"
            to="/taxpayer/portal"
            class="px-5 py-2.5 text-sm font-semibold text-white bg-emerald-700 hover:bg-emerald-800 rounded-lg transition shadow-sm"
          >
            Enter Taxpayer Portal →
          </router-link>
          <button
            type="button"
            class="px-4 py-2 text-sm font-semibold rounded-lg border border-current/25 hover:bg-black/5 dark:hover:bg-white/10 transition"
            @click="loadStatus"
          >
            Refresh Status
          </button>
        </div>
      </div>

      <!-- Clerk Remarks Callout when Needs_Info -->
      <div
        v-if="request?.status === 'Needs_Info' && request.reviewRemarks"
        class="p-5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 space-y-2"
      >
        <p class="text-xs font-bold uppercase tracking-wide text-amber-800 dark:text-amber-300">
          Assessment Clerk Verification Note (Action Required)
        </p>
        <p class="text-sm text-amber-950 dark:text-amber-100 whitespace-pre-wrap">
          {{ request.reviewRemarks }}
        </p>
      </div>

      <!-- ID Re-Upload Card (strictly enabled only when status === Needs_Info) -->
      <div
        v-if="request?.status === 'Needs_Info'"
        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-6 space-y-4"
      >
        <div>
          <h3 class="text-lg font-bold text-gray-900 dark:text-white">Upload Replacement Government ID</h3>
          <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Upload a clearer or updated copy of your valid Government ID to return your account to the verification queue.
          </p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-end">
          <FormSelect
            v-model="resubmitDocType"
            label="Government ID Type"
            :options="VALID_GOVERNMENT_ID_TYPES"
            :disabled="uploading"
          />
          <div>
            <label class="block text-sm font-semibold text-gray-900 dark:text-gray-100 mb-1.5">
              Replacement ID File <span class="text-red-600">*</span>
            </label>
            <input
              type="file"
              accept=".pdf,.jpg,.jpeg,.png,.webp"
              :disabled="uploading"
              class="block w-full text-sm text-gray-700 dark:text-gray-200 file:mr-3 file:py-2 file:px-3.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100"
              @change="onResubmitFileChange"
            />
          </div>
        </div>

        <p v-if="uploadError" role="alert" class="text-xs font-medium text-red-600 dark:text-red-400">
          {{ uploadError }}
        </p>

        <div class="flex justify-end">
          <button
            type="button"
            :disabled="!resubmitFile || uploading"
            class="px-5 py-2.5 text-sm font-semibold text-white bg-primary-700 hover:bg-primary-800 disabled:opacity-50 rounded-lg transition"
            @click="handleResubmitId"
          >
            {{ uploading ? 'Uploading...' : 'Submit Replacement ID' }}
          </button>
        </div>
      </div>

      <!-- Submitted Registration Details & Private ID Preview -->
      <div
        v-if="request"
        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm p-6 space-y-6"
      >
        <div class="flex items-center justify-between flex-wrap gap-2 border-b border-gray-200 dark:border-gray-700 pb-4">
          <div>
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">Your Submitted Identity Details</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400">
              Submitted {{ formatDateTime(request.createdAt) }} · ID Version v{{ request.idVersion }}
            </p>
          </div>
          <button
            v-if="request.idDownloadUrl"
            type="button"
            class="px-3.5 py-2 text-xs font-semibold text-primary-700 dark:text-primary-300 bg-primary-50 dark:bg-primary-900/40 hover:bg-primary-100 rounded-lg transition"
            @click="toggleIdPreview"
          >
            {{ showIdPreview ? 'Hide Uploaded ID' : 'Preview Uploaded ID' }}
          </button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
          <InfoField label="Account Username" :value="request.username" />
          <InfoField label="Email Address" :value="request.email" />
          <InfoField label="Owner Type" :value="request.ownerType" />
          <InfoField label="Declared Name" :value="request.displayName" />
          <InfoField label="TIN" :value="request.tin" />
          <InfoField label="Contact Number" :value="request.contact" />
          <InfoField label="Mailing Address" :value="request.address" colspan />
          <InfoField label="Claimed Property Reference" :value="request.claimedReference" />
          <InfoField label="Government ID Uploaded" :value="`${request.idDocumentType} (${request.idFileName})`" />
        </div>

        <!-- Inline Secure ID Preview -->
        <div
          v-if="showIdPreview"
          class="p-4 rounded-xl bg-gray-100 dark:bg-gray-900 border border-gray-200 dark:border-gray-700 space-y-3"
        >
          <p v-if="loadingPreview" class="text-sm text-center text-gray-500 py-6">Loading ID preview...</p>
          <img
            v-else-if="previewBlobUrl && request.idMimeType?.startsWith('image/')"
            :src="previewBlobUrl"
            :alt="request.idFileName"
            class="max-h-96 mx-auto rounded-lg shadow bg-white"
          />
          <iframe
            v-else-if="previewBlobUrl && request.idMimeType === 'application/pdf'"
            :src="previewBlobUrl"
            title="Uploaded Government ID preview"
            class="w-full h-96 rounded-lg border border-gray-200 dark:border-gray-700 bg-white"
          />
          <p v-else class="text-sm text-center text-gray-500 py-4">Preview unavailable.</p>
        </div>
      </div>

      <!-- Legacy / Staff-Provisioned Verified Taxpayer Fallback -->
      <div
        v-else-if="authStore.isVerifiedTaxpayer"
        class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 text-sm text-gray-700 dark:text-gray-300"
      >
        Your account was verified and linked directly by the Office of the Municipal Assessor. You have full access to the Taxpayer Portal.
      </div>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import StatusBadge from '@/components/common/StatusBadge.vue'
import InfoField from '@/components/review/InfoField.vue'
import FormSelect from '@/components/forms/FormSelect.vue'
import { VALID_GOVERNMENT_ID_TYPES } from '@/constants/documents'
import { validateDocumentFile } from '@/utils/documents'
import {
  fetchMyVerificationStatusApi,
  fetchVerificationIdBlob,
  resubmitVerificationIdApi,
  type TaxpayerAccountRequest,
} from '@/services/taxpayerVerificationApi'
import { parseApiError } from '@/services/apiError'
import { useToast } from '@/composables/useToast'

const authStore = useAuthStore()
const toast = useToast()

const loading = ref(true)
const loadError = ref<string | null>(null)
const request = ref<TaxpayerAccountRequest | null>(null)

const resubmitDocType = ref('PhilSys National ID')
const resubmitFile = ref<File | null>(null)
const uploading = ref(false)
const uploadError = ref('')

const showIdPreview = ref(false)
const loadingPreview = ref(false)
const previewBlobUrl = ref<string | undefined>()

const revokePreview = () => {
  if (previewBlobUrl.value?.startsWith('blob:')) {
    URL.revokeObjectURL(previewBlobUrl.value)
  }
  previewBlobUrl.value = undefined
}

const effectiveStatus = computed(() => {
  if (request.value?.status) return request.value.status
  return authStore.isVerifiedTaxpayer ? 'Approved' : 'Pending'
})

const bannerClasses = computed(() => {
  switch (effectiveStatus.value) {
    case 'Approved':
      return 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-800 text-emerald-950 dark:text-emerald-100'
    case 'Needs_Info':
      return 'bg-amber-50 dark:bg-amber-950/40 border-amber-200 dark:border-amber-800 text-amber-950 dark:text-amber-100'
    case 'Rejected':
    case 'Suspended':
      return 'bg-red-50 dark:bg-red-950/40 border-red-200 dark:border-red-800 text-red-950 dark:text-red-100'
    default:
      return 'bg-blue-50 dark:bg-blue-950/40 border-blue-200 dark:border-blue-800 text-blue-950 dark:text-blue-100'
  }
})

const bannerTitle = computed(() => {
  switch (effectiveStatus.value) {
    case 'Approved':
      return 'Your Taxpayer Account Is Verified & Active'
    case 'Needs_Info':
      return 'Replacement Government ID Required'
    case 'Rejected':
      return 'Registration Not Approved'
    case 'Suspended':
      return 'Account Suspended'
    default:
      return 'Your Account Is Pending Identity Verification'
  }
})

const bannerDescription = computed(() => {
  switch (effectiveStatus.value) {
    case 'Approved':
      return 'Your identity has been verified and linked to your property owner record. You may now open the Taxpayer Portal to view dues, Statements of Account, and official receipts.'
    case 'Needs_Info':
      return 'An Assessment Clerk reviewed your submission and requested a clearer or updated Government ID. Please upload a replacement below.'
    default:
      return 'An Assessment Clerk from the Municipality of Magarao will review your uploaded Government ID and link your account to your owner record. Access to protected tax records unlocks immediately upon approval.'
  }
})

const loadStatus = async () => {
  loading.value = true
  loadError.value = null
  try {
    const res = await fetchMyVerificationStatusApi()
    authStore.updateUser(res.user)
    request.value = res.request
    if (res.request?.idDocumentType) {
      resubmitDocType.value = res.request.idDocumentType
    }
  } catch (e) {
    loadError.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
}

const toggleIdPreview = async () => {
  if (showIdPreview.value) {
    showIdPreview.value = false
    revokePreview()
    return
  }
  if (!request.value?.idDownloadUrl) return
  showIdPreview.value = true
  loadingPreview.value = true
  revokePreview()
  try {
    previewBlobUrl.value = await fetchVerificationIdBlob(request.value.idDownloadUrl)
  } catch {
    toast.error('Unable to load Government ID preview.')
  } finally {
    loadingPreview.value = false
  }
}

const onResubmitFileChange = (event: Event) => {
  uploadError.value = ''
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) {
    resubmitFile.value = null
    return
  }
  const err = validateDocumentFile(file)
  if (err) {
    uploadError.value = err
    resubmitFile.value = null
    input.value = ''
    return
  }
  resubmitFile.value = file
}

const handleResubmitId = async () => {
  if (!resubmitFile.value) return
  uploading.value = true
  uploadError.value = ''
  try {
    const res = await resubmitVerificationIdApi(resubmitFile.value, resubmitDocType.value)
    request.value = res.request
    resubmitFile.value = null
    showIdPreview.value = false
    revokePreview()
    toast.success(res.message)
  } catch (e) {
    uploadError.value = parseApiError(e).message
    toast.error(uploadError.value, 'Upload Failed')
  } finally {
    uploading.value = false
  }
}

const formatDateTime = (iso?: string | null) => {
  if (!iso) return '—'
  const d = new Date(iso)
  return isNaN(d.getTime()) ? iso : d.toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' })
}

onMounted(() => {
  void loadStatus()
})

onBeforeUnmount(() => {
  revokePreview()
})
</script>
