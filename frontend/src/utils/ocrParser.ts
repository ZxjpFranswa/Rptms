import {
  actualUseOptions,
  buildingStructuralTypes,
  landClassifications,
  magaraoBarangays,
} from '@/constants/assessment'
import {
  PIN_REGEX,
  guessDocumentSlotFromFilename,
  isValidPhilippineContact,
  isValidTinFormat,
  todayIsoDate,
} from '@/constants/documents'

export type OcrMode = 'clerk' | 'taxpayer'
export type OcrConfidenceLevel = 'high' | 'medium' | 'low'
export type OcrFieldSection = 'owner' | 'location' | 'property' | 'technical' | 'appraisal' | 'building'

export type OcrFieldKey =
  | 'ownerType'
  | 'corporateName'
  | 'lastName'
  | 'firstName'
  | 'middleName'
  | 'suffix'
  | 'tin'
  | 'contact'
  | 'email'
  | 'address'
  | 'barangay'
  | 'street'
  | 'sitioPurok'
  | 'pin'
  | 'arpNumber'
  | 'titleType'
  | 'titleNumber'
  | 'titleDate'
  | 'surveyNumber'
  | 'cadastralLotNo'
  | 'blockNo'
  | 'propertyKind'
  | 'landClassification'
  | 'actualUse'
  | 'totalArea'
  | 'areaUnit'
  | 'northBoundary'
  | 'southBoundary'
  | 'eastBoundary'
  | 'westBoundary'
  | 'buildingClassification'
  | 'buildingActualUse'
  | 'buildingType'
  | 'floors'
  | 'buildingArea'
  | 'yearBuilt'

export interface OcrExtractedField {
  key: OcrFieldKey
  label: string
  section: OcrFieldSection
  value: string
  confidence: OcrConfidenceLevel
  snippet?: string
}

export interface PropertyOcrParseResult {
  detectedDocType: string | null
  overallConfidence: number
  fields: OcrExtractedField[]
  rawText: string
}

export interface IdOcrSubmittedProfile {
  ownerType?: string | null
  displayName?: string | null
  firstName?: string | null
  lastName?: string | null
  middleName?: string | null
  corporateName?: string | null
  tin?: string | null
  idDocumentType?: string | null
  address?: string | null
}

export interface IdOcrCheckItem {
  key: string
  label: string
  submittedValue: string
  detectedValue: string
  status: 'match' | 'partial' | 'mismatch' | 'info'
  detail: string
}

export interface GovernmentIdOcrResult {
  verdict: 'matched' | 'partial' | 'mismatch'
  score: number
  summary: string
  detectedIdNumber: string | null
  detectedTin: string | null
  overallConfidence: number
  checks: IdOcrCheckItem[]
  rawText: string
}

const TAXPAYER_EXCLUDED_KEYS = new Set<OcrFieldKey>([
  'ownerType',
  'corporateName',
  'lastName',
  'firstName',
  'middleName',
  'suffix',
  'tin',
  'contact',
  'email',
  'address',
  'pin',
  'arpNumber',
])

const MAGARAO_BARANGAY_ALIASES: Array<{ match: RegExp; canonical: string }> = [
  { match: /\bbarobaybay\b/i, canonical: 'Barobaybay' },
  { match: /\b(?:bell(?:\s*\(poblacion\))?|poblacion\s*bell)\b/i, canonical: 'Bell (Poblacion)' },
  { match: /\bcarangcang\b/i, canonical: 'Carangcang' },
  { match: /\bcarigsa\b/i, canonical: 'Carigsa' },
  { match: /\bcasuray\b/i, canonical: 'Casuray' },
  { match: /\bmonserrat(?:\s*\(poblacion\))?\b/i, canonical: 'Monserrat (Poblacion)' },
  { match: /\bponong\b/i, canonical: 'Ponong' },
  { match: /\bsan\s+francisco(?:\s*\(poblacion\))?\b/i, canonical: 'San Francisco (Poblacion)' },
  { match: /\bsan\s+isidro(?:\s*\(poblacion\))?\b/i, canonical: 'San Isidro (Poblacion)' },
  { match: /\bsan\s+juan(?:\s*\(poblacion\))?\b/i, canonical: 'San Juan (Poblacion)' },
  { match: /\bsan\s+miguel\b/i, canonical: 'San Miguel' },
  { match: /\bsan\s+pantaleon(?:\s*\(poblacion\))?\b/i, canonical: 'San Pantaleon (Poblacion)' },
  { match: /\b(?:santa|sta\.?)\s+lucia(?:\s*\(poblacion\))?\b/i, canonical: 'Santa Lucia (Poblacion)' },
  { match: /\b(?:santa|sta\.?)\s+rosa\b/i, canonical: 'Santa Rosa' },
  { match: /\b(?:santo|sto\.?)\s+tomas(?:\s*\(poblacion\))?\b/i, canonical: 'Santo Tomas (Poblacion)' },
  // Legacy fallback only if none of the specific poblacion barangays matched
  { match: /\b(?:brgy\.?|barangay)\s+poblacion\b/i, canonical: 'Bell (Poblacion)' },
]

const CORPORATE_INDICATORS =
  /\b(inc\.?|incorporated|corp\.?|corporation|company|co\.?|ltd\.?|llc|foundation|association|cooperative|coop\.?|parish|church|diocese|municipality|republic\s+of|government|university|college|school|hospital|heirs\s+of|estate\s+of)\b/i

const COMPOUND_FILIPINO_SURNAME_PREFIXES = new Set([
  'de',
  'del',
  'dela',
  'delos',
  'la',
  'las',
  'los',
  'san',
  'santa',
  'santo',
  'sta',
  'sto',
])

const NAME_SUFFIXES = new Set(['JR', 'JR.', 'SR', 'SR.', 'II', 'III', 'IV', 'V'])

const MONTHS: Record<string, string> = {
  jan: '01',
  january: '01',
  feb: '02',
  february: '02',
  mar: '03',
  march: '03',
  apr: '04',
  april: '04',
  may: '05',
  jun: '06',
  june: '06',
  jul: '07',
  july: '07',
  aug: '08',
  august: '08',
  sep: '09',
  sept: '09',
  september: '09',
  oct: '10',
  october: '10',
  nov: '11',
  november: '11',
  dec: '12',
  december: '12',
}

const cleanLine = (value: string): string =>
  value
    .replace(/\s+/g, ' ')
    .replace(/^[\s:;,\-–—|.]+|[\s;,\-–—|.]+$/g, '')
    .trim()

const titleCase = (input: string): string =>
  input
    .toLowerCase()
    .split(/\s+/)
    .filter(Boolean)
    .map((word) => {
      if (/^(?:ii|iii|iv|v)$/i.test(word)) return word.toUpperCase()
      return word.charAt(0).toUpperCase() + word.slice(1)
    })
    .join(' ')

const toConfidence = (
  base: OcrConfidenceLevel,
  avgOcrConfidence: number,
): OcrConfidenceLevel => {
  if (avgOcrConfidence > 0 && avgOcrConfidence < 45) {
    return base === 'high' ? 'medium' : 'low'
  }
  return base
}

const parseDateToIso = (raw: string): string | null => {
  const trimmed = raw.trim()
  const today = todayIsoDate()

  // YYYY-MM-DD
  let m = trimmed.match(/\b(19\d{2}|20\d{2})[-/](\d{1,2})[-/](\d{1,2})\b/)
  if (m) {
    const iso = `${m[1]}-${m[2].padStart(2, '0')}-${m[3].padStart(2, '0')}`
    return iso <= today ? iso : null
  }

  // Month DD, YYYY (e.g. March 14, 2023)
  m = trimmed.match(
    /\b(jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|jun(?:e)?|jul(?:y)?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(19\d{2}|20\d{2})\b/i,
  )
  if (m) {
    const mon = MONTHS[m[1].toLowerCase()]
    const day = Number(m[2])
    if (mon && day >= 1 && day <= 31) {
      const iso = `${m[3]}-${mon}-${String(day).padStart(2, '0')}`
      return iso <= today ? iso : null
    }
  }

  // DD Month YYYY (e.g. 14 March 2023)
  m = trimmed.match(
    /\b(\d{1,2})(?:st|nd|rd|th)?\s+(?:day\s+of\s+)?(jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|jun(?:e)?|jul(?:y)?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)\.?,?\s+(19\d{2}|20\d{2})\b/i,
  )
  if (m) {
    const mon = MONTHS[m[2].toLowerCase()]
    const day = Number(m[1])
    if (mon && day >= 1 && day <= 31) {
      const iso = `${m[3]}-${mon}-${String(day).padStart(2, '0')}`
      return iso <= today ? iso : null
    }
  }

  // MM/DD/YYYY
  m = trimmed.match(/\b(\d{1,2})[-/](\d{1,2})[-/](19\d{2}|20\d{2})\b/)
  if (m) {
    const first = Number(m[1])
    const second = Number(m[2])
    const month = first <= 12 ? first : second <= 12 ? second : 0
    const day = first <= 12 ? second : first
    if (month >= 1 && month <= 12 && day >= 1 && day <= 31) {
      const iso = `${m[3]}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`
      return iso <= today ? iso : null
    }
  }

  return null
}

const detectPropertyDocumentSlot = (
  text: string,
  fileName?: string,
  availableSlots?: string[],
): string | null => {
  const candidates: Array<{ type: string; pattern: RegExp }> = [
    {
      type: 'Title',
      pattern:
        /\b(transfer\s+certificate\s+of\s+title|original\s+certificate\s+of\s+title|land\s+registration\s+authority|registry\s+of\s+deeds|tct\s*[-#]?\s*\d|oct\s*[-#]?\s*\d)\b/i,
    },
    {
      type: 'Survey Plan',
      pattern:
        /\b(approved\s+survey\s+plan|technical\s+description|subdivision\s+plan|cadastral\s+survey|lot\s+data\s+computation|geodetic\s+engineer|relocation\s+survey)\b/i,
    },
    {
      type: 'Tax Declaration',
      pattern:
        /\b(tax\s+declaration\s+of\s+real\s+property|declaration\s+of\s+real\s+property|td\s*no\.?\s*[:#-]?\s*\w|arp\s*no\.?\s*[:#-]?\s*\w|assessed\s+value)\b/i,
    },
    {
      type: 'Deed of Sale',
      pattern:
        /\b(deed\s+of\s+(?:absolute\s+)?sale|deed\s+of\s+donation|deed\s+of\s+conveyance|extrajudicial\s+settlement|vendor|vendee)\b/i,
    },
    {
      type: 'Affidavit',
      pattern:
        /\b(affidavit\s+of\s+ownership|affidavit\s+of\s+possession|affiant|subscribed\s+and\s+sworn)\b/i,
    },
    {
      type: 'Authorization (SPA)',
      pattern:
        /\b(special\s+power\s+of\s+attorney|attorney-in-fact|secretary'?s\s+certificate|board\s+resolution)\b/i,
    },
    {
      type: 'CENRO Certification',
      pattern: /\b(cenro|denr|alienable\s+and\s+disposable|community\s+environment)\b/i,
    },
    {
      type: 'Barangay Certification',
      pattern: /\b(barangay\s+certification|punong\s+barangay|office\s+of\s+the\s+punong)\b/i,
    },
    {
      type: 'Building Plans',
      pattern: /\b(floor\s+plan|building\s+plan|architectural\s+plan|structural\s+plan)\b/i,
    },
    {
      type: 'Building Permit',
      pattern: /\b(building\s+permit|office\s+of\s+the\s+building\s+official)\b/i,
    },
    {
      type: 'Certificate of Occupancy',
      pattern: /\b(certificate\s+of\s+occupancy|occupancy\s+permit)\b/i,
    },
    {
      type: 'Construction Specifications',
      pattern: /\b(bill\s+of\s+materials|construction\s+specifications|cost\s+estimate)\b/i,
    },
    {
      type: 'Exemption Document',
      pattern: /\b(certificate\s+of\s+exemption|ra\s*7160|sec\.?\s*234|cooperative\s+development\s+authority)\b/i,
    },
  ]

  const allowed = availableSlots?.length ? new Set(availableSlots) : null
  for (const c of candidates) {
    if ((!allowed || allowed.has(c.type)) && c.pattern.test(text)) {
      return c.type
    }
  }

  if (fileName) {
    const slotList = availableSlots?.length
      ? availableSlots
      : candidates.map((c) => c.type)
    return guessDocumentSlotFromFilename(fileName, slotList)
  }

  return null
}

const parseOwnerName = (
  rawOwner: string,
): {
  ownerType: string
  corporateName?: string
  lastName?: string
  firstName?: string
  middleName?: string
  suffix?: string
} | null => {
  let cleaned = rawOwner
    .replace(/\b(?:married\s+to|single|widow(?:ed|er)?|filipino|of\s+legal\s+age|resident\s+of|residing\s+at|with\s+address|with\s+postal).*$/i, '')
    .replace(/^(?:spouses|sps\.?|mr\.?|mrs\.?|ms\.?|engr\.?|atty\.?|dr\.?)\s+/i, '')
    .replace(/\s+and\s+.*$/i, '')
    .replace(/["'`()]/g, '')
    .trim()

  cleaned = cleanLine(cleaned)
  if (cleaned.length < 3 || /^\d+$/.test(cleaned)) return null

  if (CORPORATE_INDICATORS.test(cleaned)) {
    let ownerType = 'Corporation'
    if (/\b(municipality|republic\s+of|government|province\s+of)\b/i.test(cleaned)) {
      ownerType = 'Government'
    } else if (/\b(parish|church|diocese|foundation)\b/i.test(cleaned)) {
      ownerType = 'Religious / Charitable'
    } else if (/\b(heirs\s+of|estate\s+of)\b/i.test(cleaned)) {
      ownerType = 'Estate / Heirs'
    }
    return { ownerType, corporateName: cleaned }
  }

  // Handle "LAST, FIRST MIDDLE [SUFFIX]"
  if (cleaned.includes(',')) {
    const [rawLast, ...restParts] = cleaned.split(',')
    const last = titleCase(cleanLine(rawLast))
    const givenTokens = cleanLine(restParts.join(' '))
      .split(/\s+/)
      .filter(Boolean)
    if (!last || givenTokens.length === 0) return null

    let suffix: string | undefined
    const tail = givenTokens[givenTokens.length - 1]
    if (NAME_SUFFIXES.has(tail.toUpperCase())) {
      suffix = tail.replace(/\.$/, '')
      givenTokens.pop()
    }

    const first = givenTokens.length > 0 ? titleCase(givenTokens[0]) : ''
    const middle =
      givenTokens.length > 1 ? titleCase(givenTokens.slice(1).join(' ')) : undefined

    if (!first) return null
    return {
      ownerType: 'Individual',
      lastName: last,
      firstName: first,
      middleName: middle,
      suffix,
    }
  }

  // Handle "FIRST [MIDDLE] LAST [SUFFIX]" with Filipino compound surnames (Dela Cruz, De Los Santos, etc.)
  const tokens = cleaned.split(/\s+/).filter((t) => /[a-z]/i.test(t))
  if (tokens.length < 2) return null

  let suffix: string | undefined
  if (NAME_SUFFIXES.has(tokens[tokens.length - 1].toUpperCase())) {
    suffix = tokens.pop()!.replace(/\.$/, '')
  }
  if (tokens.length < 2) return null

  let surnameStart = tokens.length - 1
  while (
    surnameStart > 1 &&
    COMPOUND_FILIPINO_SURNAME_PREFIXES.has(
      tokens[surnameStart - 1].replace(/\./g, '').toLowerCase(),
    )
  ) {
    surnameStart--
  }

  const lastName = titleCase(tokens.slice(surnameStart).join(' '))
  const givenTokens = tokens.slice(0, surnameStart)
  if (givenTokens.length === 0) return null

  let firstName = titleCase(givenTokens[0])
  let middleName: string | undefined

  if (givenTokens.length === 2) {
    // If second token is a middle initial (e.g. "S." or "S"), treat as middleName; otherwise middleName too
    middleName = titleCase(givenTokens[1].replace(/\.$/, ''))
  } else if (givenTokens.length >= 3) {
    // e.g. "Juan Carlos S." -> First: "Juan Carlos", Middle: "S"
    middleName = titleCase(givenTokens[givenTokens.length - 1].replace(/\.$/, ''))
    firstName = titleCase(givenTokens.slice(0, -1).join(' '))
  }

  return {
    ownerType: 'Individual',
    lastName,
    firstName,
    middleName,
    suffix,
  }
}

const canonicalizeMagaraoBarangay = (text: string): string | null => {
  for (const entry of MAGARAO_BARANGAY_ALIASES) {
    if (entry.match.test(text)) {
      return entry.canonical
    }
  }
  for (const brgy of magaraoBarangays) {
    if (text.toLowerCase().includes(brgy.toLowerCase())) {
      return brgy
    }
  }
  return null
}

/**
 * Parses raw OCR text from Philippine real property documents (TCT/OCT, Survey Plan,
 * Tax Declaration, Deed of Sale, Affidavit, Building Plans) into structured wizard fields.
 */
export function parsePropertyDocumentOcr(
  rawText: string,
  options: {
    mode?: OcrMode
    fileName?: string
    avgConfidence?: number
    availableSlots?: string[]
  } = {},
): PropertyOcrParseResult {
  const mode = options.mode ?? 'clerk'
  const avgConfidence = options.avgConfidence ?? 80
  const normalizedText = rawText.replace(/\r\n/g, '\n').replace(/\t/g, ' ')
  const lines = normalizedText
    .split('\n')
    .map((l) => l.trim())
    .filter(Boolean)

  const fieldsMap = new Map<OcrFieldKey, OcrExtractedField>()

  const addField = (
    key: OcrFieldKey,
    label: string,
    section: OcrFieldSection,
    value: string | null | undefined,
    baseConfidence: OcrConfidenceLevel,
    snippet?: string,
  ) => {
    if (!value) return
    const trimmed = value.trim()
    if (!trimmed) return
    if (mode === 'taxpayer' && TAXPAYER_EXCLUDED_KEYS.has(key)) return
    if (fieldsMap.has(key)) return

    fieldsMap.set(key, {
      key,
      label,
      section,
      value: trimmed,
      confidence: toConfidence(baseConfidence, avgConfidence),
      snippet: snippet ? cleanLine(snippet).slice(0, 120) : undefined,
    })
  }

  // 1. Title Type & Title Number (TCT / OCT)
  const titleMatch =
    normalizedText.match(
      /\b(TCT|OCT)\s*(?:No\.?|Number|#)?\s*[:#-]?\s*([A-Z0-9][A-Z0-9-]{3,32})\b/i,
    ) ||
    normalizedText.match(
      /\b(Transfer|Original)\s+Certificate\s+of\s+Title\s*(?:No\.?|Number|#)?\s*[:#-]?\s*([A-Z0-9][A-Z0-9-]{3,32})\b/i,
    )

  if (titleMatch) {
    const rawKind = titleMatch[1].toUpperCase()
    const titleType = rawKind.startsWith('OCT') || rawKind.startsWith('ORIG') ? 'OCT' : 'TCT'
    let titleNo = titleMatch[2].trim().replace(/[.,;]+$/, '')
    if (!/^(?:TCT|OCT)-/i.test(titleNo)) {
      titleNo = `${titleType}-${titleNo}`
    }
    addField('titleType', 'Ownership / Title Type', 'property', titleType, 'high', titleMatch[0])
    addField('titleNumber', 'Title / Patent Number', 'property', titleNo.toUpperCase(), 'high', titleMatch[0])
  } else if (/\btransfer\s+certificate\s+of\s+title\b/i.test(normalizedText)) {
    addField('titleType', 'Ownership / Title Type', 'property', 'TCT', 'high', 'Transfer Certificate of Title')
  } else if (/\boriginal\s+certificate\s+of\s+title\b/i.test(normalizedText)) {
    addField('titleType', 'Ownership / Title Type', 'property', 'OCT', 'high', 'Original Certificate of Title')
  } else if (/\baffidavit\s+of\s+(?:ownership|possession)\b/i.test(normalizedText)) {
    addField('titleType', 'Ownership / Title Type', 'property', 'Untitled', 'medium', 'Affidavit of Ownership')
  }

  // 2. Date of Title Issuance
  const titleDateMatch = normalizedText.match(
    /(?:date\s+of\s+(?:title\s+)?issuance|issued\s+(?:on|this)|entered\s+at[^,\n]*,?\s*(?:on)?|registration\s+date|title\s+date)\s*[:-]?\s*([^\n]{6,40})/i,
  )
  if (titleDateMatch) {
    const isoDate = parseDateToIso(titleDateMatch[1])
    if (isoDate) {
      addField('titleDate', 'Date of Title Issuance', 'property', isoDate, 'high', titleDateMatch[0])
    }
  }

  // 3. BLGF PIN & ARP / Previous TD Number (Clerk mode only)
  const pinMatch =
    normalizedText.match(
      /(?:PIN|Property\s+Identification\s+(?:No\.?|Number))\s*[:-]?\s*(\d{3}-\d{2}-\d{3,4}-\d{2,3}(?:-\d{2,3})?(?:-\d{3,4})?)/i,
    ) ||
    normalizedText.match(/\b(\d{3}-\d{2}-\d{3,4}-\d{2,3}-\d{2,3})\b/)
  if (pinMatch && PIN_REGEX.test(pinMatch[1].trim())) {
    addField('pin', 'PIN (Property Identification Number)', 'appraisal', pinMatch[1].trim(), 'high', pinMatch[0])
  }

  const arpMatch = normalizedText.match(
    /(?:ARP(?:\s*\/\s*TD)?|Previous\s+TD|Tax\s+Declaration)\s*(?:No\.?|Number|#)\s*[:-]?\s*([A-Z0-9][A-Z0-9-]{4,30})/i,
  )
  if (arpMatch) {
    addField('arpNumber', 'ARP / Previous TD Number', 'appraisal', arpMatch[1].trim(), 'medium', arpMatch[0])
  }

  // 4. Survey / Plan Number, Lot Number, Block Number
  const surveyMatch =
    normalizedText.match(
      /(?:Survey(?:\s*\/\s*Plan)?\s*(?:No\.?|Number)|Plan\s*(?:No\.?|Number))\s*[:-]?\s*([A-Z]{2,5}[-\s]?\d{1,3}[-\s]?\d{3,8}[A-Z0-9-]*)/i,
    ) ||
    normalizedText.match(/\b((?:Psd|Pcs|Csd|Cad|LRC\s*Psd|Sp|Bsd|Swo)-\d{2,3}-\d{4,8}[A-Z0-9-]*)\b/i)
  if (surveyMatch) {
    const cleanedSurvey = surveyMatch[1].replace(/\s+/g, '-').replace(/[.,;]+$/, '')
    addField('surveyNumber', 'Survey / Plan Number', 'property', cleanedSurvey, 'high', surveyMatch[0])
  }

  const lotMatch = normalizedText.match(
    /\b(?:Cadastral\s+)?Lot\s*(?:No\.?|Number|#)?\s*[:-]?\s*(\d{1,6}(?:-[A-Z0-9]{1,4})?)\b/i,
  )
  if (lotMatch) {
    addField('cadastralLotNo', 'Cadastral Lot Number', 'property', `Lot ${lotMatch[1].toUpperCase()}`, 'high', lotMatch[0])
  }

  const blockMatch = normalizedText.match(
    /\b(?:Block|Blk\.?)\s*(?:No\.?|Number|#)?\s*[:-]?\s*([A-Z0-9]{1,8}(?:-[A-Z0-9]{1,4})?)\b/i,
  )
  if (blockMatch && !/^of$/i.test(blockMatch[1])) {
    addField('blockNo', 'Block Number', 'property', blockMatch[1].toUpperCase(), 'medium', blockMatch[0])
  }

  // 5. Location: Barangay (Magarao), Street, Sitio/Purok
  const barangayLine = lines.find((l) => /\b(?:brgy\.?|barangay|bo\.?|barrio)\b/i.test(l))
  const detectedBarangay =
    (barangayLine ? canonicalizeMagaraoBarangay(barangayLine) : null) ||
    canonicalizeMagaraoBarangay(normalizedText)
  if (detectedBarangay) {
    addField('barangay', 'Barangay', 'location', detectedBarangay, barangayLine ? 'high' : 'medium', barangayLine || detectedBarangay)
  }

  const streetLabeled = normalizedText.match(
    /(?:Street(?:\s+Address)?|Location\s+Street|Road)\s*[:-]\s*([^\n,;]{3,80})/i,
  )
  const streetInline = normalizedText.match(
    /\b([A-Z][A-Za-z0-9.\s]{2,32}\s+(?:Street|St\.|Avenue|Ave\.|Road|Rd\.|Boulevard|Blvd\.|Highway|Hwy\.|Lane|Drive))\b/,
  )
  if (streetLabeled) {
    const val = cleanLine(streetLabeled[1])
    if (val.length >= 3 && !/magarao|camarines/i.test(val)) {
      addField('street', 'Street Address', 'location', val, 'high', streetLabeled[0])
    }
  } else if (streetInline) {
    const val = cleanLine(streetInline[1])
    if (val.length >= 4 && !/^(?:north|south|east|west|bounded)/i.test(val)) {
      addField('street', 'Street Address', 'location', val, 'medium', streetInline[0])
    }
  }

  const sitioMatch =
    normalizedText.match(/(?:Sitio\s*\/\s*Purok(?:\s*\/\s*Zone)?)\s*[:-]\s*([^\n,;]{2,60})/i) ||
    normalizedText.match(/\b((?:Sitio|Purok|Zone)\s+[A-Za-z0-9][A-Za-z0-9\s-]{0,30})/i)
  if (sitioMatch) {
    const val = cleanLine(sitioMatch[1])
    if (val.length >= 3) {
      addField('sitioPurok', 'Sitio / Purok / Zone', 'location', val, 'medium', sitioMatch[0])
    }
  }

  // 6. Total Area & Area Unit
  const areaPatterns: Array<{ regex: RegExp; unitOverride?: 'sq.m' | 'hectares' }> = [
    // Parenthetical Philippine TCT style: "THREE HUNDRED (300.50) SQUARE METERS"
    {
      regex:
        /\(\s*([\d,]+(?:\.\d{1,4})?)\s*\)\s*(square\s+meters?|sq\.?\s*m\.?|sqm|hectares?|has\.?|ha\.?)\b/i,
    },
    // Labeled "Total Area / Land Area / Area: 300.50 sq.m"
    {
      regex:
        /(?:total\s+area|land\s+area|lot\s+area|parcel\s+area|area\s+of|area)\s*[:-]?\s*([\d,]+(?:\.\d{1,4})?)\s*(square\s+meters?|sq\.?\s*m\.?|sqm|hectares?|has\.?|ha\.?)\b/i,
    },
    // Standalone number + area unit
    {
      regex:
        /\b([\d,]+(?:\.\d{1,4})?)\s*(square\s+meters?|sq\.?\s*m\.?|sqm|hectares?|has\.?)\b/i,
    },
  ]

  for (const p of areaPatterns) {
    const m = normalizedText.match(p.regex)
    if (m) {
      const numeric = Number(m[1].replace(/,/g, ''))
      if (Number.isFinite(numeric) && numeric > 0) {
        const unitRaw = (m[2] || '').toLowerCase()
        const unit: 'sq.m' | 'hectares' =
          p.unitOverride ?? (/^(?:ha|hectare)/.test(unitRaw) ? 'hectares' : 'sq.m')
        addField('totalArea', 'Total Area', 'appraisal', String(numeric), 'high', m[0])
        addField('areaUnit', 'Area Unit', 'appraisal', unit, 'high', m[0])
        break
      }
    }
  }

  // 7. Land Classification & Actual Use
  const classMatch = normalizedText.match(
    /(?:land\s+classification|declared\s+classification|property\s+classification|classification|kind\s+of\s+property)\s*[:-]\s*([^\n]{3,40})/i,
  )
  if (classMatch) {
    const foundClass = landClassifications.find((c) =>
      classMatch[1].toLowerCase().includes(c.toLowerCase()),
    )
    if (foundClass) {
      addField('landClassification', 'Declared Classification', 'appraisal', foundClass, 'high', classMatch[0])
    }
  }

  const actualUseMatch = normalizedText.match(
    /(?:declared\s+actual\s+use|actual\s+use)\s*[:-]\s*([^\n]{3,50})/i,
  )
  if (actualUseMatch) {
    const foundUse = actualUseOptions.find((u) =>
      actualUseMatch[1].toLowerCase().includes(u.toLowerCase()),
    )
    if (foundUse) {
      addField('actualUse', 'Declared Actual Use', 'appraisal', foundUse, 'high', actualUseMatch[0])
    }
  }

  // 8. Owner Name, TIN, Contact, Email, Mailing Address (Clerk mode only)
  const ownerLineMatch =
    normalizedText.match(
      /(?:registered\s+owner(?:'s)?|declared\s+owner|name\s+of\s+owner|property\s+owner|owner(?:\s*\/\s*claimant)?|issued\s+in\s+the\s+name\s+of|registered\s+in\s+the\s+name\s+of)\s*[:-]?\s*([^\n]{3,120})/i,
    )

  if (ownerLineMatch) {
    const parsedOwner = parseOwnerName(ownerLineMatch[1])
    if (parsedOwner) {
      if (parsedOwner.ownerType !== 'Individual' && parsedOwner.corporateName) {
        addField('ownerType', 'Owner Type', 'owner', parsedOwner.ownerType, 'high', ownerLineMatch[0])
        addField('corporateName', 'Organization / Entity Name', 'owner', parsedOwner.corporateName, 'high', ownerLineMatch[0])
      } else {
        addField('lastName', 'Owner Last Name', 'owner', parsedOwner.lastName, 'high', ownerLineMatch[0])
        addField('firstName', 'Owner First Name', 'owner', parsedOwner.firstName, 'high', ownerLineMatch[0])
        if (parsedOwner.middleName) {
          addField('middleName', 'Owner Middle Name', 'owner', parsedOwner.middleName, 'medium', ownerLineMatch[0])
        }
        if (parsedOwner.suffix) {
          addField('suffix', 'Name Suffix', 'owner', parsedOwner.suffix, 'medium', ownerLineMatch[0])
        }
      }
    }
  }

  const tinMatch = normalizedText.match(
    /(?:T\.?I\.?N\.?|Tax(?:payer)?\s+Identification\s+(?:No\.?|Number))\s*[:-]?\s*(\d{3}[-\s]\d{3}[-\s]\d{3}(?:[-\s]\d{3})?)/i,
  )
  if (tinMatch) {
    const formattedTin = tinMatch[1].replace(/\s+/g, '-')
    if (isValidTinFormat(formattedTin)) {
      addField('tin', 'TIN', 'owner', formattedTin, 'high', tinMatch[0])
    }
  }

  const contactMatch = normalizedText.match(
    /(?:contact(?:\s+no\.?|\s+number)?|mobile(?:\s+no\.?)?|tel(?:ephone)?\.?\s*(?:no\.?)?)\s*[:-]?\s*((?:\+63|0)[\d\s\-()]{8,18})/i,
  )
  if (contactMatch) {
    const val = cleanLine(contactMatch[1])
    if (isValidPhilippineContact(val)) {
      addField('contact', 'Contact Number', 'owner', val, 'medium', contactMatch[0])
    }
  }

  const emailMatch = normalizedText.match(/\b([A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,})\b/i)
  if (emailMatch) {
    addField('email', 'Email Address', 'owner', emailMatch[1].toLowerCase(), 'high', emailMatch[0])
  }

  const addressMatch = normalizedText.match(
    /(?:owner(?:'s)?\s+(?:mailing\s+)?address|mailing\s+address|postal\s+address|address)\s*[:-]\s*([^\n]{8,140})/i,
  )
  if (addressMatch) {
    const val = cleanLine(addressMatch[1])
    if (val.length >= 8) {
      addField('address', 'Owner Mailing Address', 'owner', val, 'medium', addressMatch[0])
    }
  }

  // 9. Adjoining Boundaries (North, South, East, West)
  const extractBoundary = (
    dirFull: string,
    dirShort: string,
  ): { value: string; snippet: string } | null => {
    const labeled = normalizedText.match(
      new RegExp(
        `(?:^|\\n|[;|])\\s*(?:${dirFull}(?:\\s+Boundary)?|${dirShort}\\.?)\\s*[:-]\\s*([^\\n;|]{2,80})`,
        'i',
      ),
    )
    if (labeled) {
      const val = cleanLine(labeled[1])
      if (val.length >= 2) return { value: val, snippet: labeled[0] }
    }

    const prose = normalizedText.match(
      new RegExp(
        `on\\s+the\\s+(?:${dirFull}|${dirShort}\\.?)\\s*,?\\s*(?:by|along)\\s+([^\\n.;]{2,80})`,
        'i',
      ),
    )
    if (prose) {
      const val = cleanLine(prose[1])
      if (val.length >= 2) return { value: val, snippet: prose[0] }
    }
    return null
  }

  const north = extractBoundary('North', 'N')
  if (north) addField('northBoundary', 'North Boundary', 'technical', north.value, 'high', north.snippet)
  const south = extractBoundary('South', 'S')
  if (south) addField('southBoundary', 'South Boundary', 'technical', south.value, 'high', south.snippet)
  const east = extractBoundary('East', 'E')
  if (east) addField('eastBoundary', 'East Boundary', 'technical', east.value, 'high', east.snippet)
  const west = extractBoundary('West', 'W')
  if (west) addField('westBoundary', 'West Boundary', 'technical', west.value, 'high', west.snippet)

  // 10. Optional Building / Improvement Details (if present on Tax Declaration / Building Plan)
  let foundBuildingDetail = false
  const structMatch = normalizedText.match(
    /(?:structural\s+type|building\s+type|kind\s+of\s+building)\s*[:-]\s*([^\n]{3,60})/i,
  )
  if (structMatch) {
    const raw = structMatch[1].toLowerCase()
    let matchedStruct: string | null = null
    if (raw.includes('semi')) matchedStruct = buildingStructuralTypes[1]
    else if (raw.includes('reinforced') || raw.includes('concrete') || raw.includes('type i'))
      matchedStruct = buildingStructuralTypes[0]
    else if (raw.includes('wood') || raw.includes('timber') || raw.includes('type iii'))
      matchedStruct = buildingStructuralTypes[2]
    else if (raw.includes('light') || raw.includes('nipa') || raw.includes('bamboo') || raw.includes('type iv'))
      matchedStruct = buildingStructuralTypes[3]

    if (matchedStruct) {
      addField('buildingType', 'Building Structural Type', 'building', matchedStruct, 'medium', structMatch[0])
      foundBuildingDetail = true
    }
  }

  const floorAreaMatch = normalizedText.match(
    /(?:total\s+floor\s+area|floor\s+area|building\s+area)\s*[:-]?\s*([\d,]+(?:\.\d{1,2})?)\s*(?:sq\.?\s*m\.?|sqm|square\s+meters?)?/i,
  )
  if (floorAreaMatch) {
    const val = Number(floorAreaMatch[1].replace(/,/g, ''))
    if (Number.isFinite(val) && val > 0) {
      addField('buildingArea', 'Building Floor Area (sq.m)', 'building', String(val), 'medium', floorAreaMatch[0])
      foundBuildingDetail = true
    }
  }

  const storeysMatch =
    normalizedText.match(/(?:number\s+of\s+(?:storeys|stories|floors)|storeys|floors)\s*[:-]?\s*(\d{1,2})\b/i) ||
    normalizedText.match(/\b(\d{1,2})\s*-?\s*(?:storey|story|storeys|stories)\b/i)
  if (storeysMatch) {
    const num = Number(storeysMatch[1])
    if (Number.isInteger(num) && num >= 1 && num <= 100) {
      addField('floors', 'Number of Storeys', 'building', String(num), 'medium', storeysMatch[0])
      foundBuildingDetail = true
    }
  }

  const yearBuiltMatch = normalizedText.match(/(?:year\s+built|year\s+constructed|constructed\s+in)\s*[:-]?\s*(19\d{2}|20\d{2})\b/i)
  if (yearBuiltMatch) {
    const yr = Number(yearBuiltMatch[1])
    const currentYear = new Date().getFullYear()
    if (yr >= 1800 && yr <= currentYear) {
      addField('yearBuilt', 'Year Built', 'building', String(yr), 'medium', yearBuiltMatch[0])
      foundBuildingDetail = true
    }
  }

  if (foundBuildingDetail) {
    addField('propertyKind', 'Property Kind', 'property', 'Land with Improvements', 'medium', 'Building details detected')
  }

  const detectedDocType = detectPropertyDocumentSlot(
    normalizedText,
    options.fileName,
    options.availableSlots,
  )

  return {
    detectedDocType,
    overallConfidence: avgConfidence,
    fields: Array.from(fieldsMap.values()),
    rawText: normalizedText.trim(),
  }
}

// =============================================================================
// Government ID OCR Cross-Check (Clerk Account Verifications)
// =============================================================================

const normalizeForCompare = (value: string): string =>
  value
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9\s]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()

const levenshtein = (a: string, b: string): number => {
  if (a === b) return 0
  if (!a.length) return b.length
  if (!b.length) return a.length
  const prev = Array.from({ length: b.length + 1 }, (_, i) => i)
  const curr = new Array<number>(b.length + 1)
  for (let i = 1; i <= a.length; i++) {
    curr[0] = i
    for (let j = 1; j <= b.length; j++) {
      const cost = a[i - 1] === b[j - 1] ? 0 : 1
      curr[j] = Math.min(curr[j - 1] + 1, prev[j] + 1, prev[j - 1] + cost)
    }
    for (let j = 0; j <= b.length; j++) prev[j] = curr[j]
  }
  return prev[b.length]
}

const findTokenMatchInText = (
  needle: string,
  haystackNormalized: string,
  haystackWords: string[],
): { matched: boolean; exact: boolean; matchedToken?: string } => {
  const cleanNeedle = normalizeForCompare(needle)
  if (!cleanNeedle) return { matched: false, exact: false }

  if (haystackNormalized.includes(cleanNeedle)) {
    return { matched: true, exact: true, matchedToken: cleanNeedle }
  }

  // Multi-word check (e.g., "Dela Cruz" or "Juan Carlos")
  const parts = cleanNeedle.split(' ').filter((p) => p.length >= 2)
  if (parts.length > 1) {
    const partResults = parts.map((part) => findTokenMatchInText(part, haystackNormalized, haystackWords))
    if (partResults.every((r) => r.matched)) {
      return {
        matched: true,
        exact: partResults.every((r) => r.exact),
        matchedToken: partResults.map((r) => r.matchedToken).join(' '),
      }
    }
    return { matched: false, exact: false }
  }

  // Single-word fuzzy check (allow 1 OCR typo for words >= 4 characters)
  if (cleanNeedle.length >= 4) {
    for (const w of haystackWords) {
      if (Math.abs(w.length - cleanNeedle.length) <= 1 && levenshtein(w, cleanNeedle) <= 1) {
        return { matched: true, exact: false, matchedToken: w }
      }
    }
  }

  return { matched: false, exact: false }
}

const ID_TYPE_KEYWORDS: Array<{ idType: RegExp; keywords: RegExp; label: string }> = [
  {
    idType: /philsys|national\s+id/i,
    keywords: /\b(philsys|philippine\s+identification|pambansang\s+pagkakakilanlan|psn)\b/i,
    label: 'PhilSys / Philippine Identification Card',
  },
  {
    idType: /driver/i,
    keywords: /\b(driver'?s?\s+license|land\s+transportation\s+office|lto|non-?professional|professional)\b/i,
    label: "LTO Driver's License",
  },
  {
    idType: /passport/i,
    keywords: /\b(passport|pasaporte|department\s+of\s+foreign\s+affairs|dfa)\b/i,
    label: 'Philippine Passport',
  },
  {
    idType: /umid|sss|gsis/i,
    keywords: /\b(umid|unified\s+multi-?purpose|crn|social\s+security|sss|gsis)\b/i,
    label: 'UMID / SSS / GSIS ID',
  },
  {
    idType: /prc/i,
    keywords: /\b(professional\s+regulation\s+commission|prc)\b/i,
    label: 'PRC ID',
  },
  {
    idType: /postal/i,
    keywords: /\b(postal\s+id|phlpost|philippine\s+postal)\b/i,
    label: 'Postal ID',
  },
  {
    idType: /voter/i,
    keywords: /\b(comelec|commission\s+on\s+elections|voter'?s?\s+id)\b/i,
    label: "COMELEC Voter's ID",
  },
  {
    idType: /senior/i,
    keywords: /\b(senior\s+citizen|osca)\b/i,
    label: 'Senior Citizen ID',
  },
  {
    idType: /bir|tin/i,
    keywords: /\b(bureau\s+of\s+internal\s+revenue|bir|taxpayer\s+identification|tin)\b/i,
    label: 'BIR TIN ID',
  },
]

/**
 * Cross-checks OCR text extracted from a taxpayer's uploaded Government ID
 * against their submitted Account Verification profile.
 */
export function verifyGovernmentIdOcr(
  rawText: string,
  submitted: IdOcrSubmittedProfile,
  avgConfidence = 75,
): GovernmentIdOcrResult {
  const normalizedText = rawText.replace(/\r\n/g, '\n').trim()
  const hayNorm = normalizeForCompare(normalizedText)
  const hayWords = hayNorm.split(' ').filter(Boolean)

  const checks: IdOcrCheckItem[] = []
  let weightedPoints = 0
  let totalWeight = 0

  const isNonIndividual =
    submitted.ownerType && submitted.ownerType.trim().toLowerCase() !== 'individual'

  // 1. Name verification
  if (isNonIndividual && submitted.corporateName) {
    const corpRes = findTokenMatchInText(submitted.corporateName, hayNorm, hayWords)
    totalWeight += 50
    if (corpRes.matched) weightedPoints += corpRes.exact ? 50 : 40
    checks.push({
      key: 'corporateName',
      label: 'Entity / Organization Name',
      submittedValue: submitted.corporateName,
      detectedValue: corpRes.matchedToken ? corpRes.matchedToken.toUpperCase() : 'Not detected',
      status: corpRes.matched ? (corpRes.exact ? 'match' : 'partial') : 'mismatch',
      detail: corpRes.matched
        ? corpRes.exact
          ? 'Exact entity name found in OCR text.'
          : 'Close match found (minor OCR character difference).'
        : 'Entity name was not detected — confirm authorized officer ID manually.',
    })
  } else {
    const lastName = (submitted.lastName || '').trim()
    const firstName = (submitted.firstName || '').trim()

    if (lastName) {
      const res = findTokenMatchInText(lastName, hayNorm, hayWords)
      totalWeight += 40
      if (res.matched) weightedPoints += res.exact ? 40 : 32
      checks.push({
        key: 'lastName',
        label: 'Last Name',
        submittedValue: lastName,
        detectedValue: res.matchedToken ? res.matchedToken.toUpperCase() : 'Not detected',
        status: res.matched ? (res.exact ? 'match' : 'partial') : 'mismatch',
        detail: res.matched
          ? res.exact
            ? 'Surname matches uploaded ID text.'
            : 'Close surname match (1-character OCR tolerance).'
          : 'Submitted surname not found in ID scan.',
      })
    }

    if (firstName) {
      const res = findTokenMatchInText(firstName, hayNorm, hayWords)
      totalWeight += 35
      if (res.matched) weightedPoints += res.exact ? 35 : 28
      checks.push({
        key: 'firstName',
        label: 'First Name',
        submittedValue: firstName,
        detectedValue: res.matchedToken ? res.matchedToken.toUpperCase() : 'Not detected',
        status: res.matched ? (res.exact ? 'match' : 'partial') : 'mismatch',
        detail: res.matched
          ? res.exact
            ? 'Given name matches uploaded ID text.'
            : 'Close given-name match (1-character OCR tolerance).'
          : 'Submitted first name not found in ID scan.',
      })
    }
  }

  // 2. ID Type keywords
  const declaredIdType = (submitted.idDocumentType || '').trim()
  if (declaredIdType) {
    const rule = ID_TYPE_KEYWORDS.find((r) => r.idType.test(declaredIdType))
    if (rule) {
      const kwMatch = normalizedText.match(rule.keywords)
      totalWeight += 15
      if (kwMatch) weightedPoints += 15
      checks.push({
        key: 'idType',
        label: 'Declared ID Type',
        submittedValue: declaredIdType,
        detectedValue: kwMatch ? kwMatch[0] : 'Not detected',
        status: kwMatch ? 'match' : 'partial',
        detail: kwMatch
          ? `Detected expected ${rule.label} header/keyword.`
          : 'Expected ID header text was unclear — inspect card visually.',
      })
    }
  }

  // 3. Detect ID / PSN / License Number & TIN
  const psnOrIdMatch =
    normalizedText.match(/\b(\d{4}[-\s]\d{4}[-\s]\d{4}[-\s]\d{4})\b/) || // PhilSys PSN
    normalizedText.match(/\b([A-Z]\d{2}-\d{2}-\d{6})\b/) || // LTO License
    normalizedText.match(/\b(CRN[-\s]?\d{4}-\d{7}-\d)\b/i) || // UMID CRN
    normalizedText.match(/\b([A-Z]\d{7}[A-Z])\b/) // Philippine Passport

  const tinMatch = normalizedText.match(/\b(\d{3}-\d{3}-\d{3}(?:-\d{3})?)\b/)
  const detectedTin = tinMatch ? tinMatch[1] : null

  const submittedTinDigits = (submitted.tin || '').replace(/\D/g, '')
  if (submittedTinDigits.length >= 9) {
    const ocrDigits = normalizedText.replace(/\D/g, '')
    const tinMatched = ocrDigits.includes(submittedTinDigits.slice(0, 9))
    if (detectedTin || tinMatched) {
      totalWeight += 10
      if (tinMatched) weightedPoints += 10
      checks.push({
        key: 'tin',
        label: 'TIN Cross-Check',
        submittedValue: submitted.tin || '',
        detectedValue: detectedTin || (tinMatched ? 'Matched in scan' : 'Different TIN'),
        status: tinMatched ? 'match' : 'mismatch',
        detail: tinMatched
          ? 'Submitted TIN digits match the ID.'
          : 'TIN detected on ID does not match submitted TIN.',
      })
    } else {
      checks.push({
        key: 'tin',
        label: 'TIN Cross-Check',
        submittedValue: submitted.tin || '',
        detectedValue: 'Not printed on ID',
        status: 'info',
        detail: 'Many Government IDs do not display TIN; check visually if applicable.',
      })
    }
  }

  // 4. Address / Magarao informational check
  if (submitted.address) {
    const hasMagarao = /\bmagarao\b/i.test(normalizedText) || /\bcamarines\s+sur\b/i.test(normalizedText)
    if (hasMagarao) {
      checks.push({
        key: 'location',
        label: 'Location Reference',
        submittedValue: submitted.address,
        detectedValue: 'Magarao / Camarines Sur detected',
        status: 'match',
        detail: 'Address on ID references Magarao / Camarines Sur.',
      })
    }
  }

  const score = totalWeight > 0 ? Math.round((weightedPoints / totalWeight) * 100) : 0
  const hasNameMismatch = checks.some(
    (c) => (c.key === 'lastName' || c.key === 'firstName' || c.key === 'corporateName') && c.status === 'mismatch',
  )

  let verdict: GovernmentIdOcrResult['verdict']
  let summary: string
  if (score >= 75 && !hasNameMismatch) {
    verdict = 'matched'
    summary = `OCR cross-check matched submitted identity (${score}% score). Visually confirm photo and expiry before approving.`
  } else if (score >= 40) {
    verdict = 'partial'
    summary = `Partial OCR match (${score}% score). Some text on the ID may be blurred, stylized, or formatted differently — verify visually.`
  } else {
    verdict = 'mismatch'
    summary =
      normalizedText.length < 15
        ? 'Very little readable text was detected (image may be low-resolution, rotated, or glare-heavy). Inspect visually or request a clearer ID.'
        : `Low OCR match (${score}% score) against submitted name. Inspect closely for name mismatch or request a clearer ID.`
  }

  return {
    verdict,
    score,
    summary,
    detectedIdNumber: psnOrIdMatch ? psnOrIdMatch[1] : null,
    detectedTin,
    overallConfidence: avgConfidence,
    checks,
    rawText: normalizedText,
  }
}

