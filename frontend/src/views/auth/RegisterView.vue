<template>
  <div class="min-h-screen flex bg-gradient-to-br from-primary-50 to-primary-100 dark:from-gray-900 dark:to-gray-950">
    <!-- Left Branding & Verification Guide -->
    <div class="hidden lg:flex lg:w-5/12 flex-col justify-between p-10 bg-primary-800 text-white">
      <div>
        <div class="flex items-center gap-3 mb-2">
          <AppLogo size="lg" />
          <div>
            <h1 class="text-2xl font-bold leading-tight">Magarao</h1>
            <p class="text-xs text-primary-200 uppercase tracking-wider">Municipal Government</p>
          </div>
        </div>
      </div>

      <div class="space-y-6">
        <div>
          <span class="inline-block px-3 py-1 rounded-full bg-primary-700 text-primary-100 text-xs font-semibold uppercase tracking-wide mb-3">
            Taxpayer Portal Self-Registration
          </span>
          <h2 class="text-3xl font-bold leading-snug">
            Access your real property tax records online
          </h2>
          <p class="text-primary-100 text-sm mt-3 leading-relaxed">
            Create your own Taxpayer Portal account to check property dues, Statements of Account,
            payment history, and official receipts once your identity is verified by the Office of the Municipal Assessor.
          </p>
        </div>

        <ol class="space-y-3 text-sm text-primary-100">
          <li class="flex items-start gap-3">
            <span class="w-6 h-6 rounded-full bg-primary-600 text-white font-bold text-xs flex items-center justify-center flex-shrink-0 mt-0.5">1</span>
            <span>Fill in your credentials, owner details, and upload one valid Government ID.</span>
          </li>
          <li class="flex items-start gap-3">
            <span class="w-6 h-6 rounded-full bg-primary-600 text-white font-bold text-xs flex items-center justify-center flex-shrink-0 mt-0.5">2</span>
            <span>An Assessment Clerk reviews your ID and links your account to your verified owner record.</span>
          </li>
          <li class="flex items-start gap-3">
            <span class="w-6 h-6 rounded-full bg-primary-600 text-white font-bold text-xs flex items-center justify-center flex-shrink-0 mt-0.5">3</span>
            <span>Track your verification status anytime; once approved, full Taxpayer Portal access unlocks automatically.</span>
          </li>
        </ol>
      </div>

      <div class="text-xs text-primary-200">
        © 2026 Municipality of Magarao, Camarines Sur · Protected under the Data Privacy Act of 2012 (RA 10173).
      </div>
    </div>

    <!-- Right Registration Form -->
    <div class="w-full lg:w-7/12 flex flex-col justify-center px-4 sm:px-8 lg:px-12 py-8 overflow-y-auto">
      <div class="w-full max-w-2xl mx-auto bg-white dark:bg-gray-800 rounded-2xl shadow-lg border border-gray-200 dark:border-gray-700 p-6 sm:p-8 space-y-6">
        <div class="flex items-start justify-between gap-4 flex-wrap border-b border-gray-200 dark:border-gray-700 pb-4">
          <div>
            <div class="flex lg:hidden items-center gap-2 mb-3">
              <AppLogo />
              <span class="font-bold text-gray-900 dark:text-white">Magarao RPTMS</span>
            </div>
            <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Create Taxpayer Account</h2>
            <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">
              Submit your account details and valid ID for identity verification.
            </p>
          </div>
          <router-link
            to="/login"
            class="text-sm font-semibold text-primary-700 dark:text-primary-400 hover:underline whitespace-nowrap"
          >
            ← Back to Sign In
          </router-link>
        </div>

        <div
          v-if="errorMessage"
          role="alert"
          class="p-4 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 text-sm text-red-800 dark:text-red-200"
        >
          {{ errorMessage }}
        </div>

        <form class="space-y-6" @submit.prevent="handleSubmit">
          <!-- 1. Account Credentials -->
          <section class="space-y-4">
            <h3 class="text-xs font-bold uppercase tracking-wider text-primary-700 dark:text-primary-400">
              1. Portal Login Credentials
            </h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <FormInput
                v-model="form.username"
                label="Username"
                placeholder="e.g. juan.delacruz"
                hint="At least 4 characters (letters, numbers, ., _, -)"
                :error="fieldError('username')"
                :disabled="submitting"
                required
              />
              <FormInput
                v-model="form.email"
                label="Email Address"
                type="email"
                placeholder="you@example.com"
                :error="fieldError('email')"
                :disabled="submitting"
                required
              />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <FormInput
                v-model="form.password"
                label="Password"
                :type="showPassword ? 'text' : 'password'"
                placeholder="Min. 8 chars with letters & numbers"
                :error="fieldError('password')"
                :disabled="submitting"
                required
              />
              <FormInput
                v-model="form.passwordConfirmation"
                label="Confirm Password"
                :type="showPassword ? 'text' : 'password'"
                placeholder="Re-enter password"
                :disabled="submitting"
                required
              />
            </div>

            <label class="inline-flex items-center gap-2 text-xs text-gray-600 dark:text-gray-400 cursor-pointer">
              <input v-model="showPassword" type="checkbox" class="rounded border-gray-300 text-primary-600" />
              <span>Show passwords</span>
            </label>
          </section>

          <!-- 2. Taxpayer Identity -->
          <section class="space-y-4 pt-4 border-t border-gray-200 dark:border-gray-700">
            <h3 class="text-xs font-bold uppercase tracking-wider text-primary-700 dark:text-primary-400">
              2. Property Owner Identity
            </h3>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <FormSelect
                v-model="form.ownerType"
                label="Owner Type"
                :options="OWNER_TYPES"
                :error="fieldError('ownerType')"
                :disabled="submitting"
                required
              />
              <FormInput
                v-model="form.tin"
                label="TIN (Optional)"
                placeholder="000-000-000-000"
                hint="Helps the Assessment Clerk match your existing property record."
                :error="fieldError('tin')"
                :disabled="submitting"
              />
            </div>

            <div v-if="form.ownerType !== 'Individual'">
              <FormInput
                v-model="form.corporateName"
                label="Organization / Entity / Estate Name"
                placeholder="Official registered name"
                :error="fieldError('corporateName')"
                :disabled="submitting"
                required
              />
            </div>

            <div v-else class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3">
              <FormInput
                v-model="form.lastName"
                label="Last Name"
                placeholder="Dela Cruz"
                :error="fieldError('lastName')"
                :disabled="submitting"
                required
              />
              <FormInput
                v-model="form.firstName"
                label="First Name"
                placeholder="Juan"
                :error="fieldError('firstName')"
                :disabled="submitting"
                required
              />
              <FormInput
                v-model="form.middleName"
                label="Middle Name"
                placeholder="Optional"
                :disabled="submitting"
              />
              <FormInput
                v-model="form.suffix"
                label="Suffix"
                placeholder="Jr., III"
                :disabled="submitting"
              />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <FormInput
                v-model="form.contact"
                label="Mobile / Contact Number"
                placeholder="09XX XXX XXXX"
                :error="fieldError('contact')"
                :disabled="submitting"
                required
              />
              <FormInput
                v-model="form.claimedReference"
                label="Existing TD / ARP / PIN Reference (Optional)"
                placeholder="e.g. TD-2024-0001 or PIN"
                hint="Optional reference if you already have a declared property in Magarao."
                :disabled="submitting"
              />
            </div>

            <FormInput
              v-model="form.address"
              label="Current Mailing / Residential Address"
              placeholder="House/Lot No., Street/Sitio, Barangay, Municipality, Province"
              :error="fieldError('address')"
              :disabled="submitting"
              required
            />
          </section>

          <!-- 3. Valid Government ID Upload -->
          <section class="space-y-4 pt-4 border-t border-gray-200 dark:border-gray-700">
            <h3 class="text-xs font-bold uppercase tracking-wider text-primary-700 dark:text-primary-400">
              3. Valid Government ID for Identity Verification
            </h3>

            <FormSelect
              v-model="form.idDocumentType"
              label="Government ID Type"
              :options="VALID_GOVERNMENT_ID_TYPES"
              :error="fieldError('idDocumentType')"
              :disabled="submitting"
              required
            />

            <div>
              <label class="block text-sm font-semibold text-gray-900 dark:text-gray-100 mb-1.5">
                Upload Clear Copy of Valid ID <span class="text-red-600">*</span>
              </label>
              <div
                class="border-2 border-dashed rounded-xl p-5 text-center transition"
                :class="
                  idFile
                    ? 'border-emerald-400 bg-emerald-50/50 dark:bg-emerald-950/20'
                    : 'border-gray-300 dark:border-gray-600 bg-gray-50/70 dark:bg-gray-900/40 hover:border-primary-400'
                "
              >
                <input
                  id="gov-id-upload"
                  type="file"
                  accept=".pdf,.jpg,.jpeg,.png,.webp"
                  class="hidden"
                  :disabled="submitting"
                  @change="onFileSelect"
                />
                <label for="gov-id-upload" class="cursor-pointer block space-y-1.5">
                  <p v-if="idFile" class="text-sm font-semibold text-emerald-800 dark:text-emerald-300">
                    Selected: {{ idFile.name }} ({{ formatFileSize(idFile.size) }})
                  </p>
                  <p v-else class="text-sm font-semibold text-gray-800 dark:text-gray-200">
                    Click to select Government ID file
                  </p>
                  <p class="text-xs text-gray-500 dark:text-gray-400">
                    PDF, JPG, PNG, or WEBP — max 10MB (images auto-optimized before upload). Stored securely on private municipal storage.
                  </p>
                </label>
              </div>
              <p v-if="fileError || fieldError('idFile')" role="alert" class="text-xs font-medium text-red-600 dark:text-red-400 mt-1">
                {{ fileError || fieldError('idFile') }}
              </p>
            </div>
          </section>

          <!-- 4. Data Privacy Consent -->
          <section class="pt-4 border-t border-gray-200 dark:border-gray-700 space-y-2">
            <label class="flex items-start gap-3 cursor-pointer text-xs sm:text-sm text-gray-700 dark:text-gray-300">
              <input
                v-model="form.privacyConsent"
                type="checkbox"
                class="mt-1 w-4 h-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                :disabled="submitting"
                required
              />
              <span>
                I certify that the information and identification submitted are true and accurate, and I consent to the
                Municipality of Magarao processing my personal data solely for identity verification and Real Property
                Tax Portal access in accordance with the <strong>Data Privacy Act of 2012 (RA 10173)</strong>.
              </span>
            </label>
            <p v-if="fieldError('privacyConsent')" role="alert" class="text-xs text-red-600 dark:text-red-400">
              {{ fieldError('privacyConsent') }}
            </p>
          </section>

          <button
            type="submit"
            :disabled="submitting"
            class="w-full py-3 px-4 rounded-xl bg-primary-700 hover:bg-primary-800 disabled:opacity-50 text-white font-semibold text-sm transition shadow-sm"
          >
            {{ submitting ? 'Submitting Registration...' : 'Submit Registration for Verification' }}
          </button>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import AppLogo from '@/components/common/AppLogo.vue'
import FormInput from '@/components/forms/FormInput.vue'
import FormSelect from '@/components/forms/FormSelect.vue'
import { OWNER_TYPES, VALID_GOVERNMENT_ID_TYPES } from '@/constants/documents'
import { formatFileSize, validateDocumentFile } from '@/utils/documents'
import { compressImageForUpload } from '@/utils/imageCompression'
import { useAuthStore } from '@/stores/auth'
import { useToast } from '@/composables/useToast'

const router = useRouter()
const authStore = useAuthStore()
const toast = useToast()

const form = reactive({
  username: '',
  email: '',
  password: '',
  passwordConfirmation: '',
  ownerType: 'Individual',
  corporateName: '',
  lastName: '',
  firstName: '',
  middleName: '',
  suffix: '',
  tin: '',
  contact: '',
  address: '',
  claimedReference: '',
  idDocumentType: 'PhilSys National ID',
  privacyConsent: false,
})

const showPassword = ref(false)
const idFile = ref<File | null>(null)
const fileError = ref('')
const errorMessage = ref('')
const fieldErrors = ref<Record<string, string[]>>({})
const submitting = ref(false)

const fieldError = (key: string) => fieldErrors.value[key]?.[0]

const onFileSelect = async (event: Event) => {
  fileError.value = ''
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return

  const err = validateDocumentFile(file)
  if (err) {
    fileError.value = err
    idFile.value = null
    input.value = ''
    return
  }

  idFile.value = await compressImageForUpload(file, { maxDimension: 2000, quality: 0.82 })
}

const handleSubmit = async () => {
  errorMessage.value = ''
  fileError.value = ''
  fieldErrors.value = {}

  if (form.password !== form.passwordConfirmation) {
    errorMessage.value = 'Passwords do not match.'
    return
  }

  if (!idFile.value) {
    fileError.value = 'Please upload a clear copy of one valid Government ID.'
    return
  }

  if (!form.privacyConsent) {
    errorMessage.value = 'Please accept the Data Privacy Act consent to continue.'
    return
  }

  const payload = new FormData()
  payload.append('username', form.username.trim())
  payload.append('email', form.email.trim())
  payload.append('password', form.password)
  payload.append('password_confirmation', form.passwordConfirmation)
  payload.append('ownerType', form.ownerType)
  if (form.corporateName.trim()) payload.append('corporateName', form.corporateName.trim())
  if (form.lastName.trim()) payload.append('lastName', form.lastName.trim())
  if (form.firstName.trim()) payload.append('firstName', form.firstName.trim())
  if (form.middleName.trim()) payload.append('middleName', form.middleName.trim())
  if (form.suffix.trim()) payload.append('suffix', form.suffix.trim())
  if (form.tin.trim()) payload.append('tin', form.tin.trim())
  payload.append('contact', form.contact.trim())
  payload.append('address', form.address.trim())
  if (form.claimedReference.trim()) payload.append('claimedReference', form.claimedReference.trim())
  payload.append('idDocumentType', form.idDocumentType)
  payload.append('idFile', idFile.value)
  payload.append('privacyConsent', '1')

  submitting.value = true
  try {
    const result = await authStore.registerTaxpayer(payload)
    if (result.success) {
      toast.success(result.message || 'Account submitted for identity verification.')
      router.push('/taxpayer/verification-status')
    } else {
      errorMessage.value = result.error || 'Registration failed. Please check the fields below.'
      fieldErrors.value = result.fieldErrors || {}
    }
  } finally {
    submitting.value = false
  }
}
</script>
