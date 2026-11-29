import { useApi } from '@/composables/useApi'

export interface SmvLandRate {
  id: string
  barangay: string
  classification: string
  sub_classification: string | null
  unit_value: string | number
  revision_year: number
}

export interface SmvBuildingRate {
  id: string
  structural_type: string
  unit_value: string | number
  annual_depreciation_pct: string | number
  maximum_depreciation_pct: string | number
}

export interface SmvPlantRate {
  id: string
  species: string
  description?: string | null
  unit?: string | null
  quantity: number
  min_age: number
  max_age: number
  bearing_status: 'Bearing' | 'Non-bearing' | 'N/A'
  unit_value: string | number
}

export interface SmvAssessmentLevel {
  id: string
  item_type: string
  actual_use: string
  minimum_market_value: string | number | null
  maximum_market_value: string | number | null
  assessment_level_pct: string | number
}

export interface SmvModifier {
  id: string
  key: string
  label: string
  group_name: string
  min_pct: string | number
  max_pct: string | number
  default_pct: string | number
  sort_order: number
  is_active: boolean
}

export interface SmvAdministrationData {
  land: SmvLandRate[]
  buildings: SmvBuildingRate[]
  plants: SmvPlantRate[]
  plant_bearing_addon: number
  assessment_levels: SmvAssessmentLevel[]
  modifiers: SmvModifier[]
}

export type SmvCollection = 'land' | 'buildings' | 'plants' | 'assessment-levels' | 'modifiers'

const endpoint = '/admin/smv'

export async function fetchSmvAdministrationApi(): Promise<SmvAdministrationData> {
  const { data } = await useApi().get<SmvAdministrationData>(endpoint)
  return data
}

export async function saveSmvRecordApi(
  collection: SmvCollection,
  id: string | null,
  payload: Record<string, unknown>,
): Promise<void> {
  const resourceEndpoint = `${endpoint}/${collection}${id ? `/${id}` : ''}`
  if (id) {
    await useApi().put(resourceEndpoint, payload)
  } else {
    await useApi().post(resourceEndpoint, payload)
  }
}

export async function deleteSmvRecordApi(collection: SmvCollection, id: string): Promise<void> {
  await useApi().delete(`${endpoint}/${collection}/${id}`)
}

export async function updatePlantBearingAddonApi(bearingAddon: number): Promise<number> {
  const { data } = await useApi().put<{ bearing_addon: number }>(`${endpoint}/plants/bearing-addon`, {
    bearing_addon: bearingAddon,
  })
  return Number(data.bearing_addon ?? 0)
}
