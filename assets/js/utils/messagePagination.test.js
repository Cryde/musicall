import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  hasOlderToLoad,
  knownTotal,
  mergeMessages,
  nextOlderPageToLoad,
  withNewestPage
} from './messagePagination.js'

const at = (iri, time) => ({ '@id': iri, creation_datetime: time })

describe('nextOlderPageToLoad', () => {
  it('asks for the second page once a full first page is held', () => {
    assert.equal(nextOlderPageToLoad(50), 2)
  })

  it('still asks for the second page after live messages grew the list past 50', () => {
    // The three that arrived sit at the head, so the rows already held have slid to offsets 3 to 52
    // and page 2 starts three rows inside them. Repeats, which the merge drops; never a hole.
    assert.equal(nextOlderPageToLoad(53), 2)
  })

  it('moves on once the second page has been merged', () => {
    assert.equal(nextOlderPageToLoad(100), 3)
  })

  it('asks for the first page when nothing is held', () => {
    assert.equal(nextOlderPageToLoad(0), 1)
  })

  it('does not divide by a page size of zero', () => {
    assert.equal(nextOlderPageToLoad(50, 0), 1)
  })
})

describe('hasOlderToLoad', () => {
  it('is true while the server reports more than is held', () => {
    assert.equal(hasOlderToLoad(50, 120), true)
  })

  it('is false once everything is held', () => {
    assert.equal(hasOlderToLoad(120, 120), false)
  })

  it('is false when the list somehow holds more than reported', () => {
    // A live message arriving between the count and the render, which must not offer a button that
    // would fetch a page the server does not have.
    assert.equal(hasOlderToLoad(121, 120), false)
  })
})

describe('knownTotal', () => {
  it('goes up with what the server reports, or with what is held', () => {
    assert.equal(knownTotal(120, 100, 50), 120)
    assert.equal(knownTotal(100, 100, 101), 101)
  })

  it('never falls to an answer older than the last message', () => {
    assert.equal(knownTotal(100, 101, 50), 101)
    assert.equal(knownTotal(undefined, 101, 50), 101)
  })
})

describe('mergeMessages', () => {
  it('puts an older page in front of what is held', () => {
    const held = [at('/api/messages/c', '2026-09-11T10:00:02+00:00')]
    const older = [
      at('/api/messages/a', '2026-09-11T10:00:00+00:00'),
      at('/api/messages/b', '2026-09-11T10:00:01+00:00')
    ]

    assert.deepEqual(
      mergeMessages(held, older).map((m) => m['@id']),
      ['/api/messages/a', '/api/messages/b', '/api/messages/c']
    )
  })

  it('drops a row the page repeats', () => {
    // The whole reason pages are merged rather than concatenated.
    const held = [
      at('/api/messages/b', '2026-09-11T10:00:01+00:00'),
      at('/api/messages/c', '2026-09-11T10:00:02+00:00')
    ]
    const page = [
      at('/api/messages/a', '2026-09-11T10:00:00+00:00'),
      at('/api/messages/b', '2026-09-11T10:00:01+00:00')
    ]

    assert.deepEqual(
      mergeMessages(held, page).map((m) => m['@id']),
      ['/api/messages/a', '/api/messages/b', '/api/messages/c']
    )
  })

  it('appends what a live refetch of the first page brings', () => {
    const held = [
      at('/api/messages/a', '2026-09-11T10:00:00+00:00'),
      at('/api/messages/b', '2026-09-11T10:00:01+00:00')
    ]
    const firstPageAgain = [
      at('/api/messages/b', '2026-09-11T10:00:01+00:00'),
      at('/api/messages/c', '2026-09-11T10:00:03+00:00')
    ]

    assert.deepEqual(
      mergeMessages(held, firstPageAgain).map((m) => m['@id']),
      ['/api/messages/a', '/api/messages/b', '/api/messages/c']
    )
  })

  it('keeps both messages written in the same second', () => {
    // The column is second granular, so ties are ordinary rather than rare. A merge that deduplicated
    // on the timestamp would silently eat one of them.
    const held = [at('/api/messages/b', '2026-09-11T10:00:00+00:00')]
    const page = [at('/api/messages/a', '2026-09-11T10:00:00+00:00')]

    assert.deepEqual(
      mergeMessages(held, page).map((m) => m['@id']),
      ['/api/messages/b', '/api/messages/a']
    )
  })

  it('puts those of the same second in the order of the server, whichever came first (#1683)', () => {
    const written = (id) => ({ id, ...at(`/api/messages/${id}`, '2026-09-11T10:00:00+00:00') })
    const inOrder = ['a', 'b', 'c']

    for (const [held, page] of [
      [['b'], ['a', 'c']],
      [['a', 'c'], ['b']],
      [['c'], ['a', 'b', 'c']]
    ]) {
      assert.deepEqual(
        mergeMessages(held.map(written), page.map(written)).map(({ id }) => id),
        inOrder
      )
    }
  })

  it('takes the fetched copy of a message it already held', () => {
    const held = [
      { '@id': '/api/messages/a', creation_datetime: '2026-09-11T10:00:00+00:00', content: 'old' }
    ]
    const page = [
      { '@id': '/api/messages/a', creation_datetime: '2026-09-11T10:00:00+00:00', content: 'new' }
    ]

    assert.deepEqual(mergeMessages(held, page), [
      { '@id': '/api/messages/a', creation_datetime: '2026-09-11T10:00:00+00:00', content: 'new' }
    ])
  })

  it('keeps a message with no identifier rather than dropping it', () => {
    const page = [{ creation_datetime: '2026-09-11T10:00:00+00:00' }]

    assert.equal(mergeMessages([], page).length, 1)
  })

  it('sorts a message with no usable timestamp oldest rather than losing track of it', () => {
    // Nothing should produce one, and if something does it must not jump to the end of a conversation
    // it does not belong at. Oldest is the position that cannot be mistaken for the newest message.
    const held = [at('/api/messages/b', '2026-09-11T10:00:01+00:00')]
    const broken = [{ '@id': '/api/messages/a', creation_datetime: 'not a date' }]

    assert.deepEqual(
      mergeMessages(held, broken).map((m) => m['@id']),
      ['/api/messages/a', '/api/messages/b']
    )
  })

  it('keeps every message when neither input is actually sorted', () => {
    // The order may be wrong, which is a display problem; losing one would not be.
    const held = [
      at('/api/messages/c', '2026-09-11T10:00:02+00:00'),
      at('/api/messages/a', '2026-09-11T10:00:00+00:00')
    ]
    const incoming = [
      at('/api/messages/d', '2026-09-11T10:00:03+00:00'),
      at('/api/messages/b', '2026-09-11T10:00:01+00:00')
    ]

    assert.deepEqual(
      mergeMessages(held, incoming)
        .map((m) => m['@id'])
        .sort(),
      ['/api/messages/a', '/api/messages/b', '/api/messages/c', '/api/messages/d']
    )
  })

  it('never mutates either input', () => {
    const held = [at('/api/messages/b', '2026-09-11T10:00:01+00:00')]
    const page = [at('/api/messages/a', '2026-09-11T10:00:00+00:00')]
    mergeMessages(held, page)

    assert.equal(held.length, 1)
    assert.equal(page.length, 1)
  })
})

describe('withNewestPage (#1683)', () => {
  /** One a minute, numbered by it. */
  const messages = (...minutes) =>
    minutes.map((minute) => at(minute, `2026-09-11T10:${String(minute).padStart(2, '0')}:00+00:00`))
  const shown = (held, page, isSeeingLatest) => {
    const pane = withNewestPage(messages(...held), messages(...page), isSeeingLatest)
    return { ids: pane.messages.map((message) => message['@id']), isAtTail: pane.isAtTail }
  }

  for (const isSeeingLatest of [true, false]) {
    it(`adds a page that reaches what is held, ${isSeeingLatest ? '' : 'not '}seeing the latest`, () => {
      // Down to a single message in common, the last one held.
      assert.deepEqual(shown([1, 2, 3], [3, 4], isSeeingLatest), {
        ids: [1, 2, 3, 4],
        isAtTail: true
      })
      // The page goes further back than what is held: a message sent while the first page was loading.
      assert.deepEqual(shown([4], [1, 2, 3], isSeeingLatest), {
        ids: [1, 2, 3, 4],
        isAtTail: true
      })
      assert.deepEqual(shown([], [1, 2], isSeeingLatest), { ids: [1, 2], isAtTail: true })
      assert.deepEqual(shown([1, 2], [], isSeeingLatest), { ids: [1, 2], isAtTail: true })
    })
  }

  it('starts again from the page when messages are missing before it, for who sees the latest', () => {
    assert.deepEqual(shown([1, 2], [8, 9], true), { ids: [8, 9], isAtTail: true })
  })

  it('keeps what is read higher up, and stops before what is missing', () => {
    assert.deepEqual(shown([1, 2], [8, 9], false), { ids: [1, 2], isAtTail: false })
  })

  it('sees what is missing behind a message sent from a pane that was late', () => {
    assert.deepEqual(shown([1, 2, 9], [7, 8, 9], false), { ids: [1, 2], isAtTail: false })
    assert.deepEqual(shown([1, 2, 9], [7, 8, 9], true), { ids: [7, 8, 9], isAtTail: true })
  })

  it('does so too when the page was read before that message was sent', () => {
    // Kept at the end of what is read, it would pass for the newest one, with nothing missing before it.
    assert.deepEqual(shown([1, 2, 10], [7, 8, 9], false), { ids: [1, 2], isAtTail: false })
    assert.deepEqual(shown([1, 2, 10], [7, 8, 9], true), { ids: [7, 8, 9, 10], isAtTail: true })
  })
})
