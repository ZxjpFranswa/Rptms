import { ref, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const ACTIVITY_EVENTS = ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll'] as const
const WARNING_LEAD_SECONDS = 60

/**
 * Tracks client-side inactivity against the server-configured `sessionTimeout` (minutes).
 * Displays a 60-second warning countdown before signing out automatically.
 */
export function useIdleTimeout() {
  const authStore = useAuthStore()
  const router = useRouter()

  const warningVisible = ref(false)
  const secondsRemaining = ref(WARNING_LEAD_SECONDS)

  let lastActivityAt = Date.now()
  let ticker: ReturnType<typeof setInterval> | null = null
  let loggingOut = false

  const recordActivity = () => {
    if (warningVisible.value) return
    lastActivityAt = Date.now()
  }

  const staySignedIn = () => {
    lastActivityAt = Date.now()
    warningVisible.value = false
    secondsRemaining.value = WARNING_LEAD_SECONDS
  }

  const checkInactivity = async () => {
    if (!authStore.isAuthenticated || loggingOut) return

    const timeoutMin = Math.max(5, Number(authStore.sessionTimeoutMinutes) || 30)
    const timeoutMs = timeoutMin * 60 * 1000
    const elapsedMs = Date.now() - lastActivityAt
    const remainingSec = Math.ceil((timeoutMs - elapsedMs) / 1000)

    if (remainingSec <= 0) {
      loggingOut = true
      warningVisible.value = false
      try {
        await authStore.logout()
      } finally {
        loggingOut = false
        void router.push({ path: '/login', query: { reason: 'timeout' } })
      }
      return
    }

    if (remainingSec <= WARNING_LEAD_SECONDS) {
      warningVisible.value = true
      secondsRemaining.value = remainingSec
    } else if (warningVisible.value) {
      warningVisible.value = false
    }
  }

  onMounted(() => {
    lastActivityAt = Date.now()
    ACTIVITY_EVENTS.forEach((evt) => window.addEventListener(evt, recordActivity, { passive: true }))
    ticker = setInterval(() => {
      void checkInactivity()
    }, 1000)
  })

  onBeforeUnmount(() => {
    ACTIVITY_EVENTS.forEach((evt) => window.removeEventListener(evt, recordActivity))
    if (ticker) {
      clearInterval(ticker)
      ticker = null
    }
  })

  return {
    warningVisible,
    secondsRemaining,
    staySignedIn,
  }
}
