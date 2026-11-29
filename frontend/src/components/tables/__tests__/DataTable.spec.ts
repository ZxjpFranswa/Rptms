import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import DataTable, { type Column } from '../DataTable.vue'

const columns: Column[] = [
  { key: 'intakeRef', label: 'Intake Ref', sortable: true },
  { key: 'taxpayerName', label: 'Owner', sortable: true },
  { key: 'status', label: 'Status', type: 'status' },
]

describe('DataTable', () => {
  it('does not match nested object stringification ([object Object]) during client search', async () => {
    const wrapper = mount(DataTable, {
      props: {
        title: 'Test Table',
        columns,
        data: [
          {
            id: '1',
            intakeRef: 'INT-2026-001',
            taxpayerName: 'Juan Dela Cruz',
            status: 'Draft',
            nested: { secret: 'hidden' },
          },
        ],
      },
    })

    const search = wrapper.find('input[type="search"]')
    await search.setValue('object')
    expect(wrapper.text()).toContain('No records found')

    await search.setValue('Juan')
    expect(wrapper.text()).toContain('INT-2026-001')
  })

  it('renders error banner and emits retry when retry is clicked', async () => {
    const wrapper = mount(DataTable, {
      props: {
        title: 'Test Table',
        columns,
        data: [],
        error: 'Network timeout',
      },
    })

    expect(wrapper.text()).toContain('Network timeout')
    const retryBtn = wrapper.findAll('button').find((b) => b.text() === 'Retry')
    expect(retryBtn).toBeDefined()
    await retryBtn!.trigger('click')
    expect(wrapper.emitted('retry')).toBeTruthy()
  })
})
