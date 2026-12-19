import { rowsWithout } from './stagePlotRowSections.js'

/**
 * The rows of the patch lists and backlines the stage plot's dock does not show, kept in step with
 * the server (#1486). Deleting an element takes its rows out of them and an undo puts them back, so
 * they are saved as soon as they change: each whole, over the revision its rows were read at, as
 * its own editor saves it (#1493).
 *
 * A section is read as `{ id, title, rows, revision }`, its rows by list as its PUT takes them.
 *
 * @param {object}   options
 * @param {object}   options.rowsById       the rows the plot's history holds, by section id: reactive
 *                                          in the page, so the history follows them
 * @param {function} options.serverSections () => the sections as the server last gave them
 * @param {function} options.save           (section, rows, revision) => Promise of the new revision
 * @param {function} options.reload         (section) => Promise, once the section is read again
 * @param {function} options.onRefused      (section, error) => void, its rows left as they were
 * @param {function} options.onReplaced     () => void, rows replaced by the server's
 */
export function createOffDockRowsSync({
  rowsById,
  serverSections,
  save,
  reload,
  onRefused,
  onReplaced
}) {
  /** Each section's revision, the rows the server holds as last read, and whether it is saving. */
  const syncs = new Map()

  function seed(section) {
    rowsById[section.id] = section.rows
    syncs.set(section.id, {
      revision: section.revision,
      saved: JSON.stringify(section.rows),
      isSaving: false
    })
  }

  /**
   * Takes the server's sections: one the dock now shows or that is deleted leaves, a new one comes,
   * rows another member changed replace these. A section being saved waits for its answer. Returns
   * whether any rows were replaced.
   */
  function reconcile() {
    const sections = serverSections()
    let replaced = false
    for (const id of Object.keys(rowsById)) {
      if (sections.some((section) => section.id === id)) continue
      delete rowsById[id]
      syncs.delete(id)
      replaced = true
    }
    for (const section of sections) {
      const sync = syncs.get(section.id)
      if (sync?.isSaving) continue
      const serverRows = JSON.stringify(section.rows)
      // The answer to a save of these rows, or the same rows saved again elsewhere.
      if (sync && serverRows === JSON.stringify(rowsById[section.id])) {
        sync.revision = section.revision
        sync.saved = serverRows
        continue
      }
      seed(section)
      replaced = true
    }

    return replaced
  }

  /** As `reconcile`, saying when the rows were replaced. */
  function follow() {
    if (reconcile()) onReplaced()
  }

  /**
   * Saves a section until the server holds its rows: rows changed again during a save are sent once
   * it is answered, over the revision that answer carries.
   */
  async function send(section) {
    const sync = syncs.get(section.id)
    if (!sync || sync.isSaving) return

    sync.isSaving = true
    try {
      // While the section is still off the dock: once the dock shows it, its own editor saves it.
      while (syncs.get(section.id) === sync) {
        const sent = JSON.stringify(rowsById[section.id])
        if (sent === sync.saved) break

        sync.revision = await save(section, JSON.parse(sent), sync.revision)
        sync.saved = sent
      }
    } catch (error) {
      try {
        await reload(section)
      } catch {
        // The rows read last stand for the server's until the rider is read again.
      }
      onRefused(section, error)
    } finally {
      sync.isSaving = false
      follow()
    }
  }

  /** Sets a section's rows and saves them. */
  function change(section, rows) {
    rowsById[section.id] = rows

    return send(section)
  }

  /** Removes the rows `test(row, list)` accepts from every section, and saves those it changed. */
  function removeRows(test) {
    return Promise.all(
      serverSections().flatMap((section) => {
        const kept = rowsById[section.id] && rowsWithout(rowsById[section.id], test)

        return kept ? [change(section, kept)] : []
      })
    )
  }

  /** Puts back rows the history held, by section id, and saves the sections they change. */
  function restore(byId) {
    return Promise.all(
      serverSections().flatMap((section) => {
        const rows = byId[section.id]
        const isChange =
          rows &&
          rowsById[section.id] &&
          JSON.stringify(rows) !== JSON.stringify(rowsById[section.id])

        return isChange ? [change(section, rows)] : []
      })
    )
  }

  return { reconcile, follow, removeRows, restore }
}
