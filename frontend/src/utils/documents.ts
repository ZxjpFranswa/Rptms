import {
  ACCEPTED_DOCUMENT_EXTENSIONS,
  ACCEPTED_DOCUMENT_MIME_TYPES,
  DOCUMENT_TYPES,
  MAX_DOCUMENT_SIZE_BYTES,
  applicableDocumentTypesFor,
  requiredDocumentTypesFor,
} from '@/constants/documents'
import {
  deleteDocumentApi,
  fetchDocumentBlob,
  updateDocumentMetaApi,
  type DocumentUploadMeta,
} from '@/services/documentsApi'
import type { PropertyDocument } from '@/stores/property'

export function createEmptyDocuments(): PropertyDocument[] {
  return DOCUMENT_TYPES.map((type) => ({
    type,
    uploadStatus: 'Pending',
  }))
}

export function inferMimeType(fileName?: string, mimeType?: string): string | undefined {
  if (mimeType) return mimeType
  if (!fileName) return undefined
  const ext = fileName.split('.').pop()?.toLowerCase()
  if (ext === 'pdf') return 'application/pdf'
  if (ext === 'jpg' || ext === 'jpeg') return 'image/jpeg'
  if (ext === 'png') return 'image/png'
  if (ext === 'webp') return 'image/webp'
  return undefined
}

export function validateDocumentFile(file: File): string | null {
  const ext = `.${file.name.split('.').pop()?.toLowerCase() ?? ''}`
  const mimeOk = ACCEPTED_DOCUMENT_MIME_TYPES.includes(
    file.type as (typeof ACCEPTED_DOCUMENT_MIME_TYPES)[number],
  )
  const extOk = ACCEPTED_DOCUMENT_EXTENSIONS.includes(
    ext as (typeof ACCEPTED_DOCUMENT_EXTENSIONS)[number],
  )

  if (!mimeOk && !extOk) {
    return 'Only PDF, JPG, PNG, and WEBP files are allowed.'
  }
  if (file.size > MAX_DOCUMENT_SIZE_BYTES) {
    return 'File must be 10MB or smaller.'
  }
  return null
}

export function formatFileSize(bytes?: number): string {
  if (!bytes) return '—'
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`
}

export async function applyFileToDocument(
  doc: PropertyDocument,
  file: File,
  applicationId?: string,
  meta?: DocumentUploadMeta,
  onProgress?: (percent: number) => void,
): Promise<PropertyDocument> {
  if (doc.previewUrl) {
    URL.revokeObjectURL(doc.previewUrl)
  }

  if (!applicationId) {
    throw new Error(
      'Cannot upload document: the application draft has not been created yet. Please complete the previous steps first.',
    )
  }

  const { uploadDocumentApi } = await import('@/services/documentsApi')
  const uploaded = await uploadDocumentApi(applicationId, doc.type, file, meta, onProgress)

  return {
    ...uploaded,
    mimeType: uploaded.mimeType || inferMimeType(uploaded.fileName),
    previewUrl: undefined,
  }
}

export async function saveDocumentMetadata(
  applicationId: string,
  type: string,
  meta: DocumentUploadMeta,
): Promise<PropertyDocument> {
  return updateDocumentMetaApi(applicationId, type, meta)
}

export async function removeDocumentFile(
  doc: PropertyDocument,
  applicationId?: string,
): Promise<PropertyDocument> {
  if (doc.previewUrl) {
    URL.revokeObjectURL(doc.previewUrl)
  }

  if (applicationId && (doc.downloadUrl || doc.fileName)) {
    return await deleteDocumentApi(applicationId, doc.type)
  }

  return {
    type: doc.type,
    uploadStatus: 'Pending',
  }
}

export function clearDocumentFile(doc: PropertyDocument): PropertyDocument {
  if (doc.previewUrl) {
    URL.revokeObjectURL(doc.previewUrl)
  }
  return {
    type: doc.type,
    uploadStatus: 'Pending',
  }
}

export function documentsForStorage(docs: PropertyDocument[]): PropertyDocument[] {
  return docs.map((doc) => {
    const d = { ...doc }
    delete d.previewUrl
    delete d.dataUrl
    return d
  })
}

export async function resolveDocumentViewUrl(doc: PropertyDocument): Promise<string | undefined> {
  if (doc.previewUrl) return doc.previewUrl

  if (doc.downloadUrl) {
    try {
      return await fetchDocumentBlob(doc.downloadUrl)
    } catch {
      return undefined
    }
  }

  if (doc.dataUrl) return doc.dataUrl
  return undefined
}

export function isDocumentViewable(doc: PropertyDocument): boolean {
  return !!(doc.fileName && (doc.downloadUrl || doc.previewUrl || doc.dataUrl))
}

export async function documentForViewer(doc: PropertyDocument): Promise<PropertyDocument> {
  const mimeType = inferMimeType(doc.fileName, doc.mimeType)
  const viewUrl = await resolveDocumentViewUrl(doc)
  return {
    ...doc,
    mimeType,
    previewUrl: viewUrl,
  }
}

export function countUploadedDocuments(docs: PropertyDocument[], taxExempt = false): number {
  return docs.filter(
    (d) =>
      (d.type !== 'Exemption Document' || taxExempt) &&
      (d.uploadStatus === 'Uploaded' || d.uploadStatus === 'Verified'),
  ).length
}

/**
 * Required documents that are NOT satisfied (either Pending or Rejected).
 */
export function missingRequiredDocuments(
  docs: PropertyDocument[],
  titleType?: string | null,
  taxExempt = false,
  isOwnerDeclarant = true,
  checklistVersion = 2,
  propertyKind?: string | null,
): string[] {
  const required = requiredDocumentTypesFor(
    titleType,
    taxExempt,
    isOwnerDeclarant,
    checklistVersion,
    propertyKind,
  )
  return required.filter((type) => {
    const doc = docs.find((d) => d.type === type)
    return !doc || doc.uploadStatus === 'Pending' || doc.uploadStatus === 'Rejected'
  })
}

export function unverifiedRequiredDocuments(
  docs: PropertyDocument[],
  titleType?: string | null,
  taxExempt = false,
  isOwnerDeclarant = true,
  checklistVersion = 2,
  propertyKind?: string | null,
): string[] {
  const required = requiredDocumentTypesFor(
    titleType,
    taxExempt,
    isOwnerDeclarant,
    checklistVersion,
    propertyKind,
  )
  return required.filter((type) => {
    const doc = docs.find((d) => d.type === type)
    return !doc || doc.uploadStatus !== 'Verified'
  })
}

export function rejectedDocumentsList(docs: PropertyDocument[]): PropertyDocument[] {
  return docs.filter((d) => d.uploadStatus === 'Rejected')
}

export interface DocumentContextOptions {
  titleType?: string | null
  propertyKind?: string | null
  taxExempt?: boolean
  isOwnerDeclarant?: boolean
  checklistVersion?: number
  hasPlantsTrees?: boolean
  requiredOverride?: string[]
}

export interface DocumentSummaryStats {
  requiredTypes: string[]
  visibleDocs: PropertyDocument[]
  totalRequired: number
  requiredSatisfied: number
  requiredPending: number
  uploadedTotal: number
  forVerificationCount: number
  acceptedCount: number
  returnedCount: number
  completionPercent: number
}

export function getVisibleDocuments(
  docs: PropertyDocument[],
  opts: DocumentContextOptions = {},
): PropertyDocument[] {
  const applicableOrder = applicableDocumentTypesFor(
    opts.titleType,
    !!opts.taxExempt,
    opts.isOwnerDeclarant ?? true,
    opts.checklistVersion ?? 2,
    opts.propertyKind ?? 'Land',
    !!opts.hasPlantsTrees,
  )

  const byType = new Map<string, PropertyDocument>()
  for (const d of docs) {
    byType.set(d.type, d)
  }

  const ordered: PropertyDocument[] = []
  const seen = new Set<string>()

  for (const type of applicableOrder) {
    const found = byType.get(type) ?? { type, uploadStatus: 'Pending' as const }
    ordered.push(found)
    seen.add(type)
  }

  // Keep any non-applicable legacy document only if it already has an attached/reviewed file
  for (const d of docs) {
    if (!seen.has(d.type) && d.uploadStatus !== 'Pending') {
      ordered.push(d)
    }
  }

  return ordered
}

export function computeDocumentSummary(
  docs: PropertyDocument[],
  opts: DocumentContextOptions = {},
): DocumentSummaryStats {
  const visibleDocs = getVisibleDocuments(docs, opts)
  const requiredTypes = opts.requiredOverride?.length
    ? opts.requiredOverride
    : requiredDocumentTypesFor(
        opts.titleType,
        !!opts.taxExempt,
        opts.isOwnerDeclarant ?? true,
        opts.checklistVersion ?? 2,
        opts.propertyKind ?? 'Land',
      )

  let requiredSatisfied = 0
  let requiredPending = 0

  for (const reqType of requiredTypes) {
    const found = docs.find((d) => d.type === reqType)
    if (!found || found.uploadStatus === 'Pending') {
      requiredPending++
    } else if (found.uploadStatus === 'Uploaded' || found.uploadStatus === 'Verified') {
      requiredSatisfied++
    }
  }

  const uploadedTotal = visibleDocs.filter(
    (d) => d.uploadStatus === 'Uploaded' || d.uploadStatus === 'Verified',
  ).length
  const forVerificationCount = visibleDocs.filter((d) => d.uploadStatus === 'Uploaded').length
  const acceptedCount = visibleDocs.filter((d) => d.uploadStatus === 'Verified').length
  const returnedCount = visibleDocs.filter((d) => d.uploadStatus === 'Rejected').length
  const completionPercent =
    requiredTypes.length > 0 ? Math.round((requiredSatisfied / requiredTypes.length) * 100) : 100

  return {
    requiredTypes,
    visibleDocs,
    totalRequired: requiredTypes.length,
    requiredSatisfied,
    requiredPending,
    uploadedTotal,
    forVerificationCount,
    acceptedCount,
    returnedCount,
    completionPercent,
  }
}

export function formatShortUploadDate(iso?: string | null): string {
  if (!iso) return ''
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return iso
  return date.toLocaleDateString('en-PH', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
}

export function formatFileTypeBadge(fileName?: string, mimeType?: string): string {
  const resolved = inferMimeType(fileName, mimeType)
  if (resolved === 'application/pdf') return 'PDF'
  if (resolved === 'image/jpeg' || resolved === 'image/jpg') return 'JPG'
  if (resolved === 'image/png') return 'PNG'
  if (resolved === 'image/webp') return 'WEBP'
  const ext = fileName?.split('.').pop()?.toUpperCase()
  return ext && ext.length <= 5 ? ext : 'FILE'
}
