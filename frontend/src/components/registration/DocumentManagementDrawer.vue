<template>
  <Teleport to="body">
    <Transition name="drawer-fade">
      <div
        v-if="open"
        class="fixed inset-0 z-[55] flex justify-end"
        role="dialog"
        aria-modal="true"
        aria-labelledby="document-drawer-title"
      >
        <!-- Dimmed Backdrop (keeps underlying wizard subtly visible) -->
        <div
          class="fixed inset-0 bg-gray-900/40 dark:bg-black/60 backdrop-blur-[1px] transition-opacity"
          aria-hidden="true"
          @click="handleBackdropClose"
        />

        <!-- Right-Side Slide-Over Drawer Panel (450-550px desktop, full-screen mobile) -->
        <Transition name="drawer-slide" appear>
          <aside
            class="relative z-10 w-full sm:w-[500px] lg:w-[540px] max-w-full h-full bg-white dark:bg-gray-900 shadow-2xl border-l border-gray-200 dark:border-gray-700 flex flex-col overflow-hidden"
          >
            <!-- A. Drawer Header -->
            <header class="flex-shrink-0 bg-primary-900 text-white px-5 py-4 space-y-3">
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0 space-y-1">
                  <div class="flex items-center gap-2 flex-wrap">
                    <h2 id="document-drawer-title" class="text-base sm:text-lg font-bold tracking-tight">
                      Documents &amp; Requirements
                    </h2>
                    <span
                      v-if="referenceNumber"
                      class="text-[11px] font-mono font-semibold px-2 py-0.5 rounded bg-white/15 text-primary-100"
                    >
                      {{ referenceNumber }}
                    </span>
                    <span
                      v-else
                      class="text-[11px] font-medium px-2 py-0.5 rounded bg-white/15 text-primary-100"
                    >
                      Unsaved Draft
                    </span>
                  </div>

                  <!-- Active registration context chips -->
                  <div class="flex items-center gap-1.5 flex-wrap text-[11px] text-primary-100">
                    <span class="px-2 py-0.5 rounded bg-white/10 font-medium">
                      {{ isUntitled ? 'Untitled Land' : `Titled Land (${titleType || 'TCT'})` }}
                    </span>
                    <span
                      v-if="propertyKind === 'Land with Improvements'"
                      class="px-2 py-0.5 rounded bg-white/10 font-medium"
                    >
                      {{ resolvedBuildingCount > 1 ? `${resolvedBuildingCount} Buildings / Improvements` : 'With Building / Improvement' }}
                    </span>
                    <span
                      v-if="hasPlantsTrees || resolvedPlantsTreesCount > 0"
                      class="px-2 py-0.5 rounded bg-emerald-400/20 text-emerald-100 font-medium"
                    >
                      {{ resolvedPlantsTreesCount > 1 ? `${resolvedPlantsTreesCount} Plants / Trees` : 'With Plants / Trees' }}
                    </span>
                    <span
                      v-if="!isOwnerDeclarant"
                      class="px-2 py-0.5 rounded bg-amber-400/20 text-amber-100 font-medium"
                    >
                      Representative Filing
                    </span>
                    <span
                      v-if="taxExempt"
                      class="px-2 py-0.5 rounded bg-amber-400/20 text-amber-100 font-medium"
                    >
                      Exemption Claim
                    </span>
                  </div>
                </div>

                <button
                  type="button"
                  aria-label="Close documents drawer"
                  title="Close drawer (Esc)"
                  class="p-1.5 rounded-lg text-primary-100 hover:text-white hover:bg-white/15 focus:outline-none focus:ring-2 focus:ring-white/60 transition flex-shrink-0"
                  @click="$emit('close')"
                >
                  <XMarkIcon class="w-5 h-5" />
                </button>
              </div>

              <!-- Overall completion indicator -->
              <div class="space-y-1.5">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-medium text-primary-100">
                    Required Checklist:
                    <strong class="text-white">
                      {{ summary.requiredSatisfied }} of {{ summary.totalRequired }} complete
                    </strong>
                  </span>
                  <span class="font-bold text-white">{{ summary.completionPercent }}%</span>
                </div>
                <div class="w-full h-2 rounded-full bg-white/20 overflow-hidden">
                  <div
                    class="h-full rounded-full transition-all duration-300"
                    :class="summary.returnedCount > 0 ? 'bg-red-400' : 'bg-emerald-400'"
                    :style="{ width: `${summary.completionPercent}%` }"
                  />
                </div>
                <div class="flex items-center gap-3 flex-wrap text-[11px] text-primary-100/90 pt-0.5">
                  <span>{{ summary.uploadedTotal }} Uploaded</span>
                  <span>·</span>
                  <span>{{ summary.requiredPending }} Required Pending</span>
                  <template v-if="summary.acceptedCount > 0">
                    <span>·</span>
                    <span class="text-emerald-300 font-medium">{{ summary.acceptedCount }} Accepted</span>
                  </template>
                  <template v-if="summary.returnedCount > 0">
                    <span>·</span>
                    <span class="text-red-200 font-semibold">{{ summary.returnedCount }} Returned</span>
                  </template>
                </div>
              </div>
            </header>

            <!-- Filter Bar -->
            <div class="flex-shrink-0 px-5 py-2.5 bg-gray-50 dark:bg-gray-800/80 border-b border-gray-200 dark:border-gray-700 flex items-center gap-1.5 overflow-x-auto">
              <button
                v-for="tab in filterTabs"
                :key="tab.key"
                type="button"
                :class="[
                  'px-2.5 py-1 rounded-lg text-xs font-semibold whitespace-nowrap transition focus:outline-none focus:ring-2 focus:ring-primary-500',
                  activeFilter === tab.key
                    ? 'bg-primary-800 text-white'
                    : 'text-gray-600 dark:text-gray-300 hover:bg-gray-200/70 dark:hover:bg-gray-700',
                ]"
                @click="activeFilter = tab.key"
              >
                {{ tab.label }}
                <span
                  v-if="tab.count > 0"
                  :class="[
                    'ml-1 px-1.5 py-0.5 rounded-full text-[10px]',
                    activeFilter === tab.key
                      ? 'bg-white/20 text-white'
                      : tab.key === 'returned'
                        ? 'bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-300'
                        : 'bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-200',
                  ]"
                >
                  {{ tab.count }}
                </span>
              </button>
            </div>

            <!-- Scrollable Drawer Body -->
            <div ref="scrollBodyRef" class="flex-1 overflow-y-auto px-5 py-4 space-y-5 bg-gray-50/50 dark:bg-gray-900">
              <!-- Draft Auto-Init Notice when brand new -->
              <div
                v-if="!applicationId && !readonly"
                class="p-3 rounded-xl bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800 flex items-start gap-2.5 text-xs text-blue-900 dark:text-blue-200"
              >
                <InformationCircleIcon class="w-4 h-4 flex-shrink-0 mt-0.5 text-blue-600 dark:text-blue-400" />
                <div class="space-y-1 flex-1">
                  <p class="font-semibold">Uploading will save this registration as a draft</p>
                  <p class="text-blue-800 dark:text-blue-300">
                    Your current form entries are preserved automatically. Select or drop any file below to initialize the draft and attach it immediately.
                  </p>
                </div>
              </div>

              <!-- Global Upload Error / Success Messages -->
              <div
                v-if="uploadError"
                role="alert"
                class="p-3 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 flex items-start justify-between gap-2 text-xs text-red-800 dark:text-red-200"
              >
                <div class="flex items-start gap-2">
                  <ExclamationCircleIcon class="w-4 h-4 flex-shrink-0 mt-0.5 text-red-600 dark:text-red-400" />
                  <span>{{ uploadError }}</span>
                </div>
                <button
                  type="button"
                  class="text-red-700 dark:text-red-300 hover:underline font-semibold flex-shrink-0"
                  @click="uploadError = ''"
                >
                  Dismiss
                </button>
              </div>

              <div
                v-if="statusNotice"
                role="status"
                class="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 flex items-start justify-between gap-2 text-xs text-emerald-800 dark:text-emerald-200"
              >
                <div class="flex items-start gap-2">
                  <CheckCircleIcon class="w-4 h-4 flex-shrink-0 mt-0.5 text-emerald-600 dark:text-emerald-400" />
                  <span>{{ statusNotice }}</span>
                </div>
                <button
                  type="button"
                  class="text-emerald-700 dark:text-emerald-300 hover:underline font-semibold flex-shrink-0"
                  @click="statusNotice = ''"
                >
                  Dismiss
                </button>
              </div>

              <!-- Returned for Correction Alert Banner -->
              <div
                v-if="summary.returnedCount > 0"
                class="p-3.5 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 space-y-1 text-xs text-red-900 dark:text-red-200"
              >
                <p class="font-bold flex items-center gap-1.5">
                  <ExclamationTriangleIcon class="w-4 h-4 text-red-600 dark:text-red-400" />
                  {{ summary.returnedCount }} document{{ summary.returnedCount === 1 ? '' : 's' }} returned for correction
                </p>
                <p class="text-red-800 dark:text-red-300">
                  Review the Assessor's reason on each flagged item below and upload a clear replacement before resubmitting.
                </p>
              </div>

              <!-- D. Drag-and-Drop Upload Area + Browse Files -->
              <div
                v-if="!readonly"
                class="rounded-xl border-2 border-dashed p-4 text-center transition"
                :class="
                  isBulkDragging
                    ? 'border-primary-600 bg-primary-50 dark:bg-primary-950/40'
                    : 'border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800/80 hover:border-primary-400'
                "
                @dragover.prevent="isBulkDragging = true"
                @dragleave.prevent="isBulkDragging = false"
                @drop.prevent="onBulkDrop"
              >
                <ArrowUpTrayIcon class="w-7 h-7 mx-auto text-primary-700 dark:text-primary-400 mb-1.5" />
                <p class="text-xs sm:text-sm font-semibold text-gray-900 dark:text-white">
                  Drag &amp; drop files here, or browse to assign
                </p>
                <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                  PDF, JPG, PNG, or WEBP · Max 10 MB per file · Images auto-optimized before upload
                </p>
                <div class="mt-2.5">
                  <label
                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg text-xs font-semibold text-primary-800 dark:text-primary-200 bg-primary-50 dark:bg-primary-900/40 border border-primary-200 dark:border-primary-800 hover:bg-primary-100 dark:hover:bg-primary-900/60 cursor-pointer transition"
                  >
                    <PaperClipIcon class="w-3.5 h-3.5" />
                    <span>Browse Files</span>
                    <input
                      type="file"
                      multiple
                      accept=".pdf,.jpg,.jpeg,.png,.webp"
                      class="hidden"
                      @change="onBulkFileBrowse"
                    />
                  </label>
                </div>
              </div>

              <!-- Inline Slot Assignment Panel for Multi/Bulk Picked Files -->
              <div
                v-if="pendingBulkFiles.length > 0"
                class="rounded-xl bg-white dark:bg-gray-800 border-2 border-primary-300 dark:border-primary-700 shadow-sm p-4 space-y-3"
              >
                <div class="flex items-start justify-between gap-2">
                  <div>
                    <h3 class="text-xs font-bold uppercase tracking-wide text-primary-800 dark:text-primary-300">
                      Assign Selected Files to Document Slots
                    </h3>
                    <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5">
                      Choose the exact requirement each file belongs to before uploading.
                    </p>
                  </div>
                  <button
                    type="button"
                    class="text-xs text-gray-500 hover:text-gray-700 dark:hover:text-gray-200"
                    @click="pendingBulkFiles = []"
                  >
                    Cancel
                  </button>
                </div>

                <div class="space-y-2">
                  <div
                    v-for="(entry, idx) in pendingBulkFiles"
                    :key="idx"
                    class="p-2.5 rounded-lg bg-gray-50 dark:bg-gray-900/60 border border-gray-200 dark:border-gray-700 space-y-1.5"
                  >
                    <div class="flex items-center justify-between gap-2">
                      <div class="min-w-0 flex items-center gap-1.5">
                        <span class="text-xs font-semibold text-gray-900 dark:text-white truncate">
                          {{ entry.file.name }}
                        </span>
                        <span
                          v-if="entry.autoMatched && entry.targetType"
                          class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200 flex-shrink-0"
                        >
                          Auto-matched
                        </span>
                      </div>
                      <span class="text-[11px] text-gray-500 flex-shrink-0">
                        {{ formatFileSize(entry.file.size) }}
                      </span>
                    </div>
                    <select
                      v-model="entry.targetType"
                      class="w-full px-2.5 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                    >
                      <option value="">— Select document requirement —</option>
                      <option v-for="slot in modifiableSlots" :key="slot.type" :value="slot.type">
                        {{ getDisplayMeta(slot.type).displayName }}{{ isRequired(slot.type) ? ' (Required)' : '' }}
                      </option>
                    </select>
                  </div>
                </div>

                <div class="flex justify-end gap-2 pt-1">
                  <button
                    type="button"
                    class="px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700"
                    @click="pendingBulkFiles = []"
                  >
                    Cancel
                  </button>
                  <button
                    type="button"
                    :disabled="uploadingBulk || !hasAssignedBulkFile"
                    class="px-3.5 py-1.5 text-xs font-semibold text-white bg-primary-800 hover:bg-primary-900 disabled:opacity-50 rounded-lg transition"
                    @click="confirmBulkUpload"
                  >
                    {{ uploadingBulk ? 'Uploading...' : 'Upload Assigned Files' }}
                  </button>
                </div>
              </div>

              <!-- Categorized Document Sections (grouped by base type — never duplicates cards) -->
              <template v-for="section in categorizedSections" :key="section.key">
                <section v-if="section.groups.length > 0" class="space-y-2.5">
                  <div class="flex items-center justify-between gap-2">
                    <div>
                      <h3 class="text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300">
                        {{ section.title }}
                      </h3>
                      <p v-if="section.subtitle" class="text-[11px] text-gray-500 dark:text-gray-400">
                        {{ section.subtitle }}
                      </p>
                    </div>
                    <span class="text-[11px] font-semibold text-gray-500 dark:text-gray-400">
                      {{ section.uploadedCount }}/{{ section.totalCount }}
                    </span>
                  </div>

                  <div class="space-y-2.5">
                    <article
                      v-for="group in section.groups"
                      :key="group.baseType"
                      :data-doc-type="group.baseType"
                      class="rounded-xl border transition p-3.5 space-y-2.5 bg-white dark:bg-gray-800 shadow-sm"
                      :class="[
                        dragOverType === group.baseType
                          ? 'border-primary-500 ring-2 ring-primary-200 dark:ring-primary-900/50 bg-primary-50/40 dark:bg-primary-950/30'
                          : isGroupFocused(group.baseType)
                            ? 'border-primary-600 ring-2 ring-primary-200 dark:ring-primary-900/60'
                            : group.overallStatus === 'Rejected'
                              ? 'border-red-300 dark:border-red-800 bg-red-50/20 dark:bg-red-950/10'
                              : group.overallStatus === 'Verified'
                                ? 'border-emerald-200 dark:border-emerald-800/70'
                                : 'border-gray-200 dark:border-gray-700',
                      ]"
                      @dragover.prevent="dragOverType = group.baseType"
                      @dragleave="dragOverType = null"
                      @drop.prevent="onGroupDrop(group, $event)"
                    >
                      <!-- Card Top Row: Base Name + Requirement Pill + Count Pill + Overall Status -->
                      <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0 flex-1 space-y-1">
                          <div class="flex items-center gap-1.5 flex-wrap">
                            <h4 class="text-sm font-semibold text-gray-900 dark:text-white leading-snug">
                              {{ getBaseDisplayMeta(group.baseType).displayName }}
                            </h4>
                            <span
                              :title="requirementBadge(group.docs[0].type).triggerReason"
                              :class="[
                                'inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide',
                                requirementBadge(group.docs[0].type).classes,
                              ]"
                            >
                              {{ requirementBadge(group.docs[0].type).label }}
                            </span>
                            <span
                              v-if="group.supportsMultipleFiles && group.itemLabelPrefix !== 'File' && group.docs.length > 1"
                              class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold"
                              :class="
                                group.itemLabelPrefix === 'Plants/Trees'
                                  ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200'
                                  : 'bg-purple-100 text-purple-800 dark:bg-purple-900/50 dark:text-purple-200'
                              "
                            >
                              {{ group.uploadedCount }}/{{ group.docs.length }} {{ group.itemLabelPrefix === 'Plants/Trees' ? 'plants/trees' : `${group.itemLabelPrefix.toLowerCase()}s` }}
                            </span>
                            <span
                              v-else-if="group.supportsMultipleFiles && group.uploadedCount > 0"
                              class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200"
                            >
                              {{ group.uploadedCount }} file{{ group.uploadedCount === 1 ? '' : 's' }}
                            </span>
                            <template v-if="!group.supportsMultipleFiles">
                              <span
                                v-if="group.docs[0].version && group.docs[0].version > 1"
                                class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-mono font-semibold bg-blue-50 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300"
                              >
                                v{{ group.docs[0].version }}
                              </span>
                              <span
                                v-if="group.docs[0].isCertifiedTrueCopy"
                                class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300"
                              >
                                CTC
                              </span>
                            </template>
                          </div>
                          <p class="text-[11px] text-gray-500 dark:text-gray-400 leading-relaxed">
                            {{ getBaseDisplayMeta(group.baseType).shortDescription }}
                          </p>
                        </div>

                        <StatusBadge
                          :status="group.overallStatus"
                          :label="groupStatusLabel(group)"
                        />
                      </div>

                      <!-- ======================================================= -->
                      <!-- MULTI-FILE CARD BODY (Buildings & Plants/Trees)         -->
                      <!-- ======================================================= -->
                      <template v-if="group.supportsMultipleFiles">
                        <!-- Live upload progress when adding a brand new slot not yet listed -->
                        <div
                          v-if="uploadingType && baseDocumentType(uploadingType) === group.baseType && !visibleRowsForGroup(group).some((d) => d.type === uploadingType)"
                          class="space-y-1"
                        >
                          <div class="flex items-center justify-between text-[11px] font-semibold text-primary-800 dark:text-primary-300">
                            <span>{{ initializingDraft ? 'Initializing draft...' : `Uploading ${slotLabelFor(uploadingType, group.itemLabelPrefix)}...` }}</span>
                            <span>{{ uploadProgress }}%</span>
                          </div>
                          <div class="w-full h-1.5 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
                            <div
                              class="h-full bg-primary-700 transition-all duration-150 rounded-full"
                              :style="{ width: `${Math.max(10, uploadProgress)}%` }"
                            />
                          </div>
                        </div>

                        <!-- Sub-rows inside the single card -->
                        <div v-if="visibleRowsForGroup(group).length > 0" class="space-y-2">
                          <div
                            v-for="doc in visibleRowsForGroup(group)"
                            :key="doc.type"
                            class="rounded-lg border p-2.5 space-y-2"
                            :class="
                              doc.uploadStatus === 'Rejected'
                                ? 'border-red-200 dark:border-red-800 bg-red-50/40 dark:bg-red-950/20'
                                : doc.fileName
                                  ? 'border-gray-200 dark:border-gray-700 bg-gray-50/80 dark:bg-gray-900/50'
                                  : 'border-dashed border-gray-300 dark:border-gray-600 bg-gray-50/40 dark:bg-gray-900/30'
                            "
                          >
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                              <div class="flex items-center gap-1.5 flex-wrap">
                                <span
                                  class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase"
                                  :class="
                                    group.itemLabelPrefix === 'Plants/Trees'
                                      ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-200'
                                      : group.itemLabelPrefix === 'Building'
                                        ? 'bg-purple-100 text-purple-800 dark:bg-purple-900/60 dark:text-purple-200'
                                        : 'bg-gray-200/80 text-gray-800 dark:bg-gray-700 dark:text-gray-200'
                                  "
                                >
                                  {{ slotLabelFor(doc.type, group.itemLabelPrefix) }}
                                </span>
                                <span
                                  v-if="doc.version && doc.version > 1"
                                  class="px-1.5 py-0.5 rounded text-[10px] font-mono font-semibold bg-blue-50 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300"
                                >
                                  v{{ doc.version }}
                                </span>
                                <span
                                  v-if="doc.isCertifiedTrueCopy"
                                  class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300"
                                >
                                  CTC
                                </span>
                              </div>
                              <StatusBadge
                                :status="doc.uploadStatus"
                                :label="formatDocumentStatusLabel(doc.uploadStatus, { applicationStatus })"
                              />
                            </div>

                            <!-- Rejection notice for this file -->
                            <div
                              v-if="doc.uploadStatus === 'Rejected'"
                              class="p-2 rounded bg-red-50 dark:bg-red-950/50 border border-red-200 dark:border-red-800 text-[11px] text-red-900 dark:text-red-200"
                            >
                              <strong>Correction Required:</strong>
                              {{ doc.rejectionRemarks || 'Please upload a clear, valid replacement file.' }}
                            </div>

                            <!-- Assessor note for this file -->
                            <div
                              v-else-if="doc.uploadStatus === 'Verified' && doc.reviewRemarks"
                              class="p-2 rounded bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-[11px] text-emerald-900 dark:text-emerald-200"
                            >
                              <strong>Verification note:</strong> {{ doc.reviewRemarks }}
                            </div>

                            <!-- Upload progress for this row -->
                            <div v-if="uploadingType === doc.type" class="space-y-1">
                              <div class="flex items-center justify-between text-[11px] font-semibold text-primary-800 dark:text-primary-300">
                                <span>{{ initializingDraft ? 'Initializing draft...' : 'Uploading file...' }}</span>
                                <span>{{ uploadProgress }}%</span>
                              </div>
                              <div class="w-full h-1.5 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
                                <div
                                  class="h-full bg-primary-700 transition-all duration-150 rounded-full"
                                  :style="{ width: `${Math.max(10, uploadProgress)}%` }"
                                />
                              </div>
                            </div>

                            <!-- Attached file info -->
                            <div
                              v-else-if="doc.fileName"
                              class="flex items-center justify-between gap-2"
                            >
                              <div class="min-w-0 flex items-center gap-2">
                                <span
                                  class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase flex-shrink-0"
                                  :class="
                                    formatFileTypeBadge(doc.fileName, doc.mimeType) === 'PDF'
                                      ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300'
                                      : 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300'
                                  "
                                >
                                  {{ formatFileTypeBadge(doc.fileName, doc.mimeType) }}
                                </span>
                                <div class="min-w-0">
                                  <p class="text-xs font-semibold text-gray-900 dark:text-white truncate" :title="doc.fileName">
                                    {{ doc.fileName }}
                                  </p>
                                  <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">
                                    <span>{{ formatFileSize(doc.fileSize) }}</span>
                                    <template v-if="doc.uploadedAt"> · {{ formatShortUploadDate(doc.uploadedAt) }}</template>
                                    <template v-if="doc.documentRefNo"> · Ref: {{ doc.documentRefNo }}</template>
                                  </p>
                                </div>
                              </div>
                              <div class="flex items-center gap-1 flex-shrink-0">
                                <button
                                  v-if="allowOcr && !readonly && isDocumentViewable(doc) && isOcrScannableSlot(doc.type)"
                                  type="button"
                                  class="inline-flex items-center gap-1 px-2 py-1 rounded text-[11px] font-semibold text-amber-800 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/40 hover:bg-amber-100 transition"
                                  title="Scan this file with OCR"
                                  @click="emit('scanDocument', doc)"
                                >
                                  <SparklesIcon class="w-3.5 h-3.5" />
                                  <span>OCR</span>
                                </button>
                                <button
                                  v-if="isDocumentViewable(doc)"
                                  type="button"
                                  class="inline-flex items-center gap-1 px-2 py-1 rounded text-[11px] font-semibold text-primary-800 dark:text-primary-300 hover:bg-primary-50 dark:hover:bg-primary-900/40 transition"
                                  @click="openPreview(doc)"
                                >
                                  <EyeIcon class="w-3.5 h-3.5" />
                                  <span>Preview</span>
                                </button>
                              </div>
                            </div>

                            <!-- Row Actions -->
                            <div class="flex items-center justify-between gap-2 flex-wrap pt-0.5">
                              <div class="flex items-center gap-1.5 flex-wrap">
                                <template v-if="!readonly && canModify(doc)">
                                  <label
                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-semibold cursor-pointer transition"
                                    :class="
                                      doc.uploadStatus === 'Rejected'
                                        ? 'bg-red-600 hover:bg-red-700 text-white'
                                        : doc.fileName
                                          ? 'bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 text-gray-800 dark:text-gray-100 hover:bg-gray-100'
                                          : 'bg-primary-800 hover:bg-primary-900 text-white'
                                    "
                                  >
                                    <ArrowPathIcon v-if="doc.fileName" class="w-3 h-3" />
                                    <ArrowUpTrayIcon v-else class="w-3 h-3" />
                                    <span>
                                      {{ doc.uploadStatus === 'Rejected' ? 'Replace Flagged' : doc.fileName ? 'Replace' : 'Upload File' }}
                                    </span>
                                    <input
                                      type="file"
                                      accept=".pdf,.jpg,.jpeg,.png,.webp"
                                      class="hidden"
                                      :disabled="busyType === doc.type"
                                      @change="onCardFileInput(doc.type, $event)"
                                    />
                                  </label>

                                  <button
                                    v-if="doc.fileName"
                                    type="button"
                                    :disabled="busyType === doc.type"
                                    class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-[11px] font-medium text-red-700 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40 disabled:opacity-50 transition"
                                    @click="handleRemove(doc)"
                                  >
                                    <TrashIcon class="w-3 h-3" />
                                    <span>Remove</span>
                                  </button>
                                </template>
                                <span
                                  v-else-if="doc.uploadStatus === 'Verified'"
                                  class="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-700 dark:text-emerald-400"
                                >
                                  <CheckCircleIcon class="w-3.5 h-3.5" />
                                  Verified (locked)
                                </span>
                              </div>

                              <button
                                v-if="!readonly && canModify(doc)"
                                type="button"
                                class="inline-flex items-center gap-1 text-[11px] font-medium text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition"
                                @click="toggleMeta(doc.type)"
                              >
                                <span>{{ expandedMetaType === doc.type ? 'Hide Ref Info' : 'Ref Info' }}</span>
                                <ChevronUpIcon v-if="expandedMetaType === doc.type" class="w-3 h-3" />
                                <ChevronDownIcon v-else class="w-3 h-3" />
                              </button>
                            </div>

                            <!-- Collapsible Ref Info for this sub-row -->
                            <div
                              v-if="!readonly && expandedMetaType === doc.type"
                              class="pt-2 border-t border-gray-200 dark:border-gray-700 space-y-2"
                            >
                              <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <div>
                                  <label class="block text-[11px] font-semibold text-gray-700 dark:text-gray-300 mb-1">
                                    Document Ref / Registry No.
                                  </label>
                                  <input
                                    v-model="metaFor(doc.type).documentRefNo"
                                    type="text"
                                    placeholder="e.g. Permit / Cert No."
                                    class="w-full px-2.5 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                                  />
                                </div>
                                <div>
                                  <label class="block text-[11px] font-semibold text-gray-700 dark:text-gray-300 mb-1">
                                    Date Issued
                                  </label>
                                  <input
                                    v-model="metaFor(doc.type).issuedDate"
                                    type="date"
                                    :max="todayIso"
                                    class="w-full px-2.5 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                                  />
                                </div>
                              </div>
                              <div class="flex items-center justify-between gap-2 flex-wrap">
                                <label class="inline-flex items-center gap-2 text-xs text-gray-700 dark:text-gray-300 cursor-pointer">
                                  <input
                                    v-model="metaFor(doc.type).isCertifiedTrueCopy"
                                    type="checkbox"
                                    class="w-4 h-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                                  />
                                  <span>Certified True Copy (CTC)</span>
                                </label>
                                <button
                                  type="button"
                                  :disabled="savingMetaType === doc.type"
                                  class="px-3 py-1 text-xs font-semibold text-white bg-primary-800 hover:bg-primary-900 disabled:opacity-50 rounded-lg transition"
                                  @click="handleSaveMeta(doc.type)"
                                >
                                  {{ savingMetaType === doc.type ? 'Saving...' : 'Save Ref Info' }}
                                </button>
                              </div>
                            </div>
                          </div>
                        </div>

                        <!-- Card Footer: Upload File (when empty) or + Add Additional File (inside the same card) -->
                        <div v-if="!readonly" class="flex items-center justify-between gap-2 pt-0.5 flex-wrap">
                          <label
                            v-if="visibleRowsForGroup(group).length === 0"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold cursor-pointer bg-primary-800 hover:bg-primary-900 text-white shadow-sm transition"
                          >
                            <ArrowUpTrayIcon class="w-3.5 h-3.5" />
                            <span>Upload File</span>
                            <input
                              type="file"
                              multiple
                              accept=".pdf,.jpg,.jpeg,.png,.webp"
                              class="hidden"
                              :disabled="busyType !== null"
                              @change="onGroupFilesInput(group, group.nextUploadType, $event)"
                            />
                          </label>

                          <label
                            v-else-if="group.uploadedCount > 0 || group.docs.some((d) => d.fileName)"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold cursor-pointer border border-primary-300 dark:border-primary-700 text-primary-800 dark:text-primary-300 bg-primary-50/60 dark:bg-primary-950/30 hover:bg-primary-100/70 dark:hover:bg-primary-900/40 transition"
                          >
                            <PlusIcon class="w-3.5 h-3.5" />
                            <span>Add Additional File</span>
                            <input
                              type="file"
                              multiple
                              accept=".pdf,.jpg,.jpeg,.png,.webp"
                              class="hidden"
                              :disabled="busyType !== null"
                              @change="onGroupFilesInput(group, group.addAnotherType, $event)"
                            />
                          </label>

                          <button
                            v-if="visibleRowsForGroup(group).length === 0"
                            type="button"
                            class="inline-flex items-center gap-1 text-xs font-medium text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition"
                            @click="toggleMeta(group.docs[0].type)"
                          >
                            <span>{{ expandedMetaType === group.docs[0].type ? 'Hide Ref Info' : 'Ref Info' }}</span>
                            <ChevronUpIcon v-if="expandedMetaType === group.docs[0].type" class="w-3.5 h-3.5" />
                            <ChevronDownIcon v-else class="w-3.5 h-3.5" />
                          </button>
                        </div>
                      </template>

                      <!-- ======================================================= -->
                      <!-- SINGLE-FILE CARD BODY (Land & Supporting Docs)          -->
                      <!-- ======================================================= -->
                      <template v-else>
                        <!-- Rejection / Returned Notice -->
                        <div
                          v-if="group.docs[0].uploadStatus === 'Rejected'"
                          class="p-2.5 rounded-lg bg-red-50 dark:bg-red-950/50 border border-red-200 dark:border-red-800 text-xs text-red-900 dark:text-red-200 space-y-0.5"
                        >
                          <p class="font-bold text-[11px] uppercase tracking-wide text-red-700 dark:text-red-300">
                            Correction Required
                          </p>
                          <p>{{ group.docs[0].rejectionRemarks || 'Document was returned. Please upload a clear, valid replacement file.' }}</p>
                        </div>

                        <!-- Assessor Acceptance Note -->
                        <div
                          v-else-if="group.docs[0].uploadStatus === 'Verified' && group.docs[0].reviewRemarks"
                          class="p-2.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-xs text-emerald-900 dark:text-emerald-200"
                        >
                          <span class="font-semibold">Verification note:</span> {{ group.docs[0].reviewRemarks }}
                        </div>

                        <!-- Live Upload Progress Bar -->
                        <div v-if="uploadingType === group.docs[0].type" class="space-y-1">
                          <div class="flex items-center justify-between text-[11px] font-semibold text-primary-800 dark:text-primary-300">
                            <span>{{ initializingDraft ? 'Initializing draft...' : 'Uploading file...' }}</span>
                            <span>{{ uploadProgress }}%</span>
                          </div>
                          <div class="w-full h-1.5 rounded-full bg-gray-200 dark:bg-gray-700 overflow-hidden">
                            <div
                              class="h-full bg-primary-700 transition-all duration-150 rounded-full"
                              :style="{ width: `${Math.max(10, uploadProgress)}%` }"
                            />
                          </div>
                        </div>

                        <!-- Uploaded File Info Box -->
                        <div
                          v-else-if="group.docs[0].fileName"
                          class="rounded-lg bg-gray-50 dark:bg-gray-900/60 border border-gray-200/80 dark:border-gray-700 px-3 py-2 flex items-center justify-between gap-2"
                        >
                          <div class="min-w-0 flex items-center gap-2.5">
                            <span
                              class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide flex-shrink-0"
                              :class="
                                formatFileTypeBadge(group.docs[0].fileName, group.docs[0].mimeType) === 'PDF'
                                  ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300'
                                  : 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300'
                              "
                            >
                              {{ formatFileTypeBadge(group.docs[0].fileName, group.docs[0].mimeType) }}
                            </span>
                            <div class="min-w-0">
                              <p
                                class="text-xs font-semibold text-gray-900 dark:text-white truncate"
                                :title="group.docs[0].fileName"
                              >
                                {{ group.docs[0].fileName }}
                              </p>
                              <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">
                                <span>{{ formatFileSize(group.docs[0].fileSize) }}</span>
                                <template v-if="group.docs[0].uploadedAt">
                                  <span> · Uploaded {{ formatShortUploadDate(group.docs[0].uploadedAt) }}</span>
                                </template>
                                <template v-if="group.docs[0].documentRefNo">
                                  <span> · Ref: {{ group.docs[0].documentRefNo }}</span>
                                </template>
                              </p>
                              <p
                                v-if="group.docs[0].storageFolder || (group.docs[0].originalFileName && group.docs[0].originalFileName !== group.docs[0].fileName)"
                                class="text-[10px] text-gray-400 dark:text-gray-500 font-mono truncate mt-0.5"
                                :title="[group.docs[0].storageFolder ? `Folder: ${group.docs[0].storageFolder}` : '', group.docs[0].originalFileName ? `Original: ${group.docs[0].originalFileName}` : ''].filter(Boolean).join(' · ')"
                              >
                                <span v-if="group.docs[0].storageFolder">{{ group.docs[0].storageFolder }}/</span>
                                <span v-if="group.docs[0].originalFileName && group.docs[0].originalFileName !== group.docs[0].fileName">
                                  {{ group.docs[0].storageFolder ? ' · ' : '' }}Original: {{ group.docs[0].originalFileName }}
                                </span>
                              </p>
                            </div>
                          </div>

                          <div class="flex items-center gap-1 flex-shrink-0">
                            <button
                              v-if="allowOcr && !readonly && isDocumentViewable(group.docs[0]) && isOcrScannableSlot(group.docs[0].type)"
                              type="button"
                              class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs font-semibold text-amber-800 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/40 hover:bg-amber-100 dark:hover:bg-amber-900/50 transition"
                              title="Scan this file with OCR to extract form fields"
                              @click="emit('scanDocument', group.docs[0])"
                            >
                              <SparklesIcon class="w-3.5 h-3.5" />
                              <span>OCR</span>
                            </button>
                            <button
                              v-if="isDocumentViewable(group.docs[0])"
                              type="button"
                              class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold text-primary-800 dark:text-primary-300 hover:bg-primary-50 dark:hover:bg-primary-900/40 transition"
                              @click="openPreview(group.docs[0])"
                            >
                              <EyeIcon class="w-4 h-4" />
                              <span>Preview</span>
                            </button>
                          </div>
                        </div>

                        <!-- Card Actions Row -->
                        <div class="flex items-center justify-between gap-2 pt-0.5 flex-wrap">
                          <div class="flex items-center gap-2 flex-wrap">
                            <template v-if="!readonly && canModify(group.docs[0])">
                              <label
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold cursor-pointer transition"
                                :class="
                                  group.docs[0].uploadStatus === 'Rejected'
                                    ? 'bg-red-600 hover:bg-red-700 text-white shadow-sm'
                                    : group.docs[0].fileName
                                      ? 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-100 hover:bg-gray-200 dark:hover:bg-gray-600'
                                      : 'bg-primary-800 hover:bg-primary-900 text-white shadow-sm'
                                "
                              >
                                <ArrowPathIcon v-if="group.docs[0].fileName" class="w-3.5 h-3.5" />
                                <ArrowUpTrayIcon v-else class="w-3.5 h-3.5" />
                                <span>
                                  {{
                                    group.docs[0].uploadStatus === 'Rejected'
                                      ? 'Upload Replacement'
                                      : group.docs[0].fileName
                                        ? 'Replace'
                                        : 'Upload File'
                                  }}
                                </span>
                                <input
                                  type="file"
                                  accept=".pdf,.jpg,.jpeg,.png,.webp"
                                  class="hidden"
                                  :disabled="busyType === group.docs[0].type"
                                  @change="onCardFileInput(group.docs[0].type, $event)"
                                />
                              </label>

                              <button
                                v-if="group.docs[0].fileName"
                                type="button"
                                :disabled="busyType === group.docs[0].type"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium text-red-700 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40 disabled:opacity-50 transition"
                                @click="handleRemove(group.docs[0])"
                              >
                                <TrashIcon class="w-3.5 h-3.5" />
                                <span>Remove</span>
                              </button>
                            </template>
                            <span
                              v-else-if="group.docs[0].uploadStatus === 'Verified'"
                              class="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-700 dark:text-emerald-400"
                            >
                              <CheckCircleIcon class="w-3.5 h-3.5" />
                              Verified (locked)
                            </span>
                          </div>

                          <button
                            v-if="!readonly && canModify(group.docs[0])"
                            type="button"
                            class="inline-flex items-center gap-1 text-xs font-medium text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition"
                            @click="toggleMeta(group.docs[0].type)"
                          >
                            <span>{{ expandedMetaType === group.docs[0].type ? 'Hide Ref Info' : 'Ref Info' }}</span>
                            <ChevronUpIcon v-if="expandedMetaType === group.docs[0].type" class="w-3.5 h-3.5" />
                            <ChevronDownIcon v-else class="w-3.5 h-3.5" />
                          </button>
                        </div>

                        <!-- Collapsible Reference Metadata Editor -->
                        <div
                          v-if="!readonly && expandedMetaType === group.docs[0].type"
                          class="pt-2.5 mt-1 border-t border-gray-200 dark:border-gray-700 space-y-2.5"
                        >
                          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                              <label class="block text-[11px] font-semibold text-gray-700 dark:text-gray-300 mb-1">
                                Document Ref / Registry No.
                              </label>
                              <input
                                v-model="metaFor(group.docs[0].type).documentRefNo"
                                type="text"
                                placeholder="e.g. TCT-12345 / Cert No."
                                class="w-full px-2.5 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                              />
                            </div>
                            <div>
                              <label class="block text-[11px] font-semibold text-gray-700 dark:text-gray-300 mb-1">
                                Date Issued
                              </label>
                              <input
                                v-model="metaFor(group.docs[0].type).issuedDate"
                                type="date"
                                :max="todayIso"
                                class="w-full px-2.5 py-1.5 text-xs border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                              />
                            </div>
                          </div>
                          <div class="flex items-center justify-between gap-2 flex-wrap">
                            <label class="inline-flex items-center gap-2 text-xs text-gray-700 dark:text-gray-300 cursor-pointer">
                              <input
                                v-model="metaFor(group.docs[0].type).isCertifiedTrueCopy"
                                type="checkbox"
                                class="w-4 h-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                              />
                              <span>Certified True Copy (CTC)</span>
                            </label>
                            <button
                              type="button"
                              :disabled="savingMetaType === group.docs[0].type"
                              class="px-3 py-1.5 text-xs font-semibold text-white bg-primary-800 hover:bg-primary-900 disabled:opacity-50 rounded-lg transition"
                              @click="handleSaveMeta(group.docs[0].type)"
                            >
                              {{ savingMetaType === group.docs[0].type ? 'Saving...' : 'Save Ref Info' }}
                            </button>
                          </div>
                        </div>
                      </template>
                    </article>
                  </div>
                </section>
              </template>

              <!-- Empty filter state -->
              <div
                v-if="totalFilteredCount === 0"
                class="text-center py-10 px-4 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 space-y-2"
              >
                <DocumentCheckIcon class="w-10 h-10 mx-auto text-emerald-500" />
                <p class="text-sm font-semibold text-gray-900 dark:text-white">
                  No documents match this filter
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                  Switch back to <strong>All</strong> to view the complete requirement checklist.
                </p>
                <button
                  type="button"
                  class="mt-1 px-3 py-1.5 text-xs font-semibold text-primary-800 dark:text-primary-300 bg-primary-50 dark:bg-primary-900/40 rounded-lg hover:bg-primary-100"
                  @click="activeFilter = 'all'"
                >
                  Show All Documents
                </button>
              </div>
            </div>

            <!-- Drawer Footer -->
            <footer class="flex-shrink-0 px-5 py-3.5 bg-white dark:bg-gray-800 border-t border-gray-200 dark:border-gray-700 flex items-center justify-between gap-3">
              <div class="text-xs min-w-0">
                <p
                  v-if="summary.returnedCount > 0"
                  class="font-semibold text-red-700 dark:text-red-400 truncate"
                >
                  {{ summary.returnedCount }} returned item{{ summary.returnedCount === 1 ? '' : 's' }} need replacement
                </p>
                <p
                  v-else-if="summary.requiredPending > 0"
                  class="font-semibold text-amber-700 dark:text-amber-300 truncate"
                >
                  {{ summary.requiredPending }} required document{{ summary.requiredPending === 1 ? '' : 's' }} remaining
                </p>
                <p v-else class="font-semibold text-emerald-700 dark:text-emerald-400 truncate">
                  All required documents are ready
                </p>
              </div>

              <button
                type="button"
                class="px-4 py-2 text-xs sm:text-sm font-semibold text-white bg-primary-800 hover:bg-primary-900 rounded-lg transition focus:outline-none focus:ring-2 focus:ring-offset-1 focus:ring-primary-500 flex-shrink-0"
                @click="$emit('close')"
              >
                Done
              </button>
            </footer>
          </aside>
        </Transition>
      </div>
    </Transition>
  </Teleport>

  <DocumentPreviewModal
    :open="!!previewDoc"
    :document="previewDoc"
    @close="previewDoc = null"
  />
</template>

<script setup lang="ts">
import { ref, reactive, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue'
import {
  ArrowPathIcon,
  ArrowUpTrayIcon,
  CheckCircleIcon,
  ChevronDownIcon,
  ChevronUpIcon,
  DocumentCheckIcon,
  ExclamationCircleIcon,
  ExclamationTriangleIcon,
  EyeIcon,
  InformationCircleIcon,
  PaperClipIcon,
  PlusIcon,
  SparklesIcon,
  TrashIcon,
  XMarkIcon,
} from '@heroicons/vue/24/outline'
import type { PropertyDocument } from '@/stores/property'
import {
  BUILDING_DOCUMENT_TYPES,
  PLANTS_TREES_CONDITIONAL_DOCUMENT_TYPES,
  applicableDocumentTypesFor,
  baseDocumentType,
  documentSlotIndex,
  formatDocumentStatusLabel,
  getDocumentDisplayMeta,
  getDocumentRequirementMeta,
  guessDocumentSlotFromFilename,
  indexedDocumentType,
  todayIsoDate,
} from '@/constants/documents'
import {
  applyFileToDocument,
  computeDocumentSummary,
  formatFileSize,
  formatFileTypeBadge,
  formatShortUploadDate,
  groupDocumentsByBaseType,
  isDocumentViewable,
  isRepeatableDocumentBaseType,
  removeDocumentFile,
  saveDocumentMetadata,
  validateDocumentFile,
  type DocumentCardGroup,
} from '@/utils/documents'
import type { DocumentUploadMeta } from '@/services/documentsApi'
import { parseApiError } from '@/services/apiError'
import StatusBadge from '@/components/common/StatusBadge.vue'
import DocumentPreviewModal from '@/components/review/DocumentPreviewModal.vue'

interface Props {
  open: boolean
  applicationId?: string
  referenceNumber?: string
  applicationStatus?: string | null
  titleType?: string
  propertyKind?: string
  hasPlantsTrees?: boolean
  buildingCount?: number
  plantsTreesCount?: number
  taxExempt?: boolean
  isOwnerDeclarant?: boolean
  checklistVersion?: number
  requiredOverride?: string[]
  readonly?: boolean
  allowOcr?: boolean
  allowModifyVerified?: boolean
  initialFocusType?: string | null
  /** Optional async callback to initialize a server draft before uploading if applicationId is not yet set */
  onEnsureDraft?: () => Promise<string | null>
  /** Optional custom API handlers (used by Taxpayer Portal to hit /portal/declarations/* instead of staff /applications/*) */
  uploadHandler?: (
    applicationId: string,
    type: string,
    file: File,
    meta?: DocumentUploadMeta,
    onProgress?: (percent: number) => void,
  ) => Promise<PropertyDocument>
  metaHandler?: (
    applicationId: string,
    type: string,
    meta: DocumentUploadMeta,
  ) => Promise<PropertyDocument>
  removeHandler?: (applicationId: string, type: string) => Promise<PropertyDocument>
}

const props = withDefaults(defineProps<Props>(), {
  applicationId: undefined,
  referenceNumber: '',
  applicationStatus: 'Draft',
  titleType: 'TCT',
  propertyKind: 'Land',
  hasPlantsTrees: false,
  buildingCount: 1,
  plantsTreesCount: 0,
  taxExempt: false,
  isOwnerDeclarant: true,
  checklistVersion: 2,
  requiredOverride: undefined,
  readonly: false,
  allowOcr: false,
  allowModifyVerified: false,
  initialFocusType: null,
  onEnsureDraft: undefined,
  uploadHandler: undefined,
  metaHandler: undefined,
  removeHandler: undefined,
})

const emit = defineEmits<{
  close: []
  scanDocument: [doc: PropertyDocument]
}>()
const model = defineModel<PropertyDocument[]>({ required: true })

const OCR_SCANNABLE_SLOTS = new Set([
  'Title',
  'Survey Plan',
  'Tax Declaration',
  'Deed of Sale',
  'Affidavit',
  'Building Plans',
  'Construction Specifications',
])
const isOcrScannableSlot = (type: string) => OCR_SCANNABLE_SLOTS.has(baseDocumentType(type))

type FilterKey = 'all' | 'required' | 'pending' | 'returned'

const activeFilter = ref<FilterKey>('all')
const isBulkDragging = ref(false)
const dragOverType = ref<string | null>(null)
const uploadError = ref('')
const statusNotice = ref('')
const busyType = ref<string | null>(null)
const uploadingType = ref<string | null>(null)
const uploadProgress = ref(0)
const initializingDraft = ref(false)
const savingMetaType = ref<string | null>(null)
const expandedMetaType = ref<string | null>(null)
const previewDoc = ref<PropertyDocument | null>(null)
const pendingBulkFiles = ref<{ file: File; targetType: string; autoMatched?: boolean }[]>([])
const uploadingBulk = ref(false)
const focusedDocType = ref<string | null>(null)
const scrollBodyRef = ref<HTMLElement | null>(null)
const metaDrafts = reactive<Record<string, DocumentUploadMeta>>({})

const todayIso = todayIsoDate()

const isUntitled = computed(() => (props.titleType || '').trim().toLowerCase() === 'untitled')
const resolvedBuildingCount = computed(() =>
  (props.propertyKind || 'Land').trim().toLowerCase() === 'land with improvements'
    ? Math.max(1, Math.min(50, Math.floor(props.buildingCount ?? 1) || 1))
    : 0,
)
const resolvedPlantsTreesCount = computed(() => {
  const explicit = Math.max(0, Math.min(50, Math.floor(props.plantsTreesCount ?? 0) || 0))
  if (explicit > 0) return explicit
  return props.hasPlantsTrees ? 1 : 0
})

const summary = computed(() =>
  computeDocumentSummary(model.value, {
    titleType: props.titleType,
    propertyKind: props.propertyKind,
    taxExempt: props.taxExempt,
    isOwnerDeclarant: props.isOwnerDeclarant,
    checklistVersion: props.checklistVersion,
    hasPlantsTrees: resolvedPlantsTreesCount.value > 0,
    buildingCount: resolvedBuildingCount.value,
    plantsTreesCount: resolvedPlantsTreesCount.value,
    requiredOverride: props.requiredOverride,
  }),
)

const isRequired = (type: string) => summary.value.requiredTypes.includes(type)

const requirementBadge = (type: string): { label: string; classes: string; triggerReason: string } => {
  const meta = getDocumentRequirementMeta(type, {
    titleType: props.titleType,
    propertyKind: props.propertyKind,
    taxExempt: props.taxExempt,
    isOwnerDeclarant: props.isOwnerDeclarant,
    checklistVersion: props.checklistVersion,
    buildingCount: resolvedBuildingCount.value,
  })

  if (meta.mode === 'absolute' || meta.mode === 'conditional_required' || isRequired(type)) {
    return {
      label: 'Required',
      classes: 'bg-red-100 text-red-800 dark:bg-red-900/50 dark:text-red-200',
      triggerReason: meta.triggerReason,
    }
  }
  return {
    label: meta.badgeLabel,
    classes: 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-200',
    triggerReason: meta.triggerReason,
  }
}

const getDisplayMeta = (type: string) =>
  getDocumentDisplayMeta(type, props.titleType, {
    buildingCount: resolvedBuildingCount.value,
    plantsTreesCount: resolvedPlantsTreesCount.value,
  })

const getBaseDisplayMeta = (baseType: string) =>
  getDocumentDisplayMeta(baseType, props.titleType, {
    buildingCount: 1,
    plantsTreesCount: 1,
  })

const slotLabelFor = (type: string, prefix: 'Building' | 'Plants/Trees' | 'File'): string => {
  const idx = documentSlotIndex(type) ?? 1
  return `${prefix} #${idx}`
}

const isGroupFocused = (baseType: string): boolean =>
  !!focusedDocType.value && baseDocumentType(focusedDocType.value) === baseType

const groupStatusLabel = (group: DocumentCardGroup): string => {
  if (group.rejectedCount > 0) {
    return formatDocumentStatusLabel('Rejected', { applicationStatus: props.applicationStatus })
  }
  if (group.supportsMultipleFiles && group.itemLabelPrefix !== 'File' && group.docs.length > 1) {
    const targetTotal = group.requiredCount > 1 ? group.requiredCount : group.docs.length
    if (group.verifiedCount >= targetTotal && group.verifiedCount === group.uploadedCount) {
      return formatDocumentStatusLabel('Verified', { applicationStatus: props.applicationStatus })
    }
    if (group.uploadedCount > 0) {
      return `${group.uploadedCount}/${targetTotal} Uploaded`
    }
    return formatDocumentStatusLabel('Pending', { applicationStatus: props.applicationStatus })
  }
  if (group.supportsMultipleFiles && group.uploadedCount > 1) {
    if (group.verifiedCount === group.uploadedCount) {
      return `${group.uploadedCount} Accepted`
    }
    return `${group.uploadedCount} Files Uploaded`
  }
  return formatDocumentStatusLabel(group.overallStatus, { applicationStatus: props.applicationStatus })
}

const visibleRowsForGroup = (group: DocumentCardGroup): PropertyDocument[] => {
  if (group.docs.length > 1) {
    return group.docs
  }
  return group.docs.filter(
    (d) =>
      !!d.fileName ||
      d.uploadStatus !== 'Pending' ||
      uploadingType.value === d.type ||
      expandedMetaType.value === d.type,
  )
}

const filterTabs = computed(() => {
  const tabs: { key: FilterKey; label: string; count: number }[] = [
    { key: 'all', label: 'All', count: summary.value.visibleDocs.length },
    { key: 'required', label: 'Required', count: summary.value.totalRequired },
    { key: 'pending', label: 'Not Uploaded', count: summary.value.visibleDocs.filter((d) => d.uploadStatus === 'Pending').length },
  ]
  if (summary.value.returnedCount > 0) {
    tabs.push({ key: 'returned', label: 'Returned', count: summary.value.returnedCount })
  }
  return tabs
})

const matchesFilter = (doc: PropertyDocument): boolean => {
  if (activeFilter.value === 'required') return isRequired(doc.type) || isRequired(baseDocumentType(doc.type))
  if (activeFilter.value === 'pending') return doc.uploadStatus === 'Pending'
  if (activeFilter.value === 'returned') return doc.uploadStatus === 'Rejected'
  return true
}

const categorizedSections = computed(() => {
  const filtered = summary.value.visibleDocs.filter(matchesFilter)
  const applicableSet = new Set(
    applicableDocumentTypesFor(
      props.titleType,
      props.taxExempt,
      props.isOwnerDeclarant,
      props.checklistVersion,
      props.propertyKind,
      resolvedPlantsTreesCount.value > 0,
      resolvedBuildingCount.value,
      resolvedPlantsTreesCount.value,
    ),
  )
  const applicableBaseSet = new Set(Array.from(applicableSet).map(baseDocumentType))
  const buildingSet = new Set<string>(BUILDING_DOCUMENT_TYPES)
  const plantsSet = new Set<string>(PLANTS_TREES_CONDITIONAL_DOCUMENT_TYPES)
  const hasBuilding = resolvedBuildingCount.value > 0
  const hasPlants = resolvedPlantsTreesCount.value > 0

  const landDocs = filtered.filter(
    (d) =>
      applicableBaseSet.has(baseDocumentType(d.type)) &&
      !buildingSet.has(baseDocumentType(d.type)) &&
      !plantsSet.has(baseDocumentType(d.type)),
  )
  const buildingDocs = hasBuilding
    ? filtered.filter((d) => buildingSet.has(baseDocumentType(d.type)))
    : []
  const plantDocs = hasPlants
    ? filtered.filter((d) => plantsSet.has(baseDocumentType(d.type)))
    : []
  const legacyAttachedDocs = filtered.filter((d) => !applicableBaseSet.has(baseDocumentType(d.type)))

  const landGroups = groupDocumentsByBaseType(landDocs, summary.value.requiredTypes)

  const sections: {
    key: string
    title: string
    subtitle: string
    groups: DocumentCardGroup[]
    uploadedCount: number
    totalCount: number
  }[] = [
    {
      key: 'land',
      title: isUntitled.value
        ? 'Untitled Property (without TCT/OCT)'
        : `Titled Property (with ${props.titleType || 'TCT/OCT'})`,
      subtitle: 'Required and conditional documents for this land declaration.',
      groups: landGroups,
      uploadedCount: landGroups.filter((g) => g.uploadedCount > 0).length,
      totalCount: landGroups.length,
    },
  ]

  if (hasBuilding) {
    const bGroups = groupDocumentsByBaseType(buildingDocs, summary.value.requiredTypes)
    sections.push({
      key: 'building',
      title:
        resolvedBuildingCount.value > 1
          ? `Building / Improvement Declaration (${resolvedBuildingCount.value} Buildings)`
          : 'Building / Improvement Declaration',
      subtitle:
        resolvedBuildingCount.value > 1
          ? `Attach building documents inside each card for all ${resolvedBuildingCount.value} declared buildings.`
          : 'Additional documents for declared buildings or improvements.',
      groups: bGroups,
      uploadedCount: buildingDocs.filter((d) => d.uploadStatus === 'Uploaded' || d.uploadStatus === 'Verified').length,
      totalCount: buildingDocs.length,
    })
  }

  if (hasPlants) {
    const pGroups = groupDocumentsByBaseType(plantDocs, summary.value.requiredTypes)
    sections.push({
      key: 'plants',
      title:
        resolvedPlantsTreesCount.value > 1
          ? `Plants / Trees Declaration (${resolvedPlantsTreesCount.value} Groups · Optional)`
          : 'Plants / Trees Declaration (Optional)',
      subtitle: 'Optional certification for declared perennial crops or trees — add one or more files inside the card.',
      groups: pGroups,
      uploadedCount: plantDocs.filter((d) => d.uploadStatus === 'Uploaded' || d.uploadStatus === 'Verified').length,
      totalCount: plantDocs.length,
    })
  }

  if (legacyAttachedDocs.length > 0) {
    sections.push({
      key: 'legacy',
      title: 'Previously Attached Documents',
      subtitle: 'Files already attached to this record from prior configurations.',
      groups: groupDocumentsByBaseType(legacyAttachedDocs, summary.value.requiredTypes),
      uploadedCount: legacyAttachedDocs.filter((d) => d.uploadStatus === 'Uploaded' || d.uploadStatus === 'Verified').length,
      totalCount: legacyAttachedDocs.length,
    })
  }

  return sections
})

const totalFilteredCount = computed(() =>
  categorizedSections.value.reduce((acc, s) => acc + s.groups.length, 0),
)

const canModify = (doc: PropertyDocument) =>
  doc.uploadStatus === 'Pending' ||
  doc.uploadStatus === 'Uploaded' ||
  doc.uploadStatus === 'Rejected' ||
  (props.allowModifyVerified && doc.uploadStatus === 'Verified')

const modifiableSlots = computed(() => summary.value.visibleDocs.filter((d) => canModify(d)))

const hasAssignedBulkFile = computed(() => pendingBulkFiles.value.some((e) => !!e.targetType))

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
  statusNotice.value = ''
  expandedMetaType.value = expandedMetaType.value === type ? null : type
}

const openPreview = (doc: PropertyDocument) => {
  previewDoc.value = { ...doc, previewUrl: undefined }
}

const resolveApplicationIdForAction = async (): Promise<string | null> => {
  if (props.applicationId) return props.applicationId
  if (!props.onEnsureDraft) return null
  initializingDraft.value = true
  try {
    return await props.onEnsureDraft()
  } finally {
    initializingDraft.value = false
  }
}

const handleSaveMeta = async (type: string) => {
  uploadError.value = ''
  statusNotice.value = ''
  savingMetaType.value = type
  try {
    const appId = await resolveApplicationIdForAction()
    if (!appId) {
      uploadError.value = 'Please save the draft first before saving document reference metadata.'
      return
    }
    const updatedDoc = props.metaHandler
      ? await props.metaHandler(appId, type, metaFor(type))
      : await saveDocumentMetadata(appId, type, metaFor(type))
    const index = model.value.findIndex((d) => d.type === type)
    const copy = [...model.value]
    if (index >= 0) {
      copy[index] = { ...copy[index], ...updatedDoc }
    } else {
      copy.push({ ...updatedDoc })
    }
    model.value = copy
    statusNotice.value = `Reference info saved for ${getDisplayMeta(type).displayName}.`
  } catch (e: unknown) {
    uploadError.value = parseApiError(e).message || 'Unable to save reference metadata.'
  } finally {
    savingMetaType.value = null
  }
}

const assignFile = async (type: string, file: File) => {
  uploadError.value = ''
  statusNotice.value = ''
  const err = validateDocumentFile(file)
  if (err) {
    uploadError.value = `${file.name}: ${err}`
    return
  }

  const isKnownSlot =
    model.value.some((d) => d.type === type) ||
    summary.value.visibleDocs.some((d) => d.type === type) ||
    isRepeatableDocumentBaseType(baseDocumentType(type))
  if (!isKnownSlot) {
    uploadError.value = `Unknown document category: ${type}`
    return
  }

  busyType.value = type
  uploadingType.value = type
  uploadProgress.value = 5

  try {
    const appId = await resolveApplicationIdForAction()
    if (!appId) {
      uploadError.value = 'Could not initialize draft on server. Please fill basic owner details or click Save Draft first.'
      return
    }

    const currentIndex = model.value.findIndex((d) => d.type === type)
    const targetDoc: PropertyDocument =
      currentIndex >= 0
        ? model.value[currentIndex]
        : { type, uploadStatus: 'Pending' }

    const uploaded = props.uploadHandler
      ? await props.uploadHandler(
          appId,
          targetDoc.type,
          file,
          metaDrafts[type],
          (pct) => {
            uploadProgress.value = pct
          },
        )
      : await applyFileToDocument(
          targetDoc,
          file,
          appId,
          metaDrafts[type],
          (pct) => {
            uploadProgress.value = pct
          },
        )
    const updated = [...model.value]
    if (currentIndex >= 0) {
      updated[currentIndex] = uploaded
    } else {
      updated.push(uploaded)
    }
    model.value = updated
    if (uploaded.duplicateWarning) {
      uploadError.value = uploaded.duplicateWarning
    }
    statusNotice.value = `Uploaded "${file.name}" as ${uploaded.fileName || getDisplayMeta(type).displayName}.`
  } catch (e: unknown) {
    uploadError.value = parseApiError(e).message || 'Upload failed. Please try again.'
  } finally {
    busyType.value = null
    uploadingType.value = null
    uploadProgress.value = 0
  }
}

const handleRemove = async (doc: PropertyDocument) => {
  uploadError.value = ''
  statusNotice.value = ''
  const index = model.value.findIndex((d) => d.type === doc.type)
  if (index === -1) return

  busyType.value = doc.type
  try {
    const cleared =
      props.removeHandler && props.applicationId && (doc.downloadUrl || doc.fileName)
        ? await props.removeHandler(props.applicationId, doc.type)
        : await removeDocumentFile(doc, props.applicationId)
    const updated = [...model.value]
    updated[index] = cleared
    model.value = updated
    statusNotice.value = `Removed file from ${getDisplayMeta(doc.type).displayName}.`
  } catch (e: unknown) {
    uploadError.value = parseApiError(e).message || 'Unable to remove document.'
  } finally {
    busyType.value = null
  }
}

const nextAvailableSlotType = (baseType: string): string => {
  const occupiedIndices = new Set<number>()
  for (const d of model.value) {
    if (baseDocumentType(d.type) === baseType && (d.fileName || d.uploadStatus !== 'Pending')) {
      occupiedIndices.add(documentSlotIndex(d.type) ?? 1)
    }
  }
  let idx = 1
  while (occupiedIndices.has(idx) && idx < 50) {
    idx++
  }
  return indexedDocumentType(baseType, idx)
}

const assignFilesToGroup = async (baseType: string, files: File[], initialTargetType?: string) => {
  for (let i = 0; i < files.length; i++) {
    const targetType = i === 0 && initialTargetType ? initialTargetType : nextAvailableSlotType(baseType)
    const existing = model.value.find((d) => d.type === targetType)
    if (existing && !canModify(existing)) {
      const fallbackType = nextAvailableSlotType(baseType)
      await assignFile(fallbackType, files[i])
      continue
    }
    await assignFile(targetType, files[i])
  }
}

const onCardFileInput = (type: string, event: Event) => {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (file) void assignFile(type, file)
  input.value = ''
}

const onGroupFilesInput = (group: DocumentCardGroup, initialTargetType: string, event: Event) => {
  const input = event.target as HTMLInputElement
  const files = input.files ? Array.from(input.files) : []
  if (files.length > 0) {
    void assignFilesToGroup(group.baseType, files, initialTargetType)
  }
  input.value = ''
}

const onGroupDrop = (group: DocumentCardGroup, event: DragEvent) => {
  dragOverType.value = null
  isBulkDragging.value = false
  if (props.readonly) return
  const files = event.dataTransfer?.files ? Array.from(event.dataTransfer.files) : []
  if (files.length === 0) return
  void assignFilesToGroup(group.baseType, files, group.nextUploadType)
}

const queueBulkFiles = (fileList: FileList | null) => {
  if (!fileList?.length) return
  uploadError.value = ''
  const availableTypes = modifiableSlots.value.map((s) => s.type)
  const claimedInBatch = new Set(pendingBulkFiles.value.map((p) => p.targetType).filter(Boolean))
  const entries: { file: File; targetType: string; autoMatched?: boolean }[] = []
  for (const file of Array.from(fileList)) {
    const err = validateDocumentFile(file)
    if (err) {
      uploadError.value = `${file.name}: ${err}`
      continue
    }
    const remaining = availableTypes.filter((t) => !claimedInBatch.has(t))
    const guessed = guessDocumentSlotFromFilename(file.name, remaining)
    if (guessed) {
      claimedInBatch.add(guessed)
    }
    entries.push({ file, targetType: guessed ?? '', autoMatched: !!guessed })
  }
  if (entries.length > 0) {
    pendingBulkFiles.value = [...pendingBulkFiles.value, ...entries]
  }
}

const onBulkDrop = (event: DragEvent) => {
  isBulkDragging.value = false
  queueBulkFiles(event.dataTransfer?.files ?? null)
}

const onBulkFileBrowse = (event: Event) => {
  const input = event.target as HTMLInputElement
  queueBulkFiles(input.files)
  input.value = ''
}

const confirmBulkUpload = async () => {
  uploadingBulk.value = true
  try {
    for (const entry of pendingBulkFiles.value) {
      if (!entry.targetType) continue
      await assignFile(entry.targetType, entry.file)
    }
    pendingBulkFiles.value = []
  } finally {
    uploadingBulk.value = false
  }
}

const handleBackdropClose = () => {
  if (previewDoc.value) return
  emit('close')
}

const onKeydown = (e: KeyboardEvent) => {
  if (e.key === 'Escape' && props.open && !previewDoc.value) {
    emit('close')
  }
}

watch(
  () => summary.value.returnedCount,
  (count) => {
    if (count === 0 && activeFilter.value === 'returned') {
      activeFilter.value = 'all'
    }
  },
)

watch(
  () => [props.open, props.initialFocusType] as const,
  async ([isOpen, focusType]) => {
    if (!isOpen) return
    uploadError.value = ''
    if (focusType) {
      activeFilter.value = 'all'
      focusedDocType.value = focusType
      await nextTick()
      const targetBase = baseDocumentType(focusType)
      const el = scrollBodyRef.value?.querySelector(`[data-doc-type="${CSS.escape(targetBase)}"]`)
      el?.scrollIntoView({ behavior: 'smooth', block: 'center' })
      setTimeout(() => {
        if (focusedDocType.value === focusType) focusedDocType.value = null
      }, 2400)
    } else if (summary.value.returnedCount > 0) {
      activeFilter.value = 'all'
    }
  },
)

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeydown)
})
</script>

<style scoped>
.drawer-fade-enter-active,
.drawer-fade-leave-active {
  transition: opacity 0.2s ease;
}
.drawer-fade-enter-from,
.drawer-fade-leave-to {
  opacity: 0;
}

.drawer-slide-enter-active,
.drawer-slide-leave-active {
  transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1);
}
.drawer-slide-enter-from,
.drawer-slide-leave-to {
  transform: translateX(100%);
}
</style>
