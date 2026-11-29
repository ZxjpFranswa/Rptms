<template>
  <div
    class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm px-4 py-3 flex flex-col lg:flex-row lg:items-center justify-between gap-3"
  >
    <div class="flex items-start sm:items-center gap-3 min-w-0">
      <div
        :class="[
          'w-9 h-9 rounded-lg flex items-center justify-center flex-shrink-0',
          summary.returnedCount > 0
            ? 'bg-red-50 text-red-700 dark:bg-red-900/40 dark:text-red-300'
            : allRequiredReady
              ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
              : 'bg-primary-50 text-primary-800 dark:bg-primary-900/40 dark:text-primary-300',
        ]"
      >
        <DocumentCheckIcon v-if="allRequiredReady && summary.returnedCount === 0" class="w-5 h-5" />
        <ExclamationTriangleIcon v-else-if="summary.returnedCount > 0" class="w-5 h-5" />
        <FolderOpenIcon v-else class="w-5 h-5" />
      </div>

      <div class="min-w-0 flex-1 space-y-1">
        <div class="flex items-center gap-2 flex-wrap">
          <span class="text-xs font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">
            Documents
          </span>
          <span
            v-if="allRequiredReady && summary.returnedCount === 0"
            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200"
          >
            All Required Ready
          </span>
          <span
            v-else-if="summary.returnedCount > 0"
            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-200"
          >
            Action Needed
          </span>
        </div>

        <div class="flex items-center gap-x-2.5 gap-y-1 flex-wrap text-xs sm:text-sm">
          <span class="font-semibold text-gray-900 dark:text-white">
            {{ summary.totalRequired }} Required
          </span>
          <span class="text-gray-300 dark:text-gray-600" aria-hidden="true">|</span>
          <span class="font-medium text-emerald-700 dark:text-emerald-400">
            {{ summary.uploadedTotal }} Uploaded
          </span>
          <span class="text-gray-300 dark:text-gray-600" aria-hidden="true">|</span>
          <span
            :class="
              summary.requiredPending > 0
                ? 'font-medium text-amber-700 dark:text-amber-300'
                : 'text-gray-500 dark:text-gray-400'
            "
          >
            {{ summary.requiredPending }} Pending
          </span>
          <template v-if="summary.acceptedCount > 0">
            <span class="text-gray-300 dark:text-gray-600" aria-hidden="true">|</span>
            <span class="font-medium text-emerald-700 dark:text-emerald-300">
              {{ summary.acceptedCount }} Accepted
            </span>
          </template>
          <template v-if="summary.returnedCount > 0">
            <span class="text-gray-300 dark:text-gray-600" aria-hidden="true">|</span>
            <span class="font-semibold text-red-700 dark:text-red-400">
              {{ summary.returnedCount }} Returned
            </span>
          </template>
        </div>
      </div>
    </div>

    <div class="flex items-center gap-3 flex-shrink-0 justify-between lg:justify-end">
      <div class="hidden sm:flex flex-col items-end gap-1 min-w-[112px]">
        <span class="text-[11px] font-semibold text-gray-600 dark:text-gray-300">
          {{ summary.requiredSatisfied }}/{{ summary.totalRequired }} required ({{ summary.completionPercent }}%)
        </span>
        <div class="w-28 h-1.5 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
          <div
            class="h-full rounded-full transition-all duration-300"
            :class="
              summary.returnedCount > 0
                ? 'bg-red-500'
                : allRequiredReady
                  ? 'bg-emerald-600'
                  : 'bg-primary-700'
            "
            :style="{ width: `${summary.completionPercent}%` }"
          />
        </div>
      </div>

      <button
        type="button"
        class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition focus:outline-none focus:ring-2 focus:ring-offset-1 focus:ring-primary-500"
        :class="
          summary.returnedCount > 0
            ? 'bg-red-600 hover:bg-red-700 text-white shadow-sm'
            : 'bg-primary-800 hover:bg-primary-900 text-white shadow-sm'
        "
        @click="$emit('open')"
      >
        <FolderOpenIcon class="w-4 h-4 flex-shrink-0" />
        <span>{{ summary.returnedCount > 0 ? 'Fix Returned Docs' : 'Manage Documents' }}</span>
        <span
          v-if="summary.requiredPending > 0 || summary.returnedCount > 0"
          class="inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-full text-[11px] font-bold bg-white/20 text-white"
        >
          {{ summary.returnedCount > 0 ? summary.returnedCount : summary.requiredPending }}
        </span>
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import {
  DocumentCheckIcon,
  ExclamationTriangleIcon,
  FolderOpenIcon,
} from '@heroicons/vue/24/outline'
import type { DocumentSummaryStats } from '@/utils/documents'

interface Props {
  summary: DocumentSummaryStats
}

const props = defineProps<Props>()
defineEmits<{ open: [] }>()

const allRequiredReady = computed(
  () => props.summary.totalRequired > 0 && props.summary.requiredSatisfied === props.summary.totalRequired,
)
</script>
