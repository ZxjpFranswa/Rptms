<template>
  <div class="space-y-4">
    <div
      v-if="!readonly"
      class="border-2 border-dashed rounded-xl p-5 text-center transition"
      :class="
        isDragging
          ? 'border-primary-500 bg-primary-50 dark:bg-primary-950/30'
          : 'border-gray-300 dark:border-gray-600 hover:border-primary-400 bg-gray-50/60 dark:bg-gray-900/40'
      "
      @dragover.prevent="isDragging = true"
      @dragleave.prevent="isDragging = false"
      @drop.prevent="onBulkDrop"
    >
      <ArrowUpTrayIcon class="w-8 h-8 mx-auto text-gray-400 dark:text-gray-500 mb-1.5" />
      <p class="font-semibold text-gray-900 dark:text-white text-sm">
        Drop files here to assign to specific document slots, or drop/upload directly on any row
      </p>
      <p class="text-xs text-gray-600 dark:text-gray-400 mt-1">
        PDF, JPG, PNG, or WEBP — max 10MB per file (images auto-optimized before upload). Dropped files will prompt for exact slot assignment to prevent misfiling.
      </p>
    </div>

    <div
      v-if="uploadError"
      role="alert"
      class="text-sm text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 rounded-lg px-4 py-2.5"
    >
      {{ uploadError }}
    </div>

    <div
      v-if="metaSuccess"
      role="status"
      class="text-sm text-emerald-800 dark:text-emerald-200 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 rounded-lg px-4 py-2"
    >
      {{ metaSuccess }}
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 dark:bg-gray-700/50 border-b border-gray-200 dark:border-gray-700">
          <tr>
            <th class="px-4 py-3 text-left text-xs uppercase tracking-wide font-semibold text-gray-600 dark:text-gray-300">
              Document Type
            </th>
            <th class="px-4 py-3 text-left text-xs uppercase tracking-wide font-semibold text-gray-600 dark:text-gray-300">
              File &amp; Reference
            </th>
            <th class="px-4 py-3 text-left text-xs uppercase tracking-wide font-semibold text-gray-600 dark:text-gray-300">
              Status
            </th>
            <th class="px-4 py-3 text-right text-xs uppercase tracking-wide font-semibold text-gray-600 dark:text-gray-300">
              Actions
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-gray-700 bg-white dark:bg-gray-800">
          <!-- Required Group -->
          <tr class="bg-red-50/50 dark:bg-red-950/20">
            <td colspan="4" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-red-800 dark:text-red-300">
              Required Supporting Documents ({{ requiredDocs.length }})
            </td>
          </tr>
          <template v-for="doc in requiredDocs" :key="doc.type">
            <tr
              class="transition"
              :class="
                dragOverType === doc.type
                  ? 'bg-primary-50 dark:bg-primary-950/30'
                  : doc.uploadStatus === 'Rejected'
                    ? 'bg-red-50/40 dark:bg-red-950/20'
                    : 'hover:bg-gray-50 dark:hover:bg-gray-700/40'
              "
              @dragover.prevent="dragOverType = doc.type"
              @dragleave="dragOverType = null"
              @drop.prevent="onRowDrop(doc.type, $event)"
            >
              <td class="px-4 py-3 align-top">
                <div class="flex items-center gap-1.5 flex-wrap">
                  <span class="font-semibold text-gray-900 dark:text-white">{{ getDocumentDisplayMeta(doc.type, titleType).displayName }}</span>
                  <span
                    v-if="isRequired(doc.type)"
                    class="inline-block px-1.5 py-0.5 rounded text-[11px] font-semibold bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-300"
                  >
                    Required
                  </span>
                  <span
                    v-else
                    class="inline-block px-1.5 py-0.5 rounded text-[11px] font-medium bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200"
                  >
                    Additional File
                  </span>
                  <span
                    v-if="doc.version && doc.version > 1"
                    class="inline-block px-1.5 py-0.5 rounded text-[11px] font-mono bg-blue-50 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300"
                  >
                    v{{ doc.version }}
                  </span>
                </div>

                <div
                  v-if="doc.uploadStatus === 'Rejected'"
                  class="mt-2 p-2 rounded-lg bg-red-50 dark:bg-red-950/50 border border-red-200 dark:border-red-800 text-xs text-red-800 dark:text-red-200"
                >
                  <span class="font-semibold">Rejection reason:</span>
                  {{ doc.rejectionRemarks || 'Please upload a valid replacement document.' }}
                </div>
                <div
                  v-else-if="doc.uploadStatus === 'Verified' && doc.reviewRemarks"
                  class="mt-2 p-2 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-xs text-emerald-800 dark:text-emerald-200"
                >
                  <span class="font-semibold">Verification note:</span> {{ doc.reviewRemarks }}
                </div>
              </td>

              <td class="px-4 py-3 align-top text-gray-600 dark:text-gray-300 max-w-[260px]">
                <span class="truncate block font-medium text-gray-800 dark:text-gray-200" :title="doc.fileName">
                  {{ doc.fileName || '—' }}
                </span>
                <span v-if="doc.fileSize" class="text-xs text-gray-500 dark:text-gray-400">
                  {{ formatFileSize(doc.fileSize) }}
                  <template v-if="doc.uploaderName"> · by {{ doc.uploaderName }}</template>
                </span>
                <span v-if="doc.documentRefNo" class="block text-xs text-gray-500 dark:text-gray-400">
                  Ref: {{ doc.documentRefNo }}
                  <template v-if="doc.issuedDate"> ({{ doc.issuedDate }})</template>
                </span>
                <span
                  v-if="doc.isCertifiedTrueCopy"
                  class="inline-block mt-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300"
                >
                  Certified True Copy
                </span>
              </td>

              <td class="px-4 py-3 align-top">
                <StatusBadge
                  :status="doc.uploadStatus"
                  :label="formatDocumentStatusLabel(doc.uploadStatus)"
                />
              </td>

              <td class="px-4 py-3 align-top text-right">
                <div class="flex items-center justify-end gap-2 flex-wrap">
                  <button
                    v-if="isDocumentViewable(doc)"
                    type="button"
                    title="Preview document"
                    aria-label="Preview document"
                    class="p-1.5 text-primary-700 dark:text-primary-400 hover:bg-primary-100 dark:hover:bg-primary-900/40 rounded-lg transition"
                    @click="openPreview(doc)"
                  >
                    <EyeIcon class="w-5 h-5" />
                  </button>

                  <template v-if="!readonly">
                    <span v-if="busyType === doc.type" class="text-xs font-medium text-primary-700 dark:text-primary-400">
                      Working...
                    </span>
                    <template v-else>
                      <button
                        v-if="canModify(doc)"
                        type="button"
                        class="text-xs text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white underline"
                        @click="toggleMeta(doc.type)"
                      >
                        {{ expandedMetaType === doc.type ? 'Hide Ref' : 'Ref Info' }}
                      </button>

                      <label
                        v-if="canModify(doc)"
                        class="cursor-pointer px-2.5 py-1 rounded-lg text-xs font-semibold transition"
                        :class="
                          doc.uploadStatus === 'Rejected'
                            ? 'bg-red-600 hover:bg-red-700 text-white'
                            : 'bg-primary-50 dark:bg-primary-900/40 text-primary-700 dark:text-primary-300 hover:bg-primary-100 dark:hover:bg-primary-900/60'
                        "
                      >
                        {{ doc.uploadStatus === 'Rejected' ? 'Replace Rejected' : doc.fileName ? 'Replace' : 'Upload' }}
                        <input
                          type="file"
                          class="hidden"
                          accept=".pdf,.jpg,.jpeg,.png,.webp"
                          @change="onFileInput(doc.type, $event)"
                        />
                      </label>

                      <label
                        v-if="doc.fileName && documentSlotIndex(doc.type) === null"
                        class="cursor-pointer px-2 py-1 rounded-lg text-xs font-semibold border border-primary-300 dark:border-primary-700 text-primary-700 dark:text-primary-300 hover:bg-primary-50 dark:hover:bg-primary-900/40 transition"
                      >
                        + Add File
                        <input
                          type="file"
                          multiple
                          class="hidden"
                          accept=".pdf,.jpg,.jpeg,.png,.webp"
                          @change="onAddAdditionalFile(doc.type, $event)"
                        />
                      </label>

                      <button
                        v-if="doc.fileName && canModify(doc)"
                        type="button"
                        class="text-xs text-red-600 dark:text-red-400 font-semibold hover:underline"
                        @click="handleRemove(doc)"
                      >
                        Remove
                      </button>
                    </template>
                  </template>
                </div>
              </td>
            </tr>

            <tr v-if="!readonly && expandedMetaType === doc.type" class="bg-gray-50/80 dark:bg-gray-900/40">
              <td colspan="4" class="px-4 py-3">
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
                  <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">
                      Document Ref / Registry No.
                    </label>
                    <input
                      v-model="metaFor(doc.type).documentRefNo"
                      type="text"
                      placeholder="e.g. TCT-12345 / ID No."
                      class="w-full px-3 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
                    />
                  </div>
                  <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">
                      Date Issued
                    </label>
                    <input
                      v-model="metaFor(doc.type).issuedDate"
                      type="date"
                      :max="todayIso"
                      class="w-full px-3 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
                    />
                  </div>
                  <label class="flex items-center gap-2 text-xs font-medium text-gray-700 dark:text-gray-300 pb-1.5">
                    <input
                      v-model="metaFor(doc.type).isCertifiedTrueCopy"
                      type="checkbox"
                      class="w-4 h-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                    />
                    <span>Certified True Copy (CTC)</span>
                  </label>
                  <div class="flex justify-end">
                    <button
                      type="button"
                      :disabled="savingMetaType === doc.type || !applicationId"
                      class="px-3 py-1.5 text-xs font-semibold text-white bg-primary-700 hover:bg-primary-800 disabled:opacity-50 rounded-lg transition"
                      @click="handleSaveMeta(doc.type)"
                    >
                      {{ savingMetaType === doc.type ? 'Saving...' : 'Save Ref Info' }}
                    </button>
                  </div>
                </div>
              </td>
            </tr>
          </template>

          <!-- Conditional Group -->
          <tr v-if="situationalDocs.length > 0" class="bg-gray-50 dark:bg-gray-900/50">
            <td colspan="4" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-gray-600 dark:text-gray-300">
              Conditional Supporting Documents ({{ situationalDocs.length }})
            </td>
          </tr>
          <template v-for="doc in situationalDocs" :key="doc.type">
            <tr
              class="transition"
              :class="
                dragOverType === doc.type
                  ? 'bg-primary-50 dark:bg-primary-950/30'
                  : doc.uploadStatus === 'Rejected'
                    ? 'bg-red-50/40 dark:bg-red-950/20'
                    : 'hover:bg-gray-50 dark:hover:bg-gray-700/40'
              "
              @dragover.prevent="dragOverType = doc.type"
              @dragleave="dragOverType = null"
              @drop.prevent="onRowDrop(doc.type, $event)"
            >
              <td class="px-4 py-3 align-top">
                <div class="flex items-center gap-1.5 flex-wrap">
                  <span class="font-semibold text-gray-900 dark:text-white">{{ getDocumentDisplayMeta(doc.type, titleType).displayName }}</span>
                  <span class="inline-block px-1.5 py-0.5 rounded text-[11px] font-medium bg-blue-50 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300">
                    Conditional
                  </span>
                  <span
                    v-if="doc.version && doc.version > 1"
                    class="inline-block px-1.5 py-0.5 rounded text-[11px] font-mono bg-blue-50 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300"
                  >
                    v{{ doc.version }}
                  </span>
                </div>

                <div
                  v-if="doc.uploadStatus === 'Rejected'"
                  class="mt-2 p-2 rounded-lg bg-red-50 dark:bg-red-950/50 border border-red-200 dark:border-red-800 text-xs text-red-800 dark:text-red-200"
                >
                  <span class="font-semibold">Rejection reason:</span>
                  {{ doc.rejectionRemarks || 'Please upload a valid replacement document.' }}
                </div>
                <div
                  v-else-if="doc.uploadStatus === 'Verified' && doc.reviewRemarks"
                  class="mt-2 p-2 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-xs text-emerald-800 dark:text-emerald-200"
                >
                  <span class="font-semibold">Verification note:</span> {{ doc.reviewRemarks }}
                </div>
              </td>

              <td class="px-4 py-3 align-top text-gray-600 dark:text-gray-300 max-w-[260px]">
                <span class="truncate block font-medium text-gray-800 dark:text-gray-200" :title="doc.fileName">
                  {{ doc.fileName || '—' }}
                </span>
                <span v-if="doc.fileSize" class="text-xs text-gray-500 dark:text-gray-400">
                  {{ formatFileSize(doc.fileSize) }}
                  <template v-if="doc.uploaderName"> · by {{ doc.uploaderName }}</template>
                </span>
                <span v-if="doc.documentRefNo" class="block text-xs text-gray-500 dark:text-gray-400">
                  Ref: {{ doc.documentRefNo }}
                  <template v-if="doc.issuedDate"> ({{ doc.issuedDate }})</template>
                </span>
                <span
                  v-if="doc.isCertifiedTrueCopy"
                  class="inline-block mt-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300"
                >
                  Certified True Copy
                </span>
              </td>

              <td class="px-4 py-3 align-top">
                <StatusBadge
                  :status="doc.uploadStatus"
                  :label="formatDocumentStatusLabel(doc.uploadStatus)"
                />
              </td>

              <td class="px-4 py-3 align-top text-right">
                <div class="flex items-center justify-end gap-2 flex-wrap">
                  <button
                    v-if="isDocumentViewable(doc)"
                    type="button"
                    title="Preview document"
                    aria-label="Preview document"
                    class="p-1.5 text-primary-700 dark:text-primary-400 hover:bg-primary-100 dark:hover:bg-primary-900/40 rounded-lg transition"
                    @click="openPreview(doc)"
                  >
                    <EyeIcon class="w-5 h-5" />
                  </button>

                  <template v-if="!readonly">
                    <span v-if="busyType === doc.type" class="text-xs font-medium text-primary-700 dark:text-primary-400">
                      Working...
                    </span>
                    <template v-else>
                      <button
                        v-if="canModify(doc)"
                        type="button"
                        class="text-xs text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white underline"
                        @click="toggleMeta(doc.type)"
                      >
                        {{ expandedMetaType === doc.type ? 'Hide Ref' : 'Ref Info' }}
                      </button>

                      <label
                        v-if="canModify(doc)"
                        class="cursor-pointer px-2.5 py-1 rounded-lg text-xs font-semibold transition"
                        :class="
                          doc.uploadStatus === 'Rejected'
                            ? 'bg-red-600 hover:bg-red-700 text-white'
                            : 'bg-primary-50 dark:bg-primary-900/40 text-primary-700 dark:text-primary-300 hover:bg-primary-100 dark:hover:bg-primary-900/60'
                        "
                      >
                        {{ doc.uploadStatus === 'Rejected' ? 'Replace Rejected' : doc.fileName ? 'Replace' : 'Upload' }}
                        <input
                          type="file"
                          class="hidden"
                          accept=".pdf,.jpg,.jpeg,.png,.webp"
                          @change="onFileInput(doc.type, $event)"
                        />
                      </label>

                      <label
                        v-if="doc.fileName && documentSlotIndex(doc.type) === null"
                        class="cursor-pointer px-2 py-1 rounded-lg text-xs font-semibold border border-primary-300 dark:border-primary-700 text-primary-700 dark:text-primary-300 hover:bg-primary-50 dark:hover:bg-primary-900/40 transition"
                      >
                        + Add File
                        <input
                          type="file"
                          multiple
                          class="hidden"
                          accept=".pdf,.jpg,.jpeg,.png,.webp"
                          @change="onAddAdditionalFile(doc.type, $event)"
                        />
                      </label>

                      <button
                        v-if="doc.fileName && canModify(doc)"
                        type="button"
                        class="text-xs text-red-600 dark:text-red-400 font-semibold hover:underline"
                        @click="handleRemove(doc)"
                      >
                        Remove
                      </button>
                    </template>
                  </template>
                </div>
              </td>
            </tr>

            <tr v-if="!readonly && expandedMetaType === doc.type" class="bg-gray-50/80 dark:bg-gray-900/40">
              <td colspan="4" class="px-4 py-3">
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
                  <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">
                      Document Ref / Registry No.
                    </label>
                    <input
                      v-model="metaFor(doc.type).documentRefNo"
                      type="text"
                      placeholder="e.g. Permit No. / Cert No."
                      class="w-full px-3 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
                    />
                  </div>
                  <div>
                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1">
                      Date Issued
                    </label>
                    <input
                      v-model="metaFor(doc.type).issuedDate"
                      type="date"
                      :max="todayIso"
                      class="w-full px-3 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
                    />
                  </div>
                  <label class="flex items-center gap-2 text-xs font-medium text-gray-700 dark:text-gray-300 pb-1.5">
                    <input
                      v-model="metaFor(doc.type).isCertifiedTrueCopy"
                      type="checkbox"
                      class="w-4 h-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                    />
                    <span>Certified True Copy (CTC)</span>
                  </label>
                  <div class="flex justify-end">
                    <button
                      type="button"
                      :disabled="savingMetaType === doc.type || !applicationId"
                      class="px-3 py-1.5 text-xs font-semibold text-white bg-primary-700 hover:bg-primary-800 disabled:opacity-50 rounded-lg transition"
                      @click="handleSaveMeta(doc.type)"
                    >
                      {{ savingMetaType === doc.type ? 'Saving...' : 'Save Ref Info' }}
                    </button>
                  </div>
                </div>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 text-xs sm:text-sm text-gray-600 dark:text-gray-400">
      <span>
        {{ uploadedCount }} of {{ visibleDocs.length }} document types uploaded
      </span>
      <span v-if="missingRequired.length" class="text-amber-700 dark:text-amber-300 font-semibold">
        Required missing / rejected: {{ missingRequired.join(', ') }}
      </span>
      <span v-else class="text-emerald-700 dark:text-emerald-400 font-semibold">
        All required documents uploaded
      </span>
    </div>

    <!-- Explicit Slot-Assignment Modal for Bulk Dropped Files -->
    <div
      v-if="pendingDroppedFiles.length > 0"
      class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm"
    >
      <div class="w-full max-w-lg rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-2xl overflow-hidden">
        <div class="p-4 border-b border-gray-200 dark:border-gray-700">
          <h4 class="font-bold text-gray-900 dark:text-white text-base">
            Assign Dropped Files to Document Slots
          </h4>
          <p class="text-xs text-gray-600 dark:text-gray-400 mt-0.5">
            Select the exact document category for each file before uploading.
          </p>
        </div>
        <div class="p-4 space-y-3 max-h-[60vh] overflow-y-auto">
          <div
            v-for="(entry, idx) in pendingDroppedFiles"
            :key="idx"
            class="flex flex-col sm:flex-row sm:items-center gap-2 p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900/50 border border-gray-200 dark:border-gray-700"
          >
            <div class="min-w-0 flex-1">
              <p class="text-xs font-semibold text-gray-900 dark:text-white truncate">
                {{ entry.file.name }}
              </p>
              <p class="text-[11px] text-gray-500">{{ formatFileSize(entry.file.size) }}</p>
            </div>
            <select
              v-model="entry.targetType"
              class="px-2.5 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
            >
              <option value="">Skip this file</option>
              <option
                v-for="slot in modifiableSlots"
                :key="slot.type"
                :value="slot.type"
              >
                {{ getDocumentDisplayMeta(slot.type, titleType).displayName }}{{ isRequired(slot.type) ? ' (Required)' : ' (Conditional)' }}
              </option>
            </select>
          </div>
        </div>
        <div class="p-4 border-t border-gray-200 dark:border-gray-700 flex justify-end gap-2">
          <button
            type="button"
            class="px-3.5 py-2 text-xs font-medium text-gray-700 dark:text-gray-300 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700"
            @click="pendingDroppedFiles = []"
          >
            Cancel
          </button>
          <button
            type="button"
            :disabled="uploadingBulk"
            class="px-4 py-2 text-xs font-semibold text-white bg-primary-700 hover:bg-primary-800 disabled:opacity-50 rounded-lg"
            @click="confirmBulkAssignments"
          >
            {{ uploadingBulk ? 'Uploading...' : 'Upload Assigned Files' }}
          </button>
        </div>
      </div>
    </div>

    <DocumentPreviewModal
      :open="!!previewDoc"
      :document="previewDoc"
      @close="previewDoc = null"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, computed, onBeforeUnmount } from 'vue'
import { ArrowUpTrayIcon, EyeIcon } from '@heroicons/vue/24/outline'
import type { PropertyDocument } from '@/stores/property'
import {
  baseDocumentType,
  documentSlotIndex,
  formatDocumentStatusLabel,
  getDocumentDisplayMeta,
  indexedDocumentType,
  requiredDocumentTypesFor,
  todayIsoDate,
} from '@/constants/documents'
import {
  validateDocumentFile,
  formatFileSize,
  applyFileToDocument,
  saveDocumentMetadata,
  removeDocumentFile,
  countUploadedDocuments,
  getVisibleDocuments,
  isRepeatableDocumentBaseType,
  missingRequiredDocuments,
  isDocumentViewable,
} from '@/utils/documents'
import type { DocumentUploadMeta } from '@/services/documentsApi'
import { parseApiError } from '@/services/apiError'
import StatusBadge from '@/components/common/StatusBadge.vue'
import DocumentPreviewModal from '@/components/review/DocumentPreviewModal.vue'

interface Props {
  readonly?: boolean
  allowModifyVerified?: boolean
  applicationId?: string
  taxExempt?: boolean
  titleType?: string
  propertyKind?: string
  hasPlantsTrees?: boolean
  isOwnerDeclarant?: boolean
  checklistVersion?: number
  requiredOverride?: string[]
}

const props = withDefaults(defineProps<Props>(), {
  readonly: false,
  allowModifyVerified: false,
  applicationId: undefined,
  taxExempt: false,
  titleType: '',
  propertyKind: 'Land',
  hasPlantsTrees: false,
  isOwnerDeclarant: true,
  checklistVersion: 2,
  requiredOverride: undefined,
})

const model = defineModel<PropertyDocument[]>({ required: true })

const isDragging = ref(false)
const dragOverType = ref<string | null>(null)
const uploadError = ref('')
const metaSuccess = ref('')
const busyType = ref<string | null>(null)
const savingMetaType = ref<string | null>(null)
const expandedMetaType = ref<string | null>(null)
const previewDoc = ref<PropertyDocument | null>(null)
const metaDrafts = reactive<Record<string, DocumentUploadMeta>>({})
const pendingDroppedFiles = ref<{ file: File; targetType: string }[]>([])
const uploadingBulk = ref(false)

const todayIso = todayIsoDate()

const visibleDocs = computed(() =>
  getVisibleDocuments(model.value, {
    titleType: props.titleType,
    propertyKind: props.propertyKind,
    taxExempt: props.taxExempt,
    isOwnerDeclarant: props.isOwnerDeclarant,
    checklistVersion: props.checklistVersion,
    hasPlantsTrees: props.hasPlantsTrees,
    requiredOverride: props.requiredOverride,
  }),
)

const requiredTypes = computed(() =>
  props.requiredOverride?.length
    ? props.requiredOverride
    : requiredDocumentTypesFor(
        props.titleType,
        props.taxExempt,
        props.isOwnerDeclarant,
        props.checklistVersion,
        props.propertyKind,
      ),
)
const isRequired = (type: string) => requiredTypes.value.includes(type)
const requiredBaseTypes = computed(() => new Set(requiredTypes.value.map(baseDocumentType)))

const requiredDocs = computed(() =>
  visibleDocs.value.filter((d) => isRequired(d.type) || requiredBaseTypes.value.has(baseDocumentType(d.type))),
)
const situationalDocs = computed(() =>
  visibleDocs.value.filter((d) => !isRequired(d.type) && !requiredBaseTypes.value.has(baseDocumentType(d.type))),
)

const canModify = (doc: PropertyDocument) =>
  doc.uploadStatus === 'Pending' ||
  doc.uploadStatus === 'Uploaded' ||
  doc.uploadStatus === 'Rejected' ||
  (props.allowModifyVerified && doc.uploadStatus === 'Verified')

const modifiableSlots = computed(() => visibleDocs.value.filter((d) => canModify(d)))

const uploadedCount = computed(() => countUploadedDocuments(visibleDocs.value, props.taxExempt))
const missingRequired = computed(() =>
  props.requiredOverride?.length
    ? props.requiredOverride.filter((type) => {
        const doc = model.value.find((d) => d.type === type)
        return !doc || doc.uploadStatus === 'Pending' || doc.uploadStatus === 'Rejected'
      })
    : missingRequiredDocuments(
        model.value,
        props.titleType,
        props.taxExempt,
        props.isOwnerDeclarant,
        props.checklistVersion,
        props.propertyKind,
      ),
)

const metaFor = (type: string): DocumentUploadMeta => {
  if (!metaDrafts[type]) {
    const existing = model.value.find((d) => d.type === type)
    metaDrafts[type] = {
      documentRefNo: existing?.documentRefNo || '',
      issuedDate: existing?.issuedDate || '',
      isCertifiedTrueCopy: !!existing?.isCertifiedTrueCopy,
    }
  }
  return metaDrafts[type]
}

const toggleMeta = (type: string) => {
  metaSuccess.value = ''
  expandedMetaType.value = expandedMetaType.value === type ? null : type
}

const openPreview = (doc: PropertyDocument) => {
  previewDoc.value = { ...doc, previewUrl: undefined }
}

const handleSaveMeta = async (type: string) => {
  if (!props.applicationId) return
  uploadError.value = ''
  metaSuccess.value = ''
  savingMetaType.value = type
  try {
    const updatedDoc = await saveDocumentMetadata(props.applicationId, type, metaFor(type))
    const index = model.value.findIndex((d) => d.type === type)
    if (index >= 0) {
      const copy = [...model.value]
      copy[index] = { ...copy[index], ...updatedDoc }
      model.value = copy
    }
    metaSuccess.value = `Reference metadata saved for ${type}.`
  } catch (e: unknown) {
    uploadError.value = parseApiError(e).message || 'Unable to save reference metadata.'
  } finally {
    savingMetaType.value = null
  }
}

const assignFile = async (type: string, file: File) => {
  uploadError.value = ''
  metaSuccess.value = ''
  const err = validateDocumentFile(file)
  if (err) {
    uploadError.value = err
    return
  }

  const index = model.value.findIndex((d) => d.type === type)
  if (index === -1 && !isRepeatableDocumentBaseType(baseDocumentType(type))) {
    uploadError.value = `Unknown document type: ${type}`
    return
  }

  busyType.value = type
  try {
    const targetDoc: PropertyDocument =
      index >= 0 ? model.value[index] : { type, uploadStatus: 'Pending' }
    const uploaded = await applyFileToDocument(
      targetDoc,
      file,
      props.applicationId,
      metaDrafts[type],
    )
    const updated = [...model.value]
    if (index >= 0) {
      updated[index] = uploaded
    } else {
      updated.push(uploaded)
    }
    model.value = updated
  } catch (e: unknown) {
    uploadError.value = parseApiError(e).message || 'Upload failed. Please try again.'
  } finally {
    busyType.value = null
  }
}

const nextAdditionalSlotType = (baseType: string): string => {
  const occupied = new Set<number>()
  for (const d of model.value) {
    if (baseDocumentType(d.type) === baseType && (d.fileName || d.uploadStatus !== 'Pending')) {
      occupied.add(documentSlotIndex(d.type) ?? 1)
    }
  }
  let idx = 2
  while (occupied.has(idx) && idx < 50) idx++
  return indexedDocumentType(baseType, idx)
}

const onAddAdditionalFile = async (docType: string, event: Event) => {
  const input = event.target as HTMLInputElement
  const files = input.files ? Array.from(input.files) : []
  input.value = ''
  const base = baseDocumentType(docType)
  for (const file of files) {
    const slotType = nextAdditionalSlotType(base)
    await assignFile(slotType, file)
  }
}

const handleRemove = async (doc: PropertyDocument) => {
  uploadError.value = ''
  metaSuccess.value = ''
  const index = model.value.findIndex((d) => d.type === doc.type)
  if (index === -1) return

  busyType.value = doc.type
  try {
    const cleared = await removeDocumentFile(doc, props.applicationId)
    const updated = [...model.value]
    updated[index] = cleared
    model.value = updated
  } catch (e: unknown) {
    uploadError.value = parseApiError(e).message || 'Unable to remove document.'
  } finally {
    busyType.value = null
  }
}

const onFileInput = (type: string, event: Event) => {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (file) void assignFile(type, file)
  input.value = ''
}

const onRowDrop = (type: string, event: DragEvent) => {
  dragOverType.value = null
  isDragging.value = false
  const file = event.dataTransfer?.files?.[0]
  if (!file) return
  void assignFile(type, file)
}

const onBulkDrop = (event: DragEvent) => {
  isDragging.value = false
  uploadError.value = ''
  const files = event.dataTransfer?.files
  if (!files?.length) return

  const validEntries: { file: File; targetType: string }[] = []
  for (const file of Array.from(files)) {
    const err = validateDocumentFile(file)
    if (err) {
      uploadError.value = `${file.name}: ${err}`
      continue
    }
    validEntries.push({ file, targetType: '' })
  }

  if (validEntries.length > 0) {
    pendingDroppedFiles.value = validEntries
  }
}

const confirmBulkAssignments = async () => {
  uploadingBulk.value = true
  try {
    for (const entry of pendingDroppedFiles.value) {
      if (!entry.targetType) continue
      await assignFile(entry.targetType, entry.file)
    }
    pendingDroppedFiles.value = []
  } finally {
    uploadingBulk.value = false
  }
}

onBeforeUnmount(() => {
  model.value.forEach((d) => {
    if (d.previewUrl) URL.revokeObjectURL(d.previewUrl)
  })
})
</script>
