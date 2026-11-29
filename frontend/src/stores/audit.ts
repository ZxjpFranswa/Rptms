import { defineStore } from 'pinia'
import { ref } from 'vue'
import { fetchAuditLogsPaginated, type AuditLogQueryParams } from '@/services/auditApi'
import { parseApiError } from '@/services/apiError'
import type { PaginationMeta } from '@/stores/property'

export interface AuditLog {
  id: string
  user: string
  userRole?: string | null
  action: string
  entityType?: string | null
  entityId?: string | null
  entityRef?: string | null
  timestamp: string
  status: 'Success' | 'Failed'
  previousValue: string
  newValue: string
  oldValues?: Record<string, unknown> | null
  newValues?: Record<string, unknown> | null
}

export const useAuditStore = defineStore('audit', () => {
  const logs = ref<AuditLog[]>([])
  const pagination = ref<PaginationMeta>({
    currentPage: 1,
    lastPage: 1,
    perPage: 25,
    total: 0,
  })
  const loading = ref(false)
  const error = ref<string | null>(null)

  const fetchLogs = async (params?: AuditLogQueryParams) => {
    loading.value = true
    error.value = null
    try {
      const res = await fetchAuditLogsPaginated(params)
      logs.value = res.data
      pagination.value = res.meta
      return res
    } catch (e) {
      error.value = parseApiError(e).message
      throw e
    } finally {
      loading.value = false
    }
  }

  /** @deprecated Server writes audit entries; kept for compatibility */
  const log = () => {
    // no-op: audit trail is recorded by the API
  }

  return { logs, pagination, loading, error, fetchLogs, log }
})
