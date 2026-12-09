<template>
  <span
    :class="[
      'inline-flex items-center gap-1.5 rounded-full font-semibold whitespace-nowrap',
      size === 'sm' ? 'px-2.5 py-0.5 text-xs' : 'px-3.5 py-1.5 text-xs sm:text-sm',
      badgeClasses,
    ]"
  >
    <span :class="['w-1.5 h-1.5 rounded-full flex-shrink-0', dotClasses]" aria-hidden="true" />
    <span>{{ formattedLabel }}</span>
  </span>
</template>

<script setup lang="ts">
import { computed } from 'vue'

interface Props {
  status: string | undefined | null
  label?: string
  size?: 'sm' | 'md'
}

const props = withDefaults(defineProps<Props>(), {
  label: undefined,
  size: 'sm',
})

const normalized = computed(() => String(props.status || '').trim().toLowerCase())

const formattedLabel = computed(() => {
  if (props.label) return props.label
  if (!props.status) return 'Unknown'
  const raw = String(props.status).trim()
  if (raw === 'Pending_Assessor_Review') return 'Pending Assessor Review'
  if (raw === 'Pending_Intake') return 'For Clerk Encoding'
  return raw.replace(/_/g, ' ')
})

const palette = computed<{ badge: string; dot: string }>(() => {
  const s = normalized.value

  // Exact checks first so "inactive" never matches "active"
  if (
    s === 'inactive' ||
    s === 'draft' ||
    s === 'pending' ||
    s === 'unverified' ||
    s === 'none' ||
    s === 'superseded' ||
    s === 'retired'
  ) {
    return {
      badge: 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200',
      dot: 'bg-gray-500 dark:bg-gray-400',
    }
  }
  if (
    s === 'active' ||
    s === 'verified' ||
    s === 'verified_claim' ||
    s === 'complete' ||
    s === 'success' ||
    s === 'approved' ||
    s === 'taxable' ||
    s === 'confirmed'
  ) {
    return {
      badge: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200',
      dot: 'bg-emerald-600 dark:bg-emerald-400',
    }
  }
  if (s === 'pending_assessor_review' || s === 'pending assessor review') {
    return {
      badge: 'bg-teal-100 text-teal-800 dark:bg-teal-900/50 dark:text-teal-200',
      dot: 'bg-teal-600 dark:bg-teal-400',
    }
  }
  if (s === 'pending_intake' || s === 'pending intake' || s === 'for clerk encoding') {
    return {
      badge: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/50 dark:text-indigo-200',
      dot: 'bg-indigo-600 dark:bg-indigo-400',
    }
  }
  if (
    s === 'under_review' ||
    s === 'under review' ||
    s === 'uploaded' ||
    s === 'in progress' ||
    s === 'submitted' ||
    s === 'pending_review' ||
    s === 'proposed'
  ) {
    return {
      badge: 'bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-200',
      dot: 'bg-blue-600 dark:bg-blue-400',
    }
  }
  if (s === 'on_hold' || s === 'on hold') {
    return {
      badge: 'bg-purple-100 text-purple-800 dark:bg-purple-900/50 dark:text-purple-200',
      dot: 'bg-purple-600 dark:bg-purple-400',
    }
  }
  if (
    s === 'returned' ||
    s === 'incomplete' ||
    s === 'warning' ||
    s === 'needs_info' ||
    s === 'needs info' ||
    s === 'exempt'
  ) {
    return {
      badge: 'bg-amber-100 text-amber-900 dark:bg-amber-900/50 dark:text-amber-200',
      dot: 'bg-amber-600 dark:bg-amber-400',
    }
  }
  if (
    s === 'rejected' ||
    s === 'deficient' ||
    s === 'locked' ||
    s === 'failed' ||
    s === 'suspended' ||
    s === 'not_established'
  ) {
    return {
      badge: 'bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-200',
      dot: 'bg-red-600 dark:bg-red-400',
    }
  }

  return {
    badge: 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-200',
    dot: 'bg-gray-500 dark:bg-gray-400',
  }
})

const badgeClasses = computed(() => palette.value.badge)
const dotClasses = computed(() => palette.value.dot)
</script>
