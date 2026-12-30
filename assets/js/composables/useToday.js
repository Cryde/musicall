import { useNow } from '@vueuse/core'
import { startOfDay } from 'date-fns'
import { computed } from 'vue'

const CLOCK_MS = 60 * 1000

/**
 * The start of the reader's day, for what says « Aujourd'hui » and can stay on screen past midnight. A
 * number, so that nothing is drawn again before the day changes.
 *
 * @returns {import('vue').ComputedRef<number>}
 */
export function useToday() {
  const now = useNow({ interval: CLOCK_MS })

  return computed(() => startOfDay(now.value).getTime())
}
