import {
  ACCEPTED_DOCUMENT_EXTENSIONS,
  ACCEPTED_DOCUMENT_MIME_TYPES,
  BUILDING_DOCUMENT_TYPES,
  DOCUMENT_TYPES,
  MAX_DOCUMENT_SIZE_BYTES,
  PLANTS_TREES_CONDITIONAL_DOCUMENT_TYPES,
  applicableDocumentTypesFor,
  baseDocumentType,
  documentSlotIndex,
  indexedDocumentType,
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

export function mergeDocumentsFromServer(serverDocs?: PropertyDocument[] | null): PropertyDocument[] {
  const empty = createEmptyDocuments()
  if (!serverDocs?.length) return empty

  const merged = empty.map((slot) => {
    const existing = serverDocs.find((d) => d.type === slot.type)
    return existing ? { ...slot, ...existing, previewUrl: undefined } : slot
  })

  const seen = new Set(merged.map((d) => d.type))
  for (const doc of serverDocs) {
    if (!seen.has(doc.type)) {
      merged.push({ ...doc, previewUrl: undefined })
      seen.add(doc.type)
    }
  }

  return merged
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
  buildingCount = 1,
): string[] {
  const required = requiredDocumentTypesFor(
    titleType,
    taxExempt,
    isOwnerDeclarant,
    checklistVersion,
    propertyKind,
    buildingCount,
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
  buildingCount = 1,
): string[] {
  const required = requiredDocumentTypesFor(
    titleType,
    taxExempt,
    isOwnerDeclarant,
    checklistVersion,
    propertyKind,
    buildingCount,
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
  buildingCount?: number
  plantsTreesCount?: number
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
    !!opts.hasPlantsTrees || (opts.plantsTreesCount ?? 0) > 0,
    opts.buildingCount ?? 1,
    opts.plantsTreesCount ?? (opts.hasPlantsTrees ? 1 : 0),
  )

  const byType = new Map<string, PropertyDocument>()
  for (const d of docs) {
    byType.set(d.type, d)
  }

  const applicableSet = new Set<string>(applicableOrder)

  // Collect extra indexed files (e.g., Title #2, Survey Plan #2, Building Plans #3) so they appear right after their base slot
  const extrasByBase = new Map<string, PropertyDocument[]>()
  for (const d of docs) {
    if (applicableSet.has(d.type) || d.uploadStatus === 'Pending') continue
    const idx = documentSlotIndex(d.type)
    if (idx !== null) {
      const base = baseDocumentType(d.type)
      const list = extrasByBase.get(base) ?? []
      list.push(d)
      extrasByBase.set(base, list)
    }
  }
  for (const list of extrasByBase.values()) {
    list.sort((a, b) => (documentSlotIndex(a.type) ?? 1) - (documentSlotIndex(b.type) ?? 1))
  }

  // Track the last index in applicableOrder for each base type so extras appear immediately after all declared slots of that base type
  const lastApplicableIndexByBase = new Map<string, number>()
  applicableOrder.forEach((type, i) => {
    lastApplicableIndexByBase.set(baseDocumentType(type), i)
  })

  const ordered: PropertyDocument[] = []
  const seen = new Set<string>()

  applicableOrder.forEach((type, i) => {
    const found = byType.get(type) ?? { type, uploadStatus: 'Pending' as const }
    ordered.push(found)
    seen.add(type)

    const base = baseDocumentType(type)
    if (lastApplicableIndexByBase.get(base) === i && extrasByBase.has(base)) {
      for (const extra of extrasByBase.get(base)!) {
        if (!seen.has(extra.type)) {
          ordered.push(extra)
          seen.add(extra.type)
        }
      }
    }
  })

  // Keep any non-applicable legacy document only if it already has an attached/reviewed file
  for (const d of docs) {
    if (!seen.has(d.type) && d.uploadStatus !== 'Pending') {
      ordered.push(d)
      seen.add(d.type)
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
        opts.buildingCount ?? 1,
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

export interface DocumentCardGroup {
  baseType: string
  docs: PropertyDocument[]
  supportsMultipleFiles: boolean
  itemLabelPrefix: 'Building' | 'Plants/Trees' | 'File'
  requiredCount: number
  uploadedCount: number
  verifiedCount: number
  rejectedCount: number
  overallStatus: PropertyDocument['uploadStatus']
  nextUploadType: string
  addAnotherType: string
}

const REPEATABLE_BUILDING_SET = new Set<string>(BUILDING_DOCUMENT_TYPES)
const REPEATABLE_PLANTS_SET = new Set<string>(PLANTS_TREES_CONDITIONAL_DOCUMENT_TYPES)
const ALL_DOCUMENT_BASE_SET = new Set<string>(DOCUMENT_TYPES)

export function isRepeatableDocumentBaseType(baseType: string): boolean {
  return ALL_DOCUMENT_BASE_SET.has(baseType)
}

export function groupDocumentsByBaseType(
  docs: PropertyDocument[],
  requiredTypes: string[],
): DocumentCardGroup[] {
  const requiredSet = new Set(requiredTypes)
  const map = new Map<string, PropertyDocument[]>()

  for (const doc of docs) {
    const base = baseDocumentType(doc.type)
    const list = map.get(base) ?? []
    list.push(doc)
    map.set(base, list)
  }

  const groups: DocumentCardGroup[] = []
  for (const [baseType, groupDocs] of map.entries()) {
    const supportsMultipleFiles = isRepeatableDocumentBaseType(baseType)
    const itemLabelPrefix: 'Building' | 'Plants/Trees' | 'File' = REPEATABLE_BUILDING_SET.has(baseType)
      ? 'Building'
      : REPEATABLE_PLANTS_SET.has(baseType)
        ? 'Plants/Trees'
        : 'File'

    const requiredDocsInGroup = groupDocs.filter((d) => requiredSet.has(d.type))
    const requiredCount = requiredDocsInGroup.length
    const requiredVerifiedCount = requiredDocsInGroup.filter((d) => d.uploadStatus === 'Verified').length
    const requiredUploadedCount = requiredDocsInGroup.filter(
      (d) => d.uploadStatus === 'Uploaded' || d.uploadStatus === 'Verified',
    ).length
    const uploadedCount = groupDocs.filter(
      (d) => d.uploadStatus === 'Uploaded' || d.uploadStatus === 'Verified',
    ).length
    const verifiedCount = groupDocs.filter((d) => d.uploadStatus === 'Verified').length
    const rejectedCount = groupDocs.filter((d) => d.uploadStatus === 'Rejected').length

    let overallStatus: PropertyDocument['uploadStatus'] = 'Pending'
    if (rejectedCount > 0) {
      overallStatus = 'Rejected'
    } else if (requiredCount > 0) {
      if (requiredVerifiedCount >= requiredCount && verifiedCount === uploadedCount) {
        overallStatus = 'Verified'
      } else if (requiredUploadedCount > 0 || uploadedCount > 0) {
        overallStatus = 'Uploaded'
      } else {
        overallStatus = 'Pending'
      }
    } else {
      if (uploadedCount > 0 && verifiedCount === uploadedCount) overallStatus = 'Verified'
      else if (uploadedCount > 0) overallStatus = 'Uploaded'
      else overallStatus = 'Pending'
    }

    // Determine next free or flagged slot for drag/drop or primary upload
    const firstPendingOrRejected = groupDocs.find(
      (d) => d.uploadStatus === 'Rejected' || !d.fileName,
    )

    // Determine the next unused slot index for "+ Add Another Document"
    const occupiedIndices = new Set<number>()
    for (const d of groupDocs) {
      if (d.fileName || d.uploadStatus !== 'Pending') {
        occupiedIndices.add(documentSlotIndex(d.type) ?? 1)
      }
    }
    let nextFreeIndex = 1
    while (occupiedIndices.has(nextFreeIndex) && nextFreeIndex < 50) {
      nextFreeIndex++
    }
    const addAnotherType = indexedDocumentType(baseType, nextFreeIndex)
    const nextUploadType = firstPendingOrRejected?.type ?? addAnotherType

    groups.push({
      baseType,
      docs: groupDocs,
      supportsMultipleFiles,
      itemLabelPrefix,
      requiredCount,
      uploadedCount,
      verifiedCount,
      rejectedCount,
      overallStatus,
      nextUploadType,
      addAnotherType,
    })
  }

  return groups
}
