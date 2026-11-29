import { useApi } from '@/composables/useApi'
import { endpoints } from '@/services/api'
import type { AuditLog } from '@/stores/audit'
import type { PaginationMeta } from '@/stores/property'

export interface AuditLogQueryParams {
  action?: string
  user?: string
  entity_type?: string
  entity_ref?: string
  date_from?: string
  date_to?: string
  page?: number
  per_page?: number
}

interface PaginatedAuditResponse {
  data: AuditLog[]
  meta?: {
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
}

export async function fetchAuditLogsPaginated(
  params?: AuditLogQueryParams,
): Promise<{ data: AuditLog[]; meta: PaginationMeta }> {
  const { data } = await useApi().get<PaginatedAuditResponse | AuditLog[]>(endpoints.auditLogs, {
    params: {
      action: params?.action || undefined,
      user: params?.user || undefined,
      entity_type: params?.entity_type || undefined,
      entity_ref: params?.entity_ref || undefined,
      date_from: params?.date_from || undefined,
      date_to: params?.date_to || undefined,
      page: params?.page || 1,
      per_page: params?.per_page || 25,
    },
  })

  if (Array.isArray(data)) {
    return {
      data,
      meta: {
        currentPage: 1,
        lastPage: 1,
        perPage: data.length || 25,
        total: data.length,
      },
    }
  }

  return {
    data: data.data ?? [],
    meta: {
      currentPage: data.meta?.current_page ?? 1,
      lastPage: data.meta?.last_page ?? 1,
      perPage: data.meta?.per_page ?? 25,
      total: data.meta?.total ?? (data.data?.length ?? 0),
    },
  }
}

export async function fetchAuditLogs(params?: AuditLogQueryParams): Promise<AuditLog[]> {
  const res = await fetchAuditLogsPaginated(params)
  return res.data
}
