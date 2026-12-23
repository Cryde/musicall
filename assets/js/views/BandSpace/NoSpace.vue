<template>
  <div class="flex-auto py-6 lg:py-8 px-8 lg:px-20">
    <div class="max-w-3xl mx-auto py-12 lg:py-20">
      <div class="flex flex-col items-center text-center">
        <i class="pi pi-users text-6xl text-surface-400 mb-6" aria-hidden="true" />
        <h1 class="text-3xl font-semibold text-surface-900 dark:text-surface-0 mb-3">
          {{ t('band_space.no_space.title') }}
        </h1>
        <p class="text-surface-600 dark:text-surface-300 text-lg max-w-xl mb-10">
          {{ t('band_space.no_space.intro') }}
        </p>

        <div class="flex flex-wrap justify-center gap-4 w-full mb-12">
          <div
            v-for="module in BAND_SPACE_MODULES"
            :key="module.key"
            class="flex flex-col items-center gap-2 p-4 w-[calc(50%-0.5rem)] sm:w-36 bg-surface-0 dark:bg-surface-900 rounded-xl"
          >
            <i :class="['text-2xl text-primary', module.icon]" aria-hidden="true" />
            <span class="text-sm font-medium text-surface-700 dark:text-surface-200">{{ module.label }}</span>
          </div>
        </div>

        <div class="flex flex-col sm:flex-row items-center gap-4 mb-8">
          <Button
            :label="t('band_space.selector.create')"
            icon="pi pi-plus"
            size="large"
            @click="bandSpaceStore.openCreateModal()"
          />
          <Button
            as="router-link"
            :to="{ name: 'app_band_space_presentation' }"
            :label="t('band_space.no_space.demo')"
            severity="secondary"
            size="large"
            outlined
          />
          <HowToVideoLink name="band_space_overview" placement="no_space" />
        </div>

        <div class="flex items-start gap-3 p-4 bg-surface-100 dark:bg-surface-800 rounded-lg max-w-lg">
          <i class="pi pi-envelope text-primary text-xl mt-0.5" aria-hidden="true" />
          <p class="text-sm text-surface-700 dark:text-surface-200 text-left">
            <strong>{{ t('band_space.no_space.invitation_title') }}</strong>
            {{ t('band_space.no_space.invitation_hint') }}
          </p>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import { useI18n } from 'vue-i18n'
import HowToVideoLink from '../../components/HowTo/HowToVideoLink.vue'
import { BAND_SPACE_MODULES } from '../../constants/bandSpace.js'
import { useBandSpaceStore } from '../../store/bandSpace/bandSpace.js'

const bandSpaceStore = useBandSpaceStore()
const { t } = useI18n()
</script>
