<template>
  <div class="w-full min-w-[220px]" role="group" :aria-label="progressLabel">
    <div class="flex items-start">
      <div v-for="(step, index) in steps" :key="step.label" class="flex flex-1 items-start last:flex-none">
        <div class="flex min-w-0 flex-col items-center">
          <span
            :class="[
              'flex h-5 w-5 items-center justify-center rounded-full border text-[10px] font-bold',
              step.state === 'done' ? 'border-emerald-600 bg-emerald-600 text-white' : '',
              step.state === 'current' ? 'border-blue-600 bg-blue-50 text-blue-700 ring-2 ring-blue-100' : '',
              step.state === 'rejected' ? 'border-red-600 bg-red-600 text-white' : '',
              step.state === 'blocked' ? 'border-gray-300 bg-gray-100 text-gray-400' : '',
              step.state === 'upcoming' ? 'border-gray-300 bg-white text-gray-500' : '',
            ]"
          >
            {{ step.state === 'done' ? '✓' : step.state === 'rejected' ? '!' : index + 1 }}
          </span>
          <span
            :class="[
              'mt-1 max-w-[74px] text-center text-[9px] leading-tight',
              step.state === 'current' ? 'font-semibold text-blue-800' : '',
              step.state === 'rejected' ? 'font-semibold text-red-700' : '',
              step.state === 'done' ? 'text-emerald-800' : '',
              step.state === 'upcoming' || step.state === 'blocked' ? 'text-gray-500' : '',
            ]"
          >
            {{ step.label }}
          </span>
        </div>
        <span
          v-if="index < steps.length - 1"
          :class="[
            'mx-1 mt-2 h-0.5 flex-1',
            step.state === 'done' ? 'bg-emerald-500' : step.state === 'rejected' ? 'bg-red-400' : 'bg-gray-200',
          ]"
        ></span>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'

type StepState = 'done' | 'current' | 'upcoming' | 'rejected' | 'blocked'

const props = defineProps<{ status: string }>()

const isRequest = computed(() => props.status === 'RequestPending' || props.status === 'RequestRejected')
const isRejected = computed(() => props.status === 'Denied' || props.status === 'RequestRejected')

const progressLabel = computed(() => {
  if (props.status === 'RequestPending') return 'SOA requested; waiting for Revenue Clerk'
  if (props.status === 'RequestRejected') return 'SOA request rejected'
  if (props.status === 'PendingApproval') return 'SOA generated; waiting for Treasurer approval'
  if (props.status === 'Denied') return 'SOA denied by Treasurer'
  if (props.status === 'Settled') return 'Payment process complete'
  return 'SOA issued; waiting for Cashier payment'
})

const steps = computed(() => {
  const labels = isRequest.value
    ? ['Request', 'Revenue SOA', 'Treasurer', 'Cashier']
    : ['SOA issued', 'Treasurer review', 'Cashier payment', 'Settled']

  let currentIndex = 0
  if (props.status === 'PendingApproval' || props.status === 'Denied') {
    currentIndex = 1
  } else if (props.status === 'Issued') {
    currentIndex = 2
  } else if (props.status === 'Settled') {
    currentIndex = 3
  } else if (props.status === 'Fulfilled') {
    currentIndex = 2
  }

  return labels.map((label, index) => {
    let state: StepState
    if (props.status === 'Settled') {
      state = 'done'
    } else if (isRejected.value && index === currentIndex) {
      state = 'rejected'
    } else if (isRejected.value && index > currentIndex) {
      state = 'blocked'
    } else if (index < currentIndex) {
      state = 'done'
    } else if (index === currentIndex) {
      state = 'current'
    } else {
      state = 'upcoming'
    }

    return { label, state }
  })
})
</script>
