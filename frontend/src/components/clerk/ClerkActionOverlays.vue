<template>
  <ConfirmDialog
    :open="!!resubmitTarget"
    title="Resubmit Returned Registration?"
    message="Ensure all deficiencies and rejected documents have been corrected before forwarding this record back to the Municipal Assessor."
    :detail="resubmitTarget?.remarks"
    detail-label="Assessor Return Remarks"
    confirm-label="Resubmit for Review"
    confirm-variant="warning"
    :loading="actionBusy"
    require-reason
    reason-label="Clerk Correction Note"
    reason-placeholder="Summarize what information or documents were corrected..."
    @confirm="confirmResubmit"
    @cancel="cancelResubmit"
  />

  <ConfirmDialog
    :open="!!submitTarget"
    :title="submitTarget?.status === 'Pending_Intake' ? 'Forward Online Submission to Assessor?' : 'Submit Draft for Review?'"
    :message="`Forward ${submitTarget?.intakeRef || 'this registration'} (${submitTarget?.taxpayerName || ''}) with its verified documents, BLGF PIN, and appraisal draft to the Municipal Assessor for final review and Tax Declaration issuance?`"
    :confirm-label="submitTarget?.status === 'Pending_Intake' ? 'Forward to Assessor' : 'Submit Registration'"
    confirm-variant="primary"
    :loading="actionBusy"
    @confirm="confirmSubmitDraft"
    @cancel="cancelSubmitDraft"
  />

  <ConfirmDialog
    :open="!!returnToTaxpayerTarget"
    title="Return Online Submission to Taxpayer?"
    :message="`Return ${returnToTaxpayerTarget?.intakeRef || 'this declaration'} (${returnToTaxpayerTarget?.taxpayerName || ''}) to the taxpayer so they can correct details or upload clearer replacement documents from their portal?`"
    confirm-label="Return to Taxpayer"
    confirm-variant="warning"
    :loading="actionBusy"
    require-reason
    reason-label="Correction / Document Request Remarks"
    reason-placeholder="Specify what details or supporting documents the taxpayer needs to fix or re-upload..."
    @confirm="confirmReturnToTaxpayer"
    @cancel="cancelReturnToTaxpayer"
  />

  <ConfirmDialog
    :open="!!deleteTarget"
    title="Discard Draft Registration?"
    :message="`Are you sure you want to discard draft ${deleteTarget?.intakeRef || ''}? This removes the draft from the active queue.`"
    confirm-label="Discard Draft"
    confirm-variant="danger"
    :loading="actionBusy"
    @confirm="confirmDeleteDraft"
    @cancel="cancelDeleteDraft"
  />

  <DocumentUploadModal
    :open="!!uploadTarget"
    :property="uploadTarget"
    @close="closeUploadModal"
    @saved="onDocsSaved"
  />
</template>

<script setup lang="ts">
import ConfirmDialog from '@/components/clerk/ConfirmDialog.vue'
import DocumentUploadModal from '@/components/clerk/DocumentUploadModal.vue'
import { useClerkPropertyActions } from '@/composables/useClerkPropertyActions'
import { useToast } from '@/composables/useToast'

const toast = useToast()

const {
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
} = useClerkPropertyActions()

const onDocsSaved = (message: string) => {
  toast.success(message)
}
</script>
