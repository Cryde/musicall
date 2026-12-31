<template>
  <Button
    :id="buttonId"
    icon="pi pi-plus"
    severity="secondary"
    outlined
    class="shrink-0 pointer-coarse:size-11!"
    :aria-label="t('band_space_chat.composer_menu.open')"
    :aria-haspopup="isBelowMd ? 'dialog' : 'menu'"
    :disabled="disabled"
    @click="open"
  />

  <BottomSheet
    v-if="isBelowMd"
    v-model:visible="isSheetOpen"
    :title="t('band_space_chat.composer_menu.open')"
    @after-hide="sheetAction.onAfterHide"
  >
    <SheetAction v-for="item in items" :key="item.icon" :icon="item.icon" @click="runFromSheet(item)">
      <span class="flex flex-col">
        {{ item.label }}
        <small v-if="item.hint" class="text-[0.8125rem] text-surface-600 dark:text-surface-400">{{ item.hint }}</small>
      </span>
    </SheetAction>
  </BottomSheet>

  <Menu v-else ref="menu" :model="items" popup>
    <template #item="{ item, props: itemProps }">
      <a v-bind="itemProps.action" class="flex items-center gap-3">
        <i :class="['pi', item.icon, 'w-5 text-center']" aria-hidden="true" />
        <span class="flex flex-col">
          {{ item.label }}
          <small v-if="item.hint" class="text-[0.8125rem] text-surface-600 dark:text-surface-400">{{ item.hint }}</small>
        </span>
      </a>
    </template>
  </Menu>
</template>

<script setup>
import Button from 'primevue/button'
import Menu from 'primevue/menu'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useActionAfterSheetHide } from '../../../composables/useActionAfterSheetHide.js'
import { useIsBelowMd } from '../../../composables/useIsPhone.js'
import BottomSheet from '../../Global/BottomSheet.vue'
import SheetAction from '../../Global/SheetAction.vue'

/** « + » in the composer (#1644): what a message can carry besides its text. A sheet on a phone. */
const props = defineProps({
  /** For the composer to give it the focus back. */
  buttonId: { type: String, required: true },
  disabled: { type: Boolean, default: false }
})

const emit = defineEmits(['attach', 'photo', 'poll'])

const { t } = useI18n()
const isBelowMd = useIsBelowMd()
const menu = ref(null)
const isSheetOpen = ref(false)
const sheetAction = useActionAfterSheetHide(isSheetOpen)

const items = computed(() => [
  {
    icon: 'pi-paperclip',
    label: t('band_space_chat.composer_menu.attach'),
    hint: t('band_space_chat.composer_menu.attach_hint'),
    command: () => choose('attach')
  },
  {
    icon: 'pi-image',
    label: t('band_space_chat.composer_menu.photo'),
    needsGesture: true,
    command: () => choose('photo')
  },
  {
    icon: 'pi-chart-bar',
    label: t('band_space_chat.composer_menu.poll'),
    command: () => choose('poll')
  }
])

// The button takes the focus first: the entry is about to go, and the window it opens gives the focus back,
// as it closes, to what had it when it opened.
function choose(entry) {
  document.getElementById(props.buttonId)?.focus()
  emit(entry)
}

function open(event) {
  if (isBelowMd.value) isSheetOpen.value = true
  else menu.value.toggle(event)
}

function runFromSheet(item) {
  if (!item.needsGesture) {
    sheetAction.run(item.command)
    return
  }
  // In the tap itself, not once the sheet is gone: a browser opens a file picker only on a gesture.
  item.command()
  isSheetOpen.value = false
}
</script>
