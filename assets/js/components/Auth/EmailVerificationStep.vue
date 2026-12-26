<template>
  <div v-if="isSigningIn" class="flex flex-col items-center gap-6 w-full text-center">
    <div class="w-20 h-20 rounded-full bg-green-100 dark:bg-green-900 flex items-center justify-center">
      <i class="pi pi-spin pi-spinner text-4xl text-green-600 dark:text-green-400" aria-hidden="true"></i>
    </div>
    <h1 class="text-2xl font-medium text-surface-900 dark:text-surface-0 leading-tight">
      {{ t('auth.otp.signing_in') }}
    </h1>
  </div>

  <div v-else-if="isEmailVerified" class="flex flex-col items-center gap-6 w-full text-center">
    <div class="w-20 h-20 rounded-full bg-green-100 dark:bg-green-900 flex items-center justify-center">
      <i class="pi pi-check text-4xl text-green-600 dark:text-green-400"></i>
    </div>
    <h1 class="text-2xl font-medium text-surface-900 dark:text-surface-0 leading-tight">
      {{ t('auth.otp.verified_title') }}
    </h1>
    <p class="text-surface-600 dark:text-surface-300">
      {{ t('auth.otp.verified_text') }}
    </p>
    <Button
      :label="t('common.login')"
      class="mt-4"
      @click="router.push(signInRouteFrom('app_login', route))"
    />
  </div>

  <div v-else class="flex flex-col items-center gap-6 w-full text-center">
    <div class="w-20 h-20 rounded-full bg-blue-100 dark:bg-blue-900 flex items-center justify-center">
      <i class="pi pi-envelope text-4xl text-blue-600 dark:text-blue-400"></i>
    </div>
    <h1 class="text-2xl font-medium text-surface-900 dark:text-surface-0 leading-tight">
      {{ t('auth.otp.check_email_title') }}
    </h1>
    <i18n-t keypath="auth.otp.code_sent" tag="p" class="text-surface-600 dark:text-surface-300">
      <template #email><strong>{{ email }}</strong></template>
    </i18n-t>

    <Message v-if="otpError" severity="error" :closable="false" class="w-full text-left">
      {{ otpError }}
    </Message>

    <OtpInput
      ref="otpInputRef"
      :has-error="!!otpError"
      :disabled="isVerifying"
      @complete="handleOtpComplete"
    />

    <p v-if="expiryCountdown > 0" class="text-sm text-surface-500 dark:text-surface-400">
      {{ t('auth.otp.expires_in', { time: formatDuration(expiryCountdown) }) }}
    </p>

    <div class="flex flex-col items-center gap-2">
      <Button
        v-if="resendCountdown <= 0"
        :label="t('auth.otp.resend')"
        severity="secondary"
        text
        :loading="isResending"
        :disabled="isResending"
        @click="handleResendCode"
      />
      <p v-else class="text-sm text-surface-500 dark:text-surface-400">
        {{ t('auth.otp.resend_in', { seconds: resendCountdown }) }}
      </p>
    </div>
  </div>
</template>

<script setup>
import { useIntervalFn } from '@vueuse/core'
import Button from 'primevue/button'
import Message from 'primevue/message'
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import emailVerificationApi from '../../api/user/emailVerification.js'
import { useUserSecurityStore } from '../../store/user/security.js'
import { formatDuration } from '../../utils/setlistDuration.js'
import { returnPathOf, signInRouteFrom } from '../../utils/unauthenticatedRedirect.js'
import OtpInput from './OtpInput.vue'

const RESEND_DELAY_SECONDS = 60
const CODE_LIFETIME_SECONDS = 15 * 60
const OTP_ERROR_KEYS = {
  invalid_code: 'auth.otp.error.invalid_code',
  max_attempts_reached: 'auth.otp.error.max_attempts_reached',
  code_expired: 'auth.otp.error.code_expired',
  no_code_found: 'auth.otp.error.no_code_found'
}

const props = defineProps({
  email: { type: String, required: true },
  // Signing up has just sent one; coming back to confirm later needs a new one.
  sendCodeOnMount: { type: Boolean, default: false }
})

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const userSecurityStore = useUserSecurityStore()

const isEmailVerified = ref(false)
const isSigningIn = ref(false)
const otpInputRef = ref(null)
const otpError = ref('')
const isVerifying = ref(false)
const isResending = ref(false)
const resendCountdown = ref(RESEND_DELAY_SECONDS)
const expiryCountdown = ref(CODE_LIFETIME_SECONDS)

useIntervalFn(() => {
  resendCountdown.value = Math.max(0, resendCountdown.value - 1)
  expiryCountdown.value = Math.max(0, expiryCountdown.value - 1)
}, 1000)

onMounted(async () => {
  if (!props.sendCodeOnMount) {
    return
  }
  try {
    await emailVerificationApi.sendCode(props.email)
  } catch {
    // Too many requests, most likely: a code sent earlier may still work, and « Renvoyer le code » reports the next failure.
  }
})

async function handleOtpComplete(code) {
  otpError.value = ''
  isVerifying.value = true

  try {
    await emailVerificationApi.checkCode(props.email, code)
    isSigningIn.value = userSecurityStore.enterOnceConfirmed(returnPathOf(route))
    isEmailVerified.value = true
  } catch (error) {
    const errorKey = OTP_ERROR_KEYS[error.message]
    otpError.value = errorKey ? t(errorKey) : t('auth.common.generic_error')
    otpInputRef.value?.clear()
  } finally {
    isVerifying.value = false
  }
}

async function handleResendCode() {
  otpError.value = ''
  isResending.value = true

  try {
    await emailVerificationApi.sendCode(props.email)
    resendCountdown.value = RESEND_DELAY_SECONDS
    expiryCountdown.value = CODE_LIFETIME_SECONDS
    otpInputRef.value?.clear()
  } catch (error) {
    otpError.value = error.message || t('auth.otp.resend_failed')
  } finally {
    isResending.value = false
  }
}
</script>
