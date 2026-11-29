<template>
  <div class="flex h-screen bg-gray-100 dark:bg-gray-900 text-gray-900 dark:text-gray-100 overflow-hidden transition-colors">

    <!-- Mobile backdrop overlay -->
    <Transition name="fade">
      <div
        v-if="isMobile && isMobileOpen"
        class="fixed inset-0 z-30 bg-black/50 lg:hidden"
        @click="closeMobile"
      />
    </Transition>

    <!-- Sidebar — fixed drawer on mobile, static on desktop -->
    <div
      :class="[
        'flex-shrink-0 z-40 transition-all duration-300 ease-in-out',
        'lg:relative lg:translate-x-0',
        isMobile
          ? 'fixed inset-y-0 left-0 ' + (isMobileOpen ? 'translate-x-0' : '-translate-x-full')
          : '',
      ]"
    >
      <Sidebar />
    </div>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
      <Header />

      <!-- Session Idle Timeout Warning Banner -->
      <div
        v-if="warningVisible"
        role="alert"
        class="bg-amber-600 text-white px-4 py-2.5 text-xs sm:text-sm flex flex-wrap items-center justify-between gap-2 shadow"
      >
        <span>
          Your session will automatically lock due to inactivity in
          <strong>{{ secondsRemaining }} second{{ secondsRemaining === 1 ? '' : 's' }}</strong>.
        </span>
        <button
          type="button"
          class="px-3 py-1 bg-white text-amber-800 font-semibold rounded-lg hover:bg-amber-50 transition text-xs"
          @click="staySignedIn"
        >
          Stay Signed In
        </button>
      </div>

      <main class="flex-1 overflow-y-auto bg-gray-100 dark:bg-gray-900 transition-colors">
        <router-view />
      </main>
    </div>
  </div>
</template>

<script setup lang="ts">
import Sidebar from '@/components/layout/Sidebar.vue'
import Header from '@/components/layout/Header.vue'
import { useSidebar } from '@/composables/useSidebar'
import { useIdleTimeout } from '@/composables/useIdleTimeout'

const { isMobile, isMobileOpen, closeMobile } = useSidebar()
const { warningVisible, secondsRemaining, staySignedIn } = useIdleTimeout()
</script>

<style scoped>
.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.25s ease;
}
.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
</style>
