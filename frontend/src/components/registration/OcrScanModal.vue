<template>
  <Dialog :open="open" class="relative z-[70]" @close="handleClose">
    <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" aria-hidden="true" />
    <div class="fixed inset-0 flex items-center justify-center p-3 sm:p-5 overflow-y-auto">
      <DialogPanel
        class="w-full max-w-3xl max-h-[92vh] rounded-2xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-2xl overflow-hidden flex flex-col"
      >
        <!-- Header -->
        <div class="px-5 sm:px-6 py-4 bg-primary-900 text-white flex items-start justify-between gap-3 flex-shrink-0">
          <div class="space-y-0.5 min-w-0">
            <div class="flex items-center gap-2">
              <SparklesIcon class="w-5 h-5 text-amber-300 flex-shrink-0" />
              <DialogTitle class="text-base sm:text-lg font-bold tracking-tight">
                Scan Document with OCR
              </DialogTitle>
            </div>
            <p class="text-xs text-primary-100">
              Extract property details from a TCT/OCT, Survey Plan, Tax Declaration, or Deed of Sale (JPG, PNG, WEBP, or PDF). Runs locally in your browser.
            </p>
          </div>
          <button
            type="button"
            aria-label="Close OCR scanner"
            class="p-1.5 rounded-lg text-primary-100 hover:text-white hover:bg-white/15 transition flex-shrink-0"
            @click="handleClose"
          >
            <XMarkIcon class="w-5 h-5" />
          </button>
        </div>

        <!-- Body -->
        <div class="p-5 sm:p-6 overflow-y-auto flex-1 space-y-5">
          <!-- Error Banner -->
          <div
            v-if="scanError"
            role="alert"
            class="p-3.5 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 flex items-start justify-between gap-2 text-xs text-red-800 dark:text-red-200"
          >
            <span>{{ scanError }}</span>
            <button type="button" class="font-semibold underline flex-shrink-0" @click="scanError = ''">
              Dismiss
            </button>
          </div>

          <!-- STATE 1: Upload / Drop File -->
          <div v-if="!scanning && !parseResult" class="space-y-4">
            <div
              class="rounded-2xl border-2 border-dashed p-7 text-center transition cursor-pointer"
              :class="
                isDragging
                  ? 'border-primary-600 bg-primary-50/70 dark:bg-primary-950/40'
                  : 'border-gray-300 dark:border-gray-600 bg-gray-50/60 dark:bg-gray-900/40 hover:border-primary-400'
              "
              @dragover.prevent="isDragging = true"
              @dragleave.prevent="isDragging = false"
              @drop.prevent="onDropFile"
              @click="fileInputRef?.click()"
            >
              <DocumentMagnifyingGlassIcon class="w-10 h-10 mx-auto text-primary-700 dark:text-primary-400 mb-2.5" />
              <p class="text-sm font-bold text-gray-900 dark:text-white">
                Drop a scanned document here, or click to browse
              </p>
              <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                Supports JPG, PNG, WEBP, and PDF (up to 10 MB · scans pages 1–2 of PDFs)
              </p>
              <div class="mt-4">
                <span class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-xs font-semibold text-white bg-primary-800 hover:bg-primary-900 shadow-sm transition">
                  <ArrowUpTrayIcon class="w-4 h-4" />
                  <span>Choose Image or PDF</span>
                </span>
              </div>
              <input
                ref="fileInputRef"
                type="file"
                accept=".pdf,.jpg,.jpeg,.png,.webp"
                class="hidden"
                @change="onPickFile"
              />
            </div>

            <div class="p-3.5 rounded-xl bg-blue-50/70 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-800 text-xs text-blue-900 dark:text-blue-200 space-y-1">
              <p class="font-bold">Tips for best OCR accuracy:</p>
              <ul class="list-disc list-inside space-y-0.5 text-blue-800 dark:text-blue-300">
                <li>Use straight, well-lit scans or clear photos of TCT/OCT, Survey Plans, or Tax Declarations.</li>
                <li>OCR will never overwrite fields you already filled in unless you explicitly check them.</li>
                <li>You can optionally attach the scanned file straight to its matching document requirement after reviewing.</li>
              </ul>
            </div>
          </div>

          <!-- STATE 2: Scanning Progress -->
          <div v-else-if="scanning" class="py-8 space-y-5 text-center">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-primary-50 dark:bg-primary-900/40 text-primary-700 dark:text-primary-300 flex items-center justify-center animate-pulse">
              <SparklesIcon class="w-7 h-7" />
            </div>
            <div class="space-y-1">
              <p class="text-sm font-bold text-gray-900 dark:text-white">
                {{ progressState.message || 'Scanning document with OCR...' }}
              </p>
              <p v-if="scannedFile" class="text-xs text-gray-500 dark:text-gray-400">
                {{ scannedFile.name }} ({{ formatFileSize(scannedFile.size) }})
              </p>
            </div>
            <div class="max-w-md mx-auto space-y-1.5">
              <div class="w-full h-2.5 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
                <div
                  class="h-full bg-primary-700 transition-all duration-200 rounded-full"
                  :style="{ width: `${Math.max(8, progressState.progress)}%` }"
                />
              </div>
              <p class="text-xs font-semibold text-primary-800 dark:text-primary-300">
                {{ progressState.progress }}%
              </p>
            </div>
            <div>
              <button
                type="button"
                class="px-3.5 py-1.5 text-xs font-semibold text-gray-700 dark:text-gray-300 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700"
                @click="cancelScan"
              >
                Cancel Scan
              </button>
            </div>
          </div>

          <!-- STATE 3: Review & Selective Apply -->
          <div v-else-if="parseResult" class="space-y-4">
            <!-- Summary Strip -->
            <div class="p-3.5 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div class="min-w-0 space-y-0.5">
                <div class="flex items-center gap-2 flex-wrap">
                  <span class="text-xs font-bold text-gray-900 dark:text-white truncate">
                    {{ scannedFile?.name || 'Scanned Document' }}
                  </span>
                  <span
                    v-if="parseResult.detectedDocType"
                    class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-primary-100 text-primary-800 dark:bg-primary-900/50 dark:text-primary-200"
                  >
                    Detected: {{ parseResult.detectedDocType }}
                  </span>
                  <span
                    class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                    :class="
                      parseResult.overallConfidence >= 70
                        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200'
                        : parseResult.overallConfidence >= 45
                          ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200'
                          : 'bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-200'
                    "
                  >
                    OCR Confidence: {{ parseResult.overallConfidence }}%
                  </span>
                </div>
                <p class="text-[11px] text-gray-500 dark:text-gray-400">
                  Found {{ editableFields.length }} field{{ editableFields.length === 1 ? '' : 's' }}
                  across {{ lastScanMeta.pagesScanned }} page{{ lastScanMeta.pagesScanned === 1 ? '' : 's' }}
                  in {{ (lastScanMeta.durationMs / 1000).toFixed(1) }}s.
                  Review and adjust any value before applying.
                </p>
              </div>
              <button
                type="button"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold text-primary-800 dark:text-primary-300 border border-primary-300 dark:border-primary-700 hover:bg-primary-50 dark:hover:bg-primary-900/30 whitespace-nowrap self-start sm:self-center"
                @click="resetScanner"
              >
                Scan Another File
              </button>
            </div>

            <!-- Linked Owner Protection Notice -->
            <div
              v-if="ownerLocked && skippedLockedOwnerCount > 0"
              class="p-3 rounded-xl bg-blue-50 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-800 text-xs text-blue-900 dark:text-blue-200"
            >
              <strong>Linked Owner Protected:</strong> {{ skippedLockedOwnerCount }} owner identity field{{ skippedLockedOwnerCount === 1 ? '' : 's' }} were skipped because an existing Taxpayer Registry profile is currently linked.
            </div>

            <!-- Empty Extraction Warning -->
            <div
              v-if="editableFields.length === 0"
              class="p-5 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 text-center space-y-2 text-xs text-amber-900 dark:text-amber-200"
            >
              <p class="font-bold text-sm">No structured property fields were recognized automatically.</p>
              <p>
                The scan may be handwritten, rotated, or low-resolution. You can inspect the raw OCR text below, try a clearer image, or still attach this file to a document slot.
              </p>
            </div>

            <!-- Extracted Fields Checklist -->
            <template v-else>
              <div class="flex items-center justify-between gap-2 flex-wrap text-xs">
                <span class="font-semibold text-gray-700 dark:text-gray-300">
                  {{ selectedCount }} of {{ editableFields.length }} field{{ editableFields.length === 1 ? '' : 's' }} selected to apply
                </span>
                <div class="flex items-center gap-2">
                  <button type="button" class="font-semibold text-primary-800 dark:text-primary-400 hover:underline" @click="selectOnlyEmpty">
                    Only Empty Fields
                  </button>
                  <span class="text-gray-300 dark:text-gray-600">·</span>
                  <button type="button" class="font-semibold text-primary-800 dark:text-primary-400 hover:underline" @click="selectAll(true)">
                    Select All
                  </button>
                  <span class="text-gray-300 dark:text-gray-600">·</span>
                  <button type="button" class="font-semibold text-gray-500 hover:underline" @click="selectAll(false)">
                    Clear
                  </button>
                </div>
              </div>

              <div class="space-y-4">
                <section
                  v-for="group in groupedFields"
                  :key="group.section"
                  class="rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden"
                >
                  <div class="px-3.5 py-2 bg-gray-50 dark:bg-gray-900/60 border-b border-gray-200 dark:border-gray-700 text-[11px] font-bold uppercase tracking-wider text-gray-600 dark:text-gray-300">
                    {{ group.title }}
                  </div>
                  <div class="divide-y divide-gray-100 dark:divide-gray-700/70">
                    <div
                      v-for="item in group.items"
                      :key="item.key"
                      class="p-3 flex items-start gap-3 transition"
                      :class="item.selected ? 'bg-primary-50/30 dark:bg-primary-950/15' : 'bg-white dark:bg-gray-800'"
                    >
                      <input
                        v-model="item.selected"
                        type="checkbox"
                        :aria-label="`Apply ${item.label}`"
                        class="mt-2 w-4 h-4 rounded border-gray-300 text-primary-700 focus:ring-primary-500"
                      />
                      <div class="flex-1 min-w-0 space-y-1">
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                          <label class="text-xs font-semibold text-gray-900 dark:text-white">
                            {{ item.label }}
                          </label>
                          <div class="flex items-center gap-1.5">
                            <span
                              v-if="item.willOverwrite"
                              class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200"
                              :title="`Current form value: ${item.existingValue}`"
                            >
                              Overwrites "{{ item.existingValue }}"
                            </span>
                            <span
                              class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase"
                              :class="
                                item.confidence === 'high'
                                  ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200'
                                  : item.confidence === 'medium'
                                    ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-200'
                                    : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300'
                              "
                            >
                              {{ item.confidence }}
                            </span>
                          </div>
                        </div>

                        <!-- Select control for constrained dropdown fields -->
                        <select
                          v-if="dropdownOptionsFor(item.key)"
                          v-model="item.value"
                          class="w-full px-2.5 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                        >
                          <option v-for="opt in dropdownOptionsFor(item.key)" :key="opt" :value="opt">
                            {{ opt }}
                          </option>
                        </select>
                        <input
                          v-else
                          v-model="item.value"
                          :type="item.key === 'titleDate' ? 'date' : 'text'"
                          class="w-full px-2.5 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                        />
                      </div>
                    </div>
                  </div>
                </section>
              </div>
            </template>

            <!-- Optional Auto-Attach Scanned File -->
            <div
              v-if="!alreadyAttached && scannedFile && availableSlots.length > 0"
              class="p-3.5 rounded-xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50/60 dark:bg-emerald-950/25 space-y-2.5"
            >
              <label class="flex items-start gap-2.5 cursor-pointer text-xs">
                <input
                  v-model="attachToSlot"
                  type="checkbox"
                  class="mt-0.5 w-4 h-4 rounded border-gray-300 text-emerald-700 focus:ring-emerald-500"
                />
                <span class="text-emerald-950 dark:text-emerald-100">
                  <strong>Also attach this scanned file</strong> directly to the registration document checklist
                </span>
              </label>
              <select
                v-if="attachToSlot"
                v-model="targetSlotType"
                class="w-full px-2.5 py-1.5 text-xs border border-emerald-300 dark:border-emerald-700 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-emerald-500"
              >
                <option value="">— Choose target document slot —</option>
                <option v-for="slot in availableSlots" :key="slot.type" :value="slot.type">
                  {{ slot.label }}{{ slot.required ? ' (Required)' : '' }}
                </option>
              </select>
            </div>

            <!-- Collapsible Raw OCR Text -->
            <details class="rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/40">
              <summary class="px-3.5 py-2.5 text-xs font-semibold text-gray-700 dark:text-gray-300 cursor-pointer select-none">
                View Raw OCR Text ({{ parseResult.rawText.length }} characters)
              </summary>
              <pre class="px-3.5 pb-3 text-[11px] font-mono text-gray-600 dark:text-gray-300 whitespace-pre-wrap max-h-48 overflow-y-auto border-t border-gray-200 dark:border-gray-700 pt-2.5">{{ parseResult.rawText || '(No text extracted)' }}</pre>
            </details>
          </div>
        </div>

        <!-- Footer -->
        <div class="px-5 sm:px-6 py-3.5 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/60 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 flex-shrink-0">
          <p class="text-[11px] text-gray-500 dark:text-gray-400">
            OCR assists encoding only — always verify applied values against the original document.
          </p>
          <div class="flex items-center justify-end gap-2">
            <button
              type="button"
              class="px-3.5 py-2 text-xs font-semibold text-gray-700 dark:text-gray-200 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition"
              @click="handleClose"
            >
              Close
            </button>
            <button
              v-if="parseResult"
              type="button"
              :disabled="!canApply"
              class="px-4 py-2 text-xs font-bold text-white bg-primary-800 hover:bg-primary-900 disabled:opacity-50 disabled:cursor-not-allowed rounded-lg shadow-sm transition"
              @click="handleApply"
            >
              {{ applyButtonLabel }}
            </button>
          </div>
        </div>
      </DialogPanel>
    </div>
  </Dialog>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Dialog, DialogPanel, DialogTitle } from '@headlessui/vue'
import {
  ArrowUpTrayIcon,
  DocumentMagnifyingGlassIcon,
  SparklesIcon,
  XMarkIcon,
} from '@heroicons/vue/24/outline'
import {
  actualUseOptions,
  buildingStructuralTypes,
  landClassifications,
  magaraoBarangays,
} from '@/constants/assessment'
import { OWNER_TYPES, PROPERTY_KINDS, TITLE_TYPES } from '@/constants/documents'
import { formatFileSize, validateDocumentFile } from '@/utils/documents'
import { runOcrOnSource, type OcrProgressUpdate } from '@/services/ocrEngine'
import {
  parsePropertyDocumentOcr,
  type OcrConfidenceLevel,
  type OcrFieldKey,
  type OcrFieldSection,
  type OcrMode,
  type PropertyOcrParseResult,
} from '@/utils/ocrParser'

export interface OcrAttachSlotOption {
  type: string
  label: string
  required: boolean
}

export interface OcrApplyPayload {
  values: Partial<Record<OcrFieldKey, string>>
  attachFile?: File | null
  attachSlotType?: string | null
}

interface EditableOcrRow {
  key: OcrFieldKey
  label: string
  section: OcrFieldSection
  value: string
  confidence: OcrConfidenceLevel
  existingValue: string
  willOverwrite: boolean
  selected: boolean
}

interface Props {
  open: boolean
  mode: OcrMode
  currentValues: Record<string, string | number | boolean | undefined | null>
  ownerLocked?: boolean
  availableSlots?: OcrAttachSlotOption[]
  initialFile?: File | null
  alreadyAttached?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  ownerLocked: false,
  availableSlots: () => [],
  initialFile: null,
  alreadyAttached: false,
})

const emit = defineEmits<{
  close: []
  apply: [payload: OcrApplyPayload]
}>()

const fileInputRef = ref<HTMLInputElement | null>(null)
const isDragging = ref(false)
const scanning = ref(false)
const scanError = ref('')
const scannedFile = ref<File | null>(null)
const parseResult = ref<PropertyOcrParseResult | null>(null)
const editableFields = ref<EditableOcrRow[]>([])
const skippedLockedOwnerCount = ref(0)
const attachToSlot = ref(false)
const targetSlotType = ref('')
const lastScanMeta = ref({ pagesScanned: 1, durationMs: 0 })
const progressState = ref<OcrProgressUpdate>({
  stage: 'loading_engine',
  progress: 0,
  message: '',
})

let abortController: AbortController | null = null

const SECTION_ORDER: Array<{ section: OcrFieldSection; title: string }> = [
  { section: 'owner', title: '1. Owner & Declarant' },
  { section: 'property', title: '2A. Ownership & Legal Information' },
  { section: 'location', title: '2B. Street / Sitio & Barangay' },
  { section: 'technical', title: '3. Technical — Adjoining Boundaries' },
  { section: 'appraisal', title: '4. Appraisal — Identifiers, Classification & Area' },
  { section: 'building', title: '4B. Appraisal — Building / Improvement Details' },
]

const groupedFields = computed(() =>
  SECTION_ORDER.map((s) => ({
    ...s,
    items: editableFields.value.filter((f) => f.section === s.section),
  })).filter((g) => g.items.length > 0),
)

const selectedCount = computed(() => editableFields.value.filter((f) => f.selected).length)

const willAttachFile = computed(
  () => !props.alreadyAttached && attachToSlot.value && !!scannedFile.value && !!targetSlotType.value,
)

const canApply = computed(() => selectedCount.value > 0 || willAttachFile.value)

const applyButtonLabel = computed(() => {
  if (selectedCount.value > 0 && willAttachFile.value) {
    return `Apply ${selectedCount.value} Field${selectedCount.value === 1 ? '' : 's'} & Attach File`
  }
  if (selectedCount.value > 0) {
    return `Apply ${selectedCount.value} Selected Field${selectedCount.value === 1 ? '' : 's'}`
  }
  if (willAttachFile.value) {
    return 'Attach Scanned File'
  }
  return 'Select Fields to Apply'
})

const dropdownOptionsFor = (key: OcrFieldKey): readonly string[] | null => {
  switch (key) {
    case 'barangay':
      return magaraoBarangays
    case 'titleType':
      return TITLE_TYPES
    case 'areaUnit':
      return ['sq.m', 'hectares']
    case 'landClassification':
    case 'buildingClassification':
      return landClassifications
    case 'actualUse':
    case 'buildingActualUse':
      return actualUseOptions
    case 'propertyKind':
      return PROPERTY_KINDS
    case 'ownerType':
      return OWNER_TYPES
    case 'buildingType':
      return buildingStructuralTypes
    default:
      return null
  }
}

const resetScanner = () => {
  abortController?.abort()
  abortController = null
  scanning.value = false
  scanError.value = ''
  scannedFile.value = null
  parseResult.value = null
  editableFields.value = []
  skippedLockedOwnerCount.value = 0
  attachToSlot.value = false
  targetSlotType.value = ''
  if (fileInputRef.value) fileInputRef.value.value = ''
}

const cancelScan = () => {
  abortController?.abort()
  abortController = null
  scanning.value = false
  scanError.value = 'OCR scan cancelled.'
}

const handleClose = () => {
  resetScanner()
  emit('close')
}

const startScan = async (file: File) => {
  const err = validateDocumentFile(file)
  if (err) {
    scanError.value = err
    return
  }

  scanError.value = ''
  scannedFile.value = file
  parseResult.value = null
  editableFields.value = []
  skippedLockedOwnerCount.value = 0
  scanning.value = true
  progressState.value = {
    stage: 'loading_engine',
    progress: 5,
    message: 'Starting OCR scan...',
  }

  abortController?.abort()
  abortController = new AbortController()

  try {
    const raw = await runOcrOnSource(file, {
      fileName: file.name,
      mimeType: file.type,
      maxPdfPages: 2,
      signal: abortController.signal,
      onProgress: (update) => {
        progressState.value = update
      },
    })

    lastScanMeta.value = {
      pagesScanned: raw.pagesScanned,
      durationMs: raw.durationMs,
    }

    const parsed = parsePropertyDocumentOcr(raw.text, {
      mode: props.mode,
      fileName: file.name,
      avgConfidence: raw.confidence,
      availableSlots: props.availableSlots.map((s) => s.type),
    })

    parseResult.value = parsed

    let lockedSkipped = 0
    const rows: EditableOcrRow[] = []

    for (const f of parsed.fields) {
      if (props.ownerLocked && f.section === 'owner') {
        lockedSkipped++
        continue
      }
      const existingRaw = props.currentValues[f.key]
      const existingStr =
        existingRaw !== undefined && existingRaw !== null ? String(existingRaw).trim() : ''
      // Default values like 'TCT', 'Land', 'sq.m' are treated as replaceable if OCR extracted them explicitly
      const isDefaultBaseline =
        (f.key === 'titleType' && existingStr === 'TCT') ||
        (f.key === 'propertyKind' && existingStr === 'Land') ||
        (f.key === 'areaUnit' && existingStr === 'sq.m') ||
        (f.key === 'ownerType' && existingStr === 'Individual')

      const isSame = existingStr.toLowerCase() === f.value.trim().toLowerCase()
      const hasDistinctExisting = existingStr !== '' && !isSame && !isDefaultBaseline

      rows.push({
        key: f.key,
        label: f.label,
        section: f.section,
        value: f.value,
        confidence: f.confidence,
        existingValue: existingStr,
        willOverwrite: hasDistinctExisting,
        selected: !hasDistinctExisting && !isSame,
      })
    }

    skippedLockedOwnerCount.value = lockedSkipped
    editableFields.value = rows

    // Pre-configure optional auto-attach
    if (!props.alreadyAttached && props.availableSlots.length > 0) {
      if (
        parsed.detectedDocType &&
        props.availableSlots.some((s) => s.type === parsed.detectedDocType)
      ) {
        targetSlotType.value = parsed.detectedDocType
        attachToSlot.value = true
      } else {
        targetSlotType.value = ''
        attachToSlot.value = false
      }
    }
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') {
      return
    }
    scanError.value =
      e instanceof Error ? e.message : 'Unable to scan this document. Please try a clearer image or PDF.'
  } finally {
    scanning.value = false
  }
}

const onPickFile = (event: Event) => {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (file) void startScan(file)
}

const onDropFile = (event: DragEvent) => {
  isDragging.value = false
  const file = event.dataTransfer?.files?.[0]
  if (file) void startScan(file)
}

const selectAll = (val: boolean) => {
  for (const row of editableFields.value) row.selected = val
}

const selectOnlyEmpty = () => {
  for (const row of editableFields.value) {
    row.selected = !row.willOverwrite
  }
}

const handleApply = () => {
  const values: Partial<Record<OcrFieldKey, string>> = {}
  for (const row of editableFields.value) {
    if (row.selected && row.value.trim() !== '') {
      values[row.key] = row.value.trim()
    }
  }

  emit('apply', {
    values,
    attachFile: willAttachFile.value ? scannedFile.value : null,
    attachSlotType: willAttachFile.value ? targetSlotType.value : null,
  })
  handleClose()
}

watch(
  () => [props.open, props.initialFile] as const,
  ([isOpen, initFile]) => {
    if (isOpen && initFile) {
      void startScan(initFile)
    } else if (!isOpen) {
      resetScanner()
    }
  },
)
</script>
