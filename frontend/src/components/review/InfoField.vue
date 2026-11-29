<template>
  <div :class="{ 'md:col-span-2': colspan }">
    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 mb-1">
      {{ label }}
    </p>
    <div class="flex items-center gap-2 flex-wrap">
      <p
        :class="[
          'text-sm sm:text-base font-semibold break-words',
          isEmpty ? 'text-gray-400 dark:text-gray-500 font-normal' : 'text-gray-900 dark:text-white',
        ]"
      >
        {{ isEmpty ? '—' : value }}
      </p>
      <span
        v-if="missing && isEmpty"
        class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200"
      >
        Missing
      </span>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'

interface Props {
  label: string
  value: string | number | null | undefined
  colspan?: boolean
  missing?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  colspan: false,
  missing: false,
})

const isEmpty = computed(() => {
  if (props.value === null || props.value === undefined) return true
  const s = String(props.value).trim()
  return s === '' || s === '—'
})
</script>
