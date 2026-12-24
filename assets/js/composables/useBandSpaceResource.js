import { onMounted, reactive, toValue, watch } from 'vue'
import { useBandSpaceLiveRefresh } from './useBandSpaceLiveRefresh.js'

/**
 * One read of a Band Space screen, kept live: loaded on mount, read again quietly when another member
 * changes one of `modules` (#1157), and left as it is on screen when that quiet read fails. A reconnect
 * reads every screen again, which is also what recovers a read that failed.
 *
 * `enabled` false skips the request, for a read the member may not make (invitations are admin only)
 * or a module they do not see. The data goes when it turns false, and is read when it turns true.
 *
 * `set()` puts in data the screen already holds, such as an answer the server just returned, and
 * drops any read still on its way, which would otherwise land after it with the older state.
 *
 * @param {object} options
 * @param {import('vue').MaybeRefOrGetter<string>} options.bandSpaceId
 * @param {string[]} options.modules BandSpaceModule values
 * @param {(bandSpaceId: string) => Promise<unknown>} options.load
 * @param {import('vue').MaybeRefOrGetter<boolean>} [options.enabled]
 * @param {import('vue').MaybeRefOrGetter<boolean>} [options.isBusy] holds the live reads, see useBandSpaceLiveRefresh
 * @returns {{ data: unknown, isLoading: boolean, failed: boolean, set: (data: unknown) => void }} reactive
 */
export function useBandSpaceResource({
  bandSpaceId,
  modules,
  load,
  enabled = true,
  isBusy = false
}) {
  // Only the latest read may write: two can overlap, and the older one can answer last.
  let latestRead = 0

  const resource = reactive({
    data: null,
    isLoading: true,
    failed: false,
    set(data) {
      latestRead++
      resource.data = data
      resource.isLoading = false
    }
  })

  async function read({ quiet = false } = {}) {
    const thisRead = ++latestRead
    if (!toValue(enabled)) {
      Object.assign(resource, { data: null, isLoading: false, failed: false })
      return
    }
    if (!quiet) resource.isLoading = true
    try {
      const data = await load(toValue(bandSpaceId))
      if (thisRead !== latestRead) return
      resource.data = data
      resource.failed = false
    } catch {
      if (thisRead === latestRead && !quiet) resource.failed = true
    } finally {
      // A newer read or set() ends the loading itself.
      if (thisRead === latestRead) resource.isLoading = false
    }
  }

  useBandSpaceLiveRefresh({ bandSpaceId, modules, refresh: () => read({ quiet: true }), isBusy })
  onMounted(() => read())
  watch(
    () => toValue(enabled),
    () => read()
  )

  return resource
}
