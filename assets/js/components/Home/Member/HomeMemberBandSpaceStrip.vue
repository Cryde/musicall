<template>
  <!-- On a phone one tappable line to the create dialog, instead of two buttons. -->
  <section
    v-if="isPhone"
    class="rounded-2xl border border-surface-200 dark:border-surface-700 bg-surface-0 dark:bg-surface-900 p-4"
    aria-labelledby="home-member-band-strip-title"
  >
    <router-link
      :to="{ name: 'app_band_index' }"
      aria-labelledby="home-member-band-strip-title"
      class="flex items-center gap-3.5"
      @click="openCreateDialogOnFollow"
    >
      <span class="size-8 shrink-0 rounded-lg bg-primary-600 dark:bg-primary-400" aria-hidden="true" />
      <div class="flex flex-col gap-0.5">
        <h2 id="home-member-band-strip-title" class="m-0 text-base font-semibold text-surface-900 dark:text-surface-0">
          {{ t('home.member.band_space_strip.title') }}
        </h2>
        <p class="m-0 text-sm text-surface-600 dark:text-surface-300">
          {{ t('home.member.band_space_strip.intro') }}
        </p>
      </div>
      <i class="pi pi-chevron-right ml-auto text-xs text-surface-500 dark:text-surface-400" aria-hidden="true" />
    </router-link>
  </section>
  <HomeMemberPanel v-else :title="t('home.member.band_space_strip.title')">
    <p class="m-0 -mt-3 text-sm text-surface-600 dark:text-surface-300">
      {{ t('home.member.band_space_strip.intro') }}
    </p>
    <div class="flex flex-wrap gap-2">
      <Button
        as="router-link"
        :to="{ name: 'app_band_index' }"
        :label="t('home.member.band_space_strip.create')"
        icon="pi pi-plus"
        size="small"
        @click="openCreateDialogOnFollow"
      />
      <Button
        as="router-link"
        :to="{ name: 'app_band_space_presentation' }"
        :label="t('home.member.band_space_strip.discover')"
        severity="secondary"
        outlined
        size="small"
      />
    </div>
  </HomeMemberPanel>
</template>

<script setup>
import Button from 'primevue/button'
import { useI18n } from 'vue-i18n'
import { useIsPhone } from '../../../composables/useIsPhone.js'
import { useBandSpaceCreateLink } from '../../../composables/useStartBandSpaceCreate.js'
import HomeMemberPanel from './HomeMemberPanel.vue'

/**
 * The Band Space for a member who has none yet (#1078): a panel beside the ads, and one line at the end
 * of the page on a phone, where the page places it (#1608).
 */
const { t } = useI18n()
const isPhone = useIsPhone()
const openCreateDialogOnFollow = useBandSpaceCreateLink()
</script>
