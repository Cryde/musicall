import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  blankPatchRow,
  channelCount,
  channelLabel,
  channelRanges,
  channelRangesByElement,
  duplicateChannels,
  gridRowFrom,
  microphoneSuggestionGroups,
  nextChannel,
  occupiedChannels,
  payloadRowFrom,
  queryMatcher,
  renumberedChannels,
  rowClashes,
  selectionAfterClick
} from './patchGrid.js'

/**
 * The patch list table (#1099). Run with `npm test`.
 */

const mono = (channel) => ({ channel, stereo: false })
const stereo = (channel) => ({ channel, stereo: true })

describe('the shape of a row', () => {
  it('gives every column a blank, in a new object each time', () => {
    const row = blankPatchRow()
    row.name = 'KICK'

    assert.deepEqual(blankPatchRow(), {
      channel: null,
      stereo: false,
      name: '',
      microphone: '',
      routing: '',
      colour: null,
      element_id: null,
      suggestion: null,
      stand: '',
      phantom_power: false,
      monitor_type: ''
    })
  })

  it('reads a row from the API with every column, a missing or null one blank, and nothing else', () => {
    const row = gridRowFrom({
      id: 'server-id',
      channel: 3,
      stereo: true,
      name: 'OH',
      microphone: null,
      colour: 'red',
      colour_hex: '#ff0000',
      element_id: 'kit-1',
      suggestion: 'oh',
      phantom_power: true,
      position: 2
    })

    assert.deepEqual(row, {
      channel: 3,
      stereo: true,
      name: 'OH',
      microphone: '',
      routing: '',
      colour: 'red',
      element_id: 'kit-1',
      suggestion: 'oh',
      stand: '',
      phantom_power: true,
      monitor_type: ''
    })
  })

  it('sends every column, text trimmed and empty text as null', () => {
    const payload = payloadRowFrom({
      key: 'row-1',
      ...blankPatchRow(),
      channel: 4,
      name: '  VOX ',
      microphone: '   ',
      element_id: 'mic-1',
      suggestion: 'vox',
      stand: 'Grand pied perche'
    })

    assert.deepEqual(payload, {
      channel: 4,
      stereo: false,
      name: 'VOX',
      microphone: null,
      routing: null,
      colour: null,
      element_id: 'mic-1',
      suggestion: 'vox',
      stand: 'Grand pied perche',
      phantom_power: false,
      monitor_type: null
    })
  })

  it('round trips a stored row unchanged, so a list just read never looks edited', () => {
    const stored = payloadRowFrom({
      ...blankPatchRow(),
      channel: 1,
      name: 'KICK',
      phantom_power: true
    })

    assert.deepEqual(payloadRowFrom(gridRowFrom(stored)), stored)
  })
})

describe('queryMatcher', () => {
  it('matches what contains the text typed, whatever its case', () => {
    const options = ['Petit pied perche', 'Grand pied perche', 'Pince']

    assert.deepEqual(options.filter(queryMatcher(' PERCHE')), [
      'Petit pied perche',
      'Grand pied perche'
    ])
  })

  it('matches everything on an empty or missing query', () => {
    assert.equal(queryMatcher('')('Pince'), true)
    assert.equal(queryMatcher(null)('Pince'), true)
  })
})

describe('occupiedChannels', () => {
  it('is the channel of a mono row', () => {
    assert.deepEqual(occupiedChannels(mono(4)), [4])
  })

  it('is the channel and the next for a stereo pair', () => {
    assert.deepEqual(occupiedChannels(stereo(8)), [8, 9])
  })

  it('is nothing while the channel is blank', () => {
    assert.deepEqual(occupiedChannels({ channel: null, stereo: true }), [])
  })
})

describe('channelRanges', () => {
  // The cases of channelTextProvider in TechRiderStagePlotPrintLayoutTest, so the Plan and the PDF agree.
  for (const [name, channels, expected] of [
    ['a run', [1, 2, 3, 4, 5, 6, 7, 8], '1-8'],
    ['a run and a gap', [1, 2, 3, 4, 5, 6, 7, 8, 12], '1-8, 12'],
    ['unsorted, with a channel twice', [9, 3, 1, 2, 2], '1-3, 9'],
    ['one channel', [17], '17'],
    ['none', [], null],
    ['sorted by number, not as text', [10, 9, 2], '2, 9-10']
  ]) {
    it(`reads ${name}`, () => {
      assert.equal(channelRanges(channels), expected)
    })
  }
})

/** The default kit's eight inputs, the overhead a stereo pair: nine channels. */
const kitRows = () => [
  ...[1, 2, 3, 4, 5, 6, 7].map((channel) => ({ ...mono(channel), element_id: 'kit' })),
  { ...stereo(8), element_id: 'kit' }
]

describe('channelRangesByElement', () => {
  it('reads « 1-9 » for a kit whose overhead is a stereo pair', () => {
    assert.deepEqual(channelRangesByElement(kitRows()), { kit: '1-9' })
  })

  it('gives each element its own rows, wherever they are in the list', () => {
    const rows = [
      { ...mono(1), element_id: 'bass' },
      { ...stereo(2), element_id: 'keys' },
      { ...mono(12), element_id: 'bass' }
    ]

    assert.deepEqual(channelRangesByElement(rows), { bass: '1, 12', keys: '2-3' })
  })

  it('leaves out a row linked to no element, and an element whose only channel is blank', () => {
    const rows = [mono(1), { ...mono(2), element_id: null }, { channel: null, element_id: 'mic' }]

    assert.deepEqual(channelRangesByElement(rows), {})
  })
})

describe('channelCount', () => {
  it('counts a stereo row as its two channels', () => {
    assert.equal(channelCount([stereo(8)]), 2)
    assert.equal(channelCount(kitRows()), 9)
  })

  it('counts a row whose channel is still blank, and nothing on an empty list', () => {
    assert.equal(channelCount([mono(1), { channel: null, stereo: false }]), 2)
    assert.equal(channelCount([]), 0)
  })
})

describe('duplicateChannels', () => {
  it('finds two rows on the same channel', () => {
    assert.deepEqual([...duplicateChannels([mono(1), mono(2), mono(1)])], [1])
  })

  it('finds a mono row on the second channel of a stereo pair', () => {
    const duplicates = duplicateChannels([stereo(8), mono(9)])

    assert.deepEqual([...duplicates], [9])
    assert.equal(rowClashes(stereo(8), duplicates), true)
    assert.equal(rowClashes(mono(9), duplicates), true)
  })

  it('accepts a stereo pair followed by the next free channel', () => {
    assert.equal(duplicateChannels([stereo(8), mono(10)]).size, 0)
  })
})

describe('nextChannel', () => {
  it('starts at 1 on an empty list', () => {
    assert.equal(nextChannel([]), 1)
  })

  it('follows the highest channel taken, a stereo pair counting both', () => {
    assert.equal(nextChannel([mono(3), stereo(8)]), 10)
  })

  it('ignores a blank channel', () => {
    assert.equal(nextChannel([mono(2), { channel: null }]), 3)
  })

  it('is null past the last channel rather than an invalid number', () => {
    assert.equal(nextChannel([mono(999)]), null)
    assert.equal(nextChannel([stereo(998)]), null)
  })
})

describe('renumberedChannels', () => {
  it('numbers from 1 in the order shown, a stereo row taking two', () => {
    assert.deepEqual(renumberedChannels([mono(9), stereo(3), mono(1)]), [1, 2, 4])
  })

  it('starts where it is told, for a renumbered selection', () => {
    assert.deepEqual(renumberedChannels([mono(1), mono(1)], 5), [5, 6])
  })
})

describe('channelLabel', () => {
  it('reads « 8-9 » for a stereo pair', () => {
    assert.equal(channelLabel(stereo(8)), '8-9')
  })

  it('reads the channel of a mono row, and nothing when blank', () => {
    assert.equal(channelLabel(mono(4)), '4')
    assert.equal(channelLabel({ channel: null }), '')
  })
})

describe('selectionAfterClick', () => {
  const keys = ['a', 'b', 'c', 'd', 'e']

  it('toggles a row on a plain click and makes it the anchor', () => {
    const first = selectionAfterClick(keys, new Set(), null, 'b', false)
    assert.deepEqual([...first.selected], ['b'])
    assert.equal(first.anchorKey, 'b')

    const second = selectionAfterClick(keys, first.selected, 'b', 'b', false)
    assert.deepEqual([...second.selected], [])
  })

  it('selects the range from the anchor on Maj + clic, in either direction', () => {
    const down = selectionAfterClick(keys, new Set(['b']), 'b', 'd', true)
    assert.deepEqual([...down.selected].sort(), ['b', 'c', 'd'])

    const up = selectionAfterClick(keys, new Set(['d']), 'd', 'b', true)
    assert.deepEqual([...up.selected].sort(), ['b', 'c', 'd'])
  })

  it('adds the range to what is already selected and keeps the anchor', () => {
    const result = selectionAfterClick(keys, new Set(['a', 'c']), 'c', 'e', true)

    assert.deepEqual([...result.selected].sort(), ['a', 'c', 'd', 'e'])
    assert.equal(result.anchorKey, 'c')
  })

  it('falls back to a toggle on Maj + clic with no anchor', () => {
    const result = selectionAfterClick(keys, new Set(), null, 'c', true)

    assert.deepEqual([...result.selected], ['c'])
  })
})

describe('microphoneSuggestionGroups', () => {
  const suggestions = {
    used: [
      { name: 'SM58', usage_count: 4 },
      { name: 'Beta 91A', usage_count: 1 }
    ],
    catalogue: ['Beta 52A', 'Beta 58A', 'e906']
  }

  it('offers the catalogue then the band s own models, each narrowed to the text typed', () => {
    assert.deepEqual(microphoneSuggestionGroups('beta', suggestions), [
      {
        label: 'Suggestions',
        items: [
          { name: 'Beta 52A', usageCount: null },
          { name: 'Beta 58A', usageCount: null }
        ]
      },
      { label: 'Déjà utilisés dans tes riders', items: [{ name: 'Beta 91A', usageCount: 1 }] }
    ])
  })

  it('offers everything on an empty cell', () => {
    const groups = microphoneSuggestionGroups('', suggestions)

    assert.deepEqual(
      groups.map((group) => group.items.length),
      [3, 2]
    )
  })

  it('drops a group with nothing matching', () => {
    assert.deepEqual(
      microphoneSuggestionGroups('sm5', suggestions).map((group) => group.label),
      ['Déjà utilisés dans tes riders']
    )
  })
})
