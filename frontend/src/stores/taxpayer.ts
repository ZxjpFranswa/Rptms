import { defineStore } from 'pinia'
import {
  searchTaxpayers,
  searchTaxpayersByTin,
  searchTaxpayersByName,
} from '@/services/taxpayersApi'

export interface Taxpayer {
  id: string
  ownerType?: string
  corporateName?: string | null
  lastName: string
  firstName: string
  middleName?: string | null
  suffix?: string | null
  citizenship?: string | null
  civilStatus?: string | null
  displayName?: string
  tin?: string | null
  address: string
  contact: string
  email?: string | null
}

export const useTaxpayerStore = defineStore('taxpayer', () => {
  const search = async (query: string) => {
    if (query.trim().length < 2) return []
    return searchTaxpayers(query.trim())
  }

  const findByTin = async (tin: string) => {
    if (!tin.trim()) return null
    return searchTaxpayersByTin(tin.trim())
  }

  const findByName = async (lastName: string, firstName: string) => {
    if (!lastName.trim() || !firstName.trim()) return null
    return searchTaxpayersByName(lastName.trim(), firstName.trim())
  }

  return { search, findByTin, findByName }
})
