<template>
  <div
    class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-sm overflow-hidden flex flex-col"
  >
    <!-- Header -->
    <div
      class="px-4 py-3 border-b border-gray-200 dark:border-gray-700 bg-gray-50/80 dark:bg-gray-900/50 flex items-start justify-between gap-3 flex-wrap"
    >
      <div class="min-w-0 flex-1 space-y-0.5">
        <div class="flex items-center gap-2 flex-wrap">
          <p class="text-sm font-bold text-gray-900 dark:text-white truncate">
            {{ displayTitle || document?.type || 'Select a document to preview' }}
          </p>
          <StatusBadge
            v-if="document"
            :status="document.uploadStatus"
            :label="formatDocumentStatusLabel(document.uploadStatus)"
          />
          <span
            v-if="document?.isCertifiedTrueCopy"
            class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200"
          >
            CTC
          </span>
          <span
            v-if="document?.version && document.version > 1"
            class="px-1.5 py-0.5 rounded text-[10px] font-mono font-semibold bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-200"
          >
            v{{ document.version }}
          </span>
        </div>
        <p v-if="document?.fileName" class="text-xs text-gray-500 dark:text-gray-400 font-mono truncate">
          {{ document.fileName }}
          <template v-if="document.fileSize"> · {{ formatFileSize(document.fileSize) }}</template>
          <template v-if="document.documentRefNo"> · Ref: {{ document.documentRefNo }}</template>
          <template v-if="document.issuedDate"> ({{ document.issuedDate }})</template>
        </p>
        <p v-else class="text-xs text-gray-500 dark:text-gray-400">
          Click any uploaded document on the left to inspect it side-by-side.
        </p>
      </div>

      <div v-if="document" class="flex items-center gap-1.5 flex-wrap flex-shrink-0">
        <template v-if="showActions && canReview">
          <button
            v-if="document.uploadStatus !== 'Verified'"
            type="button"
            :disabled="busy"
            class="px-2.5 py-1.5 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 rounded-lg transition"
            @click="$emit('verify', document)"
          >
            {{ busy ? '...' : '✓ Verify' }}
          </button>
          <button
            v-if="document.uploadStatus !== 'Rejected'"
            type="button"
            :disabled="busy"
            class="px-2.5 py-1.5 text-xs font-semibold text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-950/40 hover:bg-red-100 border border-red-200 dark:border-red-800 disabled:opacity-50 rounded-lg transition"
            @click="$emit('reject', document)"
          >
            {{ reviewByException && document.uploadStatus === 'Verified' ? 'Override / Reject' : rejectLabel }}
          </button>
        </template>

        <a
          v-if="viewUrl"
          :href="viewUrl"
          :download="document.fileName"
          class="px-2.5 py-1.5 text-xs font-semibold text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700 rounded-lg transition"
        >
          Download
        </a>
        <button
          v-if="viewable"
          type="button"
          title="Open fullscreen preview"
          class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-primary-700 dark:text-primary-300 bg-primary-50 dark:bg-primary-900/30 hover:bg-primary-100 dark:hover:bg-primary-900/50 rounded-lg transition"
          @click="$emit('expand', document)"
        >
          <ArrowsPointingOutIcon class="w-3.5 h-3.5" />
          <span>Expand</span>
        </button>
      </div>
    </div>

    <!-- Rejection / Verification Note Banner -->
    <div
      v-if="document?.uploadStatus === 'Rejected' && document.rejectionRemarks"
      class="px-4 py-2 bg-red-50 dark:bg-red-950/40 border-b border-red-200 dark:border-red-800 text-xs text-red-800 dark:text-red-200"
    >
      <strong>Flagged Reason:</strong> {{ document.rejectionRemarks }}
    </div>
    <div
      v-else-if="document?.uploadStatus === 'Verified' && document.reviewRemarks"
      class="px-4 py-2 bg-emerald-50 dark:bg-emerald-950/30 border-b border-emerald-200 dark:border-emerald-800 text-xs text-emerald-800 dark:text-emerald-200"
    >
      <strong>Verification Note:</strong> {{ document.reviewRemarks }}
    </div>

    <!-- Viewport -->
    <div
      class="bg-gray-100 dark:bg-gray-900 flex items-center justify-center p-3 min-h-[420px] lg:h-[580px] overflow-auto"
    >
      <div v-if="!document" class="text-center text-gray-500 dark:text-gray-400 p-6 max-w-sm space-y-2">
        <DocumentIcon class="w-12 h-12 mx-auto text-gray-300 dark:text-gray-600" />
        <p class="text-sm font-semibold text-gray-700 dark:text-gray-300">No document selected</p>
        <p class="text-xs">Choose an uploaded document from the list on the left to review its scan inline.</p>
      </div>
      <div v-else-if="!viewable" class="text-center text-gray-500 dark:text-gray-400 p-6 max-w-sm space-y-2">
        <DocumentIcon class="w-12 h-12 mx-auto text-gray-300 dark:text-gray-600" />
        <p class="text-sm font-semibold text-gray-700 dark:text-gray-300">No file uploaded for this slot</p>
        <p class="text-xs">{{ document.type }} is currently marked {{ document.uploadStatus }}.</p>
      </div>
      <div v-else-if="loadingPreview" class="text-xs text-gray-500 dark:text-gray-400 animate-pulse">
        Loading document preview…
      </div>
      <img
        v-else-if="isImage && viewUrl"
        :src="viewUrl"
        :alt="document.fileName || document.type"
        class="max-w-full max-h-full object-contain rounded-lg shadow bg-white"
      />
      <iframe
        v-else-if="isPdf && viewUrl"
        :src="viewUrl"
        class="w-full h-full min-h-[400px] rounded-lg border border-gray-200 dark:border-gray-700 bg-white shadow"
        title="Inline document preview"
      />
      <div
        v-else
        class="text-center text-gray-500 dark:text-gray-400 p-6 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 max-w-sm space-y-2"
      >
        <DocumentIcon class="w-10 h-10 mx-auto text-gray-300 dark:text-gray-600" />
        <p class="text-sm font-semibold text-gray-900 dark:text-white">Preview unavailable</p>
        <p class="text-xs text-gray-600 dark:text-gray-400">{{ document.fileName }}</p>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { ArrowsPointingOutIcon, DocumentIcon } from '@heroicons/vue/24/outline'
import type { PropertyDocument } from '@/stores/property'
import StatusBadge from '@/components/common/StatusBadge.vue'
import { formatDocumentStatusLabel } from '@/constants/documents'
import {
  formatFileSize,
  inferMimeType,
  isDocumentViewable,
  resolveDocumentViewUrl,
} from '@/utils/documents'

interface Props {
  document: PropertyDocument | null
  displayTitle?: string
  showActions?: boolean
  reviewByException?: boolean
  rejectLabel?: string
  busy?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  displayTitle: '',
  showActions: false,
  reviewByException: false,
  rejectLabel: 'Flag / Reject',
  busy: false,
})

defineEmits<{
  expand: [doc: PropertyDocument]
  verify: [doc: PropertyDocument]
  reject: [doc: PropertyDocument]
}>()

const viewUrl = ref<string | undefined>()
const loadingPreview = ref(false)
let ownsBlobUrl = false
let lastLoadedKey = ''

const revokeOwnedBlob = () => {
  if (ownsBlobUrl && viewUrl.value?.startsWith('blob:')) {
    URL.revokeObjectURL(viewUrl.value)
  }
  ownsBlobUrl = false
}

const viewable = computed(() => (props.document ? isDocumentViewable(props.document) : false))
const canReview = computed(
  () => !!props.document && props.document.uploadStatus !== 'Pending' && !!props.document.fileName,
)

watch(
  () => {
    const d = props.document
    if (!d) return ''
    return `${d.id || ''}|${d.type}|${d.fileName || ''}|${d.version || 1}|${d.downloadUrl || ''}`
  },
  async (key) => {
    if (key === lastLoadedKey) return
    lastLoadedKey = key
    revokeOwnedBlob()
    viewUrl.value = undefined
    const doc = props.document
    if (!doc || !isDocumentViewable(doc)) return

    loadingPreview.value = true
    try {
      const hadPreset = !!doc.previewUrl
      const resolved = await resolveDocumentViewUrl({ ...doc, previewUrl: undefined })
      if (lastLoadedKey !== key) {
        if (resolved?.startsWith('blob:')) URL.revokeObjectURL(resolved)
        return
      }
      viewUrl.value = resolved
      ownsBlobUrl = !!resolved && resolved.startsWith('blob:') && !hadPreset
    } finally {
      if (lastLoadedKey === key) {
        loadingPreview.value = false
      }
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  revokeOwnedBlob()
})

const resolvedMime = computed(() =>
  props.document ? inferMimeType(props.document.fileName, props.document.mimeType) : undefined,
)
const isImage = computed(() => resolvedMime.value?.startsWith('image/'))
const isPdf = computed(() => resolvedMime.value === 'application/pdf')
</script>
