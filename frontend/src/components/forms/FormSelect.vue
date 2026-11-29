<template>
  <div class="w-full">
    <label
      v-if="label"
      :for="selectId"
      class="block text-sm font-semibold text-gray-900 dark:text-gray-100 mb-1.5"
    >
      {{ label }}
      <span v-if="required" class="text-red-600 dark:text-red-400" aria-hidden="true">*</span>
    </label>
    <select
      :id="selectId"
      v-bind="$attrs"
      :value="modelValue"
      :required="required"
      :disabled="disabled"
      :aria-required="required || undefined"
      :aria-invalid="error ? 'true' : undefined"
      :aria-describedby="describedBy"
      :class="[
        'w-full px-3.5 py-2 border rounded-lg text-sm transition bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:border-transparent disabled:bg-gray-100 dark:disabled:bg-gray-800 disabled:text-gray-500 dark:disabled:text-gray-400 disabled:cursor-not-allowed',
        error
          ? 'border-red-400 dark:border-red-500 focus:ring-red-500'
          : 'border-gray-300 dark:border-gray-600 focus:ring-primary-500',
      ]"
      @change="$emit('update:modelValue', ($event.target as HTMLSelectElement).value)"
    >
      <option value="">{{ placeholder }}</option>
      <option
        v-for="option in normalizedOptions"
        :key="option.value"
        :value="option.value"
      >
        {{ option.label }}
      </option>
    </select>
    <p v-if="hint && !error" :id="hintId" class="text-xs text-gray-500 dark:text-gray-400 mt-1">
      {{ hint }}
    </p>
    <p v-if="error" :id="errorId" role="alert" class="text-xs font-medium text-red-600 dark:text-red-400 mt-1">
      {{ error }}
    </p>
  </div>
</template>

<script setup lang="ts">
import { computed, useId } from 'vue'

defineOptions({ inheritAttrs: false })

export type SelectOption = string | { label: string; value: string }

interface Props {
  modelValue: string | null | undefined
  label?: string
  options: readonly SelectOption[]
  placeholder?: string
  hint?: string
  required?: boolean
  disabled?: boolean
  error?: string
}

const props = withDefaults(defineProps<Props>(), {
  placeholder: 'Select an option',
  required: false,
  disabled: false,
})

defineEmits<{
  'update:modelValue': [value: string]
}>()

const uid = useId()
const selectId = computed(() => `select-${uid}`)
const hintId = computed(() => `hint-${uid}`)
const errorId = computed(() => `error-${uid}`)
const describedBy = computed(() => {
  if (props.error) return errorId.value
  if (props.hint) return hintId.value
  return undefined
})

const normalizedOptions = computed(() =>
  props.options.map((opt) =>
    typeof opt === 'string' ? { label: opt, value: opt } : opt,
  ),
)
</script>
