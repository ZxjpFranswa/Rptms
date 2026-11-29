import { describe, it, expect } from 'vitest'
import {
  formatAreaDisplay,
  isNonIndividualOwnerType,
  isValidPhilippineContact,
  isValidPinFormat,
  isValidTinFormat,
  normalizeTinDigits,
  requiredDocumentTypesFor,
  toAreaSqm,
} from '@/constants/documents'
import {
  missingRequiredDocuments,
  resolveDocumentViewUrl,
  unverifiedRequiredDocuments,
} from '@/utils/documents'
import type { PropertyDocument } from '@/stores/property'

describe('Property Registration document rules & PIN validation', () => {
  it('enforces BLGF v2 required checklists for titled, untitled, representative, and exemption filings', () => {
    expect(requiredDocumentTypesFor('TCT', false, true, 2)).toEqual([
      'Sworn Statement',
      'Government ID',
      'Title',
    ])
    expect(requiredDocumentTypesFor('Untitled', false, true, 2)).toEqual([
      'Sworn Statement',
      'Government ID',
      'Affidavit',
      'Survey Plan',
      'Barangay Certification',
    ])
    expect(requiredDocumentTypesFor('TCT', true, false, 2)).toEqual([
      'Sworn Statement',
      'Government ID',
      'Title',
      'Authorization (SPA)',
      'Exemption Document',
    ])
  })

  it('preserves v1 legacy checklist compatibility for pre-existing registrations', () => {
    expect(requiredDocumentTypesFor('TCT', false, true, 1)).toEqual(['Government ID', 'Title'])
    expect(requiredDocumentTypesFor('Untitled', false, true, 1)).toEqual(['Government ID', 'Affidavit'])
    expect(requiredDocumentTypesFor('Untitled', true, true, 1)).toEqual([
      'Government ID',
      'Affidavit',
      'Exemption Document',
    ])
  })

  it('treats both Pending and Rejected required documents as missing', () => {
    const docs: PropertyDocument[] = [
      { type: 'Sworn Statement', uploadStatus: 'Uploaded', fileName: 'sworn.pdf' },
      { type: 'Government ID', uploadStatus: 'Uploaded', fileName: 'id.pdf' },
      { type: 'Title', uploadStatus: 'Rejected', fileName: 'bad.pdf', rejectionRemarks: 'Blurry' },
    ]
    expect(missingRequiredDocuments(docs, 'TCT', false, true, 2)).toEqual(['Title'])
  })

  it('requires all required documents to be Verified for Assessor approval gate', () => {
    const docs: PropertyDocument[] = [
      { type: 'Sworn Statement', uploadStatus: 'Verified', fileName: 'sworn.pdf' },
      { type: 'Government ID', uploadStatus: 'Verified', fileName: 'id.pdf' },
      { type: 'Affidavit', uploadStatus: 'Uploaded', fileName: 'aff.pdf' },
      { type: 'Survey Plan', uploadStatus: 'Verified', fileName: 'survey.pdf' },
      { type: 'Barangay Certification', uploadStatus: 'Verified', fileName: 'brgy.pdf' },
    ]
    expect(unverifiedRequiredDocuments(docs, 'Untitled', false, true, 2)).toEqual(['Affidavit'])
  })

  it('validates BLGF numeric hyphenated PIN formats including 2-digit section and building suffix', () => {
    expect(isValidPinFormat('010-12-0001-001-01')).toBe(true)
    expect(isValidPinFormat('010-12-0001-01-01')).toBe(true)
    expect(isValidPinFormat('010-12-0001-001-01-1001')).toBe(true)
    expect(isValidPinFormat('010-02-0001-000-00')).toBe(true)
    expect(isValidPinFormat('010-33-444-555')).toBe(true)
    expect(isValidPinFormat('')).toBe(true)
    expect(isValidPinFormat('PIN-ABC-123')).toBe(false)
    expect(isValidPinFormat('12345')).toBe(false)
  })

  it('converts hectares accurately to sq.m with 4-decimal survey precision', () => {
    expect(toAreaSqm(2.5, 'hectares')).toBe(25000)
    expect(toAreaSqm(0.005, 'hectares')).toBe(50)
    expect(toAreaSqm(250.5, 'sq.m')).toBe(250.5)
    expect(formatAreaDisplay(1.75, 'hectares')).toContain('17,500 sq.m')
  })

  it('validates Philippine contact numbers, BIR TIN format, and non-individual owner types', () => {
    expect(isValidPhilippineContact('0917-123-4567')).toBe(true)
    expect(isValidPhilippineContact('+639171234567')).toBe(true)
    expect(isValidPhilippineContact('(054) 471-1234')).toBe(true)
    expect(isValidPhilippineContact('abc-not-phone')).toBe(false)
    expect(isValidPhilippineContact('123')).toBe(false)

    expect(isValidTinFormat('')).toBe(true)
    expect(isValidTinFormat('123-456-789')).toBe(true)
    expect(isValidTinFormat('123-456-789-000')).toBe(true)
    expect(normalizeTinDigits('123-456-789-000')).toBe('123456789000')
    expect(isValidTinFormat('TIN-BAD-001')).toBe(false)
    expect(isValidTinFormat('12345')).toBe(false)

    expect(isNonIndividualOwnerType('Individual')).toBe(false)
    expect(isNonIndividualOwnerType('Corporation')).toBe(true)
    expect(isNonIndividualOwnerType('Estate / Heirs')).toBe(true)
  })

  it('returns undefined rather than fake sample data when no real file URL exists', async () => {
    const doc: PropertyDocument = {
      type: 'Title',
      fileName: 'missing_on_server.pdf',
      uploadStatus: 'Uploaded',
    }
    expect(await resolveDocumentViewUrl(doc)).toBeUndefined()
  })
})
