<template>
  <input
    v-bind="$attrs"
    :value="displayValue"
    type="text"
    inputmode="decimal"
    :disabled="disabled"
    :min="min"
    :step="step"
    :aria-label="ariaLabel"
    @focus="onFocus"
    @input="onInput"
    @blur="onBlur"
  />
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'

defineOptions({ inheritAttrs: false })

const props = withDefaults(
  defineProps<{
    modelValue: number | null
    disabled?: boolean
    min?: number
    step?: number
    ariaLabel?: string
  }>(),
  {
    disabled: false,
    min: 0,
    step: 0.01,
    ariaLabel: undefined,
  },
)

const emit = defineEmits<{
  'update:modelValue': [value: number | null]
}>()

const focused = ref(false)
const displayValue = ref(formatValue(props.modelValue))

watch(
  () => props.modelValue,
  (value) => {
    if (!focused.value) displayValue.value = formatValue(value)
  },
)

function formatValue(value: number | null): string {
  if (value === null || !Number.isFinite(value)) return ''
  return new Intl.NumberFormat('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(value)
}

function onFocus() {
  focused.value = true
  displayValue.value = displayValue.value.replace(/,/g, '')
}

function onInput(event: Event) {
  const input = event.target as HTMLInputElement
  const entered = input.value.replace(/,/g, '').replace(/[^\d.]/g, '')
  const decimalIndex = entered.indexOf('.')
  const normalized =
    decimalIndex === -1
      ? entered
      : `${entered.slice(0, decimalIndex)}.${entered.slice(decimalIndex + 1).replace(/\./g, '').slice(0, 2)}`

  displayValue.value = normalized
  emit('update:modelValue', normalized === '' || normalized === '.' ? null : Number(normalized))
}

function onBlur() {
  focused.value = false
  displayValue.value = formatValue(props.modelValue)
}
</script>
