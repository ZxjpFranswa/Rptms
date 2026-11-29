<template>
  <component
    :is="clickable ? 'button' : 'div'"
    :type="clickable ? 'button' : undefined"
    :class="[
      'w-full text-left bg-white dark:bg-gray-800 rounded-xl shadow-sm border p-5 flex items-start justify-between gap-3 transition',
      active
        ? 'border-primary-600 ring-2 ring-primary-500/20 dark:border-primary-400'
        : 'border-gray-200 dark:border-gray-700',
      clickable ? 'hover:shadow-md hover:border-primary-400 dark:hover:border-primary-500 cursor-pointer' : '',
    ]"
    @click="clickable && $emit('click')"
  >
    <div class="min-w-0">
      <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-1.5">
        {{ title }}
      </p>
      <p class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white tabular-nums">
        {{ loading ? '—' : value }}
      </p>
      <p v-if="subtitle" class="text-xs text-gray-500 dark:text-gray-400 mt-1 truncate">
        {{ subtitle }}
      </p>
    </div>
    <div
      :class="[
        'w-11 h-11 rounded-xl flex items-center justify-center flex-shrink-0',
        colorClasses,
      ]"
      aria-hidden="true"
    >
      <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path v-if="icon === 'draft'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
        <path v-else-if="icon === 'clock'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
        <path v-else-if="icon === 'alert'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4v2m0-12a9 9 0 110 18 9 9 0 010-18z" />
        <path v-else-if="icon === 'check'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
        <path v-else-if="icon === 'x'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
        <path v-else-if="icon === 'check-circle'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
        <path v-else-if="icon === 'users'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-2a6 6 0 0112 0v2zm0 0h6v-2a6 6 0 00-9-5.666" />
        <path v-else-if="icon === 'activity'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
        <path v-else-if="icon === 'home'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-3m0 0l7-4 7 4M5 9v10a1 1 0 001 1h12a1 1 0 001-1V9m-9 11l4-4m0 0l4 4m-4-4v4" />
        <path v-else-if="icon === 'log'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
      </svg>
    </div>
  </component>
</template>

<script setup lang="ts">
import { computed } from 'vue'

interface Props {
  title: string
  value: number
  icon: 'draft' | 'clock' | 'alert' | 'check' | 'x' | 'check-circle' | 'users' | 'activity' | 'home' | 'log'
  color: 'gray' | 'blue' | 'yellow' | 'green' | 'red' | 'emerald' | 'purple' | 'primary'
  subtitle?: string
  clickable?: boolean
  active?: boolean
  loading?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  clickable: false,
  active: false,
  loading: false,
})

defineEmits<{
  click: []
}>()

const colorClasses = computed(() => {
  const map: Record<string, string> = {
    gray: 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300',
    blue: 'bg-blue-100 text-blue-600 dark:bg-blue-900/40 dark:text-blue-300',
    yellow: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
    green: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
    red: 'bg-red-100 text-red-600 dark:bg-red-900/40 dark:text-red-300',
    emerald: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
    purple: 'bg-purple-100 text-purple-600 dark:bg-purple-900/40 dark:text-purple-300',
    primary: 'bg-primary-100 text-primary-700 dark:bg-primary-900/40 dark:text-primary-300',
  }
  return map[props.color]
})
</script>
