import { useApi } from '@/composables/useApi'
import { endpoints } from '@/services/api'
import type { PropertyDocument } from '@/stores/property'
import { compressImageForUpload } from '@/utils/imageCompression'

export interface DocumentUploadMeta {
  documentRefNo?: string
  issuedDate?: string
  isCertifiedTrueCopy?: boolean
}

export async function uploadDocumentApi(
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
    `${endpoints.applications}/${applicationId}/documents`,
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
  return data
}

export async function updateDocumentMetaApi(
  applicationId: string,
  type: string,
  meta: DocumentUploadMeta,
): Promise<PropertyDocument> {
  const { data } = await useApi().patch<PropertyDocument>(
    `${endpoints.applications}/${applicationId}/documents/${encodeURIComponent(type)}/meta`,
    {
      documentRefNo: meta.documentRefNo || null,
      issuedDate: meta.issuedDate || null,
      isCertifiedTrueCopy: !!meta.isCertifiedTrueCopy,
    },
  )
  return data
}

export async function deleteDocumentApi(
  applicationId: string,
  type: string,
): Promise<PropertyDocument> {
  const { data } = await useApi().delete<PropertyDocument>(
    `${endpoints.applications}/${applicationId}/documents/${encodeURIComponent(type)}`,
  )
  return data
}

export async function verifyDocumentApi(
  applicationId: string,
  type: string,
  uploadStatus: 'Verified' | 'Rejected',
  rejectionRemarks?: string,
  reviewRemarks?: string,
): Promise<PropertyDocument> {
  const { data } = await useApi().patch<PropertyDocument>(
    `${endpoints.applications}/${applicationId}/documents/${encodeURIComponent(type)}`,
    {
      uploadStatus,
      rejectionRemarks: uploadStatus === 'Rejected' ? rejectionRemarks : undefined,
      reviewRemarks: uploadStatus === 'Verified' ? reviewRemarks || undefined : undefined,
    },
  )
  return data
}

export async function verifyAllDocumentsApi(
  applicationId: string,
  reviewRemarks?: string,
): Promise<{ verifiedCount: number; documents: PropertyDocument[] }> {
  const { data } = await useApi().post<{ verifiedCount: number; documents: PropertyDocument[] }>(
    `${endpoints.applications}/${applicationId}/documents/verify-all`,
    {
      reviewRemarks: reviewRemarks || undefined,
    },
  )
  return data
}

export async function fetchDocumentRawBlob(downloadUrl: string): Promise<Blob> {
  const { data } = await useApi().get<Blob>(downloadUrl, { responseType: 'blob' })
  return data
}

export async function fetchDocumentBlob(downloadUrl: string): Promise<string> {
  const data = await fetchDocumentRawBlob(downloadUrl)
  return URL.createObjectURL(data)
}
