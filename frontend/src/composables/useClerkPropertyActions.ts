import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { usePropertyStore, type PropertyApplication } from '@/stores/property'
import type { Action } from '@/components/tables/DataTable.vue'
import { useToast } from '@/composables/useToast'
import { parseApiError } from '@/services/apiError'

const resubmitTarget = ref<PropertyApplication | null>(null)
const submitTarget = ref<PropertyApplication | null>(null)
const returnToTaxpayerTarget = ref<PropertyApplication | null>(null)
const deleteTarget = ref<PropertyApplication | null>(null)
const uploadTarget = ref<PropertyApplication | null>(null)
const actionBusy = ref(false)
let refreshCallback: (() => Promise<void> | void) | null = null

export function useClerkPropertyActions() {
  const router = useRouter()
  const propertyStore = usePropertyStore()
  const toast = useToast()

  const setRefreshCallback = (fn: (() => Promise<void> | void) | null) => {
    refreshCallback = fn
  }

  const runRefresh = async () => {
    await Promise.allSettled([
      propertyStore.fetchSummary(),
      refreshCallback ? Promise.resolve(refreshCallback()) : Promise.resolve(),
    ])
  }

  const goToView = (app: PropertyApplication) => {
    router.push({ name: 'ClerkPropertyDetail', params: { id: app.id } })
  }

  const goToEdit = (app: PropertyApplication) => {
    router.push({ name: 'NewRegistration', query: { edit: app.id } })
  }

  const openResubmitConfirm = (app: PropertyApplication) => {
    resubmitTarget.value = app
  }

  const openSubmitConfirm = (app: PropertyApplication) => {
    submitTarget.value = app
  }

  const openReturnToTaxpayerConfirm = (app: PropertyApplication) => {
    returnToTaxpayerTarget.value = app
  }

  const openDeleteConfirm = (app: PropertyApplication) => {
    deleteTarget.value = app
  }

  const openUploadModal = (app: PropertyApplication) => {
    uploadTarget.value = app
  }

  const confirmResubmit = async (correctionNotes: string) => {
    if (!resubmitTarget.value) return
    actionBusy.value = true
    const app = resubmitTarget.value
    try {
      await propertyStore.resubmitApplication(app.id, correctionNotes)
      toast.success(`${app.intakeRef} corrected and resubmitted for Municipal Assessor review.`)
      resubmitTarget.value = null
      await runRefresh()
    } catch (e) {
      toast.error(parseApiError(e).message, 'Unable to Resubmit')
    } finally {
      actionBusy.value = false
    }
  }

  const confirmSubmitDraft = async () => {
    if (!submitTarget.value) return
    actionBusy.value = true
    const app = submitTarget.value
    try {
      await propertyStore.submitDraft(app.id)
      toast.success(
        app.status === 'Pending_Intake'
          ? `${app.intakeRef} encoded packet submitted for Municipal Assessor final sign-off.`
          : `${app.intakeRef} submitted for Municipal Assessor review.`,
      )
      submitTarget.value = null
      await runRefresh()
    } catch (e) {
      toast.error(parseApiError(e).message, 'Submission Blocked')
    } finally {
      actionBusy.value = false
    }
  }

  const confirmDeleteDraft = async () => {
    if (!deleteTarget.value) return
    actionBusy.value = true
    const app = deleteTarget.value
    try {
      await propertyStore.deleteDraft(app.id)
      toast.success(`Draft ${app.intakeRef} discarded.`)
      deleteTarget.value = null
      await runRefresh()
    } catch (e) {
      toast.error(parseApiError(e).message, 'Unable to Discard Draft')
    } finally {
      actionBusy.value = false
    }
  }

  const confirmReturnToTaxpayer = async (reason: string) => {
    if (!returnToTaxpayerTarget.value) return
    actionBusy.value = true
    const app = returnToTaxpayerTarget.value
    try {
      await propertyStore.returnToTaxpayer(app.id, reason)
      toast.success(`${app.intakeRef} returned to taxpayer with correction remarks.`)
      returnToTaxpayerTarget.value = null
      await runRefresh()
    } catch (e) {
      toast.error(parseApiError(e).message, 'Unable to Return to Taxpayer')
    } finally {
      actionBusy.value = false
    }
  }

  const cancelReturnToTaxpayer = () => {
    returnToTaxpayerTarget.value = null
  }

  const cancelResubmit = () => {
    resubmitTarget.value = null
  }

  const cancelSubmitDraft = () => {
    submitTarget.value = null
  }

  const cancelDeleteDraft = () => {
    deleteTarget.value = null
  }

  const closeUploadModal = () => {
    uploadTarget.value = null
  }

  const handleTableAction = (action: Action, row: Record<string, unknown>) => {
    const app = row as unknown as PropertyApplication

    switch (action.label) {
      case 'View':
        goToView(app)
        break
      case 'Continue Draft':
      case 'Encode & Appraise':
      case 'Review Intake':
      case 'Edit':
        goToEdit(app)
        break
      case 'Submit':
      case 'Submit Encoded Packet':
      case 'Forward to Assessor':
      case 'Fast-Track to Assessor':
        openSubmitConfirm(app)
        break
      case 'Return to Taxpayer':
        openReturnToTaxpayerConfirm(app)
        break
      case 'Resubmit':
        openResubmitConfirm(app)
        break
      case 'Upload Docs':
        openUploadModal(app)
        break
      case 'Discard Draft':
        openDeleteConfirm(app)
        break
    }
  }

  const isClerkReturned = (row: Record<string, unknown>) =>
    row.status === 'Returned' &&
    (row as unknown as PropertyApplication).returnTarget !== 'taxpayer'

  const clerkTableActions: Action[] = [
    { label: 'View', primary: true },
    { label: 'Encode & Appraise', when: (row) => row.status === 'Pending_Intake' },
    {
      label: 'Submit Encoded Packet',
      when: (row) =>
        row.status === 'Pending_Intake' &&
        (row as unknown as PropertyApplication).assessmentSummary?.status === 'Draft',
    },
    { label: 'Continue Draft', when: (row) => row.status === 'Draft' },
    {
      label: 'Submit',
      when: (row) =>
        row.status === 'Draft' &&
        (row as unknown as PropertyApplication).assessmentSummary?.status === 'Draft',
    },
    { label: 'Edit', when: (row) => isClerkReturned(row) },
    { label: 'Resubmit', color: 'warning', when: (row) => isClerkReturned(row) },
    {
      label: 'Upload Docs',
      when: (row) =>
        isClerkReturned(row) || row.status === 'Draft' || row.status === 'Pending_Intake',
    },
    {
      label: 'Discard Draft',
      color: 'danger',
      when: (row) => row.status === 'Draft',
    },
  ]

  return {
    clerkTableActions,
    handleTableAction,
    setRefreshCallback,
    resubmitTarget,
    submitTarget,
    returnToTaxpayerTarget,
    deleteTarget,
    uploadTarget,
    actionBusy,
    confirmResubmit,
    confirmSubmitDraft,
    confirmReturnToTaxpayer,
    confirmDeleteDraft,
    cancelResubmit,
    cancelSubmitDraft,
    cancelReturnToTaxpayer,
    cancelDeleteDraft,
    closeUploadModal,
    goToView,
    goToEdit,
    openUploadModal,
    openSubmitConfirm,
    openReturnToTaxpayerConfirm,
    openResubmitConfirm,
    openDeleteConfirm,
  }
}
