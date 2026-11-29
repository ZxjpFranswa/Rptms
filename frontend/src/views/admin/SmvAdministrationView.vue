<template>
  <div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
    <header>
      <h1 class="text-2xl font-bold text-gray-900">Schedule of Market Values (SMV) Management</h1>
      <p class="mt-1 text-sm text-gray-600">
        Manage official LGU baseline rates, depreciation schedules, and assessment percentages.
      </p>
    </header>

    <div v-if="error" role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
      {{ error }}
    </div>
    <div v-if="notice" role="status" class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">
      {{ notice }}
    </div>

    <nav class="flex flex-wrap gap-2 border-b border-gray-200 pb-3" aria-label="SMV categories">
      <button
        v-for="tab in tabs"
        :key="tab.id"
        type="button"
        class="rounded-lg px-4 py-2 text-sm font-semibold transition"
        :class="activeTab === tab.id ? 'bg-primary-700 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'"
        @click="activeTab = tab.id"
      >
        {{ tab.label }}
      </button>
    </nav>

    <div v-if="loading" class="rounded-xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-500">
      Loading SMV master data…
    </div>

    <template v-else>
      <section v-if="activeTab === 'land'" class="space-y-5">
        <div class="flex gap-2">
          <button type="button" class="subtab" :class="{ 'subtab-active': landTab === 'rates' }" @click="landTab = 'rates'">
            Land Rates
          </button>
          <button type="button" class="subtab" :class="{ 'subtab-active': landTab === 'assessment-levels' }" @click="landTab = 'assessment-levels'">
            Assessment Levels
          </button>
        </div>

        <template v-if="landTab === 'rates'">
          <form class="editor-grid" @submit.prevent="saveLand">
            <h2 class="editor-title">{{ landForm.id ? 'Edit land rate' : 'Add land rate' }}</h2>
            <label class="field-label">Barangay
              <select v-model="landForm.barangay" required class="field">
                <option value="" disabled>Select Barangay...</option>
                <option
                  v-if="landForm.barangay && !magaraoBarangays.includes(landForm.barangay)"
                  :value="landForm.barangay"
                >
                  {{ landForm.barangay }} (existing)
                </option>
                <option v-for="barangay in magaraoBarangays" :key="barangay" :value="barangay">{{ barangay }}</option>
              </select>
            </label>
            <label class="field-label">Classification
              <select v-model="landForm.classification" required class="field">
                <option v-for="option in landClassifications" :key="option">{{ option }}</option>
              </select>
            </label>
            <label class="field-label">Sub-classification
              <select v-model="landForm.sub_classification" required class="field">
                <option value="" disabled>Select sub-classification</option>
                <option
                  v-if="landForm.sub_classification && !landSubClassifications.includes(landForm.sub_classification)"
                  :value="landForm.sub_classification"
                >
                  {{ landForm.sub_classification }} (existing)
                </option>
                <option v-for="option in landSubClassifications" :key="option">{{ option }}</option>
              </select>
            </label>
            <label class="field-label">Unit Value (₱/sq.m)<input v-model.number="landForm.unit_value" type="number" min="0" step="0.01" required class="field" /></label>
            <label class="field-label">Revision Year<input v-model.number="landForm.revision_year" type="number" min="1900" max="2200" required class="field" /></label>
            <div class="form-actions">
              <button type="submit" class="btn-primary" :disabled="busy">{{ landForm.id ? 'Save changes' : 'Add rate' }}</button>
              <button v-if="landForm.id" type="button" class="btn-secondary" @click="resetLand">Cancel</button>
            </div>
          </form>

          <div class="table-wrap">
            <table>
                <thead><tr><th>Barangay</th><th>Classification</th><th>Sub-classification</th><th>Unit Value</th><th>Revision Year</th><th>Actions</th></tr></thead>
              <tbody>
                <tr v-for="rate in master.land" :key="rate.id">
                    <td>{{ rate.barangay }}</td><td>{{ rate.classification }}</td><td>{{ rate.sub_classification }}</td>
                  <td>{{ peso(rate.unit_value) }}/sq.m</td><td>{{ rate.revision_year }}</td>
                  <td class="actions"><button type="button" class="link-button" @click="editLand(rate)">Edit</button><button type="button" class="delete-button" :disabled="busy" @click="remove('land', rate.id)">Delete</button></td>
                </tr>
                <tr v-if="!master.land.length"><td colspan="6" class="empty-row">No land rates entered yet.</td></tr>
              </tbody>
            </table>
          </div>
        </template>

        <template v-else>
          <form class="editor-grid" @submit.prevent="saveAssessmentLevel">
            <h2 class="editor-title">{{ assessmentLevelForm.id ? 'Edit assessment level' : 'Add assessment level' }}</h2>
            <label class="field-label">Item Type
              <input :value="assessmentLevelForm.item_type" readonly class="field bg-gray-50" />
            </label>
            <label class="field-label">Actual Use
              <select v-model="assessmentLevelForm.actual_use" required class="field">
                <option v-if="assessmentLevelForm.item_type === 'Plants/Trees'" value="*">All Actual Uses (*)</option>
                <option v-for="option in actualUseOptions" :key="option">{{ option }}</option>
              </select>
            </label>
            <label class="field-label">Minimum Market Value (₱)<input v-model="assessmentLevelForm.minimum_market_value" type="number" min="0" step="0.01" class="field" placeholder="No minimum" /></label>
            <label class="field-label">Maximum Market Value (₱)<input v-model="assessmentLevelForm.maximum_market_value" type="number" min="0" step="0.01" class="field" placeholder="No maximum" /></label>
            <label class="field-label">Assessment Level (%)<input v-model.number="assessmentLevelForm.assessment_level_pct" type="number" min="0" max="100" step="0.01" required class="field" /></label>
            <div class="form-actions">
              <button type="submit" class="btn-primary" :disabled="busy">{{ assessmentLevelForm.id ? 'Save changes' : 'Add level' }}</button>
              <button v-if="assessmentLevelForm.id" type="button" class="btn-secondary" @click="resetAssessmentLevel">Cancel</button>
            </div>
          </form>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Item Type</th><th>Actual Use</th><th>Market Value Range</th><th>Assessment Level</th><th>Actions</th></tr></thead>
              <tbody>
                <tr v-for="rule in master.assessment_levels" :key="rule.id">
                  <td>{{ rule.item_type }}</td><td>{{ rule.actual_use === '*' ? 'All Actual Uses' : rule.actual_use }}</td>
                  <td>{{ valueRange(rule.minimum_market_value, rule.maximum_market_value) }}</td><td>{{ rule.assessment_level_pct }}%</td>
                  <td class="actions"><button type="button" class="link-button" @click="editAssessmentLevel(rule)">Edit</button><button type="button" class="delete-button" :disabled="busy" @click="remove('assessment-levels', rule.id)">Delete</button></td>
                </tr>
                <tr v-if="!master.assessment_levels.length"><td colspan="5" class="empty-row">No assessment levels entered yet.</td></tr>
              </tbody>
            </table>
          </div>
        </template>
      </section>

      <section v-else-if="activeTab === 'buildings'" class="space-y-5">
        <form v-if="buildingForm.id" class="editor-grid" @submit.prevent="saveBuilding">
          <h2 class="editor-title">Edit building rate</h2>
          <div class="field-label">Structural Type<div class="field bg-gray-50">{{ buildingForm.structural_type }}</div></div>
          <label class="field-label">Unit Value (₱/sq.m)<input v-model.number="buildingForm.unit_value" type="number" min="0" step="0.01" required class="field" /></label>
          <label class="field-label">Annual Depreciation (%)<input v-model.number="buildingForm.annual_depreciation_pct" type="number" min="0" max="100" step="0.01" required class="field" /></label>
          <label class="field-label">Maximum Depreciation Cap (%)<input v-model.number="buildingForm.maximum_depreciation_pct" type="number" min="0" max="100" step="0.01" required class="field" /></label>
          <div class="form-actions">
            <button type="submit" class="btn-primary" :disabled="busy">Save changes</button>
            <button type="button" class="btn-secondary" @click="resetBuilding">Cancel</button>
          </div>
        </form>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Structural Type</th><th>Unit Value</th><th>Annual Depreciation</th><th>Maximum Cap</th><th>Actions</th></tr></thead>
            <tbody>
              <tr v-for="rate in master.buildings" :key="rate.id">
                <td>{{ rate.structural_type }}</td><td>{{ peso(rate.unit_value) }}/sq.m</td><td>{{ rate.annual_depreciation_pct }}%</td><td>{{ rate.maximum_depreciation_pct }}%</td>
                <td class="actions"><button type="button" class="link-button" @click="editBuilding(rate)">Edit</button><button type="button" class="delete-button" :disabled="busy" @click="remove('buildings', rate.id)">Delete</button></td>
              </tr>
              <tr v-if="!master.buildings.length"><td colspan="5" class="empty-row">No building rates entered yet.</td></tr>
            </tbody>
          </table>
        </div>
      </section>

      <section v-else-if="activeTab === 'plants'" class="space-y-5">
        <!-- Fixed Bearing Price Add-on Configuration -->
        <form class="flex flex-wrap items-end justify-between gap-4 rounded-xl border border-emerald-200 bg-emerald-50/50 p-4" @submit.prevent="saveBearingAddon">
          <div class="space-y-1">
            <h2 class="text-sm font-bold text-gray-900">Fixed Bearing Plant Price Add-on</h2>
            <p class="text-xs text-gray-600">
              Added to the age bracket's base price for <strong>Bearing</strong> plants. <strong>Non-bearing</strong> and <strong>N/A</strong> plants add ₱0.00.
            </p>
          </div>
          <div class="flex flex-wrap items-end gap-3">
            <label class="field-label">Bearing Add-on (₱)
              <input v-model.number="bearingAddonInput" type="number" min="0" step="0.01" required class="field w-40 bg-white" />
            </label>
            <button type="submit" class="btn-primary" :disabled="busy">Save Bearing Price</button>
          </div>
        </form>

        <!-- Matrix Completeness Status -->
        <div
          v-if="missingPlantCells.length"
          role="status"
          class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"
        >
          <p class="font-semibold">
            Incomplete matrix: {{ configuredMatrixCount }} of {{ totalMatrixCells }} species/age entries configured ({{ missingPlantCells.length }} missing).
          </p>
          <p class="mt-1 text-xs text-amber-800">
            Missing:
            {{ missingPlantCells.slice(0, 6).map((m) => `${m.species} (${m.bracket})`).join(', ') }}
            <span v-if="missingPlantCells.length > 6">and {{ missingPlantCells.length - 6 }} more.</span>
            Click any <strong>+ Set</strong> cell in the matrix below to add it.
          </p>
        </div>
        <div
          v-else
          class="rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-xs text-gray-600 flex flex-wrap items-center justify-between gap-2"
        >
          <span>
            Complete price matrix: <strong>{{ configuredMatrixCount }} / {{ totalMatrixCells }}</strong> entries across {{ allPlantSpecies.length }} species and {{ plantAgeBrackets.length }} age brackets.
          </span>
          <div class="flex gap-2">
            <button type="button" class="subtab" :class="{ 'subtab-active': plantViewMode === 'matrix' }" @click="plantViewMode = 'matrix'">Matrix View</button>
            <button type="button" class="subtab" :class="{ 'subtab-active': plantViewMode === 'list' }" @click="plantViewMode = 'list'">List View</button>
          </div>
        </div>

        <!-- Add / Edit Plant/Tree Rate Form -->
        <form class="editor-grid" @submit.prevent="savePlant">
          <h2 class="editor-title">{{ plantForm.id ? 'Edit plant/tree rate' : 'Add plant/tree rate' }}</h2>
          <label class="field-label">Species
            <input
              v-model.trim="plantForm.species"
              list="plant-species-options"
              required
              maxlength="150"
              class="field"
              placeholder="Select or type species..."
            />
            <datalist id="plant-species-options">
              <option v-for="species in plantSpeciesOptions" :key="species" :value="species" />
            </datalist>
          </label>
          <label class="field-label">Quantity
            <input v-model.number="plantForm.quantity" type="number" min="1" required class="field" />
          </label>
          <label class="field-label">Age Bracket (years)
            <select v-model="plantForm.age_bracket" required class="field">
              <option value="" disabled>Select age bracket...</option>
              <option v-for="bracket in plantAgeBrackets" :key="bracket.label" :value="bracket.label">
                {{ bracket.label }} years
              </option>
            </select>
          </label>
          <label class="field-label">Base Unit Value (₱)<input v-model.number="plantForm.unit_value" type="number" min="0" step="0.01" required class="field" /></label>
          <label class="field-label">Default Bearing Status
            <select v-model="plantForm.bearing_status" required class="field">
              <option value="" disabled>Select bearing status</option>
              <option v-for="status in plantBearingStatuses" :key="status">{{ status }}</option>
            </select>
          </label>
          <div class="form-actions">
            <button type="submit" class="btn-primary" :disabled="busy">{{ plantForm.id ? 'Save changes' : 'Add plant rate' }}</button>
            <button v-if="plantForm.id" type="button" class="btn-secondary" @click="resetPlant">Cancel</button>
          </div>
        </form>

        <!-- Species Filter -->
        <div class="flex flex-wrap items-center justify-between gap-3">
          <input
            v-model.trim="plantSearch"
            type="search"
            placeholder="Filter species..."
            class="w-full max-w-xs rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-600 focus:outline-none"
          />
          <div v-if="missingPlantCells.length" class="flex gap-2">
            <button type="button" class="subtab" :class="{ 'subtab-active': plantViewMode === 'matrix' }" @click="plantViewMode = 'matrix'">Matrix View</button>
            <button type="button" class="subtab" :class="{ 'subtab-active': plantViewMode === 'list' }" @click="plantViewMode = 'list'">List View</button>
          </div>
        </div>

        <!-- Matrix View -->
        <div v-if="plantViewMode === 'matrix'" class="table-wrap">
          <table>
            <thead>
              <tr>
                <th class="sticky left-0 z-10 bg-gray-50">Species</th>
                <th v-for="bracket in plantAgeBrackets" :key="bracket.label" class="text-right">
                  {{ bracket.label }} yrs
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="species in filteredPlantSpecies" :key="species">
                <td class="sticky left-0 z-10 bg-white font-semibold text-gray-900">{{ species }}</td>
                <td v-for="bracket in plantAgeBrackets" :key="bracket.label" class="text-right">
                  <button
                    v-if="findPlantCell(species, bracket)"
                    type="button"
                    class="w-full rounded px-2 py-1 text-right hover:bg-primary-50 transition"
                    :title="`Click to edit ${species} (${bracket.label} yrs)`"
                    @click="editPlant(findPlantCell(species, bracket)!)"
                  >
                    <span class="block font-semibold text-gray-900">{{ peso(findPlantCell(species, bracket)!.unit_value) }}</span>
                    <span
                      v-if="savedBearingAddon > 0 && findPlantCell(species, bracket)!.bearing_status !== 'N/A'"
                      class="block text-[11px] text-emerald-700"
                    >
                      Bearing: {{ peso(Number(findPlantCell(species, bracket)!.unit_value) + savedBearingAddon) }}
                    </span>
                  </button>
                  <button
                    v-else
                    type="button"
                    class="rounded border border-dashed border-amber-400 bg-amber-50 px-2 py-1 text-xs font-semibold text-amber-800 hover:bg-amber-100"
                    @click="prefillMissingPlant(species, bracket.label)"
                  >
                    + Set
                  </button>
                </td>
              </tr>
              <tr v-if="!filteredPlantSpecies.length"><td :colspan="plantAgeBrackets.length + 1" class="empty-row">No matching species.</td></tr>
            </tbody>
          </table>
        </div>

        <!-- List View -->
        <div v-else class="table-wrap">
          <table>
            <thead><tr><th>Species</th><th>Quantity</th><th>Age Bracket</th><th>Default Bearing</th><th>Base Value</th><th>Bearing Value</th><th>Actions</th></tr></thead>
            <tbody>
              <tr v-for="rate in filteredPlantRates" :key="rate.id">
                <td><strong>{{ rate.species }}</strong></td>
                <td>{{ rate.quantity ?? 1 }}</td>
                <td>{{ formatPlantAgeBracket(rate) }}</td>
                <td>{{ rate.bearing_status }}</td>
                <td>{{ peso(rate.unit_value) }}</td>
                <td>{{ rate.bearing_status === 'N/A' ? 'N/A' : peso(Number(rate.unit_value) + savedBearingAddon) }}</td>
                <td class="actions"><button type="button" class="link-button" @click="editPlant(rate)">Edit</button><button type="button" class="delete-button" :disabled="busy" @click="remove('plants', rate.id)">Delete</button></td>
              </tr>
              <tr v-if="!filteredPlantRates.length"><td colspan="7" class="empty-row">No plant or tree rates entered yet.</td></tr>
            </tbody>
          </table>
        </div>
      </section>

      <section v-else class="space-y-5">
        <form class="editor-grid" @submit.prevent="saveModifier">
          <h2 class="editor-title">{{ modifierForm.id ? 'Edit modifier' : 'Add modifier' }}</h2>
          <label class="field-label">Label
            <input
              v-model.trim="modifierForm.label"
              list="modifier-label-options"
              required
              maxlength="150"
              class="field"
              placeholder="Select or type label..."
            />
            <datalist id="modifier-label-options">
              <option v-for="label in modifierLabelOptions" :key="label" :value="label" />
            </datalist>
          </label>
          <label class="field-label">Group
            <input
              v-model.trim="modifierForm.group_name"
              list="modifier-group-options"
              required
              maxlength="100"
              class="field"
              placeholder="Select or type group..."
            />
            <datalist id="modifier-group-options">
              <option v-for="group in modifierGroupOptions" :key="group" :value="group" />
            </datalist>
          </label>
          <label class="field-label">Minimum (%)<input v-model.number="modifierForm.min_pct" type="number" min="-100" max="100" step="0.01" required class="field" /></label>
          <label class="field-label">Maximum (%)<input v-model.number="modifierForm.max_pct" type="number" min="-100" max="100" step="0.01" required class="field" /></label>
          <label class="field-label">Default Checkbox Rate (%)<input v-model.number="modifierForm.default_pct" type="number" min="-100" max="100" step="0.01" required class="field" /></label>
          <label class="field-label">Display Order<input v-model.number="modifierForm.sort_order" type="number" min="0" step="1" class="field" /></label>
          <label class="field-label flex items-center gap-2 self-end pb-2"><input v-model="modifierForm.is_active" type="checkbox" class="h-4 w-4 rounded" />Available on property assessments</label>
          <div class="form-actions">
            <button type="submit" class="btn-primary" :disabled="busy">{{ modifierForm.id ? 'Save changes' : 'Add modifier' }}</button>
            <button v-if="modifierForm.id" type="button" class="btn-secondary" @click="resetModifier">Cancel</button>
          </div>
        </form>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Modifier</th><th>Group</th><th>Allowed Range</th><th>Default</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
              <tr v-for="modifier in master.modifiers" :key="modifier.id">
                <td><strong>{{ modifier.label }}</strong><span class="block text-xs text-gray-500">{{ modifier.key }}</span></td><td>{{ modifier.group_name }}</td>
                <td>{{ modifier.min_pct }}% to {{ modifier.max_pct }}%</td><td>{{ modifier.default_pct }}%</td><td>{{ modifier.is_active ? 'Active' : 'Inactive' }}</td>
                <td class="actions"><button type="button" class="link-button" @click="editModifier(modifier)">Edit</button><button type="button" class="delete-button" :disabled="busy" @click="remove('modifiers', modifier.id)">Delete</button></td>
              </tr>
              <tr v-if="!master.modifiers.length"><td colspan="6" class="empty-row">No modifier rules entered yet.</td></tr>
            </tbody>
          </table>
        </div>
      </section>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { actualUseOptions, landClassifications, landSubClassifications, magaraoBarangays, plantAgeBrackets, plantBearingStatuses, plantSpeciesOptions, standardModifierGroups } from '@/constants/assessment'
import { parseApiError } from '@/services/apiError'
import {
  deleteSmvRecordApi,
  fetchSmvAdministrationApi,
  saveSmvRecordApi,
  updatePlantBearingAddonApi,
  type SmvAdministrationData,
  type SmvAssessmentLevel,
  type SmvBuildingRate,
  type SmvCollection,
  type SmvLandRate,
  type SmvModifier,
  type SmvPlantRate,
} from '@/services/smvAdministrationApi'

defineOptions({ name: 'SmvAdministrationView' })

const emptyMaster = (): SmvAdministrationData => ({
  land: [],
  buildings: [],
  plants: [],
  plant_bearing_addon: 0,
  assessment_levels: [],
  modifiers: [],
})
const master = ref(emptyMaster())
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const activeTab = ref<'land' | 'buildings' | 'plants' | 'modifiers'>('land')
const landTab = ref<'rates' | 'assessment-levels'>('rates')
const tabs = [
  { id: 'land', label: 'Land' },
  { id: 'buildings', label: 'Buildings' },
  { id: 'plants', label: 'Plants & Trees' },
  { id: 'modifiers', label: 'Modifiers & Adjustments' },
] as const

const landForm = reactive({ id: null as string | null, barangay: '', classification: 'Residential', sub_classification: '', unit_value: 0, revision_year: new Date().getFullYear() })
const buildingForm = reactive({ id: null as string | null, structural_type: '', unit_value: 0, annual_depreciation_pct: 0, maximum_depreciation_pct: 80 })
const plantForm = reactive({ id: null as string | null, species: '', quantity: 1, age_bracket: '0-10', bearing_status: 'Non-bearing', unit_value: 0 })
const bearingAddonInput = ref(0)
const savedBearingAddon = computed(() => Number(master.value.plant_bearing_addon ?? 0))
const plantViewMode = ref<'matrix' | 'list'>('matrix')
const plantSearch = ref('')

const allPlantSpecies = computed(() =>
  [...new Set([...plantSpeciesOptions, ...master.value.plants.map((p) => p.species)])].sort((a, b) => a.localeCompare(b)),
)
const filteredPlantSpecies = computed(() => {
  const q = plantSearch.value.toLowerCase()
  return q ? allPlantSpecies.value.filter((s) => s.toLowerCase().includes(q)) : allPlantSpecies.value
})
const filteredPlantRates = computed(() => {
  const q = plantSearch.value.toLowerCase()
  return q ? master.value.plants.filter((p) => p.species.toLowerCase().includes(q)) : master.value.plants
})
const findPlantCell = (species: string, bracket: (typeof plantAgeBrackets)[number]) =>
  master.value.plants.find(
    (p) =>
      p.species.toLowerCase() === species.toLowerCase() &&
      Number(p.min_age) === bracket.min_age &&
      Number(p.max_age) === bracket.max_age,
  )
const missingPlantCells = computed(() => {
  const missing: Array<{ species: string; bracket: string }> = []
  for (const species of allPlantSpecies.value) {
    for (const bracket of plantAgeBrackets) {
      if (!findPlantCell(species, bracket)) {
        missing.push({ species, bracket: bracket.label })
      }
    }
  }
  return missing
})
const totalMatrixCells = computed(() => allPlantSpecies.value.length * plantAgeBrackets.length)
const configuredMatrixCount = computed(() => totalMatrixCells.value - missingPlantCells.value.length)
const assessmentLevelForm = reactive({ id: null as string | null, item_type: 'Land', actual_use: 'Residential', minimum_market_value: '' as string | number, maximum_market_value: '' as string | number, assessment_level_pct: 20 })
const modifierForm = reactive({ id: null as string | null, label: '', group_name: '', min_pct: 0, max_pct: 100, default_pct: 0, sort_order: 0, is_active: true })
const modifierLabelOptions = computed(() => [...new Set(master.value.modifiers.map((modifier) => modifier.label))])
const modifierGroupOptions = computed(() => [
  ...new Set([
    ...standardModifierGroups,
    ...master.value.modifiers.map((modifier) => modifier.group_name),
  ]),
])

const load = async () => {
  loading.value = true
  error.value = ''
  try {
    master.value = await fetchSmvAdministrationApi()
    bearingAddonInput.value = Number(master.value.plant_bearing_addon ?? 0)
  } catch (e) {
    error.value = parseApiError(e).message
  } finally {
    loading.value = false
  }
}

const save = async (collection: SmvCollection, id: string | null, payload: Record<string, unknown>, reset: () => void) => {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await saveSmvRecordApi(collection, id, payload)
    reset()
    await load()
    notice.value = 'SMV master data saved.'
  } catch (e) {
    error.value = parseApiError(e).message
  } finally {
    busy.value = false
  }
}

const remove = async (collection: SmvCollection, id: string) => {
  if (!window.confirm('Delete this SMV master record? Existing assessments will retain their saved values.')) return
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    await deleteSmvRecordApi(collection, id)
    await load()
    notice.value = 'SMV master data deleted.'
  } catch (e) {
    error.value = parseApiError(e).message
  } finally {
    busy.value = false
  }
}

const resetLand = () => Object.assign(landForm, { id: null, barangay: '', classification: 'Residential', sub_classification: '', unit_value: 0, revision_year: new Date().getFullYear() })
const resetBuilding = () => Object.assign(buildingForm, { id: null, structural_type: '', unit_value: 0, annual_depreciation_pct: 0, maximum_depreciation_pct: 80 })
const resetPlant = () => Object.assign(plantForm, { id: null, species: '', quantity: 1, age_bracket: '0-10', bearing_status: 'Non-bearing', unit_value: 0 })
const prefillMissingPlant = (species: string, bracketLabel: string) => {
  Object.assign(plantForm, {
    id: null,
    species,
    quantity: 1,
    age_bracket: bracketLabel,
    bearing_status: ['Bamboo', 'Gmelina', 'Mahogany', 'Narra'].includes(species) ? 'N/A' : 'Non-bearing',
    unit_value: 0,
  })
}
const saveBearingAddon = async () => {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    const saved = await updatePlantBearingAddonApi(Number(bearingAddonInput.value))
    master.value.plant_bearing_addon = saved
    bearingAddonInput.value = saved
    notice.value = 'Fixed bearing plant price add-on saved.'
  } catch (e) {
    error.value = parseApiError(e).message
  } finally {
    busy.value = false
  }
}
const resetAssessmentLevel = () => Object.assign(assessmentLevelForm, { id: null, item_type: 'Land', actual_use: 'Residential', minimum_market_value: '', maximum_market_value: '', assessment_level_pct: 20 })
const resetModifier = () => Object.assign(modifierForm, { id: null, label: '', group_name: '', min_pct: 0, max_pct: 100, default_pct: 0, sort_order: 0, is_active: true })

const saveLand = () => save('land', landForm.id, { ...landForm, unit_value: Number(landForm.unit_value), revision_year: Number(landForm.revision_year) }, resetLand)
const saveBuilding = () => save('buildings', buildingForm.id, { ...buildingForm }, resetBuilding)
const savePlant = () => {
  const bracket = plantAgeBrackets.find((b) => b.label === plantForm.age_bracket) ?? plantAgeBrackets[0]
  return save('plants', plantForm.id, {
    species: plantForm.species,
    quantity: Number(plantForm.quantity) || 1,
    min_age: bracket.min_age,
    max_age: bracket.max_age,
    bearing_status: plantForm.bearing_status,
    unit_value: Number(plantForm.unit_value),
  }, resetPlant)
}
const saveAssessmentLevel = () => save('assessment-levels', assessmentLevelForm.id, {
  ...assessmentLevelForm,
  minimum_market_value: assessmentLevelForm.minimum_market_value === '' ? null : Number(assessmentLevelForm.minimum_market_value),
  maximum_market_value: assessmentLevelForm.maximum_market_value === '' ? null : Number(assessmentLevelForm.maximum_market_value),
}, resetAssessmentLevel)
const saveModifier = () => save('modifiers', modifierForm.id, { ...modifierForm }, resetModifier)

const editLand = (rate: SmvLandRate) => Object.assign(landForm, { ...rate, unit_value: Number(rate.unit_value) })
const editBuilding = (rate: SmvBuildingRate) => Object.assign(buildingForm, {
  ...rate,
  unit_value: Number(rate.unit_value),
  annual_depreciation_pct: Number(rate.annual_depreciation_pct),
  maximum_depreciation_pct: Number(rate.maximum_depreciation_pct),
})
const editPlant = (rate: SmvPlantRate) => {
  const matchedBracket = plantAgeBrackets.find(
    (b) => b.min_age === rate.min_age && b.max_age === rate.max_age,
  ) ?? plantAgeBrackets.find(
    (b) => rate.min_age >= b.min_age && (b.max_age === 65535 || rate.max_age <= b.max_age),
  )
  Object.assign(plantForm, {
    id: rate.id,
    species: rate.species,
    quantity: Number(rate.quantity ?? 1),
    age_bracket: matchedBracket?.label ?? '10-20',
    bearing_status: rate.bearing_status,
    unit_value: Number(rate.unit_value),
  })
}
const formatPlantAgeBracket = (rate: SmvPlantRate) =>
  rate.max_age >= 65535 ? `${rate.min_age}+ years` : `${rate.min_age}-${rate.max_age} years`
const editAssessmentLevel = (rule: SmvAssessmentLevel) => Object.assign(assessmentLevelForm, {
  ...rule,
  minimum_market_value: rule.minimum_market_value === null ? '' : Number(rule.minimum_market_value),
  maximum_market_value: rule.maximum_market_value === null ? '' : Number(rule.maximum_market_value),
  assessment_level_pct: Number(rule.assessment_level_pct),
})
const editModifier = (modifier: SmvModifier) => Object.assign(modifierForm, {
  id: modifier.id,
  label: modifier.label,
  group_name: modifier.group_name,
  min_pct: Number(modifier.min_pct),
  max_pct: Number(modifier.max_pct),
  default_pct: Number(modifier.default_pct),
  sort_order: modifier.sort_order,
  is_active: modifier.is_active,
})

const peso = (value: string | number) =>
  new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' }).format(Number(value))
const valueRange = (minimum: string | number | null, maximum: string | number | null) => {
  if (minimum === null && maximum === null) return 'All values'
  if (minimum === null) return `Up to ${peso(maximum!)}`
  if (maximum === null) return `${peso(minimum)} and above`
  return `${peso(minimum)} – ${peso(maximum)}`
}

onMounted(load)
</script>

<style scoped>
.subtab {
  @apply rounded-md border border-gray-300 px-3 py-1.5 text-sm font-semibold text-gray-600 hover:bg-gray-50;
}
.subtab-active {
  @apply border-primary-700 bg-primary-50 text-primary-800;
}
.editor-grid {
  @apply grid grid-cols-1 gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-3;
}
.editor-title {
  @apply col-span-full text-base font-bold text-gray-900;
}
.field-label {
  @apply block text-sm font-medium text-gray-700;
}
.field {
  @apply mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-600 focus:outline-none focus:ring-2 focus:ring-primary-100 disabled:bg-gray-100;
}
.form-actions {
  @apply col-span-full flex flex-wrap gap-2;
}
.btn-primary {
  @apply rounded-lg bg-primary-700 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-800 disabled:cursor-not-allowed disabled:opacity-50;
}
.btn-secondary {
  @apply rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50;
}
.table-wrap {
  @apply overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm;
}
table {
  @apply min-w-full divide-y divide-gray-200 text-left text-sm;
}
thead {
  @apply bg-gray-50 text-xs uppercase tracking-wide text-gray-500;
}
th {
  @apply whitespace-nowrap px-4 py-3 font-semibold;
}
td {
  @apply whitespace-nowrap px-4 py-3 text-gray-700;
}
tbody tr {
  @apply border-t border-gray-100;
}
.actions {
  @apply flex items-center gap-3;
}
.link-button {
  @apply font-semibold text-primary-700 hover:text-primary-900;
}
.delete-button {
  @apply font-semibold text-red-600 hover:text-red-800 disabled:opacity-50;
}
.empty-row {
  @apply py-8 text-center text-gray-500;
}
</style>
