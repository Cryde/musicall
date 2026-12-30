import { useToast } from 'primevue/usetoast'
import { defineAsyncComponent, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'

/** In place of a window that could not be downloaded: says so, and leaves, so the next click tries again. */
const UnavailableWindow = {
  inheritAttrs: false,
  emits: ['update:visible'],
  setup(_, { emit }) {
    const { t } = useI18n()
    const toast = useToast()
    onMounted(() => {
      toast.add({ severity: 'error', summary: t('errors.connection'), life: 5000 })
      emit('update:visible', null)
    })

    return () => null
  }
}

/**
 * A window downloaded the first time it opens (#1678). `v-model:visible` starts at null, and the window is
 * mounted with `v-if="… !== null"`.
 */
export function windowOnDemand(loader) {
  return defineAsyncComponent({ loader, errorComponent: UnavailableWindow })
}
