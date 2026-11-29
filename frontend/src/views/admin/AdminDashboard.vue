<template>
  <div class="p-4 sm:p-6 space-y-6">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <StatCard title="Total Users" :value="totalUsers" icon="users" color="blue" />
      <StatCard title="Active Accounts" :value="activeAccounts" icon="activity" color="green" />
      <StatCard
        title="Total Registrations"
        :value="totalProperties"
        :subtitle="`${propertyStore.summary.active} active`"
        icon="home"
        color="primary"
        :loading="propertyStore.summaryLoading"
      />
      <StatCard title="Audit Events" :value="auditEvents" icon="log" color="purple" />
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
      <router-link
        to="/admin/users"
        class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-6 hover:shadow-md transition border border-gray-200 dark:border-gray-700"
      >
        <h3 class="text-lg font-bold text-gray-900 dark:text-white">User Management</h3>
        <p class="text-sm text-gray-600 dark:text-gray-400 mt-1.5">
          Manage clerk, assessor, and administrator accounts
        </p>
      </router-link>
      <router-link
        to="/admin/audit-logs"
        class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-6 hover:shadow-md transition border border-gray-200 dark:border-gray-700"
      >
        <h3 class="text-lg font-bold text-gray-900 dark:text-white">Audit Logs</h3>
        <p class="text-sm text-gray-600 dark:text-gray-400 mt-1.5">
          View system transaction history, entity references, and filters
        </p>
      </router-link>
    </div>

    <DataTable
      title="Recent Audit Activity"
      :columns="auditColumns"
      :data="recentAudit"
      :loading="auditStore.loading"
      :show-export="false"
      :items-per-page="5"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { usePropertyStore } from '@/stores/property'
import { useUsersStore } from '@/stores/users'
import { useAuditStore } from '@/stores/audit'
import DataTable, { type Column } from '@/components/tables/DataTable.vue'
import StatCard from '@/components/dashboard/StatCard.vue'

const propertyStore = usePropertyStore()
const usersStore = useUsersStore()
const auditStore = useAuditStore()

onMounted(() => {
  void usersStore.fetchAll()
  void auditStore.fetchLogs()
  void propertyStore.fetchSummary()
})

const auditColumns: Column[] = [
  { key: 'user', label: 'User', sortable: true },
  { key: 'action', label: 'Transaction Type', sortable: true },
  { key: 'timestamp', label: 'Date & Time', type: 'datetime', sortable: true },
  { key: 'status', label: 'Status', type: 'status' },
]

const totalUsers = computed(() => usersStore.users.length)
const activeAccounts = computed(
  () => usersStore.users.filter((u) => u.status === 'active').length,
)
const totalProperties = computed(() => propertyStore.summary.total)
const auditEvents = computed(() => auditStore.pagination.total || auditStore.logs.length)
const recentAudit = computed(() => auditStore.logs.slice(0, 10))
</script>
