<template>
  <Dialog :open="open" class="relative z-[70]" @close="handleCancel">
    <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" aria-hidden="true" />
    <div class="fixed inset-0 flex items-center justify-center p-4">
      <DialogPanel
        class="w-full max-w-md rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 p-6 shadow-xl"
      >
        <DialogTitle class="text-lg font-bold text-gray-900 dark:text-white">{{ title }}</DialogTitle>
        <p class="mt-2.5 text-sm text-gray-600 dark:text-gray-300 leading-relaxed">{{ message }}</p>

        <div
          v-if="detail"
          class="mt-3 text-sm text-amber-900 dark:text-amber-200 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 rounded-lg p-3"
        >
          <p class="text-xs font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-300 mb-1">
            {{ detailLabel }}
          </p>
          <p class="whitespace-pre-wrap">{{ detail }}</p>
        </div>

        <div v-if="requireReason" class="mt-4">
          <label
            :for="reasonId"
            class="block text-sm font-semibold text-gray-900 dark:text-gray-100 mb-1.5"
          >
            {{ reasonLabel }} <span class="text-red-600 dark:text-red-400">*</span>
          </label>
          <textarea
            :id="reasonId"
            v-model="reasonText"
            rows="3"
            :disabled="loading"
            :placeholder="reasonPlaceholder"
            class="w-full px-3.5 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500 resize-y"
          />
          <p v-if="reasonError" role="alert" class="text-xs text-red-600 dark:text-red-400 mt-1">
            {{ reasonError }}
          </p>
        </div>

        <div class="mt-6 flex gap-3 justify-end">
          <button
            type="button"
            :disabled="loading"
            class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50 transition"
            @click="handleCancel"
          >
            Cancel
          </button>
          <button
            type="button"
            :disabled="loading || (requireReason && reasonText.trim().length < 3)"
            :class="[
              'inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white rounded-lg disabled:opacity-50 disabled:cursor-not-allowed transition',
              confirmButtonClass,
            ]"
            @click="handleConfirm"
          >
            <svg
              v-if="loading"
              class="animate-spin h-4 w-4 text-white"
              fill="none"
              viewBox="0 0 24 24"
              aria-hidden="true"
            >
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
            </svg>
            <span>{{ loading ? 'Processing...' : confirmLabel }}</span>
          </button>
        </div>
      </DialogPanel>
    </div>
  </Dialog>
</template>

<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue'
import { Dialog, DialogPanel, DialogTitle } from '@headlessui/vue'

interface Props {
  open: boolean
  title: string
  message: string
  detail?: string
  detailLabel?: string
  confirmLabel?: string
  confirmVariant?: 'primary' | 'warning' | 'danger'
  loading?: boolean
  requireReason?: boolean
  reasonLabel?: string
  reasonPlaceholder?: string
}

const props = withDefaults(defineProps<Props>(), {
  detailLabel: 'Previous Remarks',
  confirmLabel: 'Confirm',
  confirmVariant: 'primary',
  loading: false,
  requireReason: false,
  reasonLabel: 'Remarks / Reason',
  reasonPlaceholder: 'Enter clear details...',
})

const emit = defineEmits<{
  confirm: [reason: string]
  cancel: []
}>()

const reasonId = `confirm-reason-${useId()}`
const reasonText = ref('')
const reasonError = ref('')

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      reasonText.value = ''
      reasonError.value = ''
    }
  },
)

const confirmButtonClass = computed(() => {
  if (props.confirmVariant === 'danger') return 'bg-red-600 hover:bg-red-700'
  if (props.confirmVariant === 'warning') return 'bg-amber-600 hover:bg-amber-700'
  return 'bg-primary-700 hover:bg-primary-800'
})

const handleCancel = () => {
  if (props.loading) return
  emit('cancel')
}

const handleConfirm = () => {
  if (props.loading) return
  if (props.requireReason && reasonText.value.trim().length < 3) {
    reasonError.value = 'Please provide at least 3 characters.'
    return
  }
  reasonError.value = ''
  emit('confirm', reasonText.value.trim())
}
</script>
