<template>
  <div
    class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700"
  >
    <!-- Toolbar -->
    <div class="p-4 sm:p-6 border-b border-gray-200 dark:border-gray-700 space-y-4">
      <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
          <h3 class="text-lg font-bold text-gray-900 dark:text-white">{{ title }}</h3>
          <p v-if="subtitle" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ subtitle }}</p>
        </div>
        <div class="flex items-center gap-2.5 flex-wrap">
          <slot name="toolbar-actions" />
          <button
            v-if="showExport"
            type="button"
            class="flex items-center gap-2 px-3.5 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 bg-gray-100 dark:bg-gray-700 hover:bg-gray-200 dark:hover:bg-gray-600 rounded-lg transition"
            @click="exportCsv"
          >
            <ArrowDownTrayIcon class="w-4 h-4" />
            <span class="hidden sm:inline">Export CSV</span>
          </button>
        </div>
      </div>

      <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 flex-wrap">
        <div class="flex-1 min-w-[200px] relative">
          <input
            v-model="searchQuery"
            type="search"
            :placeholder="searchPlaceholder"
            aria-label="Search table records"
            class="w-full pl-3.5 pr-10 py-2 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 placeholder:text-gray-400 dark:placeholder:text-gray-500 focus:outline-none focus:ring-2 focus:ring-primary-600 focus:border-transparent"
          />
          <MagnifyingGlassIcon
            class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400"
            aria-hidden="true"
          />
        </div>

        <slot name="filters" />

        <select
          v-if="statusFilterKey && !serverSide"
          v-model="statusFilter"
          aria-label="Filter by status"
          class="px-3.5 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 focus:outline-none focus:ring-2 focus:ring-primary-600"
        >
          <option value="">All Statuses</option>
          <option v-for="opt in statusOptions" :key="opt" :value="opt">
            {{ formatStatus(opt) }}
          </option>
        </select>
      </div>
    </div>

    <!-- Error banner -->
    <div
      v-if="error"
      role="alert"
      class="mx-4 sm:mx-6 mt-4 p-4 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 flex items-center justify-between gap-3 text-sm text-red-800 dark:text-red-200"
    >
      <span>{{ error }}</span>
      <button
        type="button"
        class="px-3 py-1 text-xs font-semibold rounded-lg bg-red-600 hover:bg-red-700 text-white flex-shrink-0"
        @click="$emit('retry')"
      >
        Retry
      </button>
    </div>

    <!-- Loading skeleton -->
    <div v-if="loading" class="p-6 space-y-3" aria-busy="true">
      <div
        v-for="n in 5"
        :key="n"
        class="h-11 bg-gray-100 dark:bg-gray-700/60 rounded-lg animate-pulse"
      />
    </div>

    <template v-else>
      <!-- MOBILE: Card list -->
      <div class="md:hidden divide-y divide-gray-200 dark:divide-gray-700">
        <div v-if="displayRows.length === 0" class="p-10 text-center">
          <DocumentTextIcon class="w-10 h-10 text-gray-300 dark:text-gray-600 mx-auto mb-3" />
          <p class="text-gray-700 dark:text-gray-300 font-semibold">{{ emptyTitle }}</p>
          <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            {{ searchQuery || statusFilter ? 'Try adjusting your search or filters.' : emptyDescription }}
          </p>
        </div>

        <div
          v-for="(row, index) in displayRows"
          :key="rowKey(row, index)"
          class="p-4 space-y-2"
        >
          <div
            v-for="column in columns"
            :key="column.key"
            class="flex justify-between items-start gap-3 text-sm"
          >
            <span class="font-medium text-gray-500 dark:text-gray-400 flex-shrink-0">
              {{ column.label }}
            </span>
            <StatusBadge
              v-if="column.type === 'status'"
              :status="String(row[column.key] ?? '')"
            />
            <span v-else-if="column.type === 'datetime'" class="text-gray-800 dark:text-gray-200 text-right">
              {{ formatDateTime(String(row[column.key] ?? '')) }}
            </span>
            <span v-else-if="column.type === 'date'" class="text-gray-800 dark:text-gray-200 text-right">
              {{ column.key === 'timestamp' ? formatDateTime(String(row[column.key] ?? '')) : formatDate(String(row[column.key] ?? '')) }}
            </span>
            <span v-else class="text-gray-800 dark:text-gray-200 text-right break-words">
              {{ cellText(row[column.key]) }}
            </span>
          </div>

          <div v-if="hasActions && visibleActions(row).length > 0" class="pt-2 flex flex-wrap justify-end gap-2">
            <button
              v-for="action in visibleActions(row)"
              :key="action.label"
              type="button"
              :class="actionPillClass(action)"
              @click="handleAction(action, row)"
            >
              {{ action.label }}
            </button>
          </div>
        </div>
      </div>

      <!-- DESKTOP: Table -->
      <div class="hidden md:block overflow-x-auto">
        <table class="w-full">
          <thead class="bg-gray-50 dark:bg-gray-700/50 border-b border-gray-200 dark:border-gray-700">
            <tr>
              <th v-for="column in columns" :key="column.key" class="px-5 py-3 text-left">
                <button
                  v-if="column.sortable"
                  type="button"
                  class="flex items-center gap-1.5 font-semibold text-xs uppercase tracking-wide text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white"
                  @click="toggleSort(column.key)"
                >
                  {{ column.label }}
                  <ChevronUpIcon
                    v-if="activeSortKey === column.key"
                    :class="['w-3.5 h-3.5 transition-transform', activeSortOrder === 'desc' ? 'rotate-180' : '']"
                  />
                </button>
                <span v-else class="font-semibold text-xs uppercase tracking-wide text-gray-600 dark:text-gray-300">
                  {{ column.label }}
                </span>
              </th>
              <th v-if="hasActions" class="px-5 py-3 text-right">
                <span class="font-semibold text-xs uppercase tracking-wide text-gray-600 dark:text-gray-300">
                  Actions
                </span>
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
            <tr
              v-for="(row, index) in displayRows"
              :key="rowKey(row, index)"
              class="hover:bg-gray-50/80 dark:hover:bg-gray-700/40 transition"
            >
              <td v-for="column in columns" :key="column.key" class="px-5 py-3.5 align-middle">
                <StatusBadge
                  v-if="column.type === 'status'"
                  :status="String(row[column.key] ?? '')"
                />
                <span v-else-if="column.type === 'datetime'" class="text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap">
                  {{ formatDateTime(String(row[column.key] ?? '')) }}
                </span>
                <span v-else-if="column.type === 'date'" class="text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap">
                  {{ column.key === 'timestamp' ? formatDateTime(String(row[column.key] ?? '')) : formatDate(String(row[column.key] ?? '')) }}
                </span>
                <span v-else class="text-sm text-gray-800 dark:text-gray-200">
                  {{ cellText(row[column.key]) }}
                </span>
              </td>
              <td v-if="hasActions" class="px-5 py-3.5 text-right whitespace-nowrap">
                <div class="inline-flex items-center justify-end gap-1.5">
                  <button
                    v-for="action in primaryActions(row)"
                    :key="action.label"
                    type="button"
                    :class="actionPillClass(action)"
                    @click="handleAction(action, row)"
                  >
                    {{ action.label }}
                  </button>

                  <Menu v-if="menuActions(row).length > 0" as="div" class="relative inline-block text-left">
                    <MenuButton
                      aria-label="More row actions"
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
                          'absolute right-0 z-30 w-48 rounded-xl bg-white dark:bg-gray-800 shadow-xl ring-1 ring-black/10 dark:ring-white/10 focus:outline-none py-1',
                          index >= displayRows.length - 2 && displayRows.length > 2
                            ? 'bottom-full mb-1.5 origin-bottom-right'
                            : 'top-full mt-1.5 origin-top-right',
                        ]"
                      >
                        <MenuItem
                          v-for="action in menuActions(row)"
                          :key="action.label"
                          v-slot="{ active }"
                        >
                          <button
                            type="button"
                            :class="[
                              active ? 'bg-gray-100 dark:bg-gray-700' : '',
                              menuActionTextClass(action),
                              'block w-full px-4 py-2 text-left text-sm font-medium transition',
                            ]"
                            @click="handleAction(action, row)"
                          >
                            {{ action.label }}
                          </button>
                        </MenuItem>
                      </MenuItems>
                    </transition>
                  </Menu>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Empty state (desktop) -->
      <div v-if="displayRows.length === 0" class="hidden md:block p-12 text-center">
        <DocumentTextIcon class="w-12 h-12 text-gray-300 dark:text-gray-600 mx-auto mb-3" />
        <p class="text-gray-700 dark:text-gray-200 font-semibold">{{ emptyTitle }}</p>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
          {{ searchQuery || statusFilter ? 'Try adjusting your search or filters.' : emptyDescription }}
        </p>
      </div>

      <!-- Pagination -->
      <div
        v-if="effectiveTotal > 0"
        class="px-4 sm:px-6 py-3.5 border-t border-gray-200 dark:border-gray-700 flex flex-wrap items-center justify-between gap-3"
      >
        <p class="text-sm text-gray-600 dark:text-gray-400">
          Showing <span class="font-semibold text-gray-900 dark:text-white">{{ rangeStart }}</span> to
          <span class="font-semibold text-gray-900 dark:text-white">{{ rangeEnd }}</span> of
          <span class="font-semibold text-gray-900 dark:text-white">{{ effectiveTotal }}</span> results
        </p>
        <div class="flex items-center gap-2">
          <button
            type="button"
            :disabled="activePage <= 1"
            class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-40 disabled:cursor-not-allowed transition text-sm"
            @click="goToPage(activePage - 1)"
          >
            Previous
          </button>
          <span class="text-sm text-gray-600 dark:text-gray-400">
            Page <span class="font-semibold text-gray-900 dark:text-white">{{ activePage }}</span> of
            <span class="font-semibold text-gray-900 dark:text-white">{{ effectiveTotalPages }}</span>
          </span>
          <button
            type="button"
            :disabled="activePage >= effectiveTotalPages"
            class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-40 disabled:cursor-not-allowed transition text-sm"
            @click="goToPage(activePage + 1)"
          >
            Next
          </button>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { Menu, MenuButton, MenuItem, MenuItems } from '@headlessui/vue'
import {
  ArrowDownTrayIcon,
  ChevronUpIcon,
  DocumentTextIcon,
  EllipsisVerticalIcon,
  MagnifyingGlassIcon,
} from '@heroicons/vue/24/outline'
import StatusBadge from '@/components/common/StatusBadge.vue'

export interface Column {
  key: string
  label: string
  type?: 'text' | 'status' | 'date' | 'datetime'
  sortable?: boolean
}

export interface Action {
  label: string
  color?: 'primary' | 'danger' | 'warning'
  primary?: boolean
  when?: (row: Record<string, unknown>) => boolean
}

interface Props {
  title: string
  subtitle?: string
  columns: Column[]
  data: readonly object[]
  actions?: Action[]
  showExport?: boolean
  itemsPerPage?: number
  loading?: boolean
  error?: string | null
  statusFilterKey?: string
  rowIdKey?: string
  searchPlaceholder?: string
  emptyTitle?: string
  emptyDescription?: string
  serverSide?: boolean
  totalItems?: number
  currentPageProp?: number
  lastPageProp?: number
}

const props = withDefaults(defineProps<Props>(), {
  showExport: true,
  itemsPerPage: 10,
  loading: false,
  error: null,
  rowIdKey: 'id',
  searchPlaceholder: 'Search...',
  emptyTitle: 'No records found',
  emptyDescription: 'There are currently no entries to display.',
  serverSide: false,
  totalItems: 0,
  currentPageProp: 1,
  lastPageProp: 1,
})

const emit = defineEmits<{
  action: [action: Action, row: Record<string, unknown>]
  retry: []
  'update:search': [value: string]
  'update:page': [page: number]
  'update:sort': [payload: { key: string; dir: 'asc' | 'desc' }]
}>()

const searchQuery = ref('')
const statusFilter = ref('')
const sortKey = ref('')
const sortOrder = ref<'asc' | 'desc'>('asc')
const localPage = ref(1)

let searchTimer: ReturnType<typeof setTimeout> | null = null
watch(searchQuery, (val) => {
  if (props.serverSide) {
    if (searchTimer) clearTimeout(searchTimer)
    searchTimer = setTimeout(() => {
      emit('update:search', val.trim())
    }, 300)
  } else {
    localPage.value = 1
  }
})

watch(statusFilter, () => {
  localPage.value = 1
})

const normalizedData = computed(() => props.data as readonly Record<string, unknown>[])

const statusOptions = computed(() => {
  if (!props.statusFilterKey) return []
  const set = new Set<string>()
  normalizedData.value.forEach((row) => {
    const val = row[props.statusFilterKey!]
    if (val !== null && val !== undefined && val !== '') set.add(String(val))
  })
  return Array.from(set)
})

const filteredData = computed(() => {
  if (props.serverSide) return normalizedData.value

  let result = [...normalizedData.value]

  if (searchQuery.value.trim()) {
    const q = searchQuery.value.trim().toLowerCase()
    result = result.filter((row) =>
      Object.values(row).some((value) => {
        if (value === null || value === undefined || typeof value === 'object') return false
        return String(value).toLowerCase().includes(q)
      }),
    )
  }

  if (statusFilter.value && props.statusFilterKey) {
    result = result.filter((row) => String(row[props.statusFilterKey!]) === statusFilter.value)
  }

  if (sortKey.value) {
    result.sort((a, b) => {
      const aVal = String(a[sortKey.value] ?? '').toLowerCase()
      const bVal = String(b[sortKey.value] ?? '').toLowerCase()
      if (aVal < bVal) return sortOrder.value === 'asc' ? -1 : 1
      if (aVal > bVal) return sortOrder.value === 'asc' ? 1 : -1
      return 0
    })
  }

  return result
})

const activePage = computed(() => (props.serverSide ? props.currentPageProp : localPage.value))
const activeSortKey = computed(() => sortKey.value)
const activeSortOrder = computed(() => sortOrder.value)

const effectiveTotal = computed(() =>
  props.serverSide ? props.totalItems : filteredData.value.length,
)

const effectiveTotalPages = computed(() =>
  props.serverSide
    ? Math.max(1, props.lastPageProp)
    : Math.max(1, Math.ceil(filteredData.value.length / props.itemsPerPage)),
)

const displayRows = computed(() => {
  if (props.serverSide) return normalizedData.value
  return filteredData.value.slice(
    (localPage.value - 1) * props.itemsPerPage,
    localPage.value * props.itemsPerPage,
  )
})

const rangeStart = computed(() =>
  effectiveTotal.value === 0 ? 0 : (activePage.value - 1) * props.itemsPerPage + 1,
)

const rangeEnd = computed(() =>
  Math.min(activePage.value * props.itemsPerPage, effectiveTotal.value),
)

const hasActions = computed(() => !!props.actions && props.actions.length > 0)

const rowKey = (row: Record<string, unknown>, index: number) =>
  String(row[props.rowIdKey] ?? index)

const visibleActions = (row: Record<string, unknown>) =>
  props.actions?.filter((a) => (a.when ? a.when(row) : true)) ?? []

const primaryActions = (row: Record<string, unknown>) => {
  const all = visibleActions(row)
  const explicit = all.filter((a) => a.primary)
  if (explicit.length > 0) return explicit
  if (all.length === 1) return all
  return []
}

const menuActions = (row: Record<string, unknown>) => {
  const primarySet = new Set(primaryActions(row).map((a) => a.label))
  return visibleActions(row).filter((a) => !primarySet.has(a.label))
}

const toggleSort = (key: string) => {
  if (sortKey.value === key) {
    sortOrder.value = sortOrder.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortKey.value = key
    sortOrder.value = 'asc'
  }
  if (props.serverSide) {
    emit('update:sort', { key: sortKey.value, dir: sortOrder.value })
  } else {
    localPage.value = 1
  }
}

const goToPage = (page: number) => {
  const clamped = Math.max(1, Math.min(effectiveTotalPages.value, page))
  if (props.serverSide) {
    emit('update:page', clamped)
  } else {
    localPage.value = clamped
  }
}

const cellText = (val: unknown) => {
  if (val === null || val === undefined || val === '') return '—'
  return String(val)
}

const formatStatus = (status: string): string => status.replace(/_/g, ' ')

const formatDate = (date: string): string => {
  if (!date) return '—'
  const d = new Date(date)
  if (isNaN(d.getTime())) return date
  return d.toLocaleDateString('en-US', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  })
}

const formatDateTime = (date: string): string => {
  if (!date) return '—'
  const d = new Date(date)
  if (isNaN(d.getTime())) return date
  return d.toLocaleString('en-US', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
  })
}

const actionPillClass = (action: Action) => {
  if (action.color === 'danger') {
    return 'px-2.5 py-1.5 text-xs font-semibold rounded-lg text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-900/30 hover:bg-red-100 dark:hover:bg-red-900/50 transition'
  }
  if (action.color === 'warning') {
    return 'px-2.5 py-1.5 text-xs font-semibold rounded-lg text-amber-800 dark:text-amber-200 bg-amber-50 dark:bg-amber-900/30 hover:bg-amber-100 dark:hover:bg-amber-900/50 transition'
  }
  return 'px-3 py-1.5 text-xs font-semibold rounded-lg text-white bg-primary-700 hover:bg-primary-800 transition'
}

const menuActionTextClass = (action: Action) => {
  if (action.color === 'danger') return 'text-red-600 dark:text-red-400'
  if (action.color === 'warning') return 'text-amber-700 dark:text-amber-300'
  return 'text-gray-700 dark:text-gray-200'
}

const handleAction = (action: Action, row: Record<string, unknown>) => {
  emit('action', action, row)
}

const exportCsv = () => {
  const rowsToExport = props.serverSide ? normalizedData.value : filteredData.value
  const headers = props.columns.map((c) => `"${c.label.replace(/"/g, '""')}"`).join(',')
  const rows = rowsToExport.map((row) =>
    props.columns
      .map((c) => {
        const val = String(row[c.key] ?? '').replace(/"/g, '""')
        return `"${val}"`
      })
      .join(','),
  )
  const csv = [headers, ...rows].join('\n')
  const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `${props.title.replace(/\s+/g, '_').toLowerCase()}.csv`
  link.click()
  URL.revokeObjectURL(url)
}
</script>
