<template>
  <Dialog :open="open" class="relative z-[60]" @close="$emit('close')">
    <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" aria-hidden="true" />
    <div class="fixed inset-0 flex items-center justify-center p-4">
      <DialogPanel
        class="w-full max-w-3xl rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-2xl overflow-hidden max-h-[90vh] flex flex-col"
      >
        <div class="p-5 sm:p-6 border-b border-gray-200 dark:border-gray-700 flex-shrink-0">
          <DialogTitle class="text-lg font-bold text-gray-900 dark:text-white">
            Manage Supporting Documents
          </DialogTitle>
          <p v-if="property" class="text-sm text-gray-600 dark:text-gray-400 mt-1">
            {{ property.intakeRef }} — {{ property.taxpayerName }}
          </p>
          <p
            v-if="property?.remarks && property.status === 'Returned'"
            class="mt-3 text-sm text-amber-900 dark:text-amber-200 bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 rounded-lg px-3.5 py-2.5"
          >
            <strong>Assessor remarks:</strong> {{ property.remarks }}
          </p>
        </div>

        <div class="p-5 sm:p-6 overflow-y-auto flex-1">
          <DocumentUploadTable
            v-model="localDocs"
            :application-id="property?.id"
            :allow-modify-verified="!!property && (property.status === 'Draft' || property.status === 'Pending_Intake' || (property.status === 'Returned' && property.returnTarget !== 'taxpayer'))"
            :tax-exempt="!!property?.taxExempt"
            :title-type="property?.property?.titleType || ''"
            :property-kind="property?.property?.propertyKind || 'Land'"
            :has-plants-trees="(property?.technical?.plantsTrees?.length ?? 0) > 0"
            :is-owner-declarant="property?.isOwnerDeclarant ?? true"
            :checklist-version="property?.checklistVersion ?? 2"
            :required-override="property?.requiredDocuments"
          />
        </div>

        <div class="p-5 sm:p-6 border-t border-gray-200 dark:border-gray-700 flex justify-end gap-3 flex-shrink-0">
          <button
            type="button"
            class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition"
            @click="$emit('close')"
          >
            Close
          </button>
          <button
            type="button"
            :disabled="saving"
            class="px-4 py-2 text-sm font-semibold text-white bg-primary-700 hover:bg-primary-800 disabled:opacity-50 rounded-lg transition"
            @click="saveAndClose"
          >
            {{ saving ? 'Syncing...' : 'Done & Refresh' }}
          </button>
        </div>
      </DialogPanel>
    </div>
  </Dialog>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
import { Dialog, DialogPanel, DialogTitle } from '@headlessui/vue'
import type { PropertyApplication, PropertyDocument } from '@/stores/property'
import { usePropertyStore } from '@/stores/property'
import DocumentUploadTable from '@/components/forms/DocumentUploadTable.vue'
import { createEmptyDocuments, countUploadedDocuments } from '@/utils/documents'

interface Props {
  open: boolean
  property: PropertyApplication | null
}

const props = defineProps<Props>()
const emit = defineEmits<{
  close: []
  saved: [message: string]
}>()

const propertyStore = usePropertyStore()
const localDocs = ref<PropertyDocument[]>(createEmptyDocuments())
const saving = ref(false)

const mergeDocuments = (property: PropertyApplication | null) => {
  const empty = createEmptyDocuments()
  if (!property?.documents?.length) {
    localDocs.value = empty
    return
  }
  localDocs.value = empty.map((slot) => {
    const existing = property.documents!.find((d) => d.type === slot.type)
    return existing ? { ...slot, ...existing, previewUrl: undefined } : slot
  })
}

watch(
  () => props.property,
  (p) => mergeDocuments(p),
  { immediate: true },
)

const saveAndClose = async () => {
  if (!props.property) return
  saving.value = true
  try {
    await propertyStore.fetchRegistrationById(props.property.id)
    const count = countUploadedDocuments(localDocs.value, !!props.property.taxExempt)
    emit('saved', `${count} supporting document(s) synced.`)
    emit('close')
  } finally {
    saving.value = false
  }
}
</script>
