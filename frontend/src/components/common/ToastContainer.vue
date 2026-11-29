<template>
  <div
    class="no-print fixed bottom-5 right-5 z-[80] flex flex-col gap-2.5 w-[calc(100vw-2.5rem)] max-w-sm pointer-events-none"
    aria-live="polite"
    aria-atomic="false"
  >
    <TransitionGroup
      enter-active-class="transition duration-200 ease-out"
      enter-from-class="translate-y-2 opacity-0"
      enter-to-class="translate-y-0 opacity-100"
      leave-active-class="transition duration-150 ease-in"
      leave-from-class="opacity-100"
      leave-to-class="opacity-0 translate-y-1"
    >
      <div
        v-for="toast in toasts"
        :key="toast.id"
        role="status"
        :class="[
          'pointer-events-auto flex items-start gap-3 px-4 py-3 rounded-xl shadow-lg border text-sm',
          variantClasses(toast.variant),
        ]"
      >
        <span class="mt-0.5 flex-shrink-0" aria-hidden="true">
          <CheckCircleIcon v-if="toast.variant === 'success'" class="w-5 h-5 text-emerald-600 dark:text-emerald-400" />
          <XCircleIcon v-else-if="toast.variant === 'error'" class="w-5 h-5 text-red-600 dark:text-red-400" />
          <ExclamationTriangleIcon v-else-if="toast.variant === 'warning'" class="w-5 h-5 text-amber-600 dark:text-amber-400" />
          <InformationCircleIcon v-else class="w-5 h-5 text-blue-600 dark:text-blue-400" />
        </span>

        <div class="flex-1 min-w-0">
          <p v-if="toast.title" class="font-semibold leading-tight mb-0.5">{{ toast.title }}</p>
          <p class="leading-snug break-words">{{ toast.message }}</p>
        </div>

        <button
          type="button"
          class="p-1 rounded-lg opacity-70 hover:opacity-100 transition flex-shrink-0"
          aria-label="Dismiss notification"
          @click="dismiss(toast.id)"
        >
          <XMarkIcon class="w-4 h-4" />
        </button>
      </div>
    </TransitionGroup>
  </div>
</template>

<script setup lang="ts">
import {
  CheckCircleIcon,
  ExclamationTriangleIcon,
  InformationCircleIcon,
  XCircleIcon,
  XMarkIcon,
} from '@heroicons/vue/24/outline'
import { useToast, type ToastVariant } from '@/composables/useToast'

const { toasts, dismiss } = useToast()

const variantClasses = (variant: ToastVariant) => {
  switch (variant) {
    case 'success':
      return 'bg-emerald-50 dark:bg-emerald-950/90 border-emerald-200 dark:border-emerald-800 text-emerald-950 dark:text-emerald-100'
    case 'error':
      return 'bg-red-50 dark:bg-red-950/90 border-red-200 dark:border-red-800 text-red-950 dark:text-red-100'
    case 'warning':
      return 'bg-amber-50 dark:bg-amber-950/90 border-amber-200 dark:border-amber-800 text-amber-950 dark:text-amber-100'
    default:
      return 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700 text-gray-900 dark:text-gray-100'
  }
}
</script>
