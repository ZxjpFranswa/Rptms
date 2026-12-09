<template>
  <div>
    <div
      v-if="!items || items.length === 0"
      class="text-center py-8 px-4 rounded-xl border border-dashed border-gray-300 dark:border-gray-600 text-gray-500 dark:text-gray-400"
    >
      <ClockIcon class="w-8 h-8 mx-auto mb-2 text-gray-400 dark:text-gray-500" />
      <p class="text-sm font-medium text-gray-700 dark:text-gray-300">No status transitions recorded yet</p>
      <p class="text-xs mt-1">
        Submission, review, return, rejection, and approval events will appear here chronologically.
      </p>
    </div>

    <ol v-else class="relative border-l-2 border-gray-200 dark:border-gray-700 ml-3 space-y-6">
      <li v-for="entry in items" :key="entry.id" class="ml-6">
        <span
          :class="[
            'absolute -left-[9px] flex h-4 w-4 items-center justify-center rounded-full ring-4 ring-white dark:ring-gray-800',
            dotColor(entry.toStatus),
          ]"
          aria-hidden="true"
        />

        <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/50 p-4 space-y-2">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2 flex-wrap">
              <StatusBadge v-if="entry.fromStatus" :status="entry.fromStatus" />
              <span v-if="entry.fromStatus" class="text-xs text-gray-400" aria-hidden="true">→</span>
              <StatusBadge :status="entry.toStatus" />
            </div>
            <time
              :datetime="entry.createdAt"
              class="text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap"
            >
              {{ formatDateTime(entry.createdAt) }}
            </time>
          </div>

          <p class="text-xs text-gray-600 dark:text-gray-400">
            By <span class="font-semibold text-gray-900 dark:text-gray-100">{{ entry.actorName || 'System' }}</span>
            <span v-if="entry.actorRole" class="text-gray-500 dark:text-gray-400"> ({{ entry.actorRole }})</span>
          </p>

          <p
            v-if="entry.remarks"
            class="text-sm text-gray-800 dark:text-gray-200 whitespace-pre-wrap pt-1 border-t border-gray-200/70 dark:border-gray-700/70"
          >
            {{ entry.remarks }}
          </p>
        </div>
      </li>
    </ol>
  </div>
</template>

<script setup lang="ts">
import { ClockIcon } from '@heroicons/vue/24/outline'
import StatusBadge from '@/components/common/StatusBadge.vue'
import type { ApplicationStatusHistoryItem } from '@/stores/property'

interface Props {
  items?: ApplicationStatusHistoryItem[]
}

defineProps<Props>()

const dotColor = (status: string) => {
  const s = (status || '').toLowerCase()
  if (s === 'active') return 'bg-emerald-600'
  if (s === 'returned') return 'bg-amber-500'
  if (s === 'rejected') return 'bg-red-600'
  if (s === 'pending_assessor_review') return 'bg-teal-600'
  if (s === 'pending_intake') return 'bg-indigo-600'
  if (s === 'under_review') return 'bg-blue-600'
  if (s === 'on_hold') return 'bg-purple-600'
  return 'bg-gray-400'
}

const formatDateTime = (iso?: string) => {
  if (!iso) return '—'
  const d = new Date(iso)
  if (isNaN(d.getTime())) return iso
  return d.toLocaleString('en-PH', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
  })
}
</script>
