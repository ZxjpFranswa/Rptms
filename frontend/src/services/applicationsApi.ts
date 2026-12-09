import { useApi } from '@/composables/useApi'
import { endpoints } from '@/services/api'
import type { AuditLog } from '@/stores/audit'
import type {
  ApplicationSummary,
  DuplicateCheckResult,
  PaginationMeta,
  PropertyApplication,
} from '@/stores/property'

export interface ApplicationsQueryParams {
  status?: string
  review?: boolean
  clerk_actionable?: boolean
  exclude_active?: boolean
  search?: string
  barangay?: string
  property_type?: string
  sort_by?: string
  sort_dir?: 'asc' | 'desc'
  page?: number
  per_page?: number
}

export interface ApplicationsPaginatedResponse {
  data: PropertyApplication[]
  meta: PaginationMeta
}

export interface TechnicalVerificationPayload {
  mappingReference?: string
  ocularInspectionDate?: string
  technicalVerificationNotes?: string
  boundariesVerified?: boolean
}

export interface IntakeScreeningCheck {
  key: string
  status: 'pass' | 'warn' | 'fail'
  label: string
  detail: string
}

export interface IntakeScreeningResult {
  verdict: 'ready' | 'needs_review' | 'blocked'
  score: number
  autoPriorCheckPassed: boolean
  canFastTrack: boolean
  canAutoForward: boolean
  summary: string
  checks: IntakeScreeningCheck[]
  duplicateFilePairs: { hash: string; types: string[] }[]
  duplicateMatches: DuplicateCheckResult['matches']
}

export interface PinSuggestionResult {
  pin: string
  arpNumber: string
  provinceCode?: string
  municipalityCode?: string
  barangay: string
  barangayCode: string
  section: string
  nextParcel: number
  prefix: string
}

export interface ArchivedNoticeItem {
  fileName: string
  label: string
  storageFolder: string
  fileSize: number
  updatedAt: string
  url: string
}

interface RawPaginatedResponse<T> {
  data: T[]
  meta?: {
    current_page: number
    last_page: number
    per_page: number
    total: number
    from?: number | null
    to?: number | null
  }
}

export async function fetchApplicationsPaginated(
  params?: ApplicationsQueryParams,
): Promise<ApplicationsPaginatedResponse> {
  const { data } = await useApi().get<RawPaginatedResponse<PropertyApplication> | PropertyApplication[]>(
    endpoints.applications,
    {
      params: {
        status: params?.status || undefined,
        review: params?.review ? '1' : undefined,
        clerk_actionable: params?.clerk_actionable ? '1' : undefined,
        exclude_active: params?.exclude_active ? '1' : undefined,
        search: params?.search || undefined,
        barangay: params?.barangay || undefined,
        property_type: params?.property_type || undefined,
        sort_by: params?.sort_by || undefined,
        sort_dir: params?.sort_dir || undefined,
        page: params?.page || 1,
        per_page: params?.per_page || 15,
      },
    },
  )

  if (Array.isArray(data)) {
    return {
      data,
      meta: {
        currentPage: 1,
        lastPage: 1,
        perPage: data.length || 15,
        total: data.length,
      },
    }
  }

  return {
    data: data.data ?? [],
    meta: {
      currentPage: data.meta?.current_page ?? 1,
      lastPage: data.meta?.last_page ?? 1,
      perPage: data.meta?.per_page ?? 15,
      total: data.meta?.total ?? (data.data?.length ?? 0),
    },
  }
}

export async function fetchApplications(
  params?: ApplicationsQueryParams,
): Promise<PropertyApplication[]> {
  const res = await fetchApplicationsPaginated(params)
  return res.data
}

export async function fetchReviewsPaginated(
  params?: Omit<ApplicationsQueryParams, 'review'>,
): Promise<ApplicationsPaginatedResponse> {
  const { data } = await useApi().get<RawPaginatedResponse<PropertyApplication> | PropertyApplication[]>(
    endpoints.reviews,
    {
      params: {
        status: params?.status || undefined,
        search: params?.search || undefined,
        barangay: params?.barangay || undefined,
        property_type: params?.property_type || undefined,
        sort_by: params?.sort_by || undefined,
        sort_dir: params?.sort_dir || undefined,
        page: params?.page || 1,
        per_page: params?.per_page || 15,
      },
    },
  )

  if (Array.isArray(data)) {
    return {
      data,
      meta: {
        currentPage: 1,
        lastPage: 1,
        perPage: data.length || 15,
        total: data.length,
      },
    }
  }

  return {
    data: data.data ?? [],
    meta: {
      currentPage: data.meta?.current_page ?? 1,
      lastPage: data.meta?.last_page ?? 1,
      perPage: data.meta?.per_page ?? 15,
      total: data.meta?.total ?? (data.data?.length ?? 0),
    },
  }
}

export async function fetchReviews(): Promise<PropertyApplication[]> {
  const res = await fetchReviewsPaginated()
  return res.data
}

export async function fetchApplicationSummary(): Promise<ApplicationSummary> {
  const { data } = await useApi().get<ApplicationSummary>(`${endpoints.applications}/summary`)
  return data
}

export async function checkDuplicatesApi(payload: {
  excludeApplicationId?: string
  pin?: string
  arpNumber?: string
  titleType?: string
  titleNumber?: string
  surveyNumber?: string
  tdNumber?: string
  barangay?: string
  cadastralLotNo?: string
  blockNo?: string
}): Promise<DuplicateCheckResult> {
  const { data } = await useApi().post<DuplicateCheckResult>(
    `${endpoints.applications}/check-duplicates`,
    payload,
  )
  return data
}

export async function fetchApplication(id: string): Promise<PropertyApplication> {
  const { data } = await useApi().get<PropertyApplication>(`${endpoints.applications}/${id}`)
  return data
}

export async function fetchApplicationAuditLogs(
  id: string,
  page = 1,
  perPage = 50,
): Promise<{ data: AuditLog[]; meta: PaginationMeta }> {
  const { data } = await useApi().get<RawPaginatedResponse<AuditLog> | AuditLog[]>(
    `${endpoints.applications}/${id}/audit-logs`,
    { params: { page, per_page: perPage } },
  )
  if (Array.isArray(data)) {
    return {
      data,
      meta: { currentPage: 1, lastPage: 1, perPage: data.length || perPage, total: data.length },
    }
  }
  return {
    data: data.data ?? [],
    meta: {
      currentPage: data.meta?.current_page ?? 1,
      lastPage: data.meta?.last_page ?? 1,
      perPage: data.meta?.per_page ?? perPage,
      total: data.meta?.total ?? (data.data?.length ?? 0),
    },
  }
}

export async function createApplication(
  payload: Record<string, unknown>,
  asDraft: boolean,
): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>(endpoints.applications, {
    ...payload,
    asDraft,
  })
  return data
}

export async function updateApplication(
  id: string,
  payload: Record<string, unknown>,
): Promise<PropertyApplication> {
  const { data } = await useApi().patch<PropertyApplication>(
    `${endpoints.applications}/${id}`,
    payload,
  )
  return data
}

export async function deleteDraftApplication(id: string): Promise<void> {
  await useApi().delete(`${endpoints.applications}/${id}`)
}

export async function submitApplication(id: string): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>(
    `${endpoints.applications}/${id}/submit`,
  )
  return data
}

export async function resubmitApplication(
  id: string,
  correctionNotes: string,
): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>(
    `${endpoints.applications}/${id}/resubmit`,
    { correctionNotes },
  )
  return data
}

export async function returnApplicationToTaxpayer(
  id: string,
  reason: string,
): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>(
    `${endpoints.applications}/${id}/return-to-taxpayer`,
    { reason },
  )
  return data
}

export async function approveDocumentsForEncodingApi(
  id: string,
  remarks?: string,
): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>(
    `${endpoints.applications}/${id}/approve-documents`,
    { remarks: remarks || undefined },
  )
  return data
}

export async function approveApplication(
  id: string,
  remarks: string,
  pin?: string,
  arpNumber?: string,
  technicalVerification?: TechnicalVerificationPayload,
): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>(
    `${endpoints.applications}/${id}/approve`,
    {
      remarks,
      pin: pin || undefined,
      arpNumber: arpNumber || undefined,
      ...(technicalVerification ?? {}),
    },
  )
  return data
}

export async function holdApplication(id: string, reason: string): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>(
    `${endpoints.applications}/${id}/hold`,
    { reason },
  )
  return data
}

export async function resumeReviewApplication(
  id: string,
  remarks?: string,
): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>(
    `${endpoints.applications}/${id}/resume-review`,
    { remarks: remarks || undefined },
  )
  return data
}

export async function returnApplication(id: string, reason: string): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>(
    `${endpoints.applications}/${id}/return`,
    { reason },
  )
  return data
}

export async function rejectApplication(id: string, reason: string): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>(
    `${endpoints.applications}/${id}/reject`,
    { reason },
  )
  return data
}

export async function fetchIntakeScreeningApi(id: string): Promise<IntakeScreeningResult> {
  const { data } = await useApi().get<IntakeScreeningResult>(
    `${endpoints.applications}/${id}/intake-screening`,
  )
  return data
}

export async function fastTrackApplicationApi(
  id: string,
  remarks?: string,
): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>(
    `${endpoints.applications}/${id}/fast-track`,
    { remarks: remarks || undefined },
  )
  return data
}

export async function suggestPinApi(
  barangay: string,
  section = '001',
): Promise<PinSuggestionResult> {
  const { data } = await useApi().get<PinSuggestionResult>(
    `${endpoints.applications}/suggest-pin`,
    { params: { barangay, section } },
  )
  return data
}

export async function fetchApplicationNoticesApi(id: string): Promise<ArchivedNoticeItem[]> {
  const { data } = await useApi().get<ArchivedNoticeItem[]>(
    `${endpoints.applications}/${id}/notices`,
  )
  return data
}

export async function fetchArchivedNoticeHtmlApi(url: string): Promise<string> {
  const { data } = await useApi().get<string>(url, { responseType: 'text' })
  return data
}
