import { ref } from 'vue'

export type ToastVariant = 'success' | 'error' | 'warning' | 'info'

export interface ToastItem {
  id: number
  message: string
  title?: string
  variant: ToastVariant
  duration: number
}

const toasts = ref<ToastItem[]>([])
let nextId = 1

export function useToast() {
  const dismiss = (id: number) => {
    toasts.value = toasts.value.filter((t) => t.id !== id)
  }

  const push = (
    message: string,
    variant: ToastVariant = 'info',
    options?: { title?: string; duration?: number },
  ) => {
    const id = nextId++
    const duration = options?.duration ?? (variant === 'error' ? 6000 : 4000)
    toasts.value.push({
      id,
      message,
      title: options?.title,
      variant,
      duration,
    })

    if (duration > 0) {
      setTimeout(() => dismiss(id), duration)
    }

    return id
  }

  return {
    toasts,
    dismiss,
    push,
    success: (message: string, title?: string) => push(message, 'success', { title }),
    error: (message: string, title?: string) => push(message, 'error', { title }),
    warning: (message: string, title?: string) => push(message, 'warning', { title }),
    info: (message: string, title?: string) => push(message, 'info', { title }),
  }
}
