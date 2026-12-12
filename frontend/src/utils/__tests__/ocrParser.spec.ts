import { describe, expect, it } from 'vitest'
import {
  parsePropertyDocumentOcr,
  verifyGovernmentIdOcr,
  type OcrExtractedField,
} from '@/utils/ocrParser'

const fieldMap = (fields: OcrExtractedField[]) =>
  Object.fromEntries(fields.map((f) => [f.key, f.value]))

describe('parsePropertyDocumentOcr', () => {
  it('extracts full TCT details including Filipino compound surname, Magarao barangay, BLGF PIN, area, and boundaries in clerk mode', () => {
    const sampleTct = `
      REPUBLIC OF THE PHILIPPINES
      LAND REGISTRATION AUTHORITY
      REGISTRY OF DEEDS FOR THE PROVINCE OF CAMARINES SUR
      TRANSFER CERTIFICATE OF TITLE
      TCT No. 080-2023001234
      Date of Issuance: March 14, 2023
      PIN: 026-20-0002-001-01
      ARP No.: ARP-2023-0041

      Registered Owner: JUAN SANTOS DELA CRUZ JR., married to Maria Cruz
      TIN: 123-456-789-000
      Contact No.: 0917-123-4567
      Email: juan.delacruz@example.com
      Mailing Address: 14 Rizal Street, Brgy. Bell, Magarao, Camarines Sur

      IT IS HEREBY CERTIFIED that certain land situated in Brgy. Bell, Municipality of Magarao, Province of Camarines Sur:
      Street: Rizal Street
      Sitio/Purok: Purok 3
      Survey Plan No.: Psd-05-012345
      Cadastral Lot No.: 12-A
      Block No.: 4
      Land Classification: Residential
      Actual Use: Residential
      Containing an area of THREE HUNDRED FIFTY AND FIFTY HUNDREDTHS (350.50) SQUARE METERS, more or less.

      Bounded on the North by Lot 11, Psd-05-012345;
      on the South by Rizal Street;
      on the East by Lot 13, Psd-05-012345;
      on the West by Creek.
    `

    const result = parsePropertyDocumentOcr(sampleTct, {
      mode: 'clerk',
      fileName: 'scan_001.jpg',
      avgConfidence: 88,
    })

    const values = fieldMap(result.fields)

    expect(result.detectedDocType).toBe('Title')
    expect(result.overallConfidence).toBe(88)
    expect(values.titleType).toBe('TCT')
    expect(values.titleNumber).toBe('TCT-080-2023001234')
    expect(values.titleDate).toBe('2023-03-14')
    expect(values.pin).toBe('026-20-0002-001-01')
    expect(values.arpNumber).toBe('ARP-2023-0041')
    expect(values.lastName).toBe('Dela Cruz')
    expect(values.firstName).toBe('Juan')
    expect(values.middleName).toBe('Santos')
    expect(values.suffix).toBe('Jr')
    expect(values.tin).toBe('123-456-789-000')
    expect(values.contact).toBe('0917-123-4567')
    expect(values.email).toBe('juan.delacruz@example.com')
    expect(values.barangay).toBe('Bell (Poblacion)')
    expect(values.street).toBe('Rizal Street')
    expect(values.sitioPurok).toBe('Purok 3')
    expect(values.surveyNumber).toBe('Psd-05-012345')
    expect(values.cadastralLotNo).toBe('Lot 12-A')
    expect(values.blockNo).toBe('4')
    expect(values.landClassification).toBe('Residential')
    expect(values.actualUse).toBe('Residential')
    expect(values.totalArea).toBe('350.5')
    expect(values.areaUnit).toBe('sq.m')
    expect(values.northBoundary).toContain('Lot 11')
    expect(values.southBoundary).toContain('Rizal Street')
    expect(values.eastBoundary).toContain('Lot 13')
    expect(values.westBoundary).toContain('Creek')

    const sectionMap = Object.fromEntries(result.fields.map((f) => [f.key, f.section]))
    expect(sectionMap.titleNumber).toBe('property')
    expect(sectionMap.pin).toBe('appraisal')
    expect(sectionMap.arpNumber).toBe('appraisal')
    expect(sectionMap.landClassification).toBe('appraisal')
    expect(sectionMap.actualUse).toBe('appraisal')
    expect(sectionMap.totalArea).toBe('appraisal')
    expect(sectionMap.areaUnit).toBe('appraisal')
  })

  it('extracts Survey Plan with hectares, corporate owner, and San Isidro barangay alias', () => {
    const sampleSurvey = `
      APPROVED SURVEY PLAN
      TECHNICAL DESCRIPTION
      Plan No.: Csd-05-009876
      Lot 45, Cad-435-D
      Owner: ABC Realty Corp.
      Location: Barangay San Isidro, Magarao, Camarines Sur
      Classification: Agricultural
      Land Area: 1.7500 hectares
      North: Barangay Road
      South: Irrigation Canal
      East: Lot 46
      West: Lot 44
    `

    const result = parsePropertyDocumentOcr(sampleSurvey, {
      mode: 'clerk',
      avgConfidence: 82,
    })
    const values = fieldMap(result.fields)

    expect(result.detectedDocType).toBe('Survey Plan')
    expect(values.ownerType).toBe('Corporation')
    expect(values.corporateName).toBe('ABC Realty Corp')
    expect(values.barangay).toBe('San Isidro (Poblacion)')
    expect(values.surveyNumber).toBe('Csd-05-009876')
    expect(values.cadastralLotNo).toBe('Lot 45')
    expect(values.landClassification).toBe('Agricultural')
    expect(values.totalArea).toBe('1.75')
    expect(values.areaUnit).toBe('hectares')
    expect(values.northBoundary).toBe('Barangay Road')
    expect(values.southBoundary).toBe('Irrigation Canal')
  })

  it('extracts building improvement details and accurately distinguishes Type I-IV structural types', () => {
    const sampleTaxDec = `
      TAX DECLARATION OF REAL PROPERTY
      ARP No.: 026-20-0009-002-11
      Barangay: Sta. Lucia, Magarao, Camarines Sur
      Land Area: 240 sq.m
      Structural Type: Type III - Strong Wood
      Total Floor Area: 185.50 sq.m
      Number of Storeys: 2
      Year Built: 2018
    `

    const result = parsePropertyDocumentOcr(sampleTaxDec, {
      mode: 'clerk',
      avgConfidence: 85,
    })
    const values = fieldMap(result.fields)

    expect(result.detectedDocType).toBe('Tax Declaration')
    expect(values.barangay).toBe('Santa Lucia (Poblacion)')
    expect(values.propertyKind).toBe('Land with Improvements')
    expect(values.buildingType).toBe('Type III - Strong Wood')
    expect(values.buildingArea).toBe('185.5')
    expect(values.floors).toBe('2')
    expect(values.yearBuilt).toBe('2018')
    expect(values.totalArea).toBe('240')
    expect(values.areaUnit).toBe('sq.m')
  })

  it('omits owner identity and internal Assessor identifier fields in taxpayer mode', () => {
    const sampleText = `
      ORIGINAL CERTIFICATE OF TITLE
      OCT No. 080-2021000456
      PIN: 026-20-0007-003-04
      ARP No.: ARP-2021-0199
      Registered Owner: REYES, MARIA CLARA
      TIN: 987-654-321-000
      Contact: 0918-999-8888
      Email: maria@example.com
      Mailing Address: Ponong, Magarao, Camarines Sur
      Barangay: Ponong
      Total Area: 500 sq.m
      North: National Highway
    `

    const result = parsePropertyDocumentOcr(sampleText, {
      mode: 'taxpayer',
      avgConfidence: 90,
    })
    const values = fieldMap(result.fields)

    // Excluded in taxpayer mode
    expect(values.lastName).toBeUndefined()
    expect(values.firstName).toBeUndefined()
    expect(values.tin).toBeUndefined()
    expect(values.contact).toBeUndefined()
    expect(values.email).toBeUndefined()
    expect(values.address).toBeUndefined()
    expect(values.pin).toBeUndefined()
    expect(values.arpNumber).toBeUndefined()

    // Retained in taxpayer mode
    expect(values.titleType).toBe('OCT')
    expect(values.titleNumber).toBe('OCT-080-2021000456')
    expect(values.barangay).toBe('Ponong')
    expect(values.totalArea).toBe('500')
    expect(values.northBoundary).toBe('National Highway')
  })
})

describe('verifyGovernmentIdOcr', () => {
  it('returns matched verdict for a clear PhilSys National ID matching name, TIN, and location', () => {
    const ocrText = `
      REPUBLIKA NG PILIPINAS
      PAMBANSANG PAGKAKAKILANLAN
      PHILIPPINE IDENTIFICATION CARD
      PSN: 1234-5678-9012-3456
      DELA CRUZ
      JUAN SANTOS
      TIN: 123-456-789-000
      BELL (POBLACION), MAGARAO, CAMARINES SUR
    `

    const result = verifyGovernmentIdOcr(
      ocrText,
      {
        ownerType: 'Individual',
        lastName: 'Dela Cruz',
        firstName: 'Juan',
        tin: '123-456-789-000',
        idDocumentType: 'PhilSys National ID',
        address: 'Bell (Poblacion), Magarao, Camarines Sur',
      },
      91,
    )

    expect(result.verdict).toBe('matched')
    expect(result.score).toBe(100)
    expect(result.detectedIdNumber).toBe('1234-5678-9012-3456')
    expect(result.detectedTin).toBe('123-456-789-000')
    expect(result.checks.find((c) => c.key === 'lastName')?.status).toBe('match')
    expect(result.checks.find((c) => c.key === 'firstName')?.status).toBe('match')
    expect(result.checks.find((c) => c.key === 'idType')?.status).toBe('match')
    expect(result.checks.find((c) => c.key === 'tin')?.status).toBe('match')
    expect(result.checks.find((c) => c.key === 'location')?.status).toBe('match')
  })

  it('tolerates a single-character OCR typo and returns partial match when ID header is unclear', () => {
    const ocrText = `
      DELA CRVZ
      JUAN
      MAGARAO CAMARINES SUR
    `

    const result = verifyGovernmentIdOcr(
      ocrText,
      {
        ownerType: 'Individual',
        lastName: 'Dela Cruz',
        firstName: 'Juan',
        idDocumentType: 'PhilSys National ID',
      },
      68,
    )

    expect(result.verdict).toBe('partial')
    expect(result.checks.find((c) => c.key === 'lastName')?.status).toBe('partial')
    expect(result.checks.find((c) => c.key === 'firstName')?.status).toBe('match')
    expect(result.checks.find((c) => c.key === 'idType')?.status).toBe('partial')
  })

  it('returns mismatch when ID text belongs to a different person or is unreadable', () => {
    const wrongPerson = verifyGovernmentIdOcr(
      'DRIVER LICENSE LAND TRANSPORTATION OFFICE\nSANTOS, PEDRO\nE01-23-456789',
      {
        ownerType: 'Individual',
        lastName: 'Dela Cruz',
        firstName: 'Juan',
        idDocumentType: "Driver's License",
      },
      84,
    )

    expect(wrongPerson.verdict).toBe('mismatch')
    expect(wrongPerson.detectedIdNumber).toBe('E01-23-456789')
    expect(wrongPerson.checks.find((c) => c.key === 'lastName')?.status).toBe('mismatch')
    expect(wrongPerson.checks.find((c) => c.key === 'firstName')?.status).toBe('mismatch')

    const unreadable = verifyGovernmentIdOcr(
      '   ',
      {
        ownerType: 'Individual',
        lastName: 'Dela Cruz',
        firstName: 'Juan',
        idDocumentType: 'PhilSys National ID',
      },
      12,
    )

    expect(unreadable.verdict).toBe('mismatch')
    expect(unreadable.score).toBe(0)
    expect(unreadable.summary.toLowerCase()).toContain('very little readable text')
  })
})
