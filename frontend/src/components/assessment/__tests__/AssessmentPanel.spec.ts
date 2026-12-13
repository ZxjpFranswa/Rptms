import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import AssessmentPanel from '../AssessmentPanel.vue'

const assessmentApiMocks = vi.hoisted(() => ({
  approveAssessmentApi: vi.fn(),
  authorizeAssessmentApi: vi.fn(),
  calculateAssessmentApi: vi.fn(),
  fetchAssessmentApi: vi.fn(),
  fetchBuildingScheduleApi: vi.fn(),
  fetchModifierScheduleApi: vi.fn(),
  fetchSmvApi: vi.fn(),
  lookupPlantPriceApi: vi.fn(),
  reopenAssessmentApi: vi.fn(),
  returnAssessmentApi: vi.fn(),
  saveAssessmentTaxabilityApi: vi.fn(),
  saveCustomPlantPricingApi: vi.fn(),
  saveLandPriceModifiersApi: vi.fn(),
  saveBuildingPricingApi: vi.fn(),
  saveAssessmentApi: vi.fn(),
  submitAssessmentApi: vi.fn(),
}))

vi.mock('@/services/assessmentsApi', () => assessmentApiMocks)
vi.mock('@/services/applicationsApi', () => ({
  fetchApplication: vi.fn(),
  suggestPinApi: vi.fn(),
}))
vi.mock('@/services/apiError', () => ({
  parseApiError: vi.fn(() => ({ message: 'Request failed' })),
}))

const mountPanel = async (embeddedInWizard: boolean) => {
  const wrapper = mount(AssessmentPanel, {
    props: {
      applicationId: 'application-1',
      role: 'clerk',
      embeddedInWizard,
      hideDecisionPanel: true,
    },
    global: {
      stubs: {
        BuildingOffice2Icon: true,
        ExclamationTriangleIcon: true,
        IdentificationIcon: true,
        LandPhotosGallery: true,
        CurrencyInput: true,
        ReassessmentModal: true,
        DocumentPreviewModal: true,
      },
    },
  })

  await flushPromises()
  return wrapper
}

describe('AssessmentPanel registration field permissions', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    assessmentApiMocks.fetchAssessmentApi.mockResolvedValue(null)
    assessmentApiMocks.fetchBuildingScheduleApi.mockResolvedValue([])
    assessmentApiMocks.fetchModifierScheduleApi.mockResolvedValue([])
    assessmentApiMocks.calculateAssessmentApi.mockResolvedValue({
      items: [],
      total_market_value: 0,
      total_assessed_value: 0,
      valuation_summary: null,
      tax_summary: null,
      annual_tax_increase: null,
    })
  })

  afterEach(() => {
    vi.clearAllMocks()
  })

  it('makes registration fields read-only in standalone appraisal', async () => {
    const wrapper = await mountPanel(false)
    const pin = wrapper.find<HTMLInputElement>('input[placeholder^="Auto-generated from Barangay"]')
    const arp = wrapper.find<HTMLInputElement>('input[placeholder^="Optional (if previously declared)"]')
    const classificationLabel = wrapper.findAll('label').find((label) =>
      label.text().includes('Declared Classification'),
    )

    expect(pin.element.readOnly).toBe(true)
    expect(arp.element.readOnly).toBe(true)
    expect(classificationLabel?.find('select').element.disabled).toBe(true)
    expect(wrapper.text()).toContain('Registration details are read-only here.')
    expect(wrapper.text()).toContain('Capstone demonstration:')
    expect(wrapper.text()).not.toContain('on/before Mar 31')
    expect(wrapper.text()).not.toContain('+ Add Building')

    wrapper.unmount()
  })

  it('keeps registration fields editable in the registration wizard', async () => {
    const wrapper = await mountPanel(true)
    const pin = wrapper.find<HTMLInputElement>('input[placeholder^="Auto-generated from Barangay"]')
    const arp = wrapper.find<HTMLInputElement>('input[placeholder^="Optional (if previously declared)"]')
    const classificationLabel = wrapper.findAll('label').find((label) =>
      label.text().includes('Declared Classification'),
    )

    expect(pin.element.readOnly).toBe(false)
    expect(arp.element.readOnly).toBe(false)
    expect(classificationLabel?.find('select').element.disabled).toBe(false)
    expect(wrapper.text()).toContain('+ Add Building')

    wrapper.unmount()
  })
})
