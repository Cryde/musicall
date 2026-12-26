import { toValue } from 'vue'
import { useBandSpaceLiveRefresh } from './useBandSpaceLiveRefresh.js'
import { useResource } from './useResource.js'

/**
 * One read of a Band Space screen (`useResource`), kept live: read again quietly when another member
 * changes one of `modules` (#1157). A reconnect reads every screen again, which also recovers a read
 * that failed. Changing `bandSpaceId` reads nothing by itself: the caller calls `read()`.
 *
 * @param {object} options
 * @param {import('vue').MaybeRefOrGetter<string>} options.bandSpaceId
 * @param {string[]} options.modules BandSpaceModule values
 * @param {(bandSpaceId: string) => Promise<unknown>} options.load
 * @param {import('vue').MaybeRefOrGetter<boolean>} [options.enabled]
 * @param {import('vue').MaybeRefOrGetter<boolean>} [options.isBusy] holds the live reads, see useBandSpaceLiveRefresh
 */
export function useBandSpaceResource({ bandSpaceId, modules, load, enabled, isBusy = false }) {
  const resource = useResource(() => load(toValue(bandSpaceId)), { enabled })
  useBandSpaceLiveRefresh({
    bandSpaceId,
    modules,
    refresh: () => resource.read({ quiet: true }),
    isBusy
  })

  return resource
}
