import { describe, it, expect, beforeEach } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useAuthStore } from '../auth'

describe('useAuthStore taxpayer verification routing', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
  })

  it('routes pending or unlinked Taxpayer accounts to verification-status and blocks verified flag', () => {
    const store = useAuthStore()
    store.updateUser({
      id: 'u-1',
      username: 'pending.user',
      fullName: 'Juan Dela Cruz',
      role: 'Taxpayer',
      email: 'juan@example.test',
      status: 'pending',
      taxpayerId: null,
    })

    expect(store.isVerifiedTaxpayer).toBe(false)
    expect(store.isPendingTaxpayer).toBe(true)
    expect(store.dashboardPath).toBe('/taxpayer/verification-status')
  })

  it('routes active Taxpayer without linked taxpayerId to verification-status', () => {
    const store = useAuthStore()
    store.updateUser({
      id: 'u-2',
      username: 'unlinked.user',
      fullName: 'Maria Santos',
      role: 'Taxpayer',
      email: 'maria@example.test',
      status: 'active',
      taxpayerId: null,
    })

    expect(store.isVerifiedTaxpayer).toBe(false)
    expect(store.dashboardPath).toBe('/taxpayer/verification-status')
  })

  it('routes active linked Taxpayer to /taxpayer/portal', () => {
    const store = useAuthStore()
    store.updateUser({
      id: 'u-3',
      username: 'verified.user',
      fullName: 'Elena Reyes',
      role: 'Taxpayer',
      email: 'elena@example.test',
      status: 'active',
      taxpayerId: 'tp-123',
    })

    expect(store.isVerifiedTaxpayer).toBe(true)
    expect(store.isPendingTaxpayer).toBe(false)
    expect(store.dashboardPath).toBe('/taxpayer/portal')
  })
})
