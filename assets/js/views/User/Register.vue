<template>
  <div class="py-10 md:py-20 flex items-center justify-center">
    <div class="max-w-2xl w-full flex flex-col items-start gap-8 bg-surface-0 dark:bg-surface-900 p-4 md:p-12 rounded-3xl">
      <div class="flex flex-col items-center gap-6 w-full">
        <h1 class="text-center text-2xl font-medium text-surface-900 dark:text-surface-0 leading-tight w-full">
          {{ t('auth.register.title') }}
        </h1>
        <p class="text-center text-surface-500 dark:text-surface-400">
          {{ t('auth.register.subtitle') }}
        </p>
      </div>

      <Message v-if="invitationBandSpaceName" severity="info" :closable="false" class="w-full">
        <i18n-t keypath="auth.register.invitation">
          <template #band_space><strong>{{ invitationBandSpaceName }}</strong></template>
        </i18n-t>
      </Message>

      <SocialSignInButtons
        :return-url="returnUrl"
        :google-label="t('auth.register.google')"
        :apple-label="t('auth.register.apple')"
      />

      <!-- Separator -->
      <div class="flex items-center gap-4 w-full">
        <Divider class="flex-1" />
        <span class="text-surface-500 dark:text-surface-400 text-sm">{{ t('auth.common.or') }}</span>
        <Divider class="flex-1" />
      </div>

      <form @submit.prevent="handleSubmit" class="flex flex-col gap-6 w-full">
        <!-- Username -->
        <div class="flex flex-col gap-2">
          <label for="username" class="text-surface-900 dark:text-surface-0 font-medium">
            {{ t('auth.register.username') }}
          </label>
          <InputText
            id="username"
            v-model="form.username"
            :placeholder="t('auth.register.username_placeholder')"
            autocomplete="username"
            :invalid="!!errors.username"
            :aria-describedby="errors.username ? 'username-error' : undefined"
            class="p-3 shadow-sm dark:bg-surface-900!"
            @blur="checkLeftField('username')"
            @input="clearErrors('username')"
          />
          <small v-if="errors.username" id="username-error" role="alert" class="text-red-500">{{ errors.username }}</small>
          <small v-else class="text-surface-500 dark:text-surface-400">
            {{ t('auth.register.username_hint') }}
          </small>
        </div>

        <!-- Email -->
        <div class="flex flex-col gap-2">
          <label for="email" class="text-surface-900 dark:text-surface-0 font-medium">
            {{ t('auth.register.email') }}
          </label>
          <InputText
            id="email"
            v-model="form.email"
            type="email"
            autocomplete="email"
            :placeholder="t('auth.register.email_placeholder', { at: '@' })"
            :invalid="!!errors.email"
            :aria-describedby="errors.email ? 'register-email-error' : undefined"
            class="p-3 shadow-sm dark:bg-surface-900!"
            @blur="checkLeftField('email')"
            @input="clearErrors('email')"
          />
          <small v-if="errors.email" id="register-email-error" role="alert" class="text-red-500">{{ errors.email }}</small>
        </div>

        <!-- Password -->
        <div class="flex flex-col gap-2">
          <label for="password" class="text-surface-900 dark:text-surface-0 font-medium">
            {{ t('auth.common.password') }}
          </label>
          <Password
            id="password"
            v-model="form.password"
            :placeholder="t('auth.register.password_placeholder')"
            :toggleMask="true"
            :invalid="!!errors.password"
            :aria-describedby="errors.password ? 'register-password-error' : undefined"
            :pt="NEW_PASSWORD_INPUT"
            inputClass="w-full! p-3! shadow-sm dark:bg-surface-900!"
            :promptLabel="t('auth.common.password_prompt')"
            :weakLabel="t('auth.common.password_weak')"
            :mediumLabel="t('auth.common.password_medium')"
            :strongLabel="t('auth.common.password_strong')"
            :overlayClass="errors.password ? 'hidden!' : undefined"
            @blur="checkLeftField('password')"
            @input="clearErrors('password', 'confirmPassword')"
          />
          <small v-if="errors.password" id="register-password-error" role="alert" class="text-red-500">{{ errors.password }}</small>
          <small v-else class="text-surface-500 dark:text-surface-400">{{ t('auth.common.password_hint', { min: MIN_PASSWORD_LENGTH }) }}</small>
        </div>

        <!-- Confirm Password -->
        <div class="flex flex-col gap-2">
          <label for="confirmPassword" class="text-surface-900 dark:text-surface-0 font-medium">
            {{ t('auth.common.confirm_password') }}
          </label>
          <Password
            id="confirmPassword"
            v-model="form.confirmPassword"
            :placeholder="t('auth.common.confirm_password_placeholder')"
            :toggleMask="true"
            :feedback="false"
            :invalid="!!errors.confirmPassword"
            :aria-describedby="errors.confirmPassword ? 'confirmPassword-error' : undefined"
            :pt="NEW_PASSWORD_INPUT"
            inputClass="w-full! p-3! shadow-sm dark:bg-surface-900!"
            @blur="checkLeftField('confirmPassword')"
            @input="clearErrors('confirmPassword')"
          />
          <small v-if="errors.confirmPassword" id="confirmPassword-error" role="alert" class="text-red-500">{{ errors.confirmPassword }}</small>
        </div>

        <SignupEmailChoices v-model="emailChoices" />

        <!-- Terms -->
        <div class="flex items-start gap-3">
          <Checkbox
            v-model="form.acceptTerms"
            inputId="acceptTerms"
            :binary="true"
            :invalid="!!errors.acceptTerms"
            :aria-describedby="errors.acceptTerms ? 'acceptTerms-error' : undefined"
            @change="clearErrors('acceptTerms')"
          />
          <i18n-t
            keypath="auth.register.accept_terms"
            tag="label"
            for="acceptTerms"
            class="text-surface-700 dark:text-surface-300 text-sm cursor-pointer"
          >
            <template #terms>
              <RouterLink :to="{ name: 'app_terms' }" class="text-primary hover:text-primary-emphasis" target="_blank">{{ t('auth.register.terms') }}</RouterLink>
            </template>
            <template #privacy>
              <RouterLink :to="{ name: 'app_privacy' }" class="text-primary hover:text-primary-emphasis" target="_blank">{{ t('auth.register.privacy') }}</RouterLink>
            </template>
          </i18n-t>
        </div>
        <small v-if="errors.acceptTerms" id="acceptTerms-error" role="alert" class="text-red-500 -mt-4">{{ errors.acceptTerms }}</small>

        <FormErrorMessage :message="globalError" />

        <!-- Submit Button -->
        <Button
          type="submit"
          :label="t('auth.register.submit')"
          class="w-full mt-2"
          :loading="isSubmitting"
          :disabled="isSubmitting"
        />

        <!-- Login Link -->
        <div class="text-center w-full">
          <span class="text-surface-900 dark:text-surface-0 font-medium">{{ t('auth.register.has_account') }}</span>
          <RouterLink
            :to="{ name: 'app_login', query: returnUrl ? { return_url: returnUrl } : {} }"
            class="ml-3 text-primary font-medium cursor-pointer hover:text-primary-emphasis"
          >
            {{ t('auth.register.login_here') }}
          </RouterLink>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup>
import { trackUmamiEvent } from '@jaseeey/vue-umami-plugin'
import { useEventListener, useTitle } from '@vueuse/core'
import Button from 'primevue/button'
import Checkbox from 'primevue/checkbox'
import Divider from 'primevue/divider'
import InputText from 'primevue/inputtext'
import Message from 'primevue/message'
import Password from 'primevue/password'
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import bandSpaceSettingsApi from '../../api/bandSpace/band-space-settings.js'
import securityApi from '../../api/user/security.js'
import FormErrorMessage from '../../components/Auth/FormErrorMessage.vue'
import SignupEmailChoices from '../../components/Auth/SignupEmailChoices.vue'
import SocialSignInButtons from '../../components/Auth/SocialSignInButtons.vue'
import { useLandingAttribution } from '../../composables/useLandingAttribution.js'
import { MIN_PASSWORD_LENGTH } from '../../constants/password.js'
import { browserTimers } from '../../utils/browserTimers.js'
import { createChecksAfterPress } from '../../utils/checksAfterPress.js'
import { verifyEmailRouteAfterSignUp } from '../../utils/emailVerificationVisit.js'
import { requestFailureMessage } from '../../utils/requestFailure.js'
import { revealField } from '../../utils/revealField.js'
import { defaultEmailChoices, emailChoicesSummary } from '../../utils/signupEmailChoices.js'
import { returnPathOf } from '../../utils/unauthenticatedRedirect.js'

// PrimeVue puts an attribute set on Password itself on its wrapper, where a password manager does not look.
const NEW_PASSWORD_INPUT = {
  pcInputText: {
    root: {
      autocomplete: 'new-password',
      'aria-expanded': undefined,
      'aria-haspopup': undefined
    }
  }
}

const { t } = useI18n()

useTitle(computed(() => t('auth.register.page_title')))

const route = useRoute()
const router = useRouter()

// Checked here once, so no link on this page hands an unsafe return on to the next step.
const returnUrl = computed(() => returnPathOf(route))
const invitationToken = computed(() => route.query.invitation_token || null)
const invitationBandSpaceName = ref(null)

const form = reactive({
  username: '',
  email: '',
  password: '',
  confirmPassword: '',
  acceptTerms: false
})
const emailChoices = ref(defaultEmailChoices())

// Each named after its field, in the order of the page.
const errors = reactive({
  username: '',
  email: '',
  password: '',
  confirmPassword: '',
  acceptTerms: ''
})

/** Each returns what is wrong with its field, or an empty string. */
const CHECKS = {
  username: checkUsername,
  email: checkEmail,
  password: checkPassword,
  confirmPassword: checkConfirmPassword,
  acceptTerms: checkAcceptTerms
}

const isSubmitting = ref(false)
const globalError = ref('')

const checksAfterPress = createChecksAfterPress({ timers: browserTimers() })
useEventListener(window, 'mousedown', checksAfterPress.press, { capture: true })
useEventListener(window, 'mouseup', checksAfterPress.release, { capture: true })

// The next step, fetched ahead: a deploy or a lost connection while they fill in the form would leave a new
// account without it.
onMounted(() => import('./VerifyEmail.vue').catch(() => {}))

onMounted(async () => {
  if (invitationToken.value) {
    try {
      const info = await bandSpaceSettingsApi.getInvitationInfo(invitationToken.value)
      form.email = info.email
      invitationBandSpaceName.value = info.band_space_name
    } catch {
      // Token invalid or expired — user can still register normally
    }
  }
})

/** Leaving a field empty is not a mistake yet, and an error already shown stays until they correct it. */
function checkLeftField(field) {
  checksAfterPress.run(() => {
    if (form[field].trim() && !errors[field]) {
      validateField(field)
    }
  })
}

function validateField(field) {
  errors[field] = CHECKS[field]()
}

function clearErrors(...fields) {
  for (const field of fields) {
    errors[field] = ''
  }
}

function checkUsername() {
  if (!form.username.trim()) return t('auth.register.error.username_required')
  if (form.username.length < 3) return t('auth.register.error.username_too_short')
  if (form.username.length > 40) return t('auth.register.error.username_too_long')
  if (!/^[a-zA-Z0-9._]+$/.test(form.username)) return t('auth.register.error.username_invalid')
  return ''
}

function checkEmail() {
  if (!form.email.trim()) return t('auth.register.error.email_required')
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email)) return t('auth.register.error.email_invalid')
  return ''
}

function checkPassword() {
  if (!form.password) return t('auth.common.password_required')
  if (form.password.length < MIN_PASSWORD_LENGTH) {
    return t('auth.register.error.password_too_short', { min: MIN_PASSWORD_LENGTH })
  }
  return ''
}

function checkConfirmPassword() {
  if (!form.confirmPassword) return t('auth.common.confirm_password_required')
  if (form.password !== form.confirmPassword) return t('auth.common.passwords_mismatch')
  return ''
}

function checkAcceptTerms() {
  return form.acceptTerms ? '' : t('auth.register.error.terms_required')
}

/** Every check runs, so that every field in error says so. */
function validateForm() {
  for (const field of Object.keys(CHECKS)) {
    validateField(field)
  }
  return !firstFieldInError()
}

function firstFieldInError() {
  return Object.keys(errors).find((field) => errors[field])
}

/** Once the error lines are drawn, or the field would move after it was brought in view. */
async function revealFirstError() {
  await nextTick()
  revealField(firstFieldInError())
}

function showRefusal(error) {
  const refusedFields = Object.keys(errors).filter((field) => error.violationsByField?.[field])
  if (refusedFields.length === 0) {
    globalError.value = error.isValidationError ? error.message : requestFailureMessage(error)
    return
  }

  for (const field of refusedFields) {
    errors[field] = error.violationsByField[field][0].message
  }
  revealFirstError()
}

async function handleSubmit() {
  globalError.value = ''

  if (!validateForm()) {
    revealFirstError()
    return
  }

  isSubmitting.value = true
  const email = form.email.trim()

  try {
    await securityApi.register({
      username: form.username.trim(),
      email,
      password: form.password,
      attribution: useLandingAttribution(),
      emailChoices: emailChoices.value
    })
  } catch (error) {
    isSubmitting.value = false
    showRefusal(error)
    return
  }

  trackUmamiEvent('user-register', { emails: emailChoicesSummary(emailChoices.value).kind })
  // In place of the form, which would refuse their own username and email if they came back to it.
  await router.replace(verifyEmailRouteAfterSignUp(email, returnUrl.value, Date.now()))
}
</script>
