import { useApi } from '@/composables/useApi'
import { endpoints } from '@/services/api'
import type { User } from '@/stores/auth'

export interface LoginResponse {
  token: string
  user: User
  sessionTimeout?: number
}

export interface RegisterResponse {
  message: string
  token: string
  user: User
}

export interface MeResponse {
  user: User
  sessionTimeout?: number
}

export async function loginApi(username: string, password: string): Promise<LoginResponse> {
  const { data } = await useApi().post<LoginResponse>(endpoints.auth.login, { username, password })
  return data
}

export async function registerTaxpayerApi(formData: FormData): Promise<RegisterResponse> {
  const { data } = await useApi().post<RegisterResponse>(endpoints.auth.register, formData)
  return data
}

export async function logoutApi(): Promise<void> {
  await useApi().post(endpoints.auth.logout)
}

export async function meApi(): Promise<MeResponse> {
  const { data } = await useApi().get<MeResponse>(endpoints.auth.me)
  return data
}

export interface UpdateProfilePayload {
  username?: string
  current_password?: string
  new_password?: string
}

export interface UpdateProfileResponse {
  message: string
  user: User
}

export async function updateProfileApi(payload: UpdateProfilePayload): Promise<UpdateProfileResponse> {
  const { data } = await useApi().patch<UpdateProfileResponse>(endpoints.auth.profile, payload)
  return data
}
