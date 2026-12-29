<template>
  <Menu
    ref="menu"
    :model="model"
    :pt="DANGER_MENU_PT"
    popup
    class="text-sm"
    :aria-label="t('message.actions.open')"
    @hide="emit('hide', message.id)"
  >
    <template #start>
      <time
        :datetime="message.creation_datetime"
        class="block px-3 pt-2 pb-1 text-xs text-surface-600 dark:text-surface-400"
      >
        {{ absoluteDate(message.creation_datetime) }}
      </time>
    </template>
  </Menu>
</template>

<script setup>
import Menu from 'primevue/menu'
import { computed, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { DANGER_MENU_PT } from '../../constants/dangerMenu.js'
import absoluteDate from '../../helper/date/absolute-date.js'

/** The « ⋮ » menu of a message: when it was sent, then messageMenuItems(). The conversation does the work. */
const props = defineProps({
  message: { type: Object, required: true },
  items: { type: Array, required: true }
})

const emit = defineEmits(['act', 'hide'])

const { t } = useI18n()
const menu = useTemplateRef('menu')

const model = computed(() =>
  props.items.flatMap(({ key, icon, labelKey, isDanger, isDisabled }, index) => {
    const item = {
      label: t(labelKey),
      icon: `pi ${icon}`,
      danger: isDanger,
      disabled: isDisabled,
      command: () => emit('act', key)
    }

    return key === 'delete' && index > 0 ? [{ separator: true }, item] : [item]
  })
)

defineExpose({
  show: (button) => menu.value.show({ currentTarget: button }),
  hide: () => menu.value.hide()
})
</script>
