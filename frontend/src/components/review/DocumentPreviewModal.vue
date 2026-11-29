<template>
  <Dialog :open="open" class="relative z-[75]" @close="$emit('close')">
    <div class="fixed inset-0 bg-black/60 backdrop-blur-sm" aria-hidden="true" />
    <div class="fixed inset-0 flex items-center justify-center p-4">
      <DialogPanel
        class="w-full max-w-4xl max-h-[90vh] rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-2xl overflow-hidden flex flex-col"
      >
        <div class="flex items-center justify-between p-4 border-b border-gray-200 dark:border-gray-700 flex-shrink-0 gap-3">
          <div class="min-w-0">
            <DialogTitle class="text-lg font-bold text-gray-900 dark:text-white">{{ document?.type }}</DialogTitle>
            <p class="text-sm text-gray-600 dark:text-gray-400 font-mono truncate" :title="document?.fileName">
              {{ document?.fileName }}
            </p>
            <p class="text-xs text-gray-400 mt-0.5 flex items-center gap-1.5 flex-wrap">
              <span v-if="document?.fileSize">{{ formatFileSize(document.fileSize) }}</span>
              <span v-if="document?.storageFolder" class="font-mono text-[11px] text-gray-500 dark:text-gray-400">
                {{ document?.fileSize ? '· ' : '' }}Folder: {{ document.storageFolder }}/
              </span>
              <span
                v-if="document?.originalFileName && document.originalFileName !== document.fileName"
                class="text-[11px] text-gray-400"
              >
                · Original: {{ document.originalFileName }}
              </span>
            </p>
          </div>
          <div class="flex items-center gap-2 flex-shrink-0">
            <a
              v-if="viewUrl"
              :href="viewUrl"
              :download="document?.fileName"
              class="px-3 py-1.5 text-sm font-medium text-primary-700 dark:text-primary-300 border border-primary-200 dark:border-primary-800 rounded-lg hover:bg-primary-50 dark:hover:bg-primary-900/30 transition"
            >
              Download
            </a>
            <button
              type="button"
              aria-label="Close document preview"
              title="Close preview"
              class="p-2 text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition"
              @click="$emit('close')"
            >
              <XMarkIcon class="w-5 h-5" />
            </button>
          </div>
        </div>

        <div
          class="flex-1 overflow-auto p-4 bg-gray-100 dark:bg-gray-900 min-h-[280px] flex items-center justify-center"
        >
          <div v-if="loadingPreview" class="text-sm text-gray-500 dark:text-gray-400">
            Loading document preview...
          </div>
          <img
            v-else-if="isImage && viewUrl"
            :src="viewUrl"
            :alt="document?.fileName"
            class="max-w-full max-h-[75vh] object-contain rounded-lg shadow-lg bg-white"
          />
          <iframe
            v-else-if="isPdf && viewUrl"
            :src="viewUrl"
            class="w-full h-[75vh] rounded-lg border border-gray-200 dark:border-gray-700 bg-white shadow-lg"
            title="Document viewer"
          />
          <div
            v-else
            class="text-center text-gray-500 dark:text-gray-400 p-8 bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 max-w-md"
          >
            <DocumentIcon class="w-14 h-14 mx-auto text-gray-300 dark:text-gray-600 mb-3" />
            <p class="font-semibold text-gray-900 dark:text-white">File preview unavailable</p>
            <p class="text-sm mt-2 text-gray-600 dark:text-gray-400">
              {{ document?.fileName || 'No file attached to this slot.' }}
            </p>
            <p class="text-xs mt-2 text-gray-400">
              The file may be missing on storage or use an unsupported preview format.
            </p>
          </div>
        </div>
      </DialogPanel>
    </div>
  </Dialog>
</template>

<script setup lang="ts">
import { ref, computed, watch, onBeforeUnmount } from 'vue'
import { Dialog, DialogPanel, DialogTitle } from '@headlessui/vue'
import { DocumentIcon, XMarkIcon } from '@heroicons/vue/24/outline'
import type { PropertyDocument } from '@/stores/property'
import { formatFileSize, resolveDocumentViewUrl, inferMimeType } from '@/utils/documents'

interface Props {
  open: boolean
  document: PropertyDocument | null
}

const props = defineProps<Props>()
defineEmits<{ close: [] }>()

const viewUrl = ref<string | undefined>()
const loadingPreview = ref(false)
let ownsBlobUrl = false

const revokeOwnedBlob = () => {
  if (ownsBlobUrl && viewUrl.value?.startsWith('blob:')) {
    URL.revokeObjectURL(viewUrl.value)
  }
  ownsBlobUrl = false
}

watch(
  () => [props.open, props.document] as const,
  async ([open, doc]) => {
    revokeOwnedBlob()
    viewUrl.value = undefined
    if (open && doc) {
      loadingPreview.value = true
      try {
        const hadPresetPreview = !!doc.previewUrl
        const resolved = await resolveDocumentViewUrl(doc)
        viewUrl.value = resolved
        ownsBlobUrl = !!resolved && resolved.startsWith('blob:') && !hadPresetPreview
      } finally {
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
  props.document
    ? inferMimeType(props.document.fileName, props.document.mimeType)
    : undefined,
)

const isImage = computed(() => resolvedMime.value?.startsWith('image/'))
const isPdf = computed(() => resolvedMime.value === 'application/pdf')
</script>
