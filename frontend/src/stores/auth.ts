import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { loginApi, logoutApi, meApi, registerTaxpayerApi } from '@/services/authApi'
import { parseApiError } from '@/services/apiError'

export interface User {
  id: string
  username: string
  fullName: string
  role:
    | 'Assessment Clerk'
    | 'Municipal Assessor'
    | 'Administrator'
    | 'Revenue Clerk'
    | 'Treasurer'
    | 'Cashier'
    | 'Taxpayer'
  email: string
  status: 'active' | 'pending' | 'inactive' | 'locked'
  taxpayerId?: string | null
  taxpayerName?: string | null
  verificationStatus?: string | null
}

export const useAuthStore = defineStore('auth', () => {
  const currentUser = ref<User | null>(null)
  const token = ref<string | null>(localStorage.getItem('auth_token') || null)
  const sessionTimeoutMinutes = ref<number>(30)
  const loading = ref(false)

  const isAuthenticated = computed(() => !!token.value && !!currentUser.value)

  const isVerifiedTaxpayer = computed(
    () =>
      currentUser.value?.role === 'Taxpayer' &&
      currentUser.value?.status === 'active' &&
      !!currentUser.value?.taxpayerId,
  )

  const isPendingTaxpayer = computed(
    () =>
      currentUser.value?.role === 'Taxpayer' &&
      (currentUser.value?.status === 'pending' || !currentUser.value?.taxpayerId),
  )

  const persistSession = (user: User, authToken: string) => {
    currentUser.value = user
    token.value = authToken
    localStorage.setItem('auth_token', authToken)
    localStorage.setItem('auth_user', JSON.stringify(user))
  }

  const clearSession = () => {
    currentUser.value = null
    token.value = null
    localStorage.removeItem('auth_token')
    localStorage.removeItem('auth_user')
  }

  const updateUser = (user: User) => {
    currentUser.value = user
    localStorage.setItem('auth_user', JSON.stringify(user))
  }

  const login = async (username: string, password: string) => {
    loading.value = true
    try {
      const { token: authToken, user, sessionTimeout } = await loginApi(username, password)
      if (typeof sessionTimeout === 'number' && sessionTimeout >= 5) {
        sessionTimeoutMinutes.value = sessionTimeout
      }
      persistSession(user, authToken)
      return { success: true as const }
    } catch (error) {
      return { success: false as const, error: parseApiError(error).message }
    } finally {
      loading.value = false
    }
  }

  const registerTaxpayer = async (formData: FormData) => {
    loading.value = true
    try {
      const { token: authToken, user, message } = await registerTaxpayerApi(formData)
      persistSession(user, authToken)
      return { success: true as const, message }
    } catch (error) {
      const parsed = parseApiError(error)
      return { success: false as const, error: parsed.message, fieldErrors: parsed.errors }
    } finally {
      loading.value = false
    }
  }

  const logout = async () => {
    try {
      if (token.value) {
        await logoutApi()
      }
    } catch {
      // ignore network errors on logout
    } finally {
      clearSession()
    }
  }

  const initializeAuth = async () => {
    if (!token.value) {
      clearSession()
      return
    }

    const storedUser = localStorage.getItem('auth_user')
    if (storedUser) {
      try {
        currentUser.value = JSON.parse(storedUser) as User
      } catch {
        clearSession()
        return
      }
    }

    try {
      const { user, sessionTimeout } = await meApi()
      if (typeof sessionTimeout === 'number' && sessionTimeout >= 5) {
        sessionTimeoutMinutes.value = sessionTimeout
      }
      persistSession(user, token.value!)
    } catch {
      clearSession()
    }
  }

  const dashboardPath = computed(() => {
    switch (currentUser.value?.role) {
      case 'Assessment Clerk':
        return '/clerk/dashboard'
      case 'Municipal Assessor':
        return '/assessor/dashboard'
      case 'Administrator':
        return '/admin/dashboard'
      case 'Revenue Clerk':
        return '/revenue/dashboard'
      case 'Treasurer':
        return '/treasurer/dashboard'
      case 'Cashier':
        return '/cashier/dashboard'
      case 'Taxpayer':
        return isVerifiedTaxpayer.value ? '/taxpayer/portal' : '/taxpayer/verification-status'
      default:
        return '/login'
    }
  })

  return {
    currentUser,
    token,
    sessionTimeoutMinutes,
    loading,
    isAuthenticated,
    isVerifiedTaxpayer,
    isPendingTaxpayer,
    login,
    registerTaxpayer,
    logout,
    updateUser,
    initializeAuth,
    clearSession,
    dashboardPath,
  }
})
