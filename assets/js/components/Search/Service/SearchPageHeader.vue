<template>
  <div class="flex justify-end max-md:hidden">
    <Breadcrumb :items="crumbs" />
  </div>

  <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4 md:mb-6">
    <div>
      <h1 class="text-2xl font-semibold leading-tight text-surface-900 dark:text-surface-0">{{ title }}</h1>
      <p v-if="intro" class="mt-1 mb-0 max-w-2xl text-surface-600 dark:text-surface-400">{{ intro }}</p>
    </div>
    <!-- Where the musician search puts « Poster une annonce ». On a phone a line instead: whoever looks for a pro
         rarely wants to become one, so it does not float over the results. -->
    <Button
      as="router-link"
      :to="{ name: 'app_user_services' }"
      :label="ctaLabel"
      icon="pi pi-plus"
      severity="info"
      size="small"
      class="max-md:hidden!"
    />
  </div>
  <p class="md:hidden -mt-1 mb-0 text-sm text-surface-600 dark:text-surface-400">
    {{ ctaLead }}
    <router-link :to="{ name: 'app_user_services' }" class="text-primary-700 dark:text-primary-300 font-medium hover:underline">
      {{ ctaLink }}
    </router-link>
  </p>
</template>

<script setup>
import Button from 'primevue/button'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { DIRECTORY } from '../../../constants/serviceKinds.js'
import { useUserSecurityStore } from '../../../store/user/security.js'
import { isDirectoryVisible } from '../../../utils/serviceSearchLinks.js'
import Breadcrumb from '../../../views/Global/Breadcrumb.vue'

/** The top of the annuaire and of each pro search (#1456), drawn like the musician search's. */
const props = defineProps({
  title: { type: String, required: true },
  intro: { type: String, default: null },
  /** The page's own crumb. */
  crumb: { type: String, required: true },
  /** A search the annuaire leads to: its breadcrumb leads back, while the annuaire shows in the menu. */
  inDirectory: { type: Boolean, default: false },
  ctaLabel: { type: String, required: true },
  /** The phone's line: « Tu es photographe ? » then the link. */
  ctaLead: { type: String, required: true },
  ctaLink: { type: String, required: true }
})

const { t } = useI18n()
const userSecurityStore = useUserSecurityStore()

const crumbs = computed(() => [
  ...(props.inDirectory && isDirectoryVisible(DIRECTORY, userSecurityStore.isTester)
    ? [{ label: t(DIRECTORY.menuKey), to: { name: DIRECTORY.route } }]
    : []),
  { label: props.crumb }
])
</script>
