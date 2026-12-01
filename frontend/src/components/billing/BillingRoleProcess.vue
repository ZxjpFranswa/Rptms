<template>
  <section class="rounded-xl border border-blue-100 bg-blue-50/60 px-4 py-3" :aria-label="title">
    <h3 class="text-xs font-bold uppercase tracking-wide text-blue-900">{{ title }}</h3>
    <ol class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-4">
      <li v-for="(step, index) in steps" :key="step" class="flex items-start gap-2 text-xs text-blue-900">
        <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-blue-100 font-bold text-blue-800">
          {{ index + 1 }}
        </span>
        <span class="pt-0.5">{{ step }}</span>
      </li>
    </ol>
    <p class="mt-2 text-[11px] text-blue-700">Live progress for each record is shown in its workflow row below.</p>
  </section>
</template>

<script setup lang="ts">
defineProps<{
  title: string
  steps: string[]
}>()
</script>
