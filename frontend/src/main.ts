import './assets/main.css'
import '@/composables/useTheme'

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import { useAuthStore } from '@/stores/auth'
import { usePropertyStore } from '@/stores/property'

const PM_ROLES = ['Assessment Clerk', 'Municipal Assessor', 'Administrator']

async function bootstrap() {
  const app = createApp(App)
  const pinia = createPinia()
  app.use(pinia)
  app.use(router)

  const authStore = useAuthStore()
  await authStore.initializeAuth()

  if (authStore.isAuthenticated && PM_ROLES.includes(authStore.currentUser?.role || '')) {
    const propertyStore = usePropertyStore()
    try {
      await propertyStore.fetchSummary()
    } catch {
      // dashboards may retry; API may be offline during local UI-only dev
    }
  }

  app.mount('#app')
}

bootstrap()
