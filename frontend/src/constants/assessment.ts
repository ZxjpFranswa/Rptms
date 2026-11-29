export const landClassifications = [
  'Residential',
  'Commercial',
  'Agricultural',
  'Industrial',
  'Special',
  'Timberland',
  'Mineral',
]

export const landSubClassifications = [
  '1st Class',
  '2nd Class',
  'Interior',
  'Along Highway',
]

export const magaraoBarangays = [
  'Barobaybay',
  'Bell (Poblacion)',
  'Carangcang',
  'Carigsa',
  'Casuray',
  'Monserrat (Poblacion)',
  'Ponong',
  'San Francisco (Poblacion)',
  'San Isidro (Poblacion)',
  'San Juan (Poblacion)',
  'San Miguel',
  'San Pantaleon (Poblacion)',
  'Santa Lucia (Poblacion)',
  'Santa Rosa',
  'Santo Tomas (Poblacion)',
]

export const plantSpeciesOptions = [
  'Abaca',
  'Bamboo',
  'Banana',
  'Cacao',
  'Citrus / Calamansi',
  'Coconut',
  'Coffee',
  'Gmelina',
  'Guava',
  'Jackfruit (Langka)',
  'Lanzones',
  'Mahogany',
  'Mango',
  'Narra',
  'Papaya',
  'Pili',
  'Rambutan',
  'Rubber',
  'Santol',
]

export const plantAssessmentUnits = ['Tree', 'Plant', 'Clump', 'Hill', 'Hectare'] as const

export const plantAgeBrackets = [
  { label: '0-10', min_age: 0, max_age: 10 },
  { label: '10-20', min_age: 10, max_age: 20 },
  { label: '20-30', min_age: 20, max_age: 30 },
  { label: '30-40', min_age: 30, max_age: 40 },
  { label: '40-50', min_age: 40, max_age: 50 },
  { label: '50-60', min_age: 50, max_age: 60 },
  { label: '60-70', min_age: 60, max_age: 70 },
  { label: '70-80', min_age: 70, max_age: 80 },
  { label: '80-90', min_age: 80, max_age: 90 },
  { label: '90-100', min_age: 90, max_age: 100 },
  { label: '100+', min_age: 100, max_age: 65535 },
] as const

export const standardModifierGroups = [
  'Location & Access',
  'Topography & Elevation',
  'Hazards & Risks',
  'Market & Economic Factors',
  'Structural Conditions (for buildings)',
]

export const actualUseOptions = [
  'Residential',
  'Commercial',
  'Agricultural',
  'Industrial',
  'Special - Educational (Schools)',
  'Special - Cultural / Scientific',
  'Special - Hospital',
  'Special - Local Water Districts',
  'Special - Government / Religious (Exempt)',
]

export const buildingStructuralTypes = [
  'Type I - Reinforced Concrete',
  'Type II - Semi-Concrete',
  'Type III - Strong Wood',
  'Type IV - Light Materials / Nipa / Bamboo',
]

export const plantBearingStatuses = ['Bearing', 'Non-bearing', 'N/A'] as const

export const plantAgeBracketLabels = [
  '0-10 years',
  '10-20 years',
  '20-30 years',
  '30-40 years',
  '40-50 years',
  '50-60 years',
  '60-70 years',
  '70-80 years',
  '80-90 years',
  '90-100 years',
  '100 years+',
] as const

export function ageYearsForPlantBracket(bracket: string): number {
  const trimmed = (bracket || '').trim()
  if (trimmed.includes('+')) return 100
  const match = trimmed.match(/(\d+)\s*-\s*(\d+)/)
  if (match) {
    return (Number(match[1]) + Number(match[2])) / 2
  }
  return 15
}
