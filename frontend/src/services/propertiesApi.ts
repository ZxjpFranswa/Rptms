import { useApi } from '@/composables/useApi'
import { endpoints } from '@/services/api'
import type { PaginationMeta } from '@/stores/property'

export type PropertyMasterRecordStatus = 'Active' | 'On_Hold' | 'Superseded' | 'Retired'

export interface PropertyMasterRecord {
  id: string
  pin: string
  arpNumber: string
  taxpayerId?: string | null
  declaredOwnerName: string
  propertyKind: string
  barangay: string
  street: string
  sitioPurok: string
  municipality: string
  province: string
  zip: string
  titleType: string
  titleNumber: string
  titleDate: string
  surveyNumber: string
  cadastralLotNo: string
  blockNo: string
  declaredClassification: string
  declaredActualUse: string
  declaredMarketValue: number | null
  propertyDescription: string
  totalArea: number
  areaUnit: string
  northBoundary?: string | null
  southBoundary?: string | null
  eastBoundary?: string | null
  westBoundary?: string | null
  recordStatus: PropertyMasterRecordStatus
  taxabilityStatus: 'Taxable' | 'Exempt'
  exemptionClaimStatus: string
  originApplicationId?: string | null
  originIntakeRef?: string | null
  approvedByName?: string | null
  activatedAt?: string | null
  createdAt?: string | null
  updatedAt?: string | null
  latestAssessment?: {
    id: string
    status: string
    taxabilityStatus: string
    totalMarketValue: number
    totalAssessedValue: number
    tdNumber?: string | null
  } | null
}

export interface PropertiesQueryParams {
  search?: string
  barangay?: string
  classification?: string
  record_status?: string
  taxability_status?: string
  exemption_claim_status?: string
  sort_by?: string
  sort_dir?: 'asc' | 'desc'
  page?: number
  per_page?: number
}

export interface PropertiesPaginatedResponse {
  data: PropertyMasterRecord[]
  meta: PaginationMeta
}

interface RawPropertiesResponse {
  data: PropertyMasterRecord[]
  meta?: {
    current_page: number
    last_page: number
    per_page: number
    total: number
  }
}

export async function fetchPropertiesPaginated(
  params?: PropertiesQueryParams,
): Promise<PropertiesPaginatedResponse> {
  const { data } = await useApi().get<RawPropertiesResponse | PropertyMasterRecord[]>(
    endpoints.properties,
    {
      params: {
        search: params?.search || undefined,
        barangay: params?.barangay || undefined,
        classification: params?.classification || undefined,
        record_status: params?.record_status || undefined,
        taxability_status: params?.taxability_status || undefined,
        exemption_claim_status: params?.exemption_claim_status || undefined,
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

export async function fetchProperty(id: string): Promise<PropertyMasterRecord> {
  const { data } = await useApi().get<PropertyMasterRecord>(`${endpoints.properties}/${id}`)
  return data
}
