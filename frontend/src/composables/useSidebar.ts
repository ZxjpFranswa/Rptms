import { ref, computed, onMounted, onUnmounted } from 'vue'

// Singleton state — shared across all components
const isCollapsed = ref(false)
const isMobileOpen = ref(false)
const isMobile = ref(false)

const MOBILE_BREAKPOINT = 1024 // px — same as Tailwind's `lg`
let listenerCount = 0

function checkMobile() {
  const wasMobile = isMobile.value
  const nowMobile = window.innerWidth < MOBILE_BREAKPOINT
  isMobile.value = nowMobile
  // Only close drawer when actually crossing the desktop <-> mobile breakpoint
  if (wasMobile !== nowMobile) {
    isMobileOpen.value = false
  }
}

export function useSidebar() {
  onMounted(() => {
    if (listenerCount === 0) {
      isMobile.value = window.innerWidth < MOBILE_BREAKPOINT
      window.addEventListener('resize', checkMobile)
    }
    listenerCount++
  })

  onUnmounted(() => {
    listenerCount = Math.max(0, listenerCount - 1)
    if (listenerCount === 0) {
      window.removeEventListener('resize', checkMobile)
    }
  })

  const toggle = () => {
    if (isMobile.value) {
      isMobileOpen.value = !isMobileOpen.value
    } else {
      isCollapsed.value = !isCollapsed.value
    }
  }

  const closeMobile = () => {
    isMobileOpen.value = false
  }

  const isDesktopCollapsed = computed(() => !isMobile.value && isCollapsed.value)

  return { isCollapsed, isMobileOpen, isMobile, isDesktopCollapsed, toggle, closeMobile }
}
