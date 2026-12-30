<template>
  <!-- Over the messages rather than among them: showing up must not move what is being read. -->
  <div
    v-if="count > 0"
    class="pointer-events-none sticky bottom-2 z-10 mt-0! flex h-0 items-end justify-center"
  >
    <Button
      :label="t('message.list.new_below', count)"
      icon="pi pi-arrow-down"
      size="small"
      rounded
      class="pointer-events-auto shrink-0 shadow-md pointer-coarse:min-h-11!"
      @click="emit('show')"
    />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import { useI18n } from 'vue-i18n'

/** What others wrote below what the reader has on screen, at the end of the band chat or of a conversation. */
defineProps({
  count: { type: Number, required: true }
})

const emit = defineEmits(['show'])

const { t } = useI18n()
</script>
