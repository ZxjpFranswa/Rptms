export const DOCUMENT_TYPES = [
  'Title',
  'Survey Plan',
  'Tax Declaration',
  'Deed of Sale',
  'Authorization (SPA)',
  'Affidavit',
  'CENRO Certification',
  'Barangay Certification',
  'Building Permit',
  'Certificate of Occupancy',
  'Building Plans',
  'Construction Specifications',
  'Agricultural / Crop Certification',
  'Exemption Document',
  'Government ID',
  'Ocular Inspection Report',
] as const

export const TITLED_REQUIRED_DOCUMENT_TYPES = [
  'Title',
  'Survey Plan',
] as const

export const TITLED_CONDITIONAL_DOCUMENT_TYPES = [
  'Tax Declaration',
  'Deed of Sale',
  'Authorization (SPA)',
] as const

export const UNTITLED_REQUIRED_DOCUMENT_TYPES = [
  'Affidavit',
  'Survey Plan',
] as const

export const UNTITLED_CONDITIONAL_DOCUMENT_TYPES = [
  'CENRO Certification',
  'Barangay Certification',
  'Deed of Sale',
] as const

export const BUILDING_CONDITIONAL_DOCUMENT_TYPES = [
  'Building Permit',
  'Certificate of Occupancy',
] as const

export const BUILDING_REQUIRED_DOCUMENT_TYPES = [
  'Building Plans',
  'Construction Specifications',
] as const

export const BUILDING_DOCUMENT_TYPES = [
  ...BUILDING_CONDITIONAL_DOCUMENT_TYPES,
  ...BUILDING_REQUIRED_DOCUMENT_TYPES,
] as const

export const PLANTS_TREES_CONDITIONAL_DOCUMENT_TYPES = [
  'Agricultural / Crop Certification',
] as const

export const TITLE_TYPES = [
  'TCT',
  'OCT',
  'Untitled',
] as const

export const PROPERTY_KINDS = [
  'Land',
  'Land with Improvements',
] as const

export const OWNER_TYPES = [
  'Individual',
  'Corporation',
  'Government',
  'Religious / Charitable',
  'Estate / Heirs',
  'Co-Ownership',
] as const

export const DECLARANT_CAPACITIES = [
  'Owner',
  'Authorized Representative',
  'Administrator',
  'Executor',
  'Attorney-in-Fact',
  'Co-Owner',
  'Corporate Officer',
] as const

export const VALID_GOVERNMENT_ID_TYPES = [
  'PhilSys National ID',
  "Driver's License",
  'Philippine Passport',
  'UMID / SSS / GSIS ID',
  'PRC ID',
  'Postal ID',
  "Voter's ID",
  'Senior Citizen ID',
  'BIR TIN ID',
  'Barangay / LGU Clearance ID',
] as const

export const PROPERTY_TYPES = [
  'Residential',
  'Commercial',
  'Agricultural',
  'Industrial',
  'Special',
  'Timberland',
  'Mineral',
] as const

export const PIN_REGEX = /^\d{3}-\d{2}-\d{3,4}-\d{2,3}(?:-\d{2,3})?(?:-\d{3,4})?$/

export function isValidPinFormat(pin?: string | null): boolean {
  const trimmed = (pin || '').trim()
  if (!trimmed) return true
  return PIN_REGEX.test(trimmed)
}

export function isNonIndividualOwnerType(ownerType?: string | null): boolean {
  const normalized = (ownerType || 'Individual').trim().toLowerCase()
  return normalized !== '' && normalized !== 'individual'
}

/**
 * Validates Philippine mobile (09XX / +639XX) or landline numbers.
 * Allows digits, spaces, hyphens, parentheses, and optional leading '+', requiring 7 to 15 digits.
 */
export function isValidPhilippineContact(contact?: string | null): boolean {
  const trimmed = (contact || '').trim()
  if (!trimmed) return false
  if (!/^[+\d][\d\s\-()]{5,48}$/.test(trimmed)) return false
  const digits = trimmed.replace(/\D/g, '')
  return digits.length >= 7 && digits.length <= 15
}

/**
 * Optional Philippine BIR TIN validation: 9 digits (XXX-XXX-XXX) or 12 digits (XXX-XXX-XXX-XXX).
 */
export function isValidTinFormat(tin?: string | null): boolean {
  const trimmed = (tin || '').trim()
  if (!trimmed) return true
  if (!/^[\d-]+$/.test(trimmed)) return false
  const digits = trimmed.replace(/\D/g, '')
  return digits.length === 9 || digits.length === 12
}

export function normalizeTinDigits(tin?: string | null): string {
  return (tin || '').replace(/\D/g, '')
}

export function toAreaSqm(area: number | string | null | undefined, unit?: string | null): number {
  const numeric = Number(area ?? 0)
  if (!Number.isFinite(numeric) || numeric <= 0) return 0
  const isHectares = (unit || 'sq.m').trim().toLowerCase() === 'hectares'
  return isHectares ? Math.round(numeric * 10000 * 100) / 100 : Math.round(numeric * 100) / 100
}

export function formatAreaDisplay(
  area: number | string | null | undefined,
  unit?: string | null,
): string {
  const numeric = Number(area ?? 0)
  if (!Number.isFinite(numeric) || numeric <= 0) return ''
  const resolvedUnit = (unit || 'sq.m').trim().toLowerCase() === 'hectares' ? 'hectares' : 'sq.m'
  if (resolvedUnit === 'hectares') {
    const haText = numeric.toLocaleString('en-PH', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 4,
    })
    const sqmText = toAreaSqm(numeric, 'hectares').toLocaleString('en-PH', {
      maximumFractionDigits: 2,
    })
    return `${haText} hectares (${sqmText} sq.m)`
  }
  return `${numeric.toLocaleString('en-PH', { maximumFractionDigits: 2 })} sq.m`
}

export function todayIsoDate(): string {
  const now = new Date()
  const y = now.getFullYear()
  const m = String(now.getMonth() + 1).padStart(2, '0')
  const d = String(now.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}

export const DOCUMENT_STATUS_LABELS: Record<string, string> = {
  Pending: 'Not Uploaded',
  Uploaded: 'For Initial Verification',
  Verified: 'Accepted',
  Rejected: 'Returned for Correction',
}

export function formatDocumentStatusLabel(
  status?: string | null,
  context?: { applicationStatus?: string | null },
): string {
  if (!status || status === 'Pending') return 'Not Uploaded'
  if (status === 'Uploaded') {
    return context?.applicationStatus === 'Draft' ? 'Uploaded' : 'For Initial Verification'
  }
  if (status === 'Verified') return 'Accepted'
  if (status === 'Rejected') {
    return context?.applicationStatus === 'Rejected' ? 'Rejected' : 'Returned for Correction'
  }
  return DOCUMENT_STATUS_LABELS[status] || status.replace(/_/g, ' ')
}

export type DocumentCategoryGroup = 'land' | 'building' | 'plants' | 'supporting'

export interface DocumentDisplayMeta {
  type: string
  displayName: string
  shortDescription: string
  category: DocumentCategoryGroup
  conditionalNote?: string
}

export const DOCUMENT_DISPLAY_META: Record<string, DocumentDisplayMeta> = {
  Title: {
    type: 'Title',
    displayName: 'Certified True Copy of TCT/OCT',
    shortDescription: 'For titled property registration.',
    category: 'land',
  },
  Affidavit: {
    type: 'Affidavit',
    displayName: 'Affidavit of Ownership and Possession',
    shortDescription: "To establish the claimant's declared basis of ownership or possession, subject to office rules.",
    category: 'land',
  },
  'Survey Plan': {
    type: 'Survey Plan',
    displayName: 'Approved Survey Plan / Lot Plan',
    shortDescription: "Required for all property registrations to establish the parcel's technical description and boundaries.",
    category: 'land',
  },
  'Tax Declaration': {
    type: 'Tax Declaration',
    displayName: 'Latest Tax Declaration',
    shortDescription: 'If previously declared or available.',
    category: 'land',
  },
  'Deed of Sale': {
    type: 'Deed of Sale',
    displayName: 'Deed of Sale / Deed of Conveyance',
    shortDescription: 'If recently acquired or ownership is based on a conveyance.',
    category: 'land',
  },
  'Authorization (SPA)': {
    type: 'Authorization (SPA)',
    displayName: 'Special Power of Attorney (SPA)',
    shortDescription: 'If another person represents the property owner.',
    category: 'land',
  },
  'CENRO Certification': {
    type: 'CENRO Certification',
    displayName: 'DENR/CENRO Certification',
    shortDescription: 'When necessary to establish land classification or legal status.',
    category: 'land',
  },
  'Barangay Certification': {
    type: 'Barangay Certification',
    displayName: 'Barangay Certification',
    shortDescription: 'When additional evidence of actual possession or occupancy is required.',
    category: 'land',
  },
  'Building Permit': {
    type: 'Building Permit',
    displayName: 'Building Permit',
    shortDescription: 'If applicable to the construction.',
    category: 'building',
  },
  'Certificate of Occupancy': {
    type: 'Certificate of Occupancy',
    displayName: 'Certificate of Occupancy',
    shortDescription: 'If applicable and issued.',
    category: 'building',
  },
  'Building Plans': {
    type: 'Building Plans',
    displayName: 'Building Plans / Floor Plans',
    shortDescription: 'Required for properties with buildings or permanent improvements to verify layout and floor area.',
    category: 'building',
  },
  'Construction Specifications': {
    type: 'Construction Specifications',
    displayName: 'Construction Cost / Building Specifications',
    shortDescription: 'For collecting the necessary construction and improvement details; supporting documents may vary.',
    category: 'building',
  },
  'Agricultural / Crop Certification': {
    type: 'Agricultural / Crop Certification',
    displayName: 'Agricultural / Crop Certification (MAO / PCA / DENR)',
    shortDescription: 'Optional certification from MAO, PCA (coconut), or DENR (timber plantation) supporting declared trees or crops.',
    category: 'plants',
  },
  'Exemption Document': {
    type: 'Exemption Document',
    displayName: 'Tax Exemption Supporting Document',
    shortDescription: 'Proof of statutory exemption under RA 7160 Sec. 234 (when claiming exemption).',
    category: 'supporting',
  },
  'Government ID': {
    type: 'Government ID',
    displayName: 'Valid Government ID',
    shortDescription: 'Legacy supporting government-issued photo ID.',
    category: 'supporting',
  },
  'Ocular Inspection Report': {
    type: 'Ocular Inspection Report',
    displayName: 'Ocular Inspection Report',
    shortDescription: 'Field inspection verification report.',
    category: 'supporting',
  },
}

export function baseDocumentType(type: string): string {
  return type.trim().replace(/\s+#\d+$/, '')
}

export function documentSlotIndex(type: string): number | null {
  const match = type.trim().match(/\s+#(\d+)$/)
  if (!match) return null
  const idx = parseInt(match[1], 10)
  return Number.isFinite(idx) && idx >= 2 ? idx : null
}

export function indexedDocumentType(baseType: string, index: number): string {
  return index <= 1 ? baseType : `${baseType} #${index}`
}

export function getDocumentDisplayMeta(
  type: string,
  titleType?: string | null,
  counts?: { buildingCount?: number; plantsTreesCount?: number },
): DocumentDisplayMeta {
  const baseKey = baseDocumentType(type)
  const slotIdx = documentSlotIndex(type)
  const base = DOCUMENT_DISPLAY_META[baseKey]
  const normalized = (titleType || '').trim().toUpperCase()
  const isUntitled = normalized === 'UNTITLED'

  const fileSuffix = slotIdx !== null ? ` (File #${slotIdx})` : ''

  if (baseKey === 'Title' && base) {
    if (normalized === 'TCT') {
      return { ...base, type, displayName: `Certified True Copy of TCT${fileSuffix}` }
    }
    if (normalized === 'OCT') {
      return { ...base, type, displayName: `Certified True Copy of OCT${fileSuffix}` }
    }
  }

  if (isUntitled && base) {
    if (baseKey === 'Survey Plan') {
      return {
        ...base,
        type,
        displayName: `${base.displayName}${fileSuffix}`,
        shortDescription: "Required to establish the untitled parcel's technical description and adjoining boundaries.",
      }
    }
    if (baseKey === 'Deed of Sale') {
      return {
        ...base,
        type,
        displayName: `Deed of Conveyance / Other Supporting Documents${fileSuffix}`,
        shortDescription: 'If the claimant acquired or succeeded to the property through a documented transaction.',
      }
    }
  }

  if (base) {
    let suffix = ''
    if (base.category === 'building') {
      if (slotIdx !== null) {
        suffix = ` (Building #${slotIdx})`
      } else if ((counts?.buildingCount ?? 1) > 1) {
        suffix = ' (Building #1)'
      }
    } else if (base.category === 'plants') {
      if (slotIdx !== null) {
        suffix = ` (Plants/Trees #${slotIdx})`
      } else if ((counts?.plantsTreesCount ?? 1) > 1) {
        suffix = ' (Plants/Trees #1)'
      }
    } else if (slotIdx !== null) {
      suffix = fileSuffix
    }
    return {
      ...base,
      type,
      displayName: `${base.displayName}${suffix}`,
    }
  }

  return {
    type,
    displayName: type,
    shortDescription: 'Supporting registration document.',
    category: 'supporting',
  }
}

/**
 * Dynamic required documents for Property Registration:
 *
 * Checklist v2 (default for new registrations):
 * - Titled Property (TCT/OCT): Title, Survey Plan
 * - Untitled Property: Affidavit, Survey Plan
 * - Building / Improvement (Land with Improvements): adds Building Plans, Construction Specifications
 * - Non-owner declarant: adds Authorization (SPA)
 * - Properties claiming tax exemption: adds Exemption Document
 *
 * Checklist v1 (legacy compatibility):
 * - Government ID + (Affidavit if Untitled else Title) + (Exemption Document if taxExempt)
 */
export function requiredDocumentTypesFor(
  titleType?: string | null,
  taxExempt = false,
  isOwnerDeclarant = true,
  checklistVersion = 2,
  propertyKind?: string | null,
  buildingCount = 1,
): string[] {
  const isUntitled = (titleType || '').trim().toLowerCase() === 'untitled'
  const hasBuilding = (propertyKind || 'Land').trim().toLowerCase() === 'land with improvements'
  const resolvedBuildingCount = hasBuilding ? Math.max(1, Math.min(50, Math.floor(buildingCount) || 1)) : 0

  if (checklistVersion <= 1) {
    const legacy = ['Government ID', isUntitled ? 'Affidavit' : 'Title']
    if (taxExempt) legacy.push('Exemption Document')
    return legacy
  }

  const required: string[] = isUntitled
    ? [...UNTITLED_REQUIRED_DOCUMENT_TYPES]
    : [...TITLED_REQUIRED_DOCUMENT_TYPES]

  if (resolvedBuildingCount > 0) {
    for (let i = 1; i <= resolvedBuildingCount; i++) {
      for (const bType of BUILDING_REQUIRED_DOCUMENT_TYPES) {
        const slot = indexedDocumentType(bType, i)
        if (!required.includes(slot)) required.push(slot)
      }
    }
  }

  if (!isOwnerDeclarant && !required.includes('Authorization (SPA)')) {
    required.push('Authorization (SPA)')
  }

  if (taxExempt && !required.includes('Exemption Document')) {
    required.push('Exemption Document')
  }

  return required
}

/**
 * Exact ordered list of applicable document types (Required + Conditional)
 * shown for the selected Title Type and Property Kind.
 */
export function applicableDocumentTypesFor(
  titleType?: string | null,
  taxExempt = false,
  isOwnerDeclarant = true,
  checklistVersion = 2,
  propertyKind?: string | null,
  hasPlantsTrees = false,
  buildingCount = 1,
  plantsTreesCount = 0,
): string[] {
  const isUntitled = (titleType || '').trim().toLowerCase() === 'untitled'
  const hasBuilding = (propertyKind || 'Land').trim().toLowerCase() === 'land with improvements'
  const resolvedBuildingCount = hasBuilding ? Math.max(1, Math.min(50, Math.floor(buildingCount) || 1)) : 0
  const resolvedPlantsCount = hasPlantsTrees
    ? Math.max(1, Math.min(50, Math.floor(plantsTreesCount) || 1))
    : Math.max(0, Math.min(50, Math.floor(plantsTreesCount) || 0))

  const slots: string[] = isUntitled
    ? [...UNTITLED_REQUIRED_DOCUMENT_TYPES, ...UNTITLED_CONDITIONAL_DOCUMENT_TYPES]
    : [...TITLED_REQUIRED_DOCUMENT_TYPES, ...TITLED_CONDITIONAL_DOCUMENT_TYPES]

  if (checklistVersion <= 1 && !slots.includes('Government ID')) {
    slots.unshift('Government ID')
  }

  if (!isOwnerDeclarant && !slots.includes('Authorization (SPA)')) {
    slots.push('Authorization (SPA)')
  }

  if (taxExempt && !slots.includes('Exemption Document')) {
    slots.push('Exemption Document')
  }

  if (resolvedBuildingCount > 0) {
    for (let i = 1; i <= resolvedBuildingCount; i++) {
      for (const bType of [...BUILDING_REQUIRED_DOCUMENT_TYPES, ...BUILDING_CONDITIONAL_DOCUMENT_TYPES]) {
        const slot = indexedDocumentType(bType, i)
        if (!slots.includes(slot)) slots.push(slot)
      }
    }
  }

  if (resolvedPlantsCount > 0) {
    for (let i = 1; i <= resolvedPlantsCount; i++) {
      for (const pType of PLANTS_TREES_CONDITIONAL_DOCUMENT_TYPES) {
        const slot = indexedDocumentType(pType, i)
        if (!slots.includes(slot)) slots.push(slot)
      }
    }
  }

  return slots
}

export function situationalDocumentTypesFor(
  titleType?: string | null,
  taxExempt = false,
  isOwnerDeclarant = true,
  checklistVersion = 2,
  propertyKind?: string | null,
  hasPlantsTrees = false,
  buildingCount = 1,
  plantsTreesCount = 0,
): string[] {
  const required = requiredDocumentTypesFor(
    titleType,
    taxExempt,
    isOwnerDeclarant,
    checklistVersion,
    propertyKind,
    buildingCount,
  )
  const applicable = applicableDocumentTypesFor(
    titleType,
    taxExempt,
    isOwnerDeclarant,
    checklistVersion,
    propertyKind,
    hasPlantsTrees,
    buildingCount,
    plantsTreesCount,
  )
  return applicable.filter((type) => !required.includes(type))
}

export const REQUIRED_DOCUMENT_TYPES = ['Title', 'Survey Plan'] as const

export const ABSOLUTE_REQUIRED_DOCUMENT_TYPES = ['Survey Plan'] as const

export type DocumentRequirementMode = 'absolute' | 'conditional_required' | 'conditional_optional'

export interface DocumentRequirementMeta {
  mode: DocumentRequirementMode
  badgeLabel: string
  shortLabel: string
  triggerReason: string
}

export function getDocumentRequirementMeta(
  type: string,
  opts: {
    titleType?: string | null
    propertyKind?: string | null
    taxExempt?: boolean
    isOwnerDeclarant?: boolean
    checklistVersion?: number
    buildingCount?: number
  } = {},
): DocumentRequirementMeta {
  const baseKey = baseDocumentType(type)
  const titleType = (opts.titleType || '').trim()
  const isUntitled = titleType.toLowerCase() === 'untitled'
  const hasBuilding = (opts.propertyKind || 'Land').trim().toLowerCase() === 'land with improvements'
  const isOwnerDeclarant = opts.isOwnerDeclarant ?? true
  const taxExempt = !!opts.taxExempt
  const checklistVersion = opts.checklistVersion ?? 2

  const required = requiredDocumentTypesFor(
    titleType,
    taxExempt,
    isOwnerDeclarant,
    checklistVersion,
    opts.propertyKind ?? 'Land',
    opts.buildingCount ?? 1,
  )

  if (required.includes(type)) {
    if (
      checklistVersion >= 2 &&
      (ABSOLUTE_REQUIRED_DOCUMENT_TYPES as readonly string[]).includes(baseKey)
    ) {
      return {
        mode: 'absolute',
        badgeLabel: 'Required',
        shortLabel: 'Required',
        triggerReason: 'Always required for every property registration.',
      }
    }

    if (checklistVersion <= 1 && baseKey === 'Government ID') {
      return {
        mode: 'absolute',
        badgeLabel: 'Required',
        shortLabel: 'Required',
        triggerReason: 'Required for legacy Checklist v1 registrations.',
      }
    }

    let triggerReason = 'Required for this filing configuration.'
    if (baseKey === 'Title') {
      triggerReason = `Required because Ownership Type is ${titleType.toUpperCase() || 'Titled'}.`
    } else if (baseKey === 'Affidavit') {
      triggerReason = 'Required because Ownership Type is Untitled.'
    } else if (baseKey === 'Building Plans' || baseKey === 'Construction Specifications') {
      triggerReason = 'Required because Land with Improvements is declared.'
    } else if (baseKey === 'Authorization (SPA)') {
      triggerReason = 'Required because filing is made by a Representative / Non-Individual Owner.'
    } else if (baseKey === 'Exemption Document') {
      triggerReason = 'Required because Tax Exemption (RA 7160 Sec. 234) is claimed.'
    }

    return {
      mode: 'conditional_required',
      badgeLabel: 'Required',
      shortLabel: 'Required',
      triggerReason,
    }
  }

  let optionalReason = 'Optional supporting document if applicable.'
  if (baseKey === 'Tax Declaration') {
    optionalReason = 'Optional — attach if the parcel was previously declared.'
  } else if (baseKey === 'Deed of Sale') {
    optionalReason = 'Optional — attach if ownership is based on a deed of sale or conveyance.'
  } else if (baseKey === 'Authorization (SPA)') {
    optionalReason = 'Optional when the registered owner files personally.'
  } else if (baseKey === 'CENRO Certification' || baseKey === 'Barangay Certification') {
    optionalReason = isUntitled
      ? 'Optional supporting evidence for untitled parcel classification or possession.'
      : 'Optional supporting certification.'
  } else if (baseKey === 'Building Permit' || baseKey === 'Certificate of Occupancy') {
    optionalReason = hasBuilding
      ? 'Optional building compliance reference if issued.'
      : 'Optional supporting document.'
  } else if (baseKey === 'Agricultural / Crop Certification') {
    optionalReason = 'Optional — attach MAO, PCA (coconut), or DENR plantation certification if applicable for declared plants/trees.'
  }

  return {
    mode: 'conditional_optional',
    badgeLabel: 'Conditional · Optional',
    shortLabel: 'Optional',
    triggerReason: optionalReason,
  }
}

export const MAX_DOCUMENT_SIZE_BYTES = 10 * 1024 * 1024 // 10MB

export const ACCEPTED_DOCUMENT_EXTENSIONS = ['.pdf', '.jpg', '.jpeg', '.png', '.webp'] as const

export const ACCEPTED_DOCUMENT_MIME_TYPES = [
  'application/pdf',
  'image/jpeg',
  'image/jpg',
  'image/png',
  'image/webp',
] as const

const FILENAME_SLOT_PATTERNS: Array<{ type: string; pattern: RegExp }> = [
  { type: 'Title', pattern: /(?:^|[\s._-])(tct|oct|title|transfer[\s._-]?cert|original[\s._-]?cert|patent)(?:$|[\s._-])/i },
  { type: 'Survey Plan', pattern: /(?:^|[\s._-])(survey|lot[\s._-]?plan|psd|pcs|cad|tech[\s._-]?desc|subd[\s._-]?plan)(?:$|[\s._-])/i },
  { type: 'Authorization (SPA)', pattern: /(?:^|[\s._-])(spa|special[\s._-]?power|power[\s._-]?of[\s._-]?attorney|authorization|auth[\s._-]?letter|sec[\s._-]?cert|board[\s._-]?res)(?:$|[\s._-])/i },
  { type: 'Affidavit', pattern: /(?:^|[\s._-])(affidavit|possession|ownership[\s._-]?aff)(?:$|[\s._-])/i },
  { type: 'Tax Declaration', pattern: /(?:^|[\s._-])(tax[\s._-]?dec|taxdec|td[\s._-]?\d*|arp)(?:$|[\s._-])/i },
  { type: 'Deed of Sale', pattern: /(?:^|[\s._-])(deed|conveyance|sale|donation|extrajudicial|ejs)(?:$|[\s._-])/i },
  { type: 'CENRO Certification', pattern: /(?:^|[\s._-])(cenro|denr|alienable|disposable)(?:$|[\s._-])/i },
  { type: 'Barangay Certification', pattern: /(?:^|[\s._-])(brgy|barangay|punong)(?:$|[\s._-])/i },
  { type: 'Building Permit', pattern: /(?:^|[\s._-])(bldg[\s._-]?permit|building[\s._-]?permit|permit)(?:$|[\s._-])/i },
  { type: 'Certificate of Occupancy', pattern: /(?:^|[\s._-])(occupancy|cert[\s._-]?of[\s._-]?occ)(?:$|[\s._-])/i },
  { type: 'Building Plans', pattern: /(?:^|[\s._-])(bldg[\s._-]?plan|building[\s._-]?plan|floor[\s._-]?plan|blueprint|architectural|structural[\s._-]?plan)(?:$|[\s._-])/i },
  { type: 'Construction Specifications', pattern: /(?:^|[\s._-])(spec|specifications|bill[\s._-]?of[\s._-]?mat|bom|boq|cost[\s._-]?est|const[\s._-]?cost)(?:$|[\s._-])/i },
  { type: 'Agricultural / Crop Certification', pattern: /(?:^|[\s._-])(agri|agricultural|crop|mao|pca|coconut|orchard|plantation|tree[\s._-]?cert|plant[\s._-]?cert)(?:$|[\s._-])/i },
  { type: 'Exemption Document', pattern: /(?:^|[\s._-])(exempt|exemption|sec[\s._-]?234|cooperative|cda|charitable)(?:$|[\s._-])/i },
  { type: 'Government ID', pattern: /(?:^|[\s._-])(gov[\s._-]?id|philsys|passport|driver|umid|sss|gsis|prc|postal|voter)(?:$|[\s._-])/i },
]

/**
 * Automatically infer the best matching checklist document slot from a filename
 * (e.g., "tct_delacruz.pdf" -> "Title", "survey_plan_lot4.pdf" -> "Survey Plan").
 */
export function guessDocumentSlotFromFilename(
  fileName: string,
  availableTypes: string[],
): string | null {
  if (!fileName || availableTypes.length === 0) return null
  const baseName = fileName.replace(/\.[^.]+$/, '')
  const availableSet = new Set(availableTypes)

  for (const rule of FILENAME_SLOT_PATTERNS) {
    if (availableSet.has(rule.type) && rule.pattern.test(baseName)) {
      return rule.type
    }
  }

  return null
}
