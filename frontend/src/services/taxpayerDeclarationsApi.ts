import { useApi } from '@/composables/useApi'
import type { PaginationMeta, PropertyApplication, PropertyDocument } from '@/stores/property'
import type { DocumentUploadMeta } from '@/services/documentsApi'
import { inferMimeType } from '@/utils/documents'
import { compressImageForUpload } from '@/utils/imageCompression'

export interface TaxpayerDeclarationSummary {
  total: number
  actionRequired: number
  awaitingReview: number
  completed: number
  draft: number
  returned: number
  pendingAssessorReview?: number
  pendingIntake: number
  underReview: number
  onHold: number
  active: number
  rejected: number
}

export interface TaxpayerProfileInfo {
  id: string
  ownerType: string
  corporateName?: string | null
  lastName: string
  firstName: string
  middleName?: string | null
  suffix?: string | null
  displayName?: string
  tin?: string | null
  address: string
  contact: string
  email?: string | null
}

export interface TaxpayerDeclarationsResponse {
  data: PropertyApplication[]
  meta: PaginationMeta
  summary: TaxpayerDeclarationSummary
  taxpayer: TaxpayerProfileInfo
}

interface RawTaxpayerDeclarationsResponse {
  data: PropertyApplication[]
  meta?: {
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
  summary: TaxpayerDeclarationSummary
  taxpayer: TaxpayerProfileInfo
}

export async function fetchMyDeclarationsApi(params?: {
  status?: string
  bucket?: 'action' | 'review' | 'completed'
  search?: string
  page?: number
  per_page?: number
}): Promise<TaxpayerDeclarationsResponse> {
  const { data } = await useApi().get<RawTaxpayerDeclarationsResponse>('/portal/declarations', {
    params: {
      status: params?.status || undefined,
      bucket: params?.bucket || undefined,
      search: params?.search || undefined,
      page: params?.page || 1,
      per_page: params?.per_page || 15,
    },
  })

  return {
    data: data.data ?? [],
    meta: {
      currentPage: data.meta?.current_page ?? 1,
      lastPage: data.meta?.last_page ?? 1,
      perPage: data.meta?.per_page ?? 15,
      total: data.meta?.total ?? (data.data?.length ?? 0),
    },
    summary: data.summary,
    taxpayer: data.taxpayer,
  }
}

export async function fetchMyDeclarationApi(id: string): Promise<PropertyApplication> {
  const { data } = await useApi().get<PropertyApplication>(`/portal/declarations/${id}`)
  return data
}

export async function createMyDeclarationDraftApi(
  payload: Record<string, unknown>,
): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>('/portal/declarations', payload)
  return data
}

export async function updateMyDeclarationApi(
  id: string,
  payload: Record<string, unknown>,
): Promise<PropertyApplication> {
  const { data } = await useApi().patch<PropertyApplication>(`/portal/declarations/${id}`, payload)
  return data
}

export async function discardMyDeclarationDraftApi(id: string): Promise<void> {
  await useApi().delete(`/portal/declarations/${id}`)
}

export async function submitMyDeclarationApi(
  id: string,
  attested: boolean,
): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>(`/portal/declarations/${id}/submit`, {
    attested,
  })
  return data
}

export async function resubmitMyDeclarationApi(
  id: string,
  correctionNotes: string,
  attested: boolean,
): Promise<PropertyApplication> {
  const { data } = await useApi().post<PropertyApplication>(`/portal/declarations/${id}/resubmit`, {
    correctionNotes,
    attested,
  })
  return data
}

export async function uploadMyDeclarationDocumentApi(
  applicationId: string,
  type: string,
  file: File,
  meta?: DocumentUploadMeta,
  onProgress?: (percent: number) => void,
): Promise<PropertyDocument> {
  const preparedFile = await compressImageForUpload(file, { maxDimension: 2000, quality: 0.82 })
  const form = new FormData()
  form.append('type', type)
  form.append('file', preparedFile)
  if (meta?.documentRefNo) form.append('documentRefNo', meta.documentRefNo)
  if (meta?.issuedDate) form.append('issuedDate', meta.issuedDate)
  if (meta?.isCertifiedTrueCopy !== undefined) {
    form.append('isCertifiedTrueCopy', meta.isCertifiedTrueCopy ? '1' : '0')
  }

  const { data } = await useApi().post<PropertyDocument>(
    `/portal/declarations/${applicationId}/documents`,
    form,
    {
      onUploadProgress: (progressEvent) => {
        if (!onProgress) return
        const total = progressEvent.total || preparedFile.size || 0
        if (total > 0) {
          onProgress(Math.min(99, Math.round((progressEvent.loaded * 100) / total)))
        }
      },
    },
  )
  onProgress?.(100)
  return {
    ...data,
    mimeType: data.mimeType || inferMimeType(data.fileName),
    previewUrl: undefined,
  }
}

export async function updateMyDeclarationDocumentMetaApi(
  applicationId: string,
  type: string,
  meta: DocumentUploadMeta,
): Promise<PropertyDocument> {
  const { data } = await useApi().patch<PropertyDocument>(
    `/portal/declarations/${applicationId}/documents/${encodeURIComponent(type)}/meta`,
    {
      documentRefNo: meta.documentRefNo || null,
      issuedDate: meta.issuedDate || null,
      isCertifiedTrueCopy: !!meta.isCertifiedTrueCopy,
    },
  )
  return data
}

export async function removeMyDeclarationDocumentApi(
  applicationId: string,
  type: string,
): Promise<PropertyDocument> {
  const { data } = await useApi().delete<PropertyDocument>(
    `/portal/declarations/${applicationId}/documents/${encodeURIComponent(type)}`,
  )
  return data
}
