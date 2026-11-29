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
              Physical Intake Receiving Slip
            </DialogTitle>
            <p class="text-xs text-gray-500 dark:text-gray-400">
              Printable acknowledgment stub for the walk-in taxpayer / representative
            </p>
          </div>
          <div class="flex items-center gap-2">
            <button
              type="button"
              class="inline-flex items-center gap-1.5 px-3.5 py-2 text-sm font-semibold text-white bg-primary-700 hover:bg-primary-800 rounded-lg transition"
              @click="printSlip"
            >
              <PrinterIcon class="w-4 h-4" />
              Print Slip
            </button>
            <button
              type="button"
              aria-label="Close receiving slip"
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
              <p class="text-sm font-semibold text-primary-800 mt-1">
                PROPERTY REGISTRATION RECEIVING / ACKNOWLEDGMENT SLIP
              </p>
            </div>

            <div class="grid grid-cols-2 gap-4 text-sm bg-gray-50 border border-gray-200 rounded-lg p-4">
              <div>
                <p class="text-xs text-gray-500 uppercase">Intake Reference No.</p>
                <p class="font-bold text-base font-mono text-gray-900">{{ application.intakeRef }}</p>
              </div>
              <div class="text-right">
                <p class="text-xs text-gray-500 uppercase">Date Received</p>
                <p class="font-semibold text-gray-900">{{ formattedDate }}</p>
              </div>
              <div>
                <p class="text-xs text-gray-500 uppercase">Declared Owner / Taxpayer</p>
                <p class="font-semibold text-gray-900">{{ application.taxpayerName }}</p>
              </div>
              <div class="text-right">
                <p class="text-xs text-gray-500 uppercase">Property Location</p>
                <p class="font-semibold text-gray-900">{{ locationSummary }}</p>
              </div>
              <div>
                <p class="text-xs text-gray-500 uppercase">Classification / Area</p>
                <p class="font-semibold text-gray-900">
                  {{ application.property?.landClassification || application.propertyType }} ·
                  {{ formatAreaDisplay(application.property?.totalArea, application.property?.areaUnit) || '—' }}
                </p>
              </div>
              <div class="text-right">
                <p class="text-xs text-gray-500 uppercase">Title / PIN Reference</p>
                <p class="font-semibold text-gray-900">
                  {{ application.property?.titleNumber || application.property?.pin || 'Pending Assignment' }}
                </p>
              </div>
              <div v-if="!application.isOwnerDeclarant && (application.declarantName || application.representativeName)" class="col-span-2 pt-2 border-t border-gray-200">
                <p class="text-xs text-gray-500 uppercase">
                  Submitted By ({{ application.declarantCapacity || 'Authorized Representative' }})
                </p>
                <p class="font-semibold text-gray-900">
                  {{ application.declarantName || application.representativeName }}
                  <span v-if="application.declarantContact || application.representativeContact" class="font-normal text-gray-600">
                    ({{ application.declarantContact || application.representativeContact }})
                  </span>
                </p>
                <p v-if="application.declarantAddress" class="text-xs text-gray-600">
                  {{ application.declarantAddress }}
                </p>
              </div>
            </div>

            <div>
              <h3 class="text-xs font-bold uppercase tracking-wider text-gray-700 mb-2">
                Supporting Documents Checklist
              </h3>
              <table class="w-full text-xs border border-gray-300">
                <thead class="bg-gray-100">
                  <tr>
                    <th class="px-3 py-2 text-left border-b border-gray-300">Document Type</th>
                    <th class="px-3 py-2 text-left border-b border-gray-300">File / Reference</th>
                    <th class="px-3 py-2 text-right border-b border-gray-300">Status</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                  <tr v-for="doc in visibleDocs" :key="doc.type">
                    <td class="px-3 py-1.5 font-medium">
                      {{ getDocumentDisplayMeta(doc.type, application.property?.titleType).displayName }}
                      <span v-if="isRequired(doc.type)" class="text-red-600 font-bold">*</span>
                    </td>
                    <td class="px-3 py-1.5 text-gray-600">
                      {{ doc.fileName || 'Not submitted' }}
                      <span v-if="doc.documentRefNo"> (Ref: {{ doc.documentRefNo }})</span>
                    </td>
                    <td class="px-3 py-1.5 text-right font-semibold">
                      {{ doc.uploadStatus === 'Pending' ? 'Not Submitted' : doc.uploadStatus }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="grid grid-cols-2 gap-8 pt-6 text-xs">
              <div>
                <p class="text-gray-500 mb-6">Received by (Assessment Clerk):</p>
                <div class="border-t border-gray-700 pt-1">
                  <p class="font-bold text-gray-900">{{ receivingClerkName }}</p>
                  <p class="text-gray-600">Assessment Clerk, Magarao Assessor's Office</p>
                </div>
              </div>
              <div>
                <p class="text-gray-500 mb-6">Submitted by (Taxpayer / Representative):</p>
                <div class="border-t border-gray-700 pt-1">
                  <p class="font-bold text-gray-900">
                    {{ (!application.isOwnerDeclarant && (application.declarantName || application.representativeName)) || application.taxpayerName }}
                  </p>
                  <p class="text-gray-600">Signature over Printed Name</p>
                </div>
              </div>
            </div>

            <p class="text-[11px] text-gray-500 border-t border-gray-200 pt-3">
              Please present this receiving slip and reference number <strong>{{ application.intakeRef }}</strong>
              when following up on your property registration with the Office of the Municipal Assessor.
              Approval is subject to document verification and final review by the Municipal Assessor.
            </p>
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
import { useAuthStore } from '@/stores/auth'
import { formatAreaDisplay, getDocumentDisplayMeta, requiredDocumentTypesFor } from '@/constants/documents'
import { createEmptyDocuments, getVisibleDocuments } from '@/utils/documents'

interface Props {
  open: boolean
  application: PropertyApplication | null
}

const props = defineProps<Props>()
defineEmits<{ close: [] }>()

const authStore = useAuthStore()
const printableRef = ref<HTMLElement | null>(null)

const receivingClerkName = computed(
  () => props.application?.createdByName || authStore.currentUser?.fullName || 'Assessment Clerk',
)

const formattedDate = computed(() => {
  const raw = props.application?.submittedAt || props.application?.submissionDate
  if (!raw) return new Date().toLocaleDateString('en-PH', { year: 'numeric', month: 'long', day: 'numeric' })
  return new Date(raw).toLocaleDateString('en-PH', { year: 'numeric', month: 'long', day: 'numeric' })
})

const locationSummary = computed(() => {
  const loc = props.application?.location
  if (!loc) return props.application?.barangay || 'Magarao, Camarines Sur'
  return [loc.street, loc.sitioPurok, loc.barangay, loc.municipality].filter(Boolean).join(', ')
})

const requiredSet = computed(() =>
  new Set(
    props.application?.requiredDocuments?.length
      ? props.application.requiredDocuments
      : requiredDocumentTypesFor(
          props.application?.property?.titleType,
          !!props.application?.taxExempt,
          props.application?.isOwnerDeclarant ?? true,
          props.application?.checklistVersion ?? 2,
          props.application?.property?.propertyKind ?? 'Land',
        ),
  ),
)

const isRequired = (type: string) => requiredSet.value.has(type)

const visibleDocs = computed(() => {
  const empty = createEmptyDocuments()
  const merged = empty.map((slot) => {
    const existing = props.application?.documents?.find((d) => d.type === slot.type)
    return existing ?? slot
  })
  return getVisibleDocuments(merged, {
    titleType: props.application?.property?.titleType,
    propertyKind: props.application?.property?.propertyKind ?? 'Land',
    taxExempt: !!props.application?.taxExempt,
    isOwnerDeclarant: props.application?.isOwnerDeclarant ?? true,
    checklistVersion: props.application?.checklistVersion ?? 2,
    requiredOverride: props.application?.requiredDocuments,
  })
})

const printSlip = () => {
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
  <title>Receiving Slip - ${props.application?.intakeRef || ''}</title>
  <style>
    body { font-family: Arial, Helvetica, sans-serif; color: #111827; padding: 24px; line-height: 1.45; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th, td { border: 1px solid #d1d5db; padding: 6px 10px; font-size: 12px; text-align: left; }
    th { background: #f3f4f6; }
    .text-right { text-align: right; }
    .text-center { text-align: center; }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .col-span-2 { grid-column: span 2; }
    .border-b-2 { border-bottom: 2px solid #1f2937; padding-bottom: 12px; margin-bottom: 14px; }
    .border-t { border-top: 1px solid #374151; padding-top: 6px; margin-top: 28px; }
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
