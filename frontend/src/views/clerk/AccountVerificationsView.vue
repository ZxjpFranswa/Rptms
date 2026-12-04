<template>
  <div class="p-4 sm:p-6 space-y-6">
    <!-- Summary KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
      <StatCard
        title="Pending Review"
        :value="summary.pending"
        subtitle="Awaiting ID check"
        icon="clock"
        color="blue"
        clickable
        :active="statusFilter === 'Pending'"
        :loading="summaryLoading"
        @click="selectStatus('Pending')"
      />
      <StatCard
        title="Needs Info"
        :value="summary.needsInfo"
        subtitle="Waiting ID re-upload"
        icon="alert"
        color="yellow"
        clickable
        :active="statusFilter === 'Needs_Info'"
        :loading="summaryLoading"
        @click="selectStatus('Needs_Info')"
      />
      <StatCard
        title="Approved & Linked"
        :value="summary.approved"
        subtitle="Active portal users"
        icon="check"
        color="emerald"
        clickable
        :active="statusFilter === 'Approved'"
        :loading="summaryLoading"
        @click="selectStatus('Approved')"
      />
      <StatCard
        title="Rejected"
        :value="summary.rejected"
        subtitle="Denied requests"
        icon="x"
        color="red"
        clickable
        :active="statusFilter === 'Rejected'"
        :loading="summaryLoading"
        @click="selectStatus('Rejected')"
      />
      <StatCard
        title="Suspended"
        :value="summary.suspended"
        subtitle="Assessor suspended"
        icon="users"
        color="gray"
        clickable
        :active="statusFilter === 'Suspended'"
        :loading="summaryLoading"
        @click="selectStatus('Suspended')"
      />
    </div>

    <!-- Oversight Role Notice for Municipal Assessor -->
    <div
      v-if="mode === 'assessor'"
      class="p-4 rounded-xl bg-blue-50 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-800 text-xs sm:text-sm text-blue-900 dark:text-blue-200"
    >
      <strong>Municipal Assessor Oversight Mode:</strong> Assessment Clerks verify uploaded Government IDs and link taxpayer accounts.
      You have full read-only audit visibility over all requests and may <strong>suspend</strong> any approved/linked account if an improper link or identity discrepancy is found.
    </div>

    <!-- Queue DataTable -->
    <DataTable
      :title="mode === 'clerk' ? 'Taxpayer Account Verification Queue' : 'Taxpayer Account Verifications (Oversight)'"
      :subtitle="
        mode === 'clerk'
          ? 'Verify uploaded Government IDs and link self-registered accounts to verified owner records'
          : 'Monitor clerk-approved taxpayer account links and suspend compromised or mislinked accounts'
      "
      :columns="columns"
      :data="rows"
      :actions="tableActions"
      :loading="loading"
      :error="error"
      :server-side="true"
      :items-per-page="perPage"
      :total-items="pagination.total"
      :current-page-prop="pagination.currentPage"
      :last-page-prop="pagination.lastPage"
      search-placeholder="Search username, email, name, TIN, TD/PIN reference..."
      empty-title="No taxpayer account verification requests"
      empty-description="Self-registered taxpayer accounts awaiting review will appear here."
      @action="onTableAction"
      @retry="loadList(currentPage)"
      @update:search="onSearch"
      @update:page="loadList"
    >
      <template #filters>
        <select
          v-model="statusFilter"
          aria-label="Filter by verification status"
          class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-600"
          @change="loadList(1)"
        >
          <option value="">All Statuses</option>
          <option value="Pending">Pending</option>
          <option value="Needs_Info">Needs Info</option>
          <option value="Approved">Approved</option>
          <option value="Rejected">Rejected</option>
          <option value="Suspended">Suspended</option>
        </select>
      </template>
    </DataTable>

    <!-- Review & Linking Modal -->
    <Dialog :open="!!selected" class="relative z-[60]" @close="closeReviewModal">
      <div class="fixed inset-0 bg-black/50 backdrop-blur-sm" aria-hidden="true" />
      <div class="fixed inset-0 flex items-center justify-center p-3 sm:p-5 overflow-y-auto">
        <DialogPanel
          v-if="selected"
          class="w-full max-w-5xl max-h-[92vh] rounded-2xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 shadow-2xl overflow-hidden flex flex-col"
        >
          <!-- Modal Header -->
          <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between gap-3 flex-shrink-0">
            <div class="min-w-0">
              <div class="flex items-center gap-2.5 flex-wrap">
                <DialogTitle class="text-lg font-bold text-gray-900 dark:text-white truncate">
                  {{ selected.displayName }}
                </DialogTitle>
                <StatusBadge :status="selected.status" size="md" />
              </div>
              <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                @{{ selected.username }} · {{ selected.email }} · Registered {{ formatDateTime(selected.createdAt) }}
              </p>
            </div>
            <button
              type="button"
              aria-label="Close review modal"
              class="p-2 text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition"
              @click="closeReviewModal"
            >
              <XMarkIcon class="w-5 h-5" />
            </button>
          </div>

          <!-- Modal Body -->
          <div class="p-6 overflow-y-auto flex-1 space-y-6">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
              <!-- Left Column: Claimed Identity & History -->
              <div class="space-y-5">
                <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/40 space-y-4">
                  <h3 class="text-xs font-bold uppercase tracking-wider text-gray-600 dark:text-gray-400">
                    Submitted Owner Information
                  </h3>
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <InfoField label="Owner Type" :value="selected.ownerType" />
                    <InfoField label="Declared Name" :value="selected.displayName" />
                    <InfoField label="TIN" :value="selected.tin" />
                    <InfoField label="Contact Number" :value="selected.contact" />
                    <InfoField label="Claimed TD / ARP / PIN" :value="selected.claimedReference" colspan />
                    <InfoField label="Address" :value="selected.address" colspan />
                  </div>
                </div>

                <!-- Linked Owner / Review Result Card -->
                <div
                  v-if="selected.linkedTaxpayer"
                  class="p-4 rounded-xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50/70 dark:bg-emerald-950/30 space-y-1.5 text-sm"
                >
                  <p class="text-xs font-bold uppercase tracking-wide text-emerald-800 dark:text-emerald-300">
                    Linked Verified Owner Record
                  </p>
                  <p class="font-bold text-emerald-950 dark:text-emerald-100">
                    {{ selected.linkedTaxpayer.displayName }}
                  </p>
                  <p class="text-xs text-emerald-800 dark:text-emerald-300">
                    TIN: {{ selected.linkedTaxpayer.tin || 'None' }} · {{ selected.linkedTaxpayer.contact }} · {{ selected.linkedTaxpayer.address }}
                  </p>
                </div>

                <div
                  v-if="selected.reviewRemarks"
                  class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 text-sm space-y-1"
                >
                  <p class="text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    Clerk Review Remarks ({{ selected.reviewedByName || 'Assessment Clerk' }})
                  </p>
                  <p class="text-gray-800 dark:text-gray-200 whitespace-pre-wrap">{{ selected.reviewRemarks }}</p>
                </div>

                <div
                  v-if="selected.suspensionReason"
                  class="p-4 rounded-xl border border-red-200 dark:border-red-800 bg-red-50/70 dark:bg-red-950/30 text-sm space-y-1"
                >
                  <p class="text-xs font-bold uppercase tracking-wide text-red-700 dark:text-red-300">
                    Assessor Suspension Reason ({{ selected.suspendedByName || 'Municipal Assessor' }})
                  </p>
                  <p class="text-red-900 dark:text-red-100 whitespace-pre-wrap">{{ selected.suspensionReason }}</p>
                </div>
              </div>

              <!-- Right Column: Uploaded Government ID Viewer -->
              <div class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/40 flex flex-col space-y-3">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                  <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-gray-600 dark:text-gray-400">
                      Uploaded Government ID (v{{ selected.idVersion }})
                    </h3>
                    <p class="text-xs text-gray-700 dark:text-gray-300 font-medium mt-0.5">
                      {{ selected.idDocumentType }} — <span class="font-mono">{{ selected.idFileName }}</span>
                    </p>
                    <p
                      v-if="selected.idStorageFolder || (selected.idOriginalFileName && selected.idOriginalFileName !== selected.idFileName)"
                      class="text-[11px] text-gray-500 dark:text-gray-400 font-mono mt-0.5 break-all"
                    >
                      <span v-if="selected.idStorageFolder">{{ selected.idStorageFolder }}/</span>
                      <span v-if="selected.idOriginalFileName && selected.idOriginalFileName !== selected.idFileName">
                        {{ selected.idStorageFolder ? ' · ' : '' }}Original: {{ selected.idOriginalFileName }}
                      </span>
                    </p>
                  </div>
                  <div class="flex items-center gap-1.5 flex-wrap">
                    <button
                      v-if="idPreviewUrl"
                      type="button"
                      :disabled="idOcrScanning"
                      class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-lg border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-200 bg-amber-50 dark:bg-amber-950/40 hover:bg-amber-100 dark:hover:bg-amber-900/50 disabled:opacity-50 transition"
                      @click="runGovernmentIdOcr"
                    >
                      <SparklesIcon class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400" />
                      <span>{{ idOcrScanning ? 'Scanning...' : idOcrResult ? 'Re-Scan ID' : 'Scan ID (OCR)' }}</span>
                    </button>
                    <a
                      v-if="idPreviewUrl"
                      :href="idPreviewUrl"
                      :download="selected.idFileName"
                      class="px-2.5 py-1 text-xs font-semibold text-primary-700 dark:text-primary-300 border border-primary-200 dark:border-primary-800 rounded-lg hover:bg-primary-50"
                    >
                      Download
                    </a>
                  </div>
                </div>

                <div class="flex-1 min-h-[260px] rounded-xl bg-gray-100 dark:bg-gray-950 border border-gray-200 dark:border-gray-700 flex items-center justify-center p-3 overflow-hidden">
                  <p v-if="idPreviewLoading" class="text-xs text-gray-500">Loading private ID file...</p>
                  <img
                    v-else-if="idPreviewUrl && selected.idMimeType?.startsWith('image/')"
                    :src="idPreviewUrl"
                    :alt="selected.idFileName"
                    class="max-h-72 max-w-full object-contain rounded-lg shadow bg-white"
                  />
                  <iframe
                    v-else-if="idPreviewUrl && selected.idMimeType === 'application/pdf'"
                    :src="idPreviewUrl"
                    title="Government ID PDF Preview"
                    class="w-full h-72 rounded-lg bg-white"
                  />
                  <p v-else class="text-xs text-gray-500">ID file preview unavailable.</p>
                </div>

                <!-- Government ID OCR Progress -->
                <div
                  v-if="idOcrScanning"
                  class="p-3 rounded-xl border border-amber-200 dark:border-amber-800 bg-amber-50/70 dark:bg-amber-950/30 space-y-2"
                >
                  <div class="flex items-center justify-between gap-2 text-xs">
                    <span class="font-semibold text-amber-900 dark:text-amber-200 flex items-center gap-1.5">
                      <SparklesIcon class="w-4 h-4 animate-pulse text-amber-600 dark:text-amber-400" />
                      <span>{{ idOcrProgress.message || 'Scanning Government ID with OCR...' }}</span>
                    </span>
                    <button
                      type="button"
                      class="text-[11px] font-semibold text-amber-800 dark:text-amber-300 underline"
                      @click="cancelIdOcr"
                    >
                      Cancel
                    </button>
                  </div>
                  <div class="w-full h-1.5 rounded-full bg-amber-200/70 dark:bg-amber-900/50 overflow-hidden">
                    <div
                      class="h-full bg-amber-600 transition-all duration-200 rounded-full"
                      :style="{ width: `${Math.max(8, idOcrProgress.progress)}%` }"
                    />
                  </div>
                </div>

                <!-- Government ID OCR Error -->
                <div
                  v-else-if="idOcrError"
                  role="alert"
                  class="p-3 rounded-xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-950/30 flex items-start justify-between gap-2 text-xs text-red-800 dark:text-red-200"
                >
                  <span>{{ idOcrError }}</span>
                  <button type="button" class="font-semibold underline flex-shrink-0" @click="idOcrError = ''">
                    Dismiss
                  </button>
                </div>

                <!-- Government ID OCR Cross-Check Result Card -->
                <div
                  v-else-if="idOcrResult"
                  class="p-3.5 rounded-xl border space-y-2.5 text-xs"
                  :class="
                    idOcrResult.verdict === 'matched'
                      ? 'bg-emerald-50/70 dark:bg-emerald-950/25 border-emerald-200 dark:border-emerald-800'
                      : idOcrResult.verdict === 'partial'
                        ? 'bg-amber-50/70 dark:bg-amber-950/25 border-amber-200 dark:border-amber-800'
                        : 'bg-red-50/70 dark:bg-red-950/25 border-red-200 dark:border-red-800'
                  "
                >
                  <div class="flex items-center justify-between gap-2 flex-wrap">
                    <div class="flex items-center gap-1.5 flex-wrap">
                      <SparklesIcon class="w-4 h-4 text-primary-700 dark:text-primary-400" />
                      <span class="font-bold text-gray-900 dark:text-white">OCR Identity Cross-Check</span>
                      <span
                        class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase"
                        :class="
                          idOcrResult.verdict === 'matched'
                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-200'
                            : idOcrResult.verdict === 'partial'
                              ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/60 dark:text-amber-200'
                              : 'bg-red-100 text-red-800 dark:bg-red-900/60 dark:text-red-200'
                        "
                      >
                        {{
                          idOcrResult.verdict === 'matched'
                            ? 'Matched'
                            : idOcrResult.verdict === 'partial'
                              ? 'Partial Match'
                              : 'Low / Mismatch'
                        }}
                      </span>
                    </div>
                    <span class="text-[11px] font-mono text-gray-600 dark:text-gray-300">
                      Score: {{ idOcrResult.score }}% · OCR: {{ idOcrResult.overallConfidence }}%
                    </span>
                  </div>

                  <p class="text-[11px] text-gray-700 dark:text-gray-300">
                    {{ idOcrResult.summary }}
                  </p>

                  <div
                    v-if="idOcrResult.detectedIdNumber || idOcrResult.detectedTin"
                    class="flex items-center gap-2 flex-wrap text-[11px]"
                  >
                    <span
                      v-if="idOcrResult.detectedIdNumber"
                      class="px-2 py-0.5 rounded bg-white/80 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 font-mono text-gray-800 dark:text-gray-200"
                    >
                      ID / PSN: {{ idOcrResult.detectedIdNumber }}
                    </span>
                    <span
                      v-if="idOcrResult.detectedTin"
                      class="px-2 py-0.5 rounded bg-white/80 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 font-mono text-gray-800 dark:text-gray-200"
                    >
                      TIN: {{ idOcrResult.detectedTin }}
                    </span>
                  </div>

                  <div v-if="idOcrResult.checks.length > 0" class="space-y-1.5 pt-1">
                    <div
                      v-for="chk in idOcrResult.checks"
                      :key="chk.key"
                      class="p-2 rounded-lg bg-white/80 dark:bg-gray-900/50 border border-gray-200/80 dark:border-gray-700/80 flex items-start justify-between gap-2"
                    >
                      <div class="min-w-0 space-y-0.5">
                        <div class="font-semibold text-gray-900 dark:text-white flex items-center gap-1.5 flex-wrap">
                          <span>{{ chk.label }}</span>
                          <span class="font-normal text-[11px] text-gray-500 dark:text-gray-400">
                            ({{ chk.submittedValue }} → {{ chk.detectedValue }})
                          </span>
                        </div>
                        <p class="text-[11px] text-gray-600 dark:text-gray-400">{{ chk.detail }}</p>
                      </div>
                      <span
                        class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase flex-shrink-0"
                        :class="
                          chk.status === 'match'
                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-200'
                            : chk.status === 'partial'
                              ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/60 dark:text-amber-200'
                              : chk.status === 'mismatch'
                                ? 'bg-red-100 text-red-800 dark:bg-red-900/60 dark:text-red-200'
                                : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300'
                        "
                      >
                        {{ chk.status }}
                      </span>
                    </div>
                  </div>

                  <details class="rounded-lg border border-gray-200/80 dark:border-gray-700 bg-white/60 dark:bg-gray-900/40">
                    <summary class="px-2.5 py-1.5 text-[11px] font-semibold text-gray-700 dark:text-gray-300 cursor-pointer select-none">
                      View Raw OCR Text ({{ idOcrResult.rawText.length }} chars)
                    </summary>
                    <pre class="px-2.5 pb-2 pt-1.5 text-[10px] font-mono text-gray-600 dark:text-gray-300 whitespace-pre-wrap max-h-36 overflow-y-auto border-t border-gray-200/80 dark:border-gray-700">{{ idOcrResult.rawText || '(No text extracted)' }}</pre>
                  </details>
                </div>

                <p v-if="selected.idSha256Hash" class="text-[11px] font-mono text-gray-400 truncate" :title="selected.idSha256Hash">
                  SHA-256: {{ selected.idSha256Hash }}
                </p>
              </div>
            </div>

            <!-- Clerk Decision & Owner-Linking Workspace -->
            <div
              v-if="mode === 'clerk' && isReviewable(selected)"
              class="pt-5 border-t border-gray-200 dark:border-gray-700 space-y-5"
            >
              <!-- Automated Identity Match Analysis Card -->
              <div
                class="p-4 rounded-xl border space-y-3"
                :class="
                  matchEvaluation?.recommendedAction === 'link'
                    ? 'bg-emerald-50/70 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800'
                    : matchEvaluation?.recommendedAction === 'create'
                      ? 'bg-blue-50/70 dark:bg-blue-950/30 border-blue-200 dark:border-blue-800'
                      : 'bg-amber-50/70 dark:bg-amber-950/30 border-amber-200 dark:border-amber-800'
                "
              >
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                  <div class="space-y-0.5">
                    <div class="flex items-center gap-2 flex-wrap">
                      <span class="text-xs font-bold uppercase tracking-wide text-gray-900 dark:text-white">
                        ⚡ Automated Owner Registry Match Analysis
                      </span>
                      <span
                        v-if="matchEvaluation"
                        class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wide"
                        :class="
                          matchEvaluation.recommendedAction === 'link'
                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-200'
                            : matchEvaluation.recommendedAction === 'create'
                              ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/60 dark:text-blue-200'
                              : 'bg-amber-100 text-amber-900 dark:bg-amber-900/60 dark:text-amber-200'
                        "
                      >
                        {{
                          matchEvaluation.recommendedAction === 'link'
                            ? 'Recommended: Link Existing'
                            : matchEvaluation.recommendedAction === 'create'
                              ? 'Recommended: Create New'
                              : 'Manual Review Advised'
                        }}
                      </span>
                    </div>
                    <p class="text-xs text-gray-700 dark:text-gray-300">
                      {{
                        loadingMatches
                          ? 'Scoring existing Taxpayer Registry records by TIN, claimed reference, contact, and name...'
                          : matchEvaluation?.summary || 'No automated match evaluation available.'
                      }}
                    </p>
                  </div>
                  <button
                    v-if="matchEvaluation && (matchEvaluation.recommendedAction === 'link' || matchEvaluation.recommendedAction === 'create')"
                    type="button"
                    :disabled="actionBusy"
                    class="px-3.5 py-2 rounded-lg text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 whitespace-nowrap shadow-sm transition"
                    @click="handleOneClickRecommendedApprove"
                  >
                    {{
                      matchEvaluation.recommendedAction === 'link'
                        ? '⚡ 1-Click Approve & Link Match'
                        : '⚡ 1-Click Approve & Create Profile'
                    }}
                  </button>
                </div>

                <div
                  v-if="matchEvaluation?.candidates?.length"
                  class="space-y-1.5 pt-2 border-t border-gray-200/70 dark:border-gray-700/70"
                >
                  <div
                    v-for="cand in matchEvaluation.candidates"
                    :key="cand.taxpayer.id"
                    class="p-2.5 rounded-lg bg-white/90 dark:bg-gray-900/80 border border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs"
                  >
                    <div class="min-w-0 space-y-0.5">
                      <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="font-bold text-gray-900 dark:text-white">{{ cand.taxpayer.displayName }}</span>
                        <span
                          class="px-1.5 py-0.5 rounded font-mono text-[10px] font-bold"
                          :class="
                            cand.confidence === 'high'
                              ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200'
                              : 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200'
                          "
                        >
                          {{ cand.score }}% match
                        </span>
                        <span
                          v-if="cand.alreadyLinked"
                          class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-200"
                        >
                          Already linked (@{{ cand.linkedUsername }})
                        </span>
                      </div>
                      <p class="text-[11px] text-gray-500 dark:text-gray-400">
                        {{ cand.reasons.join(' · ') }} — TIN: {{ cand.taxpayer.tin || 'None' }} · {{ cand.taxpayer.propertiesCount }} property(ies)
                      </p>
                    </div>
                    <button
                      v-if="!cand.alreadyLinked"
                      type="button"
                      class="px-2.5 py-1 rounded-lg text-xs font-semibold text-primary-800 dark:text-primary-200 border border-primary-300 dark:border-primary-700 hover:bg-primary-50 dark:hover:bg-primary-900/40 whitespace-nowrap"
                      @click="selectMatchedCandidate(cand)"
                    >
                      {{ selectedOwner?.id === cand.taxpayer.id ? '✓ Selected' : 'Select Match' }}
                    </button>
                  </div>
                </div>
              </div>

              <div class="flex items-center justify-between flex-wrap gap-3">
                <h3 class="text-base font-bold text-gray-900 dark:text-white">
                  Assessment Clerk Identity Decision
                </h3>
                <div class="inline-flex rounded-xl bg-gray-100 dark:bg-gray-900 p-1 border border-gray-200 dark:border-gray-700">
                  <button
                    type="button"
                    :class="[
                      'px-3.5 py-1.5 rounded-lg text-xs font-semibold transition',
                      approveMode === 'link'
                        ? 'bg-white dark:bg-gray-700 text-primary-700 dark:text-primary-300 shadow-sm'
                        : 'text-gray-600 dark:text-gray-400',
                    ]"
                    @click="approveMode = 'link'"
                  >
                    Link Existing Owner
                  </button>
                  <button
                    type="button"
                    :class="[
                      'px-3.5 py-1.5 rounded-lg text-xs font-semibold transition',
                      approveMode === 'create'
                        ? 'bg-white dark:bg-gray-700 text-primary-700 dark:text-primary-300 shadow-sm'
                        : 'text-gray-600 dark:text-gray-400',
                    ]"
                    @click="approveMode = 'create'"
                  >
                    Create New Owner Profile
                  </button>
                </div>
              </div>

              <!-- Link Existing Owner Panel -->
              <div v-if="approveMode === 'link'" class="space-y-3">
                <div class="flex gap-2">
                  <input
                    v-model="ownerQuery"
                    type="search"
                    placeholder="Search existing taxpayers by name, corporate name, TIN, or contact..."
                    class="flex-1 px-3.5 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                  />
                </div>

                <div
                  v-if="selectedOwner"
                  class="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-300 dark:border-emerald-800 flex items-center justify-between gap-3"
                >
                  <div class="text-xs sm:text-sm">
                    <p class="font-bold text-emerald-950 dark:text-emerald-100">
                      Selected Owner: {{ selectedOwner.displayName || `${selectedOwner.lastName}, ${selectedOwner.firstName}` }}
                    </p>
                    <p class="text-xs text-emerald-800 dark:text-emerald-300">
                      TIN: {{ selectedOwner.tin || 'None' }} · {{ selectedOwner.contact }} · {{ selectedOwner.address }}
                    </p>
                  </div>
                  <button
                    type="button"
                    class="px-2.5 py-1 text-xs font-semibold text-emerald-800 dark:text-emerald-200 border border-emerald-300 dark:border-emerald-700 rounded-lg"
                    @click="selectedOwner = null"
                  >
                    Change
                  </button>
                </div>

                <div
                  v-else-if="ownerMatches.length > 0"
                  class="max-h-48 overflow-y-auto divide-y divide-gray-200 dark:divide-gray-700 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800"
                >
                  <div
                    v-for="tp in ownerMatches"
                    :key="tp.id"
                    class="p-3 flex items-center justify-between gap-3 hover:bg-gray-50 dark:hover:bg-gray-700/40"
                  >
                    <div class="min-w-0 text-xs sm:text-sm">
                      <p class="font-semibold text-gray-900 dark:text-white truncate">
                        {{ tp.displayName || `${tp.lastName}, ${tp.firstName}` }}
                      </p>
                      <p class="text-xs text-gray-500 dark:text-gray-400 truncate">
                        {{ tp.ownerType || 'Individual' }} · TIN: {{ tp.tin || 'None' }} · {{ tp.contact }} · {{ tp.address }}
                      </p>
                    </div>
                    <button
                      type="button"
                      class="px-3 py-1.5 text-xs font-semibold text-white bg-primary-700 hover:bg-primary-800 rounded-lg whitespace-nowrap"
                      @click="selectedOwner = tp"
                    >
                      Select Owner
                    </button>
                  </div>
                </div>
                <p v-else-if="searchingOwners" class="text-xs text-gray-500">Searching existing owner records...</p>
                <p v-else class="text-xs text-gray-500 dark:text-gray-400">
                  No matching owner selected yet. Search above, or switch to <strong>Create New Owner Profile</strong> if this taxpayer is not yet in the registry.
                </p>
              </div>

              <!-- Create New Owner Profile Panel -->
              <div v-else class="p-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/40 space-y-3">
                <p class="text-xs text-gray-600 dark:text-gray-400">
                  Creates a new verified Taxpayer owner record pre-filled from the registration request (duplicate TINs are automatically blocked).
                </p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                  <FormInput v-model="createForm.tin" label="TIN (Optional)" placeholder="000-000-000-000" />
                  <FormInput v-model="createForm.contact" label="Contact" required />
                  <FormInput v-model="createForm.address" label="Address" required />
                </div>
              </div>

              <!-- Optional Approval Remarks -->
              <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-gray-600 dark:text-gray-400 mb-1">
                  Verification Remarks (Optional for Approval)
                </label>
                <input
                  v-model="approvalRemarks"
                  type="text"
                  placeholder="e.g. Verified against PhilSys ID and matched existing tax declaration owner record."
                  class="w-full px-3.5 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                />
              </div>

              <!-- Action Footer Buttons -->
              <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                <div class="flex flex-wrap gap-2">
                  <button
                    type="button"
                    :disabled="actionBusy"
                    class="px-4 py-2 text-xs sm:text-sm font-semibold text-amber-800 dark:text-amber-200 bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 hover:bg-amber-100 rounded-lg transition"
                    @click="showNeedsInfoDialog = true"
                  >
                    Request Clearer ID / Info
                  </button>
                  <button
                    type="button"
                    :disabled="actionBusy"
                    class="px-4 py-2 text-xs sm:text-sm font-semibold text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-950/40 border border-red-300 dark:border-red-800 hover:bg-red-100 rounded-lg transition"
                    @click="showRejectDialog = true"
                  >
                    Reject Registration
                  </button>
                </div>

                <button
                  type="button"
                  :disabled="actionBusy || (approveMode === 'link' && !selectedOwner)"
                  class="px-5 py-2.5 text-sm font-semibold text-white bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed rounded-lg transition shadow-sm"
                  @click="handleApprove"
                >
                  {{
                    actionBusy
                      ? 'Approving...'
                      : approveMode === 'link'
                        ? 'Approve & Link Selected Owner'
                        : 'Approve & Create New Owner'
                  }}
                </button>
              </div>
            </div>

            <!-- Municipal Assessor Suspend Control -->
            <div
              v-if="mode === 'assessor' && selected.status === 'Approved'"
              class="pt-5 border-t border-gray-200 dark:border-gray-700 flex flex-wrap items-center justify-between gap-3"
            >
              <p class="text-xs text-gray-600 dark:text-gray-400">
                Suspending immediately locks the Taxpayer Portal login, revokes active tokens, and notifies Assessment Clerks.
              </p>
              <button
                type="button"
                :disabled="actionBusy"
                class="px-4 py-2 text-sm font-semibold text-white bg-red-600 hover:bg-red-700 rounded-lg transition"
                @click="showSuspendDialog = true"
              >
                Suspend Linked Account
              </button>
            </div>
          </div>
        </DialogPanel>
      </div>
    </Dialog>

    <!-- Confirm Dialogs -->
    <ConfirmDialog
      :open="showNeedsInfoDialog"
      title="Request Clearer ID / Additional Information"
      message="The taxpayer's account will remain pending so they can view your remarks and upload a replacement Government ID."
      confirm-label="Send Request"
      confirm-variant="warning"
      :loading="actionBusy"
      require-reason
      reason-label="Instructions for Taxpayer"
      reason-placeholder="e.g. Uploaded ID photo is blurry or cropped; please upload a clear front scan."
      @confirm="handleRequestInfo"
      @cancel="showNeedsInfoDialog = false"
    />

    <ConfirmDialog
      :open="showRejectDialog"
      title="Reject Taxpayer Account Registration?"
      message="This will deactivate the pending login, revoke active sessions, and record the rejection reason in the audit log."
      confirm-label="Confirm Rejection"
      confirm-variant="danger"
      :loading="actionBusy"
      require-reason
      reason-label="Rejection Reason"
      reason-placeholder="Specify why this identity verification request is rejected..."
      @confirm="handleReject"
      @cancel="showRejectDialog = false"
    />

    <ConfirmDialog
      :open="showSuspendDialog"
      title="Suspend Linked Taxpayer Account?"
      message="This will immediately lock the taxpayer's portal access, revoke active sessions, and alert the Assessment Clerks."
      confirm-label="Suspend Account"
      confirm-variant="danger"
      :loading="actionBusy"
      require-reason
      reason-label="Reason for Suspension"
      reason-placeholder="e.g. Identity mismatch discovered during audit; owner link requires re-verification."
      @confirm="handleSuspend"
      @cancel="showSuspendDialog = false"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { Dialog, DialogPanel, DialogTitle } from '@headlessui/vue'
import { SparklesIcon, XMarkIcon } from '@heroicons/vue/24/outline'
import StatCard from '@/components/dashboard/StatCard.vue'
import DataTable, { type Action, type Column } from '@/components/tables/DataTable.vue'
import StatusBadge from '@/components/common/StatusBadge.vue'
import InfoField from '@/components/review/InfoField.vue'
import FormInput from '@/components/forms/FormInput.vue'
import ConfirmDialog from '@/components/clerk/ConfirmDialog.vue'
import { runOcrOnSource, type OcrProgressUpdate } from '@/services/ocrEngine'
import { verifyGovernmentIdOcr, type GovernmentIdOcrResult } from '@/utils/ocrParser'
import { useTaxpayerStore, type Taxpayer } from '@/stores/taxpayer'
import type { PaginationMeta } from '@/stores/property'
import {
  approveVerificationApi,
  fetchVerificationIdBlob,
  fetchVerificationMatchesApi,
  fetchVerificationsPaginatedApi,
  fetchVerificationSummaryApi,
  rejectVerificationApi,
  requestVerificationInfoApi,
  suspendVerificationAccountApi,
  type TaxpayerAccountRequest,
  type TaxpayerMatchCandidate,
  type TaxpayerMatchEvaluation,
  type TaxpayerVerificationSummary,
} from '@/services/taxpayerVerificationApi'
import { parseApiError } from '@/services/apiError'
import { useToast } from '@/composables/useToast'

interface Props {
  mode?: 'clerk' | 'assessor'
}

const props = withDefaults(defineProps<Props>(), {
  mode: 'clerk',
})

const taxpayerStore = useTaxpayerStore()
const toast = useToast()

const summary = ref<TaxpayerVerificationSummary>({
  total: 0,
  pending: 0,
  needsInfo: 0,
  approved: 0,
  rejected: 0,
  suspended: 0,
})
const summaryLoading = ref(false)

const items = ref<TaxpayerAccountRequest[]>([])
const pagination = ref<PaginationMeta>({ currentPage: 1, lastPage: 1, perPage: 15, total: 0 })
const loading = ref(false)
const error = ref<string | null>(null)
const currentPage = ref(1)
const perPage = 15
const statusFilter = ref(props.mode === 'clerk' ? 'Pending' : '')
const searchQuery = ref('')

// Selected Review Modal State
const selected = ref<TaxpayerAccountRequest | null>(null)
const idPreviewUrl = ref<string | undefined>()
const idPreviewLoading = ref(false)
const idOcrScanning = ref(false)
const idOcrError = ref('')
const idOcrResult = ref<GovernmentIdOcrResult | null>(null)
const idOcrProgress = ref<OcrProgressUpdate>({
  stage: 'loading_engine',
  progress: 0,
  message: '',
})
let idOcrAbort: AbortController | null = null
const approveMode = ref<'link' | 'create'>('link')
const approvalRemarks = ref('')
const actionBusy = ref(false)

const ownerQuery = ref('')
const ownerMatches = ref<Taxpayer[]>([])
const searchingOwners = ref(false)
const selectedOwner = ref<Taxpayer | null>(null)
const matchEvaluation = ref<TaxpayerMatchEvaluation | null>(null)
const loadingMatches = ref(false)

const createForm = reactive({
  tin: '',
  contact: '',
  address: '',
})

const showNeedsInfoDialog = ref(false)
const showRejectDialog = ref(false)
const showSuspendDialog = ref(false)

const columns: Column[] = [
  { key: 'displayName', label: 'Applicant / Owner' },
  { key: 'username', label: 'Username' },
  { key: 'idDocumentType', label: 'Valid ID Type' },
  { key: 'tinDisplay', label: 'TIN / Reference' },
  { key: 'createdAt', label: 'Registered', type: 'datetime' },
  { key: 'status', label: 'Status', type: 'status' },
]

const rows = computed(() =>
  items.value.map((req) => ({
    ...req,
    tinDisplay: req.tin || req.claimedReference || '—',
  })),
)

const isReviewable = (req: TaxpayerAccountRequest) =>
  req.status === 'Pending' || req.status === 'Needs_Info'

const tableActions = computed<Action[]>(() => {
  if (props.mode === 'clerk') {
    return [
      {
        label: 'Review & Verify',
        primary: true,
        when: (row) => row.status === 'Pending' || row.status === 'Needs_Info',
      },
      {
        label: 'View Details',
        primary: true,
        when: (row) => row.status !== 'Pending' && row.status !== 'Needs_Info',
      },
    ]
  }
  return [
    {
      label: 'Inspect',
      primary: true,
    },
  ]
})

const resetIdOcr = () => {
  idOcrAbort?.abort()
  idOcrAbort = null
  idOcrScanning.value = false
  idOcrError.value = ''
  idOcrResult.value = null
}

const cancelIdOcr = () => {
  idOcrAbort?.abort()
  idOcrAbort = null
  idOcrScanning.value = false
  idOcrError.value = 'OCR scan cancelled.'
}

const runGovernmentIdOcr = async () => {
  if (!selected.value || !idPreviewUrl.value) return
  const targetReq = selected.value
  idOcrAbort?.abort()
  idOcrAbort = new AbortController()
  idOcrScanning.value = true
  idOcrError.value = ''
  idOcrResult.value = null
  idOcrProgress.value = {
    stage: 'loading_engine',
    progress: 5,
    message: 'Starting Government ID OCR...',
  }

  try {
    const raw = await runOcrOnSource(idPreviewUrl.value, {
      mimeType: targetReq.idMimeType,
      fileName: targetReq.idFileName,
      maxPdfPages: 2,
      signal: idOcrAbort.signal,
      onProgress: (update) => {
        idOcrProgress.value = update
      },
    })

    if (selected.value?.id !== targetReq.id) return

    idOcrResult.value = verifyGovernmentIdOcr(
      raw.text,
      {
        ownerType: targetReq.ownerType,
        displayName: targetReq.displayName,
        firstName: targetReq.firstName,
        lastName: targetReq.lastName,
        middleName: targetReq.middleName,
        corporateName: targetReq.corporateName,
        tin: targetReq.tin,
        idDocumentType: targetReq.idDocumentType,
        address: targetReq.address,
      },
      raw.confidence,
    )
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') return
    idOcrError.value =
      e instanceof Error ? e.message : 'Unable to run OCR on this Government ID.'
  } finally {
    idOcrScanning.value = false
  }
}

const revokeIdPreview = () => {
  resetIdOcr()
  if (idPreviewUrl.value?.startsWith('blob:')) {
    URL.revokeObjectURL(idPreviewUrl.value)
  }
  idPreviewUrl.value = undefined
}

const loadSummary = async () => {
  summaryLoading.value = true
  try {
    summary.value = await fetchVerificationSummaryApi()
  } catch {
    // non-fatal
  } finally {
    summaryLoading.value = false
  }
}

const loadList = async (page = 1) => {
  currentPage.value = page
  loading.value = true
  error.value = null
  try {
    const res = await fetchVerificationsPaginatedApi({
      page,
      per_page: perPage,
      status: statusFilter.value,
      search: searchQuery.value,
    })
    items.value = res.data
    pagination.value = res.meta
  } catch (e) {
    error.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
}

const selectStatus = (status: string) => {
  statusFilter.value = statusFilter.value === status ? '' : status
  void loadList(1)
}

const onSearch = (q: string) => {
  searchQuery.value = q
  void loadList(1)
}

let ownerTimer: ReturnType<typeof setTimeout> | null = null
const runOwnerSearch = async (q: string) => {
  if (q.trim().length < 2) {
    ownerMatches.value = []
    return
  }
  searchingOwners.value = true
  try {
    ownerMatches.value = await taxpayerStore.search(q)
  } catch {
    ownerMatches.value = []
  } finally {
    searchingOwners.value = false
  }
}

watch(ownerQuery, (q) => {
  if (ownerTimer) clearTimeout(ownerTimer)
  ownerTimer = setTimeout(() => void runOwnerSearch(q), 300)
})

const selectMatchedCandidate = (cand: TaxpayerMatchCandidate) => {
  approveMode.value = 'link'
  selectedOwner.value = {
    id: cand.taxpayer.id,
    ownerType: cand.taxpayer.ownerType,
    corporateName: cand.taxpayer.corporateName ?? undefined,
    lastName: cand.taxpayer.lastName,
    firstName: cand.taxpayer.firstName,
    middleName: cand.taxpayer.middleName ?? undefined,
    suffix: cand.taxpayer.suffix ?? undefined,
    displayName: cand.taxpayer.displayName,
    tin: cand.taxpayer.tin ?? undefined,
    contact: cand.taxpayer.contact,
    email: cand.taxpayer.email ?? undefined,
    address: cand.taxpayer.address,
  } as Taxpayer
}

const handleOneClickRecommendedApprove = async () => {
  if (!selected.value || !matchEvaluation.value) return
  if (matchEvaluation.value.recommendedAction === 'link') {
    const rec = matchEvaluation.value.candidates.find(
      (c) => c.taxpayer.id === matchEvaluation.value?.recommendedTaxpayerId && !c.alreadyLinked,
    )
    if (!rec) return
    selectMatchedCandidate(rec)
    await handleApprove()
  } else if (matchEvaluation.value.recommendedAction === 'create') {
    approveMode.value = 'create'
    await handleApprove()
  }
}

const openReviewModal = async (req: TaxpayerAccountRequest) => {
  selected.value = req
  approveMode.value = 'link'
  approvalRemarks.value = ''
  selectedOwner.value = null
  ownerMatches.value = []
  matchEvaluation.value = null
  createForm.tin = req.tin || ''
  createForm.contact = req.contact || ''
  createForm.address = req.address || ''

  // Run automated owner registry match scoring immediately for reviewable requests
  if (props.mode === 'clerk' && isReviewable(req)) {
    loadingMatches.value = true
    void fetchVerificationMatchesApi(req.id)
      .then((res) => {
        if (selected.value?.id !== req.id) return
        matchEvaluation.value = res
        if (res.recommendedAction === 'link' && res.recommendedTaxpayerId) {
          const top = res.candidates.find(
            (c) => c.taxpayer.id === res.recommendedTaxpayerId && !c.alreadyLinked,
          )
          if (top) selectMatchedCandidate(top)
        } else if (res.recommendedAction === 'create') {
          approveMode.value = 'create'
        }
      })
      .catch(() => {
        matchEvaluation.value = null
      })
      .finally(() => {
        loadingMatches.value = false
      })
  }

  // Seed owner search using TIN or last/corporate name so Clerk sees potential matches immediately
  const seed = req.tin || req.lastName || req.corporateName || ''
  ownerQuery.value = seed
  if (props.mode === 'clerk' && isReviewable(req) && seed.length >= 2) {
    void runOwnerSearch(seed)
  }

  revokeIdPreview()
  if (req.idDownloadUrl) {
    idPreviewLoading.value = true
    try {
      idPreviewUrl.value = await fetchVerificationIdBlob(req.idDownloadUrl)
    } catch {
      idPreviewUrl.value = undefined
    } finally {
      idPreviewLoading.value = false
    }
  }
}

const closeReviewModal = () => {
  if (actionBusy.value) return
  selected.value = null
  revokeIdPreview()
}

const onTableAction = (_action: Action, row: Record<string, unknown>) => {
  void openReviewModal(row as unknown as TaxpayerAccountRequest)
}

const refreshAll = async () => {
  await Promise.all([loadSummary(), loadList(currentPage.value)])
}

const handleApprove = async () => {
  if (!selected.value) return
  actionBusy.value = true
  try {
    if (approveMode.value === 'link') {
      if (!selectedOwner.value) return
      await approveVerificationApi(selected.value.id, {
        mode: 'link',
        taxpayerId: selectedOwner.value.id,
        remarks: approvalRemarks.value.trim() || undefined,
      })
      toast.success(`Approved @${selected.value.username} and linked to ${selectedOwner.value.displayName || selectedOwner.value.lastName}.`)
    } else {
      await approveVerificationApi(selected.value.id, {
        mode: 'create',
        tin: createForm.tin.trim() || null,
        contact: createForm.contact.trim(),
        address: createForm.address.trim(),
        remarks: approvalRemarks.value.trim() || undefined,
      })
      toast.success(`Approved @${selected.value.username} and created verified owner record.`)
    }
    selected.value = null
    revokeIdPreview()
    await refreshAll()
  } catch (e) {
    toast.error(parseApiError(e).message, 'Approval Failed')
  } finally {
    actionBusy.value = false
  }
}

const handleRequestInfo = async (remarks: string) => {
  if (!selected.value) return
  actionBusy.value = true
  try {
    await requestVerificationInfoApi(selected.value.id, remarks)
    showNeedsInfoDialog.value = false
    selected.value = null
    revokeIdPreview()
    toast.warning('Requested replacement ID / additional info from taxpayer.')
    await refreshAll()
  } catch (e) {
    toast.error(parseApiError(e).message, 'Action Failed')
  } finally {
    actionBusy.value = false
  }
}

const handleReject = async (remarks: string) => {
  if (!selected.value) return
  actionBusy.value = true
  try {
    await rejectVerificationApi(selected.value.id, remarks)
    showRejectDialog.value = false
    selected.value = null
    revokeIdPreview()
    toast.info('Taxpayer account registration rejected.')
    await refreshAll()
  } catch (e) {
    toast.error(parseApiError(e).message, 'Rejection Failed')
  } finally {
    actionBusy.value = false
  }
}

const handleSuspend = async (reason: string) => {
  if (!selected.value) return
  actionBusy.value = true
  try {
    await suspendVerificationAccountApi(selected.value.id, reason)
    showSuspendDialog.value = false
    selected.value = null
    revokeIdPreview()
    toast.warning('Linked taxpayer account has been suspended.')
    await refreshAll()
  } catch (e) {
    toast.error(parseApiError(e).message, 'Suspension Failed')
  } finally {
    actionBusy.value = false
  }
}

const formatDateTime = (iso?: string | null) => {
  if (!iso) return '—'
  const d = new Date(iso)
  return isNaN(d.getTime()) ? iso : d.toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' })
}

onMounted(() => {
  void refreshAll()
})

onBeforeUnmount(() => {
  revokeIdPreview()
})
</script>
