<template>
  <div class="py-10 md:py-20 flex items-center justify-center">
    <div class="max-w-2xl w-full flex flex-col items-start gap-8 bg-surface-0 dark:bg-surface-900 p-4 md:p-12 rounded-3xl">
      <EmailVerificationStep v-if="email" :email="email" send-code-on-mount />
    </div>
  </div>
</template>

<script setup>
import { useTitle } from '@vueuse/core'
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import EmailVerificationStep from '../../components/Auth/EmailVerificationStep.vue'
import { signInRouteFrom } from '../../utils/unauthenticatedRedirect.js'

const { t } = useI18n()

useTitle(computed(() => t('auth.otp.page_title')))

const route = useRoute()
const router = useRouter()

const email = computed(() => route.query.email || '')

onMounted(() => {
  if (!email.value) {
    router.replace(signInRouteFrom('app_login', route))
  }
})
</script>
