<template>
  <div class="flex items-center justify-center px-6 py-10 text-center">
    <div class="max-w-md">
      <i class="pi pi-comments text-[2rem]! text-surface-500 dark:text-surface-400" aria-hidden="true" />
      <h2 class="m-0 mt-3 text-lg font-semibold text-surface-900 dark:text-surface-0">
        {{ t('message.empty_inbox.title') }}
      </h2>
      <p class="m-0 mt-1 text-surface-600 dark:text-surface-300">{{ t('message.empty_inbox.text') }}</p>
      <Button
        as="router-link"
        :to="{ name: 'app_search_musician' }"
        :label="t('message.empty_inbox.find_musicians')"
        icon="pi pi-search"
        class="mt-5"
      />
    </div>
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import { useI18n } from 'vue-i18n'

/** « Messages » with no conversation at all: nothing to select, so the way to a first one. */
const { t } = useI18n()
</script>
