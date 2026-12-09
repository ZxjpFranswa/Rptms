import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import {
  fetchApplicationsPaginated,
  fetchApplication,
  fetchReviewsPaginated,
  fetchApplicationSummary,
  createApplication,
  updateApplication,
  deleteDraftApplication,
  fastTrackApplicationApi,
  resubmitApplication as resubmitApplicationApi,
  returnApplicationToTaxpayer as returnApplicationToTaxpayerApi,
  submitApplication as submitApplicationApi,
  approveDocumentsForEncodingApi,
  approveApplication,
  holdApplication,
  resumeReviewApplication,
  returnApplication,
  rejectApplication,
  type ApplicationsQueryParams,
  type TechnicalVerificationPayload,
} from '@/services/applicationsApi'
import { parseApiError } from '@/services/apiError'

export type PropertyStatus =
  | 'Draft'
  | 'Pending_Assessor_Review'
  | 'Pending_Intake'
  | 'Under_Review'
  | 'On_Hold'
  | 'Returned'
  | 'Rejected'
  | 'Active'

export interface PropertyDocument {
  id?: string
  type: string
  fileName?: string
  originalFileName?: string | null
  storageFolder?: string | null
  fileSize?: number
  mimeType?: string
  uploadedAt?: string
  uploaderName?: string
  uploadStatus: 'Pending' | 'Uploaded' | 'Verified' | 'Rejected'
  verifiedAt?: string
  verifierName?: string
  rejectionRemarks?: string
  reviewRemarks?: string
  documentRefNo?: string
  issuedDate?: string
  isCertifiedTrueCopy?: boolean
  version?: number
  sha256Hash?: string
  duplicateWarning?: string | null
  downloadUrl?: string
  previewUrl?: string
  dataUrl?: string
}

export interface ApplicationStatusHistoryItem {
  id: string
  fromStatus: string | null
  toStatus: string
  actorName: string
  actorRole?: string | null
  remarks: string
  createdAt: string
}

export interface DuplicateMatchItem {
  field: string
  severity: 'blocking' | 'warning'
  value: string
  applicationId?: string | null
  propertyId?: string | null
  intakeRef: string
  taxpayerName: string
  barangay: string
  status: string
  message: string
}

export interface DuplicateCheckResult {
  hasBlocking: boolean
  hasWarnings: boolean
  matches: DuplicateMatchItem[]
}

export interface ApplicationSummary {
  total: number
  queueTotal?: number
  draft: number
  pendingAssessorReview?: number
  overduePendingAssessorReview?: number
  pendingIntake?: number
  readyForFastTrack?: number
  overduePendingIntake?: number
  overdueReturned?: number
  underReview: number
  onHold: number
  returned: number
  returnedToClerk?: number
  returnedToTaxpayer?: number
  active: number
  rejected: number
  activeProperties: number
  activatedToday: number
  returnedToday: number
  rejectedToday: number
  submittedToday: number
  byBarangay: { barangay: string; count: number }[]
  timezone: string
}

export interface PaginationMeta {
  currentPage: number
  lastPage: number
  perPage: number
  total: number
}

export interface BuildingDeclaration {
  classification: string
  actualUse: string
  structuralType: string
  floors: number | string
  buildingArea: number | string
  yearBuilt: number | string
}

export interface PlantTreeDeclaration {
  plantKind: string
  customPlantKind?: string | null
  ageBracket: string
  bearingStatus: 'Bearing' | 'Non-bearing' | 'N/A'
  quantity: number | string
}

export interface PropertyApplication {
  id: string
  intakeRef: string
  transactionType?: string
  submissionChannel?: 'counter' | 'taxpayer_portal' | string
  taxpayerId?: string | null
  taxpayerIsShared?: boolean
  propertyId?: string | null
  taxpayerName: string
  propertyType: string
  barangay: string
  submissionDate: string
  status: PropertyStatus
  lastAssessorAction?: string
  lastAction?: string
  lastActorRole?: string
  remarks?: string
  correctionNotes?: string
  taxExempt?: boolean
  exemptionClaimStatus?: string
  exemptionClaimedAt?: string | null
  exemptionNotes?: string
  isOwnerDeclarant?: boolean
  declarantCapacity?: string
  declarantName?: string | null
  declarantAddress?: string | null
  declarantContact?: string | null
  representativeName?: string
  representativeContact?: string
  swornStatementNo?: string
  swornStatementDate?: string
  priorRecordSearchConfirmed?: boolean
  checklistVersion?: number
  verificationStatus?: string
  intakeCompleteness?: string
  returnCount?: number
  returnTarget?: 'taxpayer' | 'clerk' | null
  createdByName?: string
  reviewedByName?: string
  docsApprovedByName?: string | null
  submittedAt?: string
  taxpayerSubmittedAt?: string | null
  taxpayerAttestedAt?: string | null
  reviewedAt?: string
  docsApprovedAt?: string | null
  approvedAt?: string
  rejectedAt?: string
  heldAt?: string | null
  holdReason?: string | null
  createdAt: string
  updatedAt: string
  requiredDocuments?: string[]
  situationalDocuments?: string[]
  propertyRecord?: {
    id: string
    pin: string
    arpNumber: string
    recordStatus: string
    taxabilityStatus: string
    exemptionClaimStatus: string
    activatedAt?: string | null
  } | null
  assessmentSummary?: {
    id: string
    status: string
    taxabilityStatus: string
    exemptionReason?: string | null
    totalMarketValue?: number
    totalAssessedValue?: number
    effectiveYear?: number
    effectiveQuarter?: number
    itemsCount?: number
    unpricedCustomPlantsCount?: number
    tdNumber?: string | null
  } | null
  taxpayer?: {
    id?: string
    ownerType?: string
    corporateName?: string | null
    lastName: string
    firstName: string
    middleName?: string | null
    suffix?: string | null
    citizenship?: string | null
    civilStatus?: string | null
    displayName?: string
    tin?: string | null
    address: string
    contact: string
    email?: string | null
  }
  property?: {
    pin: string
    arpNumber: string
    titleType?: string
    titleNumber?: string
    titleDate?: string
    propertyKind?: string
    landClassification: string
    actualUse: string
    declaredMarketValue?: string
    propertyDescription?: string
    totalArea: string
    areaUnit?: 'sq.m' | 'hectares'
    totalAreaSqm?: number
    surveyNumber?: string
    cadastralLotNo?: string
    blockNo?: string
    hasSourceConflict?: boolean
    sourceConflictNotes?: string
  }
  location?: {
    street?: string
    sitioPurok?: string
    barangay: string
    municipality: string
    province: string
    zip: string
  }
  technical?: {
    northBoundary?: string
    southBoundary?: string
    eastBoundary?: string
    westBoundary?: string
    areaMeasurement?: string
    surveyReference?: string
    buildingType?: string
    buildingClassification?: string
    buildingActualUse?: string
    floors?: string
    buildingArea?: string
    yearBuilt?: number | string | null
    buildings?: BuildingDeclaration[]
    declaredBuildingCount?: number
    plantsTrees?: PlantTreeDeclaration[]
    declaredPlantsTreesCount?: number
    pinStatus?: string
    mappingReference?: string
    ocularInspectionDate?: string
    technicalVerificationNotes?: string
    boundariesVerified?: boolean
  }
  documents?: PropertyDocument[]
  statusHistory?: ApplicationStatusHistoryItem[]
}

const emptySummary = (): ApplicationSummary => ({
  total: 0,
  queueTotal: 0,
  draft: 0,
  pendingAssessorReview: 0,
  overduePendingAssessorReview: 0,
  pendingIntake: 0,
  underReview: 0,
  onHold: 0,
  returned: 0,
  returnedToClerk: 0,
  returnedToTaxpayer: 0,
  active: 0,
  rejected: 0,
  activeProperties: 0,
  activatedToday: 0,
  returnedToday: 0,
  rejectedToday: 0,
  submittedToday: 0,
  byBarangay: [],
  timezone: 'Asia/Manila',
})

export const usePropertyStore = defineStore('property', () => {
  const registrations = ref<PropertyApplication[]>([])
  const summary = ref<ApplicationSummary>(emptySummary())
  const pagination = ref<PaginationMeta>({
    currentPage: 1,
    lastPage: 1,
    perPage: 15,
    total: 0,
  })
  const loading = ref(false)
  const summaryLoading = ref(false)
  const error = ref<string | null>(null)

  const reviewQueue = computed(() =>
    registrations.value.filter(
      (r) =>
        r.status === 'Pending_Assessor_Review' ||
        r.status === 'Under_Review' ||
        r.status === 'On_Hold',
    ),
  )

  const upsertLocal = (app: PropertyApplication) => {
    const index = registrations.value.findIndex((r) => r.id === app.id)
    if (index >= 0) {
      registrations.value[index] = app
    } else {
      registrations.value.unshift(app)
    }
  }

  const removeLocal = (id: string) => {
    registrations.value = registrations.value.filter((r) => r.id !== id)
  }

  const fetchSummary = async () => {
    summaryLoading.value = true
    try {
      summary.value = await fetchApplicationSummary()
      return summary.value
    } catch (e) {
      error.value = parseApiError(e).message
      throw e
    } finally {
      summaryLoading.value = false
    }
  }

  const fetchRegistrations = async (params?: ApplicationsQueryParams) => {
    loading.value = true
    error.value = null
    try {
      const res = await fetchApplicationsPaginated(params)
      registrations.value = res.data
      pagination.value = res.meta
      return res
    } catch (e) {
      error.value = parseApiError(e).message
      throw e
    } finally {
      loading.value = false
    }
  }

  const fetchReviewQueue = async (params?: Omit<ApplicationsQueryParams, 'review'>) => {
    loading.value = true
    error.value = null
    try {
      const res = await fetchReviewsPaginated(params)
      registrations.value = res.data
      pagination.value = res.meta
      return res
    } catch (e) {
      error.value = parseApiError(e).message
      throw e
    } finally {
      loading.value = false
    }
  }

  const getRegistrationById = (id: string) => registrations.value.find((r) => r.id === id)

  const fetchRegistrationById = async (id: string) => {
    const app = await fetchApplication(id)
    upsertLocal(app)
    return app
  }

  const patchRegistration = async (id: string, patch: Record<string, unknown>) => {
    const updated = await updateApplication(id, patch)
    upsertLocal(updated)
    return updated
  }

  const addRegistration = async (data: Record<string, unknown>, asDraft = false) => {
    const reg = await createApplication(data, asDraft)
    upsertLocal(reg)
    return reg
  }

  const deleteDraft = async (id: string) => {
    await deleteDraftApplication(id)
    removeLocal(id)
  }

  const submitDraft = async (id: string) => {
    const reg = await submitApplicationApi(id)
    upsertLocal(reg)
    return reg
  }

  const fastTrackApplication = async (id: string, remarks?: string) => {
    const reg = await fastTrackApplicationApi(id, remarks)
    upsertLocal(reg)
    return reg
  }

  const resubmitApplication = async (id: string, correctionNotes: string) => {
    const reg = await resubmitApplicationApi(id, correctionNotes)
    upsertLocal(reg)
    return reg
  }

  const returnToTaxpayer = async (id: string, reason: string) => {
    const reg = await returnApplicationToTaxpayerApi(id, reason)
    upsertLocal(reg)
    return reg
  }

  const assessorApproveDocuments = async (id: string, remarks?: string) => {
    const reg = await approveDocumentsForEncodingApi(id, remarks)
    upsertLocal(reg)
    return reg
  }

  const assessorApprove = async (
    id: string,
    remarks: string,
    pin?: string,
    arpNumber?: string,
    technicalVerification?: TechnicalVerificationPayload,
  ) => {
    const reg = await approveApplication(id, remarks, pin, arpNumber, technicalVerification)
    upsertLocal(reg)
    return reg
  }

  const assessorHold = async (id: string, reason: string) => {
    const reg = await holdApplication(id, reason)
    upsertLocal(reg)
    return reg
  }

  const assessorResumeReview = async (id: string, remarks?: string) => {
    const reg = await resumeReviewApplication(id, remarks)
    upsertLocal(reg)
    return reg
  }

  const assessorReturn = async (id: string, remarks: string) => {
    const reg = await returnApplication(id, remarks)
    upsertLocal(reg)
    return reg
  }

  const assessorReject = async (id: string, reason: string) => {
    const reg = await rejectApplication(id, reason)
    upsertLocal(reg)
    return reg
  }

  return {
    registrations,
    summary,
    pagination,
    loading,
    summaryLoading,
    error,
    reviewQueue,
    fetchSummary,
    fetchRegistrations,
    fetchReviewQueue,
    getRegistrationById,
    fetchRegistrationById,
    patchRegistration,
    addRegistration,
    deleteDraft,
    submitDraft,
    fastTrackApplication,
    resubmitApplication,
    returnToTaxpayer,
    assessorApproveDocuments,
    assessorApprove,
    assessorHold,
    assessorResumeReview,
    assessorReturn,
    assessorReject,
  }
})
