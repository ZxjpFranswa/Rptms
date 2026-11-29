import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import StatusBadge from '../StatusBadge.vue'

describe('StatusBadge', () => {
  it('renders inactive status with neutral gray classes (never emerald/active)', () => {
    const wrapper = mount(StatusBadge, { props: { status: 'inactive' } })
    expect(wrapper.text()).toBe('inactive')
    expect(wrapper.classes()).toContain('bg-gray-100')
    expect(wrapper.classes()).not.toContain('bg-emerald-100')
  })

  it('formats Under_Review with spaces and consistent blue styling', () => {
    const wrapper = mount(StatusBadge, { props: { status: 'Under_Review' } })
    expect(wrapper.text()).toBe('Under Review')
    expect(wrapper.classes()).toContain('bg-blue-100')
  })

  it('renders On_Hold with purple styling and formatted label', () => {
    const wrapper = mount(StatusBadge, { props: { status: 'On_Hold' } })
    expect(wrapper.text()).toBe('On Hold')
    expect(wrapper.classes()).toContain('bg-purple-100')
  })

  it('supports optional custom label override without altering color palette', () => {
    const wrapper = mount(StatusBadge, {
      props: { status: 'Uploaded', label: 'Pending Verification' },
    })
    expect(wrapper.text()).toBe('Pending Verification')
    expect(wrapper.classes()).toContain('bg-blue-100')
  })

  it('renders Active as emerald and Rejected as red', () => {
    const active = mount(StatusBadge, { props: { status: 'Active' } })
    expect(active.classes()).toContain('bg-emerald-100')

    const rejected = mount(StatusBadge, { props: { status: 'Rejected' } })
    expect(rejected.classes()).toContain('bg-red-100')
  })

  it('renders Needs_Info as amber and Suspended as red for taxpayer verification statuses', () => {
    const needsInfo = mount(StatusBadge, { props: { status: 'Needs_Info' } })
    expect(needsInfo.text()).toBe('Needs Info')
    expect(needsInfo.classes()).toContain('bg-amber-100')

    const suspended = mount(StatusBadge, { props: { status: 'Suspended' } })
    expect(suspended.classes()).toContain('bg-red-100')
  })
})
