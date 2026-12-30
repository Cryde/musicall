import { useToast } from 'primevue/usetoast'
import { onScopeDispose, ref } from 'vue'

/** The group of the toast `ActionToast`, mounted in App.vue, draws. */
export const ACTION_TOAST_GROUP = 'action'

const LIFE_MS = 6500

/**
 * A toast that says what just happened and offers the one action that goes with it, « Annuler »
 * after a removal for instance. The button shows while `isAvailable()` holds, which a reactive
 * read keeps up to date, on the page that showed it: the toast outlives the page. A newer one replaces it:
 * only the last action can still be taken back.
 */
export function useActionToast() {
  const toast = useToast()
  const isOnScreen = ref(true)
  onScopeDispose(() => {
    isOnScreen.value = false
  })

  return {
    /**
     * @param {string} detail the sentence
     * @param {{ label: string, run: function, isAvailable: function }} action
     * @param {{ raisedBy?: number }} options pixels, to clear what stands at the bottom of the page
     */
    show(detail, action, { raisedBy = 0 } = {}) {
      toast.removeGroup(ACTION_TOAST_GROUP)
      toast.add({
        group: ACTION_TOAST_GROUP,
        severity: 'contrast',
        detail,
        life: LIFE_MS,
        raisedBy,
        data: { ...action, isAvailable: () => isOnScreen.value && action.isAvailable() }
      })
    }
  }
}
