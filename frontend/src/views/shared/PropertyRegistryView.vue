<template>
  <div class="p-4 sm:p-6 space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
      <div>
        <h2 class="text-xl sm:text-2xl font-bold text-gray-900 dark:text-white">
          Official Property Master Registry
        </h2>
        <p class="text-sm text-gray-600 dark:text-gray-400 mt-0.5">
          Established real property records created upon Municipal Assessor approval. Separate from in-progress registration applications.
        </p>
      </div>
      <div class="text-xs text-gray-500 dark:text-gray-400 font-medium">
        {{ meta.total }} official property record{{ meta.total === 1 ? '' : 's' }}
      </div>
    </div>

    <!-- Filters -->
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 grid grid-cols-1 md:grid-cols-6 gap-3">
      <input
        v-model="filters.search"
        type="search"
        placeholder="Search PIN, ARP, owner, title, survey, lot, intake ref…"
        class="md:col-span-2 px-3.5 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-600"
        @input="debouncedLoad"
      />
      <select
        v-model="filters.barangay"
        aria-label="Filter by barangay"
        class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
        @change="load(1)"
      >
        <option value="">All Barangays</option>
        <option v-for="b in magaraoBarangays" :key="b" :value="b">{{ b }}</option>
      </select>
      <select
        v-model="filters.classification"
        aria-label="Filter by classification"
        class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
        @change="load(1)"
      >
        <option value="">All Classifications</option>
        <option v-for="pt in PROPERTY_TYPES" :key="pt" :value="pt">{{ pt }}</option>
      </select>
      <select
        v-model="filters.recordStatus"
        aria-label="Filter by record status"
        class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
        @change="load(1)"
      >
        <option value="">All Record Statuses</option>
        <option value="Active">Active</option>
        <option value="On_Hold">On Hold</option>
        <option value="Superseded">Superseded</option>
        <option value="Retired">Retired</option>
      </select>
      <select
        v-model="filters.taxabilityStatus"
        aria-label="Filter by taxability"
        class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100"
        @change="load(1)"
      >
        <option value="">All Taxability</option>
        <option value="Taxable">Taxable</option>
        <option value="Exempt">Exempt</option>
      </select>
    </div>

    <div
      v-if="error"
      role="alert"
      class="p-4 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 text-sm text-red-800 dark:text-red-200"
    >
      {{ error }}
    </div>

    <!-- Registry Table -->
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
      <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
          <thead class="bg-gray-50 dark:bg-gray-700/50 text-left text-xs uppercase tracking-wide text-gray-600 dark:text-gray-300 border-b border-gray-200 dark:border-gray-700">
            <tr>
              <th class="px-4 py-3">PIN / Origin Ref</th>
              <th class="px-4 py-3">Declared Owner</th>
              <th class="px-4 py-3">Kind &amp; Classification</th>
              <th class="px-4 py-3">Barangay</th>
              <th class="px-4 py-3 text-right">Area</th>
              <th class="px-4 py-3">Record Status</th>
              <th class="px-4 py-3">Taxability</th>
              <th class="px-4 py-3">Assessment / TD</th>
              <th class="px-4 py-3 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
            <tr v-if="loading">
              <td colspan="9" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">
                Loading official property records…
              </td>
            </tr>
            <tr v-else-if="records.length === 0">
              <td colspan="9" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">
                No official property records match your filters.
              </td>
            </tr>
            <tr
              v-for="(item, index) in records"
              :key="item.id"
              class="hover:bg-gray-50 dark:hover:bg-gray-700/40 transition cursor-pointer"
              @click="selected = item"
            >
              <td class="px-4 py-3">
                <p class="font-mono font-bold text-gray-900 dark:text-white">{{ item.pin }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                  {{ item.originIntakeRef || 'Legacy Record' }}
                  <span v-if="item.arpNumber"> · ARP {{ item.arpNumber }}</span>
                </p>
              </td>
              <td class="px-4 py-3">
                <p class="font-semibold text-gray-900 dark:text-white">{{ item.declaredOwnerName }}</p>
                <p v-if="item.titleNumber" class="text-xs text-gray-500 dark:text-gray-400">
                  {{ item.titleType || 'Title' }}: {{ item.titleNumber }}
                </p>
              </td>
              <td class="px-4 py-3">
                <p class="font-medium text-gray-800 dark:text-gray-200">{{ item.declaredClassification }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ item.propertyKind }}</p>
              </td>
              <td class="px-4 py-3 text-gray-700 dark:text-gray-300">{{ item.barangay }}</td>
              <td class="px-4 py-3 text-right font-mono text-gray-800 dark:text-gray-200">
                {{
                  Number(item.totalArea).toLocaleString('en-PH', {
                    maximumFractionDigits: item.areaUnit === 'hectares' ? 4 : 2,
                  })
                }} {{ item.areaUnit }}
              </td>
              <td class="px-4 py-3">
                <StatusBadge :status="item.recordStatus" />
              </td>
              <td class="px-4 py-3">
                <div class="flex flex-col items-start gap-1">
                  <StatusBadge :status="item.taxabilityStatus" />
                  <span
                    v-if="item.exemptionClaimStatus && item.exemptionClaimStatus !== 'None'"
                    class="text-[10px] font-semibold text-amber-800 dark:text-amber-300"
                  >
                    Claim: {{ item.exemptionClaimStatus.replace(/_/g, ' ') }}
                  </span>
                </div>
              </td>
              <td class="px-4 py-3 text-xs">
                <template v-if="item.latestAssessment">
                  <p class="font-semibold text-gray-900 dark:text-white">
                    {{ item.latestAssessment.tdNumber || item.latestAssessment.status }}
                  </p>
                  <p class="text-gray-500 dark:text-gray-400">
                    AV: {{ peso(item.latestAssessment.totalAssessedValue) }}
                  </p>
                </template>
                <span v-else class="text-gray-400">Pending Appraisal</span>
              </td>
              <td class="px-4 py-3 text-right whitespace-nowrap" @click.stop>
                <Menu as="div" class="relative inline-block text-left">
                  <MenuButton
                    aria-label="Property actions"
                    class="p-1.5 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-lg transition inline-flex"
                  >
                    <EllipsisVerticalIcon class="w-5 h-5" />
                  </MenuButton>
                  <transition
                    enter-active-class="transition duration-100 ease-out"
                    enter-from-class="transform scale-95 opacity-0"
                    enter-to-class="transform scale-100 opacity-100"
                    leave-active-class="transition duration-75 ease-in"
                    leave-from-class="transform scale-100 opacity-100"
                    leave-to-class="transform scale-95 opacity-0"
                  >
                    <MenuItems
                      :class="[
                        'absolute right-0 z-30 w-52 rounded-xl bg-white dark:bg-gray-800 shadow-xl ring-1 ring-black/10 dark:ring-white/10 focus:outline-none py-1',
                        index >= records.length - 2 && records.length > 2
                          ? 'bottom-full mb-1.5 origin-bottom-right'
                          : 'top-full mt-1.5 origin-top-right',
                      ]"
                    >
                      <MenuItem v-slot="{ active }">
                        <button
                          type="button"
                          :class="[
                            active ? 'bg-gray-100 dark:bg-gray-700' : '',
                            'block w-full px-4 py-2 text-left text-sm font-medium text-gray-700 dark:text-gray-200 transition',
                          ]"
                          @click="selected = item"
                        >
                          Inspect Record
                        </button>
                      </MenuItem>
                      <MenuItem
                        v-if="item.originApplicationId && originApplicationRouteFor(item)"
                        v-slot="{ active }"
                      >
                        <button
                          type="button"
                          :class="[
                            active ? 'bg-gray-100 dark:bg-gray-700' : '',
                            'block w-full px-4 py-2 text-left text-sm font-medium text-gray-700 dark:text-gray-200 transition',
                          ]"
                          @click="router.push(originApplicationRouteFor(item))"
                        >
                          View Origin Filing
                        </button>
                      </MenuItem>
                      <MenuItem
                        v-if="item.originApplicationId && assessmentRouteBase"
                        v-slot="{ active }"
                      >
                        <button
                          type="button"
                          :class="[
                            active ? 'bg-gray-100 dark:bg-gray-700' : '',
                            'block w-full px-4 py-2 text-left text-sm font-medium text-emerald-700 dark:text-emerald-400 transition',
                          ]"
                          @click="router.push({ path: assessmentRouteBase, query: { applicationId: item.originApplicationId } })"
                        >
                          Open Appraisal &amp; Assessment
                        </button>
                      </MenuItem>
                    </MenuItems>
                  </transition>
                </Menu>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="flex items-center justify-between px-4 py-3 border-t border-gray-200 dark:border-gray-700 text-xs sm:text-sm text-gray-600 dark:text-gray-400">
        <span>Showing page {{ meta.currentPage }} of {{ meta.lastPage }} ({{ meta.total }} total)</span>
        <div class="flex items-center gap-2">
          <button
            type="button"
            class="px-3 py-1 border border-gray-300 dark:border-gray-600 rounded-lg disabled:opacity-40"
            :disabled="meta.currentPage <= 1"
            @click="load(meta.currentPage - 1)"
          >
            Prev
          </button>
          <button
            type="button"
            class="px-3 py-1 border border-gray-300 dark:border-gray-600 rounded-lg disabled:opacity-40"
            :disabled="meta.currentPage >= meta.lastPage"
            @click="load(meta.currentPage + 1)"
          >
            Next
          </button>
        </div>
      </div>
    </div>

    <!-- Master Record Inspection Drawer -->
    <div
      v-if="selected"
      class="fixed inset-0 z-50 flex justify-end bg-black/40 backdrop-blur-sm"
      @click.self="selected = null"
    >
      <aside class="w-full max-w-2xl h-full bg-white dark:bg-gray-800 shadow-2xl overflow-y-auto p-6 space-y-6">
        <div class="flex items-start justify-between gap-4 border-b border-gray-200 dark:border-gray-700 pb-4">
          <div>
            <p class="text-xs uppercase tracking-wider text-gray-500 dark:text-gray-400">
              Official Property Master Record
            </p>
            <h3 class="text-xl font-bold font-mono text-gray-900 dark:text-white mt-0.5">
              {{ selected.pin }}
            </h3>
            <div class="flex items-center gap-2 mt-2 flex-wrap">
              <StatusBadge :status="selected.recordStatus" />
              <StatusBadge :status="selected.taxabilityStatus" />
              <span
                v-if="selected.exemptionClaimStatus && selected.exemptionClaimStatus !== 'None'"
                class="px-2 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-900 dark:bg-amber-900/50 dark:text-amber-200"
              >
                Exemption Claim: {{ selected.exemptionClaimStatus.replace(/_/g, ' ') }}
              </span>
            </div>
          </div>
          <button
            type="button"
            class="p-2 text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 rounded-lg"
            @click="selected = null"
          >
            ✕
          </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
          <InfoField label="Declared Owner" :value="selected.declaredOwnerName" />
          <InfoField label="ARP / Previous TD" :value="selected.arpNumber" />
          <InfoField label="Property Kind" :value="selected.propertyKind" />
          <InfoField label="Declared Classification" :value="selected.declaredClassification" />
          <InfoField label="Declared Actual Use" :value="selected.declaredActualUse" />
          <InfoField label="Total Area" :value="formatAreaDisplay(selected.totalArea, selected.areaUnit)" />
          <InfoField label="Ownership / Title" :value="[selected.titleType, selected.titleNumber].filter(Boolean).join(' — ')" />
          <InfoField label="Survey / Plan No." :value="selected.surveyNumber" />
          <InfoField label="Lot / Block" :value="[selected.cadastralLotNo, selected.blockNo].filter(Boolean).join(' / ')" />
          <InfoField
            label="Location"
            :value="[selected.street, selected.sitioPurok, selected.barangay, selected.municipality, selected.province].filter(Boolean).join(', ')"
            colspan
          />
          <InfoField label="North Boundary" :value="selected.northBoundary" />
          <InfoField label="South Boundary" :value="selected.southBoundary" />
          <InfoField label="East Boundary" :value="selected.eastBoundary" />
          <InfoField label="West Boundary" :value="selected.westBoundary" />
          <InfoField label="Origin Application Ref" :value="selected.originIntakeRef" />
          <InfoField label="Approved By" :value="selected.approvedByName" />
        </div>

        <div class="pt-4 border-t border-gray-200 dark:border-gray-700 flex flex-wrap gap-3">
          <router-link
            v-if="selected.originApplicationId && originApplicationRoute"
            :to="originApplicationRoute"
            class="px-4 py-2 text-xs font-semibold text-primary-700 dark:text-primary-300 border border-primary-300 dark:border-primary-700 rounded-lg hover:bg-primary-50 dark:hover:bg-primary-900/30"
          >
            View Origin Registration Filing
          </router-link>
          <router-link
            v-if="selected.originApplicationId && assessmentRouteBase"
            :to="{ path: assessmentRouteBase, query: { applicationId: selected.originApplicationId } }"
            class="px-4 py-2 text-xs font-semibold text-white bg-emerald-700 hover:bg-emerald-800 rounded-lg"
          >
            Open Appraisal &amp; Assessment →
          </router-link>
        </div>
      </aside>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Menu, MenuButton, MenuItem, MenuItems } from '@headlessui/vue'
import { EllipsisVerticalIcon } from '@heroicons/vue/24/outline'
import { useAuthStore } from '@/stores/auth'
import { fetchPropertiesPaginated, type PropertyMasterRecord } from '@/services/propertiesApi'
import { parseApiError } from '@/services/apiError'
import { magaraoBarangays } from '@/constants/assessment'
import { formatAreaDisplay, PROPERTY_TYPES } from '@/constants/documents'
import StatusBadge from '@/components/common/StatusBadge.vue'
import InfoField from '@/components/review/InfoField.vue'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const VALID_RECORD_STATUSES = new Set(['Active', 'On_Hold', 'Superseded', 'Retired'])
const queryRecordStatus = () => {
  const raw = typeof route.query.record_status === 'string' ? route.query.record_status : ''
  return VALID_RECORD_STATUSES.has(raw) ? raw : ''
}

const records = ref<PropertyMasterRecord[]>([])
const selected = ref<PropertyMasterRecord | null>(null)
const loading = ref(true)
const error = ref('')
const meta = reactive({ currentPage: 1, lastPage: 1, perPage: 15, total: 0 })
const filters = reactive({
  search: '',
  barangay: '',
  classification: '',
  recordStatus: queryRecordStatus(),
  taxabilityStatus: '',
})

watch(
  () => route.query.record_status,
  () => {
    const next = queryRecordStatus()
    if (filters.recordStatus !== next) {
      filters.recordStatus = next
      void load(1)
    }
  },
)

const assessmentRouteBase = computed(() => {
  const role = authStore.currentUser?.role
  if (role === 'Assessment Clerk') return '/clerk/assessments'
  if (role === 'Municipal Assessor') return '/assessor/assessments'
  return ''
})

const originApplicationRouteFor = (item: PropertyMasterRecord | null) => {
  if (!item?.originApplicationId) return ''
  const role = authStore.currentUser?.role
  if (role === 'Assessment Clerk') return `/clerk/properties/${item.originApplicationId}`
  if (role === 'Municipal Assessor') return `/assessor/review/${item.originApplicationId}`
  return ''
}

const originApplicationRoute = computed(() => originApplicationRouteFor(selected.value))

const peso = (val: number | string) =>
  new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', maximumFractionDigits: 2 }).format(
    Number(val ?? 0),
  )

const load = async (page = 1) => {
  loading.value = true
  error.value = ''
  try {
    const res = await fetchPropertiesPaginated({
      page,
      per_page: meta.perPage,
      search: filters.search,
      barangay: filters.barangay,
      classification: filters.classification,
      record_status: filters.recordStatus,
      taxability_status: filters.taxabilityStatus,
    })
    records.value = res.data
    Object.assign(meta, res.meta)
  } catch (e) {
    error.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
}

let timer: ReturnType<typeof setTimeout> | undefined
const debouncedLoad = () => {
  clearTimeout(timer)
  timer = setTimeout(() => void load(1), 300)
}

onMounted(() => void load(1))
</script>
