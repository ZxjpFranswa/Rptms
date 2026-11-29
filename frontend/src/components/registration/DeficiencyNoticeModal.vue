<template>
  <Dialog :open="open" class="relative z-[70]" @close="$emit('close')">
    <div class="no-print fixed inset-0 bg-black/50 backdrop-blur-sm" aria-hidden="true" />
    <div class="fixed inset-0 flex items-center justify-center p-4 overflow-y-auto">
      <DialogPanel
        class="w-full max-w-2xl rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-2xl overflow-hidden max-h-[92vh] flex flex-col"
      >
        <div class="no-print px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between gap-3">
          <div>
            <DialogTitle class="text-lg font-bold text-gray-900 dark:text-white">
              {{ isRejection ? 'Notice of Rejection' : 'Notice of Return / Deficiency' }}
            </DialogTitle>
            <p class="text-xs text-gray-500 dark:text-gray-400">
              Official written notice for the external taxpayer explaining required corrections or rejection grounds
            </p>
          </div>
          <div class="flex items-center gap-2">
            <button
              type="button"
              class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-white bg-primary-700 hover:bg-primary-800 rounded-lg transition"
              @click="printNotice"
            >
              <PrinterIcon class="w-4 h-4" />
              Print Notice
            </button>
            <button
              type="button"
              aria-label="Close notice preview"
              class="p-2 text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition"
              @click="$emit('close')"
            >
              <XMarkIcon class="w-5 h-5" />
            </button>
          </div>
        </div>

        <div ref="printableRef" class="p-6 overflow-y-auto flex-1 bg-white text-gray-900">
          <div v-if="application" class="space-y-5 border border-gray-300 rounded-lg p-6">
            <div class="text-center border-b-2 border-gray-800 pb-4">
              <p class="text-xs uppercase tracking-widest text-gray-600">Republic of the Philippines</p>
              <p class="text-xs uppercase tracking-wider text-gray-600">Province of Camarines Sur · Municipality of Magarao</p>
              <h2 class="text-lg font-bold uppercase mt-1">Office of the Municipal Assessor</h2>
              <p
                :class="[
                  'text-sm font-bold uppercase mt-1',
                  isRejection ? 'text-red-700' : 'text-amber-800',
                ]"
              >
                {{ isRejection ? 'NOTICE OF REGISTRATION REJECTION' : 'NOTICE OF DEFICIENCY / RETURN FOR CORRECTION' }}
              </p>
            </div>

            <div class="grid grid-cols-2 gap-4 text-sm bg-gray-50 border border-gray-200 rounded-lg p-4">
              <div>
                <p class="text-xs text-gray-500 uppercase">Intake Reference No.</p>
                <p class="font-bold font-mono text-gray-900">{{ application.intakeRef }}</p>
              </div>
              <div class="text-right">
                <p class="text-xs text-gray-500 uppercase">Date of Notice</p>
                <p class="font-semibold text-gray-900">{{ noticeDate }}</p>
              </div>
              <div>
                <p class="text-xs text-gray-500 uppercase">Applicant / Owner</p>
                <p class="font-semibold text-gray-900">{{ application.taxpayerName }}</p>
                <p v-if="application.taxpayer?.address" class="text-xs text-gray-600">
                  {{ application.taxpayer.address }}
                </p>
              </div>
              <div class="text-right">
                <p class="text-xs text-gray-500 uppercase">Property Location</p>
                <p class="font-semibold text-gray-900">{{ application.barangay }}, Magarao</p>
              </div>
            </div>

            <div class="space-y-2">
              <h3 class="text-xs font-bold uppercase tracking-wider text-gray-700">
                {{ isRejection ? 'Grounds for Rejection' : 'Assessor Remarks / Required Corrections' }}
              </h3>
              <div class="p-4 rounded-lg border border-gray-300 bg-gray-50 text-sm whitespace-pre-wrap">
                {{ application.remarks || 'No general remarks specified.' }}
              </div>
            </div>

            <div v-if="rejectedDocs.length > 0" class="space-y-2">
              <h3 class="text-xs font-bold uppercase tracking-wider text-red-700">
                Rejected / Defective Supporting Documents
              </h3>
              <table class="w-full text-xs border border-gray-300">
                <thead class="bg-red-50">
                  <tr>
                    <th class="px-3 py-2 text-left border-b border-gray-300">Document Type</th>
                    <th class="px-3 py-2 text-left border-b border-gray-300">Submitted File</th>
                    <th class="px-3 py-2 text-left border-b border-gray-300">Deficiency / Reason</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                  <tr v-for="doc in rejectedDocs" :key="doc.type">
                    <td class="px-3 py-2 font-semibold">{{ doc.type }}</td>
                    <td class="px-3 py-2 text-gray-600">{{ doc.fileName || '—' }}</td>
                    <td class="px-3 py-2 text-red-800">{{ doc.rejectionRemarks || 'Needs clear/valid replacement' }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div v-if="!isRejection && missingDocs.length > 0" class="space-y-1">
              <h3 class="text-xs font-bold uppercase tracking-wider text-amber-800">
                Missing Required Documents
              </h3>
              <ul class="list-disc list-inside text-sm text-gray-800 pl-1">
                <li v-for="docType in missingDocs" :key="docType">{{ docType }}</li>
              </ul>
            </div>

            <p class="text-xs text-gray-700 leading-relaxed pt-2">
              <template v-if="isRejection">
                This application has been closed as <strong>Rejected</strong>. Please consult the Office of the
                Municipal Assessor if you wish to clarify the findings or submit a new complete filing.
              </template>
              <template v-else>
                Please submit the corrected information and/or replacement documents at the Office of the Municipal
                Assessor, referencing <strong>{{ application.intakeRef }}</strong>, so your registration can be
                resubmitted for review.
              </template>
            </p>

            <div class="pt-8 flex justify-end text-xs">
              <div class="w-64 text-center">
                <div class="border-t border-gray-700 pt-1">
                  <p class="font-bold text-gray-900">{{ application.reviewedByName || 'Municipal Assessor' }}</p>
                  <p class="text-gray-600">Office of the Municipal Assessor</p>
                </div>
              </div>
            </div>
          </div>
        </div>
      </DialogPanel>
    </div>
  </Dialog>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { Dialog, DialogPanel, DialogTitle } from '@headlessui/vue'
import { PrinterIcon, XMarkIcon } from '@heroicons/vue/24/outline'
import type { PropertyApplication } from '@/stores/property'
import { missingRequiredDocuments, rejectedDocumentsList } from '@/utils/documents'

interface Props {
  open: boolean
  application: PropertyApplication | null
}

const props = defineProps<Props>()
defineEmits<{ close: [] }>()

const printableRef = ref<HTMLElement | null>(null)

const isRejection = computed(() => props.application?.status === 'Rejected')

const noticeDate = computed(() => {
  const raw = props.application?.reviewedAt || props.application?.updatedAt
  return new Date(raw || Date.now()).toLocaleDateString('en-PH', {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
  })
})

const rejectedDocs = computed(() => rejectedDocumentsList(props.application?.documents || []))

const missingDocs = computed(() => {
  const required = props.application?.requiredDocuments
  if (required?.length) {
    const docs = props.application?.documents || []
    return required
      .filter((type) => {
        const doc = docs.find((d) => d.type === type)
        return !doc || doc.uploadStatus === 'Pending' || doc.uploadStatus === 'Rejected'
      })
      .filter((type) => !rejectedDocs.value.some((r) => r.type === type))
  }
  return missingRequiredDocuments(
    props.application?.documents || [],
    props.application?.property?.titleType,
    !!props.application?.taxExempt,
    props.application?.isOwnerDeclarant ?? true,
    props.application?.checklistVersion ?? 2,
    props.application?.property?.propertyKind ?? 'Land',
  ).filter((type) => !rejectedDocs.value.some((r) => r.type === type))
})

const printNotice = () => {
  const html = printableRef.value?.innerHTML
  if (!html) return
  const win = window.open('', '_blank', 'width=820,height=920')
  if (!win) {
    window.print()
    return
  }
  win.document.write(`<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title>${isRejection.value ? 'Notice of Rejection' : 'Notice of Deficiency'} - ${props.application?.intakeRef || ''}</title>
  <style>
    body { font-family: Arial, Helvetica, sans-serif; color: #111827; padding: 24px; line-height: 1.45; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th, td { border: 1px solid #d1d5db; padding: 6px 10px; font-size: 12px; text-align: left; }
    th { background: #f3f4f6; }
    .text-right { text-align: right; }
    .text-center { text-align: center; }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .border-b-2 { border-bottom: 2px solid #1f2937; padding-bottom: 12px; margin-bottom: 14px; }
    .border-t { border-top: 1px solid #374151; padding-top: 6px; margin-top: 32px; }
    .font-bold { font-weight: 700; }
    .uppercase { text-transform: uppercase; }
    .text-xs { font-size: 11px; color: #4b5563; }
    @media print { body { padding: 0; } }
  </style>
</head>
<body>${html}</body>
</html>`)
  win.document.close()
  win.focus()
  win.print()
}
</script>
