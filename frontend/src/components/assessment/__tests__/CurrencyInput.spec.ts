import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import CurrencyInput from '../CurrencyInput.vue'

describe('CurrencyInput', () => {
  it('groups thousands and emits a numeric value with at most two decimals', async () => {
    const wrapper = mount(CurrencyInput, {
      props: { modelValue: 12345.6 },
    })
    const input = wrapper.find('input')

    expect((input.element as HTMLInputElement).value).toBe('12,345.60')

    await input.trigger('focus')
    await input.setValue('1234567.899')

    expect(wrapper.emitted('update:modelValue')?.at(-1)).toEqual([1234567.89])
    await wrapper.setProps({ modelValue: 1234567.89 })
    await input.trigger('blur')
    expect((input.element as HTMLInputElement).value).toBe('1,234,567.89')
  })
})
