import { nextTick, watch } from 'vue'
import { useBandTechRidersStore } from '../store/bandSpace/bandSpaceTechRiders.js'
import { useSnapshotAutosave } from './useSnapshotAutosave.js'

/**
 * The save loop of a rider section saved as a whole list by its own PUT: the patch list and the
 * backline (#1467). Both are written from the section and from the stage plot, so each save carries
 * the date of the rows on screen and a 409 reloads them.
 *
 * The editor keeps its rows and its errors; this keeps when they are seeded, saved and reloaded.
 *
 * @param {object}   options
 * @param {function} options.itemId          () => string
 * @param {function} options.isReadOnly      () => boolean
 * @param {function} options.serverList      () => the item's list as the API returns it, or null
 * @param {function} options.serverDate      () => the item's `update_datetime`
 * @param {function} options.listOf          (item) => that list on an item read again
 * @param {function} options.seedRows        (list) => void, the grid set from a list, its errors cleared
 * @param {function} options.serialise       () => string, the rows as they would be sent
 * @param {function} options.serialiseList   (list) => string, a server list in the same shape
 * @param {function} options.save            (payload, rowsDate) => Promise of the saved item
 * @param {function} options.reload          () => Promise of the item read again
 * @param {function} options.validate        () => string|null
 * @param {function} options.onSaved         () => void
 * @param {function} options.onRefused       (violations) => void
 * @param {function} options.onReseeded      () => void, the rows replaced by the server's
 * @param {import('vue').Ref} options.globalError
 */
export function useRiderRowsAutosave({
  itemId,
  isReadOnly,
  serverList,
  serverDate,
  listOf,
  seedRows,
  serialise,
  serialiseList,
  save,
  reload,
  validate,
  onSaved,
  onRefused,
  onReseeded,
  globalError
}) {
  const techRidersStore = useBandTechRidersStore()

  /**
   * The date of the rows on screen, sent with each save so the server can refuse one built on an
   * older read (#1466). It moves with the rows only: the store can hold a newer item than the rows
   * shown, and saving with its date would overwrite what changed in between.
   */
  let rowsDate = serverDate()

  function seedFrom(list, date) {
    seedRows(list)
    rowsDate = date
  }

  // Seeded before autosave takes its first snapshot, so a freshly opened grid reads as saved.
  seedFrom(serverList(), serverDate())

  const { markSaved, shouldReseed, isConfirmed, flush } = useSnapshotAutosave({
    itemId,
    isReadOnly,
    serialise,
    validate,
    // Cleared once the save is taken, not before it is sent: clearing first would make every
    // refusal look like a new error and drag the editor back to its tab each time.
    save: async (payload) => {
      const saved = await save(payload, rowsDate)
      rowsDate = saved.update_datetime
      onSaved()
    },
    onError: (e) => {
      if (e.isValidationError) {
        onRefused(e.violations ?? [])
        return e.violations?.[0]?.message ?? e.message
      }
      globalError.value = e.message
      if (e.status === 409) reloadAfterConflict(e.message)
      return e.message
    }
  })

  function seed(list = serverList(), date = serverDate()) {
    seedFrom(list, date)
    markSaved()
    onReseeded()
  }

  /**
   * Another member saved first, or the rider was archived: the list on screen is no longer what the
   * server holds, so it is read again and the server's message stays up to say what was lost.
   */
  async function reloadAfterConflict(message) {
    try {
      const item = await reload()
      seed(listOf(item), item.update_datetime)
    } catch {
      // The message already says the list changed. A retry would send the same stale date and be
      // refused again; the next refresh of the rider brings the list.
    }
    // The list now is the server's, or nothing on screen can be saved: either way nothing waits.
    techRidersStore.clearItemSaveState(itemId())
    // Reseeding swaps every row key, and the watch on the keys clears the messages after this tick.
    await nextTick()
    globalError.value = message
  }

  // Reseeds when the item is swapped, and when a save elsewhere replaces the rider. Never over an
  // edit still on its way, and never for the answer to our own save, which would rebuild every row
  // and take the cursor away mid-word. Server rows equal to the confirmed ones mean only the date
  // moved, for a rename or a toggle: the rows on screen take it.
  watch(
    () => [serverList(), serverDate()],
    () => {
      const serverRows = serialiseList(serverList())
      if (shouldReseed(serverRows)) {
        seed()
      } else if (isConfirmed(serverRows)) {
        rowsDate = serverDate()
      }
    }
  )

  watch(itemId, () => seed())

  return { flush }
}
