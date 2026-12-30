import assert from 'node:assert/strict'
import { after, before, describe, it } from 'node:test'
import {
  isTaskOverdue,
  taskAttachmentFor,
  taskCardText,
  taskCardView,
  withTaskStatus
} from './chatTaskCard.js'

/**
 * What a task card in the chat shows (#1550), read from the `task` object of an attachment. « En
 * retard » is a calendar day comparison, so it runs in UTC and west of it. Run with `npm test`.
 */

const TASK = '3f2504e0-4f89-41d3-9a0c-0305e82c3301'
const OTHER_TASK = '9b2c1d00-4f89-41d3-9a0c-0305e82c3302'
const WEST_OF_UTC = 'America/Martinique'

function card(task = {}, attachment = {}) {
  return {
    type: 'task',
    target_id: TASK,
    label: "Réparer l'ampli",
    is_available: true,
    task: {
      status: 'in_progress',
      due_date: '2026-12-23',
      assignees: [],
      is_archived: false,
      can_change_status: true,
      ...task
    },
    ...attachment
  }
}

function assignee(name) {
  return { user_id: `id-${name}`, display_name: name, profile_picture_url: null }
}

function describeInTimeZone(timeZone, defineTests) {
  describe(`in ${timeZone}`, () => {
    const original = process.env.TZ
    before(() => {
      process.env.TZ = timeZone
    })
    after(() => {
      process.env.TZ = original
    })

    defineTests()
  })
}

for (const timeZone of ['UTC', WEST_OF_UTC]) {
  describeInTimeZone(timeZone, () => {
    describe('isTaskOverdue', () => {
      it('is late the day after its due date', () => {
        assert.equal(isTaskOverdue(card().task, new Date(2026, 11, 24, 0, 1)), true)
      })

      it('is not late on its due date, up to the last minute', () => {
        assert.equal(isTaskOverdue(card().task, new Date(2026, 11, 23, 23, 59)), false)
      })

      it('is never late once done', () => {
        assert.equal(isTaskOverdue(card({ status: 'done' }).task, new Date(2027, 0, 15)), false)
      })

      it('is never late without a due date', () => {
        assert.equal(isTaskOverdue(card({ due_date: null }).task, new Date(2027, 0, 15)), false)
      })
    })

    describe('taskCardView', () => {
      it('names the due date on its own day', () => {
        assert.equal(taskCardView(card().task, new Date(2026, 11, 20)).dueDate, '23 déc.')
      })
    })
  })
}

describe('isTaskOverdue on the reader’s calendar', () => {
  // 02:00 UTC on the 24th is still the 23rd in Martinique.
  const instant = new Date('2026-12-24T02:00:00Z')

  describeInTimeZone('UTC', () => {
    it('is late where the 24th has begun', () => {
      assert.equal(isTaskOverdue(card().task, instant), true)
    })
  })

  describeInTimeZone(WEST_OF_UTC, () => {
    it('is not late where it is still the 23rd', () => {
      assert.equal(isTaskOverdue(card().task, instant), false)
    })
  })
})

describe('taskCardView', () => {
  const now = new Date('2026-12-20T12:00:00Z')

  it('draws three avatars and counts the others', () => {
    const view = taskCardView(
      card({ assignees: ['Léa', 'Sam', 'Alex', 'Max', 'Jo'].map(assignee) }).task,
      now
    )

    assert.deepEqual(
      view.assignees.map((person) => person.display_name),
      ['Léa', 'Sam', 'Alex']
    )
    assert.equal(view.hiddenAssigneeCount, 2)
  })

  it('reads an undated, unassigned task', () => {
    assert.deepEqual(taskCardView(card({ due_date: null }).task, now), {
      assignees: [],
      hiddenAssigneeCount: 0,
      dueDate: null,
      isOverdue: false
    })
  })

  it('adds the year of a due date in another year', () => {
    assert.equal(taskCardView(card({ due_date: '2027-01-08' }).task, now).dueDate, '8 janv. 2027')
  })
})

describe('taskCardText', () => {
  it('says the status, the due date and who does it, everybody included', () => {
    const task = card({ assignees: ['Léa', 'Sam', 'Alex', 'Max'].map(assignee) })

    assert.equal(
      taskCardText(task, new Date('2026-12-20T12:00:00Z')),
      "Réparer l'ampli, En cours, Échéance 23 déc., Assignée à Léa, Sam, Alex, Max"
    )
  })

  it('says when it is late, or archived in place of its status', () => {
    const late = new Date('2026-12-28T12:00:00Z')

    assert.equal(
      taskCardText(card({ status: 'todo' }), late),
      "Réparer l'ampli, À faire, Échéance 23 déc., En retard"
    )
    assert.equal(
      taskCardText(card({ is_archived: true, due_date: null }), late),
      "Réparer l'ampli, Archivée"
    )
  })
})

describe('withTaskStatus', () => {
  it('updates every card of that task and leaves the rest alone', () => {
    const other = { id: 'm2', attachments: [card({}, { target_id: OTHER_TASK })] }
    const text = { id: 'm3', attachments: [] }
    const messages = [
      { id: 'm1', attachments: [card()] },
      other,
      text,
      { id: 'm4', attachments: [card({ status: 'todo' })] }
    ]

    const updated = withTaskStatus(messages, TASK, 'done')

    assert.equal(updated[0].attachments[0].task.status, 'done')
    assert.equal(updated[1], other)
    assert.equal(updated[2], text)
    assert.equal(updated[3].attachments[0].task.status, 'done')
  })

  it('keeps a message whose card already shows that status', () => {
    const message = { id: 'm1', attachments: [card({ status: 'done' })] }

    assert.equal(withTaskStatus([message], TASK, 'done')[0], message)
  })
})

describe('taskAttachmentFor', () => {
  it('makes a task just created from a message a card, as a read would bring it', () => {
    const created = {
      id: TASK,
      title: "Réparer l'ampli",
      status: 'todo',
      due_date: null,
      archive_datetime: null,
      assignees: [
        { id: 'u1', username: 'lea', display_name: 'Léa', profile_picture_url: '/media/lea.webp' }
      ]
    }

    assert.deepEqual(taskAttachmentFor(created), {
      type: 'task',
      target_id: TASK,
      label: "Réparer l'ampli",
      is_available: true,
      task: {
        status: 'todo',
        due_date: null,
        assignees: [{ user_id: 'u1', display_name: 'Léa', profile_picture_url: '/media/lea.webp' }],
        is_archived: false,
        can_change_status: true
      }
    })
  })
})
