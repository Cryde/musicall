import assert from 'node:assert/strict'
import { beforeEach, describe, it } from 'node:test'
import { createOffDockRowsSync } from './offDockRowsSync.js'
import { rowMatcher } from './stagePlotRowSections.js'

const row = (elementId, name) => ({ element_id: elementId, name })

/** A server holding the rider's sections, which refuses a save over a revision it has moved past. */
function fakeServer(sections) {
  const server = {
    sections,
    saves: [],
    reloads: [],
    /** Holds the next save until `release()`. */
    hold() {
      let release
      server.held = new Promise((resolve) => {
        release = resolve
      })

      return () => release()
    },
    /** As another member saving: new rows under a new revision. */
    saveElsewhere(id, rows) {
      const section = server.sections.find((candidate) => candidate.id === id)
      section.rows = rows
      section.revision++
    }
  }

  server.read = () => server.sections.map((section) => structuredClone(section))
  server.save = async ({ id }, rows, revision) => {
    server.saves.push({ id, rows, revision })
    const held = server.held
    server.held = null
    await held
    const section = server.sections.find((candidate) => candidate.id === id)
    if (section.revision !== revision) {
      throw Object.assign(new Error('Modifié par un autre membre'), { status: 409 })
    }
    section.rows = rows
    section.revision++

    return section.revision
  }
  server.reload = async ({ id }) => {
    server.reloads.push(id)
  }

  return server
}

describe('createOffDockRowsSync', () => {
  let server
  let rowsById
  let refused
  let replacedCount
  let sync

  beforeEach(() => {
    server = fakeServer([
      {
        id: 'acoustic',
        title: 'Patch acoustique',
        revision: 4,
        rows: {
          inputs: [row('kit', 'KICK'), row('voice', 'LEAD VOX')],
          outputs: [row('kit', 'IEM')]
        }
      },
      {
        id: 'spare',
        title: 'Backline de secours',
        revision: 1,
        rows: { backline: [row('amp', 'Ampli')] }
      }
    ])
    rowsById = {}
    refused = []
    replacedCount = 0
    sync = createOffDockRowsSync({
      rowsById,
      serverSections: server.read,
      save: server.save,
      reload: server.reload,
      onRefused: (section, error) => refused.push([section.title, error.message]),
      onReplaced: () => replacedCount++
    })
    sync.reconcile()
  })

  it('starts from the rows the server holds', () => {
    assert.deepEqual(Object.keys(rowsById), ['acoustic', 'spare'])
    assert.deepEqual(rowsById.spare, { backline: [row('amp', 'Ampli')] })
  })

  it("removes an element's rows and saves only the sections that held some, over their revision", async () => {
    await sync.removeRows(rowMatcher(['kit']))

    assert.deepEqual(server.saves, [
      {
        id: 'acoustic',
        rows: { inputs: [row('voice', 'LEAD VOX')], outputs: [] },
        revision: 4
      }
    ])
    assert.deepEqual(rowsById.acoustic, { inputs: [row('voice', 'LEAD VOX')], outputs: [] })
    assert.equal(server.sections[0].revision, 5)
    assert.equal(replacedCount, 0)
  })

  it('puts the rows back on an undo, over the revision the removal left', async () => {
    const before = structuredClone(rowsById)
    await sync.removeRows(rowMatcher(['kit']))

    await sync.restore(before)

    assert.deepEqual(server.saves[1], { id: 'acoustic', rows: before.acoustic, revision: 5 })
    assert.deepEqual(server.sections[0].rows, before.acoustic)
    assert.equal(replacedCount, 0)
  })

  it('saves nothing for a step that leaves the rows as they are', async () => {
    await sync.restore(structuredClone(rowsById))
    await sync.removeRows(rowMatcher(['stool']))

    assert.deepEqual(server.saves, [])
  })

  it('sends a change made during a save once it is answered, over the new revision', async () => {
    const before = structuredClone(rowsById)
    const release = server.hold()
    const removal = sync.removeRows(rowMatcher(['kit']))
    const undo = sync.restore(before)
    release()
    await Promise.all([removal, undo])

    assert.deepEqual(
      server.saves.map(({ revision }) => revision),
      [4, 5]
    )
    assert.deepEqual(server.sections[0].rows, before.acoustic)
    assert.deepEqual(refused, [])
  })

  it('reads a refused section again, leaves it as the server holds it and says so', async () => {
    server.saveElsewhere('acoustic', { inputs: [row('kit', 'KICK IN')], outputs: [] })

    await sync.removeRows(rowMatcher(['kit']))

    assert.deepEqual(server.reloads, ['acoustic'])
    assert.deepEqual(refused, [['Patch acoustique', 'Modifié par un autre membre']])
    assert.deepEqual(rowsById.acoustic, { inputs: [row('kit', 'KICK IN')], outputs: [] })
    assert.equal(replacedCount, 1)
  })

  it('takes the rows another member saved, and the next save goes over their revision', async () => {
    server.saveElsewhere('acoustic', { inputs: [row('kit', 'KICK IN')], outputs: [] })

    sync.follow()
    await sync.removeRows(rowMatcher(['kit']))

    assert.equal(replacedCount, 1)
    assert.deepEqual(server.saves, [
      { id: 'acoustic', rows: { inputs: [], outputs: [] }, revision: 5 }
    ])
  })

  it('waits for the answer of a save before following the server', async () => {
    const release = server.hold()
    const removal = sync.removeRows(rowMatcher(['kit']))
    server.sections[0].revision = 99

    sync.follow()

    assert.equal(replacedCount, 0)
    release()
    await removal
    assert.deepEqual(refused, [['Patch acoustique', 'Modifié par un autre membre']])
  })

  it('lets go of a section the dock now shows, and takes one it no longer shows', () => {
    const electric = {
      id: 'electric',
      title: 'Patch électrique',
      revision: 2,
      rows: { inputs: [] }
    }
    server.sections = [electric, server.sections[1]]

    sync.follow()

    assert.deepEqual(Object.keys(rowsById).sort(), ['electric', 'spare'])
    assert.deepEqual(rowsById.electric, { inputs: [] })
    assert.equal(replacedCount, 1)
  })
})
