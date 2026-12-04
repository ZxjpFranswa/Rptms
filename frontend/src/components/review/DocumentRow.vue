<template>
  <div
    class="p-4 border rounded-xl transition space-y-2.5"
    :class="
      document.uploadStatus === 'Rejected'
        ? 'border-red-300 dark:border-red-800 bg-red-50/40 dark:bg-red-950/20'
        : 'border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 hover:bg-gray-50/70 dark:hover:bg-gray-700/40'
    "
  >
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div class="flex items-start gap-3.5 min-w-0">
        <div
          :class="[
            'w-10 h-10 rounded-lg flex items-center justify-center flex-shrink-0 mt-0.5',
            iconBgClass,
          ]"
          aria-hidden="true"
        >
          <DocumentIcon class="w-5 h-5" :class="iconClass" />
        </div>
        <div class="min-w-0">
          <div class="flex items-center gap-2 flex-wrap">
            <p class="font-semibold text-gray-900 dark:text-white text-sm">{{ displayTitle }}</p>
            <span
              v-if="required"
              class="px-1.5 py-0.5 rounded text-[11px] font-semibold bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-300"
            >
              Required
            </span>
            <span
              v-else-if="isAdditionalFile"
              class="px-1.5 py-0.5 rounded text-[11px] font-medium bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200"
            >
              Additional File
            </span>
            <span
              v-else
              class="px-1.5 py-0.5 rounded text-[11px] font-medium bg-blue-50 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300"
            >
              Conditional
            </span>
            <span
              v-if="document.version && document.version > 1"
              class="px-1.5 py-0.5 rounded text-[11px] font-mono bg-blue-50 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300"
            >
              v{{ document.version }}
            </span>
            <span
              v-if="document.isCertifiedTrueCopy"
              class="px-1.5 py-0.5 rounded text-[11px] font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300"
            >
              CTC
            </span>
          </div>
          <p class="text-sm text-gray-600 dark:text-gray-300 truncate">
            {{ document.fileName || 'No file uploaded' }}
          </p>
          <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 flex flex-wrap gap-x-2">
            <span v-if="document.fileSize">{{ formatFileSize(document.fileSize) }}</span>
            <span v-if="document.uploadedAt">
              · Uploaded {{ formatDate(document.uploadedAt) }}
              <template v-if="document.uploaderName"> by {{ document.uploaderName }}</template>
            </span>
            <span v-if="document.documentRefNo">
              · Ref: {{ document.documentRefNo }}
              <template v-if="document.issuedDate"> ({{ document.issuedDate }})</template>
            </span>
            <span v-if="document.verifierName && document.verifiedAt">
              · Checked by {{ document.verifierName }}
            </span>
          </p>
        </div>
      </div>

      <div class="flex items-center gap-2 flex-shrink-0 flex-wrap justify-end">
        <button
          v-if="viewable"
          type="button"
          title="Preview document"
          aria-label="Preview document"
          class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-primary-700 dark:text-primary-300 bg-primary-50 dark:bg-primary-900/30 hover:bg-primary-100 dark:hover:bg-primary-900/50 rounded-lg transition"
          @click="$emit('view', document)"
        >
          <EyeIcon class="w-4 h-4" />
          <span>Preview</span>
        </button>

        <StatusBadge
          :status="document.uploadStatus"
          :label="formatDocumentStatusLabel(document.uploadStatus)"
        />

        <template v-if="showVerify && canReviewDocument">
          <button
            v-if="document.uploadStatus !== 'Verified'"
            type="button"
            :disabled="busy"
            class="px-3 py-1.5 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-lg transition"
            @click="$emit('verify', document, verifyNote.trim() || undefined)"
          >
            {{ busy ? '...' : 'Verify' }}
          </button>
          <button
            v-if="document.uploadStatus !== 'Verified'"
            type="button"
            class="text-[11px] text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200 underline"
            @click="showNoteInput = !showNoteInput"
          >
            {{ showNoteInput ? 'Hide note' : '+ Note' }}
          </button>
          <button
            v-if="document.uploadStatus !== 'Rejected'"
            type="button"
            :disabled="busy"
            class="px-3 py-1.5 text-xs font-semibold text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-900/40 hover:bg-red-100 dark:hover:bg-red-900/60 border border-red-200 dark:border-red-800 disabled:opacity-50 rounded-lg transition"
            @click="$emit('reject', document)"
          >
            {{
              reviewByException && document.uploadStatus === 'Verified'
                ? 'Override / Reject'
                : rejectLabel
            }}
          </button>
        </template>

        <button
          v-else-if="showFlagOnly && canReviewDocument && document.uploadStatus !== 'Rejected' && document.uploadStatus !== 'Verified'"
          type="button"
          :disabled="busy"
          class="px-3 py-1.5 text-xs font-semibold text-amber-800 dark:text-amber-200 bg-amber-50 dark:bg-amber-900/40 hover:bg-amber-100 dark:hover:bg-amber-900/60 border border-amber-300 dark:border-amber-700 disabled:opacity-50 rounded-lg transition"
          @click="$emit('reject', document)"
        >
          {{ busy ? '...' : 'Flag for Replacement' }}
        </button>
      </div>
    </div>

    <div v-if="showVerify && showNoteInput && document.uploadStatus !== 'Verified'" class="flex items-center gap-2 pt-1">
      <input
        v-model="verifyNote"
        type="text"
        placeholder="Optional verification remark (e.g., Matched with original TCT presented at counter)"
        class="flex-1 px-3 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
      />
    </div>

    <div
      v-if="document.uploadStatus === 'Rejected' && document.rejectionRemarks"
      class="px-3 py-2 rounded-lg bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 text-xs text-red-800 dark:text-red-200"
    >
      <strong>Rejection reason:</strong> {{ document.rejectionRemarks }}
    </div>

    <div
      v-if="document.uploadStatus === 'Verified' && document.reviewRemarks"
      class="px-3 py-2 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-xs text-emerald-800 dark:text-emerald-200"
    >
      <strong>Verification note:</strong> {{ document.reviewRemarks }}
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { DocumentIcon, EyeIcon } from '@heroicons/vue/24/outline'
import type { PropertyDocument } from '@/stores/property'
import { documentSlotIndex, formatDocumentStatusLabel, getDocumentDisplayMeta } from '@/constants/documents'
import { formatFileSize, isDocumentViewable } from '@/utils/documents'
import StatusBadge from '@/components/common/StatusBadge.vue'

interface Props {
  document: PropertyDocument
  titleType?: string
  buildingCount?: number
  plantsTreesCount?: number
  showVerify?: boolean
  showFlagOnly?: boolean
  reviewByException?: boolean
  rejectLabel?: string
  required?: boolean
  busy?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  titleType: '',
  buildingCount: 1,
  plantsTreesCount: 0,
  showVerify: false,
  showFlagOnly: false,
  reviewByException: false,
  rejectLabel: 'Reject',
  required: false,
  busy: false,
})

const isAdditionalFile = computed(() => documentSlotIndex(props.document.type) !== null)

const displayTitle = computed(
  () =>
    getDocumentDisplayMeta(props.document.type, props.titleType, {
      buildingCount: props.buildingCount,
      plantsTreesCount: props.plantsTreesCount,
    }).displayName,
)

defineEmits<{
  view: [doc: PropertyDocument]
  verify: [doc: PropertyDocument, reviewRemarks?: string]
  reject: [doc: PropertyDocument]
}>()

const showNoteInput = ref(false)
const verifyNote = ref('')

const viewable = computed(() => isDocumentViewable(props.document))
const canReviewDocument = computed(
  () => props.document.uploadStatus !== 'Pending' && !!props.document.fileName,
)

const iconBgClass = computed(() => {
  if (props.document.uploadStatus === 'Verified') return 'bg-emerald-100 dark:bg-emerald-900/40'
  if (props.document.uploadStatus === 'Uploaded') return 'bg-blue-100 dark:bg-blue-900/40'
  if (props.document.uploadStatus === 'Rejected') return 'bg-red-100 dark:bg-red-900/40'
  return 'bg-gray-100 dark:bg-gray-700'
})

const iconClass = computed(() => {
  if (props.document.uploadStatus === 'Verified') return 'text-emerald-700 dark:text-emerald-300'
  if (props.document.uploadStatus === 'Uploaded') return 'text-blue-700 dark:text-blue-300'
  if (props.document.uploadStatus === 'Rejected') return 'text-red-700 dark:text-red-300'
  return 'text-gray-500 dark:text-gray-400'
})

const formatDate = (iso: string) =>
  new Date(iso).toLocaleDateString('en-PH', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
</script>
