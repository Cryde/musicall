<template>
  <!-- Side by side, the title and the actions share a row and the sentence has the next one to itself:
       it can be long, or empty. -->
  <section class="flex flex-col gap-5 max-sm:flex-row max-sm:items-center max-sm:justify-between max-sm:gap-3 lg:grid lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center lg:gap-y-1.5">
    <div class="flex min-w-0 flex-col gap-1.5 lg:contents">
      <h1 :id="MEMBER_HOME_TITLE_ID" tabindex="-1" class="m-0 text-[1.75rem] sm:text-3xl lg:text-4xl font-semibold tracking-tight text-surface-900 dark:text-surface-0">
        {{ isWelcome ? t('home.member.welcome') : t('home.member.title') }}
      </h1>
      <!-- Its height is kept while the sentence waits, so the page does not move when it comes. -->
      <p class="max-sm:hidden m-0 min-h-7 [overflow-wrap:anywhere] lg:col-span-2 lg:row-start-2 text-lg text-surface-600 dark:text-surface-300">{{ intro }}</p>
    </div>
    <!-- On a phone the three actions wait behind one button, beside the title rather than three rows below it. -->
    <template v-if="isPhone">
      <Button
        ref="publishButton"
        :label="t('home.member.publish')"
        icon="pi pi-plus"
        :severity="isPostingSecondary ? 'secondary' : 'info'"
        :outlined="isPostingSecondary"
        size="small"
        aria-haspopup="menu"
        :aria-expanded="isPublishMenuOpen"
        :class="['min-h-10 shrink-0', isPostingSecondary && VISIBLE_BORDER]"
        @click="publishMenu.toggle($event)"
      />
      <!-- PrimeVue's popup does not tell its button whether it is open, so the state is kept here. -->
      <Menu ref="publishMenu" :model="publishItems" popup :pt="PHONE_MENU_PT" @show="isPublishMenuOpen = true" @hide="isPublishMenuOpen = false" />
    </template>
    <div v-else class="flex flex-wrap gap-2.5 lg:col-start-2 lg:row-start-1">
      <Button :label="t('home.member.post_announce')" icon="pi pi-plus" :severity="isPostingSecondary ? 'secondary' : 'info'" :outlined="isPostingSecondary" :class="isPostingSecondary && VISIBLE_BORDER" @click="$emit('post-announce')" />
      <Button :label="t('home.member.post_discovery')" icon="pi pi-plus" severity="secondary" outlined :class="VISIBLE_BORDER" @click="$emit('post-discovery')" />
      <Button :label="t('home.member.new_topic')" icon="pi pi-plus" severity="secondary" outlined :class="VISIBLE_BORDER" @click="$emit('new-topic')" />
    </div>
  </section>
</template>

<script setup>
import Button from 'primevue/button'
import Menu from 'primevue/menu'
import { computed, ref, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useIsPhone } from '../../../composables/useIsPhone.js'
import { MEMBER_HOME_TITLE_ID, PHONE_MENU_PT } from '../../../utils/memberHome.js'

// The theme's border is the grey of the page behind these buttons, which left them without one.
const VISIBLE_BORDER = '!border-surface-400 dark:!border-surface-500'

defineProps({
  /** The line under the title: empty until it is known, and when there is nothing to say. */
  intro: { type: String, default: '' },
  /** For a member who has told nothing about them yet. */
  isWelcome: { type: Boolean, default: false },
  /** While another block holds the page's main button, so that there is only one. */
  isPostingSecondary: { type: Boolean, default: false }
})

const emit = defineEmits(['post-announce', 'post-discovery', 'new-topic'])

const { t } = useI18n()
const isPhone = useIsPhone()

const publishButton = useTemplateRef('publishButton')
const publishMenu = useTemplateRef('publishMenu')
const isPublishMenuOpen = ref(false)
// The menu goes away with its rows, so the button takes the focus, which the dialog gives back when it closes.
function publish(event) {
  publishButton.value.$el.focus()
  emit(event)
}
const publishItems = computed(() => [
  {
    label: t('home.member.publish_menu.announce'),
    icon: 'pi pi-megaphone',
    command: () => publish('post-announce')
  },
  {
    label: t('home.member.publish_menu.discovery'),
    icon: 'pi pi-video',
    command: () => publish('post-discovery')
  },
  {
    label: t('home.member.publish_menu.topic'),
    icon: 'pi pi-comments',
    command: () => publish('new-topic')
  }
])
</script>
