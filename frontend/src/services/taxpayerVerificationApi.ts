import { useApi } from '@/composables/useApi'
import { endpoints } from '@/services/api'
import type { User } from '@/stores/auth'
import type { PaginationMeta } from '@/stores/property'
import { compressImageForUpload } from '@/utils/imageCompression'

export type TaxpayerVerificationStatus =
  | 'Pending'
  | 'Needs_Info'
  | 'Approved'
  | 'Rejected'
  | 'Suspended'

export interface LinkedTaxpayerSummary {
  id: string
  ownerType: string
  displayName: string
  tin?: string | null
  contact: string
  address: string
}

export interface TaxpayerAccountRequest {
  id: string
  userId: string
  username?: string | null
  email?: string | null
  userStatus?: string | null
  ownerType: string
  corporateName?: string | null
  lastName: string
  firstName: string
  middleName?: string | null
  suffix?: string | null
  displayName: string
  tin?: string | null
  contact: string
  address: string
  claimedReference?: string | null
  idDocumentType: string
  idFileName: string
  idOriginalFileName?: string | null
  idStorageFolder?: string | null
  idFileSize: number
  idMimeType: string
  idVersion: number
  idArchivedVersionsCount?: number
  idSha256Hash?: string | null
  idDownloadUrl?: string | null
  privacyConsentAt?: string | null
  status: TaxpayerVerificationStatus
  linkedTaxpayerId?: string | null
  linkedTaxpayer?: LinkedTaxpayerSummary | null
  reviewedByName?: string | null
  reviewedAt?: string | null
  reviewRemarks?: string | null
  suspendedByName?: string | null
  suspendedAt?: string | null
  suspensionReason?: string | null
  createdAt?: string | null
  updatedAt?: string | null
}

export interface TaxpayerVerificationSummary {
  total: number
  pending: number
  needsInfo: number
  approved: number
  rejected: number
  suspended: number
}

export interface TaxpayerMatchCandidate {
  taxpayer: {
    id: string
    ownerType: string
    corporateName?: string | null
    lastName: string
    firstName: string
    middleName?: string | null
    suffix?: string | null
    displayName: string
    tin?: string | null
    contact: string
    email?: string | null
    address: string
    propertiesCount: number
    applicationsCount: number
  }
  score: number
  confidence: 'high' | 'medium' | 'low'
  reasons: string[]
  alreadyLinked: boolean
  linkedUsername?: string | null
}

export interface TaxpayerMatchEvaluation {
  recommendedAction: 'link' | 'create' | 'review'
  recommendedTaxpayerId: string | null
  summary: string
  candidates: TaxpayerMatchCandidate[]
}

export interface VerificationsPaginatedResponse {
  data: TaxpayerAccountRequest[]
  meta: PaginationMeta
}

interface RawPaginatedResponse {
  data: TaxpayerAccountRequest[]
  meta?: {
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
}

export async function fetchMyVerificationStatusApi(): Promise<{
  user: User
  request: TaxpayerAccountRequest | null
}> {
  const { data } = await useApi().get<{ user: User; request: TaxpayerAccountRequest | null }>(
    `${endpoints.taxpayerRegistration}/me`,
  )
  return data
}

export async function resubmitVerificationIdApi(
  idFile: File,
  idDocumentType?: string,
): Promise<{ message: string; request: TaxpayerAccountRequest }> {
  const preparedFile = await compressImageForUpload(idFile, { maxDimension: 2000, quality: 0.82 })
  const form = new FormData()
  form.append('idFile', preparedFile)
  if (idDocumentType) {
    form.append('idDocumentType', idDocumentType)
  }
  const { data } = await useApi().post<{ message: string; request: TaxpayerAccountRequest }>(
    `${endpoints.taxpayerRegistration}/me/resubmit-id`,
    form,
  )
  return data
}

export async function fetchVerificationIdBlob(downloadUrl: string): Promise<string> {
  const { data } = await useApi().get<Blob>(downloadUrl, { responseType: 'blob' })
  return URL.createObjectURL(data)
}

export async function fetchVerificationSummaryApi(): Promise<TaxpayerVerificationSummary> {
  const { data } = await useApi().get<TaxpayerVerificationSummary>(
    `${endpoints.taxpayerVerifications}/summary`,
  )
  return data
}

export async function fetchVerificationsPaginatedApi(params?: {
  status?: string
  search?: string
  page?: number
  per_page?: number
}): Promise<VerificationsPaginatedResponse> {
  const { data } = await useApi().get<RawPaginatedResponse | TaxpayerAccountRequest[]>(
    endpoints.taxpayerVerifications,
    {
      params: {
        status: params?.status || undefined,
        search: params?.search || undefined,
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

export async function fetchVerificationDetailApi(id: string): Promise<TaxpayerAccountRequest> {
  const { data } = await useApi().get<TaxpayerAccountRequest>(
    `${endpoints.taxpayerVerifications}/${id}`,
  )
  return data
}

export async function fetchVerificationMatchesApi(id: string): Promise<TaxpayerMatchEvaluation> {
  const { data } = await useApi().get<TaxpayerMatchEvaluation>(
    `${endpoints.taxpayerVerifications}/${id}/matches`,
  )
  return data
}

export async function approveVerificationApi(
  id: string,
  payload: {
    mode: 'link' | 'create'
    taxpayerId?: string
    remarks?: string
    ownerType?: string
    corporateName?: string | null
    lastName?: string
    firstName?: string
    middleName?: string | null
    suffix?: string | null
    tin?: string | null
    contact?: string
    address?: string
  },
): Promise<TaxpayerAccountRequest> {
  const { data } = await useApi().post<TaxpayerAccountRequest>(
    `${endpoints.taxpayerVerifications}/${id}/approve`,
    payload,
  )
  return data
}

export async function requestVerificationInfoApi(
  id: string,
  remarks: string,
): Promise<TaxpayerAccountRequest> {
  const { data } = await useApi().post<TaxpayerAccountRequest>(
    `${endpoints.taxpayerVerifications}/${id}/request-info`,
    { remarks },
  )
  return data
}

export async function rejectVerificationApi(
  id: string,
  remarks: string,
): Promise<TaxpayerAccountRequest> {
  const { data } = await useApi().post<TaxpayerAccountRequest>(
    `${endpoints.taxpayerVerifications}/${id}/reject`,
    { remarks },
  )
  return data
}

export async function suspendVerificationAccountApi(
  id: string,
  reason: string,
): Promise<TaxpayerAccountRequest> {
  const { data } = await useApi().post<TaxpayerAccountRequest>(
    `${endpoints.taxpayerVerifications}/${id}/suspend`,
    { reason },
  )
  return data
}
