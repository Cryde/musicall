<template>
  <section
    class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-2xl border border-surface-200 dark:border-surface-700 bg-surface-0 dark:bg-surface-900 p-4 sm:p-5"
    aria-labelledby="home-member-band-strip-title"
  >
    <!-- On a phone the whole strip is one tappable line to the create dialog, instead of two buttons. -->
    <component
      :is="isPhone ? RouterLink : 'div'"
      v-bind="isPhone ? { to: { name: 'app_band_index' }, 'aria-labelledby': 'home-member-band-strip-title', onClick: openCreateDialogOnFollow } : {}"
      class="flex items-center gap-3.5"
    >
      <span class="size-8 sm:size-10 shrink-0 rounded-lg sm:rounded-xl bg-primary-600 dark:bg-primary-400" aria-hidden="true" />
      <div class="flex flex-col gap-0.5">
        <h2 id="home-member-band-strip-title" class="m-0 text-base font-semibold text-surface-900 dark:text-surface-0">
          {{ t('home.member.band_space_strip.title') }}
        </h2>
        <p class="m-0 text-sm text-surface-600 dark:text-surface-300">
          {{ t('home.member.band_space_strip.intro') }}
        </p>
      </div>
      <i v-if="isPhone" class="pi pi-chevron-right ml-auto text-xs text-surface-500 dark:text-surface-400" aria-hidden="true" />
    </component>
    <div v-if="!isPhone" class="flex flex-wrap gap-2 shrink-0">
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
  </section>
</template>

<script setup>
import Button from 'primevue/button'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { useIsPhone } from '../../../composables/useIsPhone.js'
import { useBandSpaceCreateLink } from '../../../composables/useStartBandSpaceCreate.js'

/** The Band Space for a member who has none yet (#1078): one line, rather than a big empty card. */
const { t } = useI18n()
const isPhone = useIsPhone()
const openCreateDialogOnFollow = useBandSpaceCreateLink()
</script>
