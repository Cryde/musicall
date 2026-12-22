import { defineStore } from 'pinia'
import { computed, readonly, ref } from 'vue'
import bandSpaceTechRidersApi from '../../api/bandSpace/band-space-tech-riders.js'
import { i18n } from '../../i18n/index.js'
import { perLocaleLoader } from '../../utils/perLocaleLoader.js'
import { asRiderLanguage } from '../../utils/riderLanguage.js'
import { aggregateSaveStatus } from '../../utils/riderWorkspace.js'

export const useBandTechRidersStore = defineStore('bandTechRiders', () => {
  // Two lists rather than one filtered list, because the rider switcher shows live riders
  // and an "Archives" group at the same time. A band has a handful of riders and the
  // collection is unpaginated, so fetching both costs two small requests on module load.
  const liveRiders = ref([])
  const archivedRiders = ref([])
  const activeTechRider = ref(null)
  // Per item: 'pending' (edited, waiting on the debounce), 'saving', 'saved', or 'error' with the
  // server's message. Every editor reports here, autosaving or not, so the page can show one status.
  const itemSaveStates = ref({})
  const isLoading = ref(false)
  const isLoadingActive = ref(false)
  const loadError = ref(null)

  // Which space the riders belong to, so a fetch can tell "same space, refresh" from
  // "different space, the data on hand is somebody else's".
  const loadedBandSpaceId = ref(null)

  // Guards against a slow response landing after a newer one and overwriting it.
  let listRequestId = 0
  let activeRequestId = 0
  let reorderRequestId = 0
  // Per item, not one counter: two items save independently and must not cancel each other.
  const contentRequestIds = new Map()

  /** What the open rider is written in (#1498): its PDF and the rows its stage plot adds. */
  const activeRiderLanguage = computed(() => asRiderLanguage(activeTechRider.value?.language))

  const stagePlotIcons = ref([])
  const stagePlotIconsBySlug = computed(() =>
    Object.fromEntries(stagePlotIcons.value.map((icon) => [icon.slug, icon]))
  )

  async function fetchRiders(bandSpaceId) {
    if (bandSpaceId !== loadedBandSpaceId.value) {
      liveRiders.value = []
      archivedRiders.value = []
      loadedBandSpaceId.value = bandSpaceId
    }

    const requestId = ++listRequestId
    isLoading.value = liveRiders.value.length === 0 && archivedRiders.value.length === 0
    loadError.value = null

    try {
      const [live, archived] = await Promise.all([
        bandSpaceTechRidersApi.getTechRiders(bandSpaceId, { archived: false }),
        bandSpaceTechRidersApi.getTechRiders(bandSpaceId, { archived: true })
      ])
      if (requestId !== listRequestId) return
      liveRiders.value = live
      archivedRiders.value = archived
    } catch (e) {
      if (requestId !== listRequestId) return
      loadError.value = e.message
      liveRiders.value = []
      archivedRiders.value = []
    } finally {
      if (requestId === listRequestId) {
        isLoading.value = false
      }
    }
  }

  async function fetchActive(bandSpaceId, riderId) {
    const requestId = ++activeRequestId
    isLoadingActive.value = true
    loadError.value = null

    try {
      const result = await bandSpaceTechRidersApi.getTechRider(bandSpaceId, riderId)
      if (requestId !== activeRequestId) return
      activeTechRider.value = result
    } catch (e) {
      if (requestId !== activeRequestId) return
      loadError.value = e.message
      activeTechRider.value = null
    } finally {
      if (requestId === activeRequestId) {
        isLoadingActive.value = false
      }
    }
  }

  async function createTechRider(bandSpaceId, name, language) {
    const created = await bandSpaceTechRidersApi.createTechRider(bandSpaceId, { name, language })
    liveRiders.value = [created, ...liveRiders.value]
    return created
  }

  /** `changes` holds the name, the language (#1498) or both: a field left out is kept. */
  async function updateTechRider(bandSpaceId, riderId, changes) {
    const updated = await bandSpaceTechRidersApi.updateTechRider(bandSpaceId, riderId, changes)
    const replace = (rider) => (rider.id === riderId ? updated : rider)
    liveRiders.value = liveRiders.value.map(replace)
    archivedRiders.value = archivedRiders.value.map(replace)
    if (activeTechRider.value?.id === riderId) {
      activeTechRider.value = updated
    }
    return updated
  }

  /**
   * Archiving and restoring move the rider between the two lists. The open rider is kept
   * open either way: the view shows the archived state and offers the way back, so
   * dropping it would hide the result of the action just taken.
   */
  async function archiveTechRider(bandSpaceId, riderId) {
    await bandSpaceTechRidersApi.archiveTechRider(bandSpaceId, riderId)
    const archived = liveRiders.value.find((rider) => rider.id === riderId)
    liveRiders.value = liveRiders.value.filter((rider) => rider.id !== riderId)
    if (archived) {
      archivedRiders.value = [
        { ...archived, archive_datetime: new Date().toISOString() },
        ...archivedRiders.value
      ]
    }
    if (activeTechRider.value?.id === riderId) {
      activeTechRider.value = {
        ...activeTechRider.value,
        archive_datetime: new Date().toISOString()
      }
    }
  }

  async function unarchiveTechRider(bandSpaceId, riderId) {
    const restored = await bandSpaceTechRidersApi.unarchiveTechRider(bandSpaceId, riderId)
    archivedRiders.value = archivedRiders.value.filter((rider) => rider.id !== riderId)
    liveRiders.value = [restored, ...liveRiders.value]
    if (activeTechRider.value?.id === riderId) {
      activeTechRider.value = restored
    }
    return restored
  }

  /**
   * What the app wrote in `rider`, in another language (#1521). The rules of the stage plot come with
   * it, so they are only loaded here.
   */
  async function translationsOf(rider, language) {
    const [{ riderTranslations }] = await Promise.all([
      import('../../utils/riderTranslation.js'),
      loadStagePlotIcons()
    ])

    return riderTranslations(rider, stagePlotIconsBySlug.value, language)
  }

  /**
   * The copy is always live, even from an archived source, so it joins the live list regardless of
   * which list the original was in. The source is read again rather than taken from the open rider:
   * another member may have switched its language, or saved rows whose ids the server no longer knows.
   */
  async function duplicateTechRider(bandSpaceId, riderId, name, language) {
    const source = await bandSpaceTechRidersApi.getTechRider(bandSpaceId, riderId)
    const copy = { name, language }
    if (source.language !== language) copy.translations = await translationsOf(source, language)

    const created = await bandSpaceTechRidersApi.duplicateTechRider(bandSpaceId, riderId, copy)
    liveRiders.value = [created, ...liveRiders.value]

    return created
  }

  /**
   * Items live on activeTechRider and every mutation returns the updated rider, so the
   * open document stays the single source the editor renders from.
   */
  function replaceItem(updated) {
    if (!activeTechRider.value) return
    activeTechRider.value = {
      ...activeTechRider.value,
      items: activeTechRider.value.items.map((item) => (item.id === updated.id ? updated : item))
    }
  }

  /** A new section lands at the end of the outline, as the server places it. */
  function appendItem(riderId, item) {
    if (activeTechRider.value?.id !== riderId) return
    activeTechRider.value = {
      ...activeTechRider.value,
      items: [...activeTechRider.value.items, item],
      item_count: activeTechRider.value.item_count + 1
    }
  }

  async function createItem(bandSpaceId, riderId, { title, type = 'text' }) {
    const created = await bandSpaceTechRidersApi.createItem(bandSpaceId, riderId, { title, type })
    appendItem(riderId, created)
    return created
  }

  async function copyItem(bandSpaceId, riderId, sourceItemId) {
    const copied = await bandSpaceTechRidersApi.copyItem(bandSpaceId, riderId, sourceItemId)
    appendItem(riderId, copied)
    return copied
  }

  async function renameItem(bandSpaceId, riderId, itemId, title) {
    replaceItem(await bandSpaceTechRidersApi.updateItem(bandSpaceId, riderId, itemId, { title }))
  }

  /**
   * Guarded per item, the same way reorderItems is, because a contacts item has two writers: the
   * note autosaves on a debounce while the emails switch saves immediately. Both send the whole
   * `content`, so a slow note save landing after a newer toggle would put the old flag back on
   * screen. That is worth guarding for its own sake here, since the flag decides whether four
   * people's addresses appear on a document sent to strangers.
   */
  async function saveItemContent(bandSpaceId, riderId, itemId, content) {
    const requestId = (contentRequestIds.get(itemId) ?? 0) + 1
    contentRequestIds.set(itemId, requestId)

    const updated = await bandSpaceTechRidersApi.updateItem(bandSpaceId, riderId, itemId, {
      content
    })

    // A stale answer is dropped rather than applied. The newer request is already in flight and
    // its answer is the one that matches what the user last asked for.
    if (contentRequestIds.get(itemId) !== requestId) return

    replaceItem(updated)
  }

  async function setItemFile(bandSpaceId, riderId, itemId, fileId) {
    replaceItem(
      await bandSpaceTechRidersApi.updateItem(bandSpaceId, riderId, itemId, { file_id: fileId })
    )
  }

  /**
   * `revision` comes from the editor, the one of the rows it shows: one read from the store could
   * be newer than those rows, and the save would then overwrite what changed in between.
   */
  async function savePatchList(bandSpaceId, riderId, itemId, grid, revision) {
    const saved = await bandSpaceTechRidersApi.savePatchList(
      bandSpaceId,
      riderId,
      itemId,
      grid,
      revision
    )
    replaceItem(saved)

    return saved
  }

  /** As savePatchList, for a backline section (#1467). */
  async function saveBackline(bandSpaceId, riderId, itemId, rows, revision) {
    const saved = await bandSpaceTechRidersApi.saveBackline(
      bandSpaceId,
      riderId,
      itemId,
      rows,
      revision
    )
    replaceItem(saved)

    return saved
  }

  /** One section read again, without the page's loading state that would unmount every editor. */
  async function reloadItem(bandSpaceId, riderId, itemId) {
    const item = await bandSpaceTechRidersApi.getItem(bandSpaceId, riderId, itemId)
    replaceItem(item)

    return item
  }

  async function saveStagePlot(bandSpaceId, riderId, itemId, plot) {
    replaceItem(await bandSpaceTechRidersApi.saveStagePlot(bandSpaceId, riderId, itemId, plot))
  }

  /**
   * The icon catalogue is static application data, named in the interface's language, so it is
   * fetched once per language and shared by every plot editor on the page. A locale switch remounts
   * the page, whose editor then loads the new language's names.
   */
  const loadStagePlotIcons = perLocaleLoader({
    fetch: () => bandSpaceTechRidersApi.getStagePlotIcons(),
    activeLocale: () => i18n.global.locale.value,
    apply: (icons) => {
      stagePlotIcons.value = icons
    }
  })

  async function setItemIncluded(bandSpaceId, riderId, itemId, isIncluded) {
    replaceItem(
      await bandSpaceTechRidersApi.updateItem(bandSpaceId, riderId, itemId, {
        is_included: isIncluded
      })
    )
  }

  async function deleteItem(bandSpaceId, riderId, itemId) {
    await bandSpaceTechRidersApi.deleteItem(bandSpaceId, riderId, itemId)
    // Whatever it was waiting on or refused is gone with it, and would otherwise hold the header on
    // « Erreur » and keep the leave-page prompt firing for a section that no longer exists.
    clearItemSaveState(itemId)
    if (activeTechRider.value?.id !== riderId) return
    activeTechRider.value = {
      ...activeTechRider.value,
      items: activeTechRider.value.items.filter((item) => item.id !== itemId),
      item_count: Math.max(0, activeTechRider.value.item_count - 1)
    }
  }

  /**
   * Applies the new order locally first so the list does not jump while the request is in
   * flight, then restores the previous order if the server refuses it.
   */
  async function reorderItems(bandSpaceId, riderId, orderedIds) {
    if (activeTechRider.value?.id !== riderId) return

    // Two quick Monter clicks are two independently valid full-order payloads, so the server
    // keeps whichever lands last while the client shows whichever was sent last. Without this
    // guard those can disagree, silently, until a reload.
    const requestId = ++reorderRequestId
    const previous = activeTechRider.value.items
    const byId = new Map(previous.map((item) => [item.id, item]))
    const reordered = orderedIds
      .map((id, index) => {
        const item = byId.get(id)
        return item ? { ...item, position: index } : null
      })
      .filter(Boolean)

    activeTechRider.value = { ...activeTechRider.value, items: reordered }

    try {
      await bandSpaceTechRidersApi.reorderItems(
        bandSpaceId,
        riderId,
        orderedIds.map((id, index) => ({ id, position: index }))
      )
    } catch (e) {
      // Only the newest attempt may roll back: an older failure must not undo a newer,
      // successful order.
      if (requestId === reorderRequestId) {
        activeTechRider.value = { ...activeTechRider.value, items: previous }
      }
      throw e
    }
  }

  /**
   * `retry` is what the header's « Réessayer » runs for an item in error: the editor that failed
   * knows what to send again, the page does not.
   */
  function setItemSaveState(itemId, state, message = null, retry = null) {
    itemSaveStates.value = { ...itemSaveStates.value, [itemId]: { state, message, retry } }
  }

  /** One status for the whole rider, as the header shows it. */
  const saveStatus = computed(() =>
    aggregateSaveStatus(Object.values(itemSaveStates.value).map(({ state }) => state))
  )

  /** Sends again every refused save that can be sent again. */
  function retryRefusedSaves() {
    for (const { state, retry } of Object.values(itemSaveStates.value)) {
      if (state === 'error' && retry) retry()
    }
  }

  function clearItemSaveState(itemId) {
    if (!(itemId in itemSaveStates.value)) return
    const { [itemId]: _cleared, ...rest } = itemSaveStates.value
    itemSaveStates.value = rest
  }

  /** Every editor starts from the server's state, so states left by a previous visit mean nothing. */
  function forgetSaveStates() {
    itemSaveStates.value = {}
  }

  function saveStateFor(itemId) {
    return itemSaveStates.value[itemId] ?? null
  }

  /** Anything the server has not confirmed yet: what a closed tab or an F5 would take with it. */
  const hasUnconfirmedEdits = computed(() =>
    Object.values(itemSaveStates.value).some(({ state }) => state !== 'saved')
  )

  /**
   * Edits no save will ever carry: refused by the server, or failing a check the editor runs first.
   * Leaving the page, or switching rider, unmounts every editor, and each one flushes what is still
   * waiting on its debounce on the way out. These are the only edits that are actually lost.
   */
  const refusedItemIds = computed(() =>
    Object.entries(itemSaveStates.value)
      .filter(([, { state }]) => state === 'error')
      .map(([itemId]) => itemId)
  )

  /**
   * Asks once, and only when there is something to lose. Returns true when it is safe to carry
   * on, so callers read as `if (!confirmDiscardingEdits()) return`.
   */
  function confirmDiscardingEdits() {
    if (refusedItemIds.value.length === 0) return true

    const confirmed = window.confirm(
      i18n.global.t('band_space_tech_rider.page.unsaved_edits_confirm')
    )
    if (confirmed) {
      itemSaveStates.value = {}
    }

    return confirmed
  }

  /** Looks in both lists, so a remembered id resolves whether or not it has been archived. */
  function findRider(riderId) {
    return (
      liveRiders.value.find((rider) => rider.id === riderId) ??
      archivedRiders.value.find((rider) => rider.id === riderId) ??
      null
    )
  }

  function clearActive() {
    activeTechRider.value = null
    contentRequestIds.clear()
    // The editors holding these edits are about to be destroyed, so keeping their states would
    // leave the guard warning about changes that no longer exist anywhere.
    itemSaveStates.value = {}
    activeRequestId++
  }

  function clear() {
    liveRiders.value = []
    archivedRiders.value = []
    loadedBandSpaceId.value = null
    loadError.value = null
    listRequestId++
    clearActive()
  }

  return {
    liveRiders: readonly(liveRiders),
    archivedRiders: readonly(archivedRiders),
    activeTechRider: readonly(activeTechRider),
    activeRiderLanguage,
    hasUnconfirmedEdits,
    saveStatus,
    refusedItemIds,
    stagePlotIcons: readonly(stagePlotIcons),
    stagePlotIconsBySlug,
    isLoading: readonly(isLoading),
    isLoadingActive: readonly(isLoadingActive),
    loadError: readonly(loadError),
    fetchRiders,
    fetchActive,
    createTechRider,
    updateTechRider,
    archiveTechRider,
    unarchiveTechRider,
    duplicateTechRider,
    createItem,
    copyItem,
    renameItem,
    saveItemContent,
    savePatchList,
    saveBackline,
    reloadItem,
    saveStagePlot,
    loadStagePlotIcons,
    setItemFile,
    setItemIncluded,
    setItemSaveState,
    retryRefusedSaves,
    clearItemSaveState,
    forgetSaveStates,
    saveStateFor,
    confirmDiscardingEdits,
    deleteItem,
    reorderItems,
    findRider,
    clearActive,
    clear
  }
})
