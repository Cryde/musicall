import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  closingDraft,
  keptSlotsFromDraft,
  slotsToChoose,
  stillOffered
} from './chatDatePollClosing.js'
import {
  datePollWith,
  LEA,
  MAX,
  NINA,
  noneOption,
  pollWith,
  slotOption
} from './chatPoll.testHelper.js'

const idsOf = (options) => options.map((option) => option.id)

describe('slotsToChoose (#1646)', () => {
  it('puts the most chosen first, then by date, without « Aucune ne me va »', () => {
    const poll = pollWith([
      slotOption('a', [LEA]),
      slotOption('b', [LEA, NINA]),
      slotOption('c', [NINA]),
      noneOption([MAX])
    ])

    assert.deepEqual(idsOf(slotsToChoose(poll)), ['b', 'a', 'c'])
  })

  it('leaves out a slot that has passed, however many could make it', () => {
    const poll = datePollWith([
      slotOption('a', [LEA, NINA], { is_past: true }),
      slotOption('b', [LEA])
    ])

    assert.deepEqual(idsOf(slotsToChoose(poll)), ['b'])
  })
})

describe('closingDraft (#1646)', () => {
  it('opens on the slot most chosen and the name of the event', () => {
    const poll = datePollWith([slotOption('a'), slotOption('b', [LEA])])

    assert.deepEqual(closingDraft(poll), {
      optionIds: ['b'],
      title: 'Enregistrement : Nuit blanche',
      location: ''
    })
  })

  it('ticks the first of those level on votes, and none when nobody voted', () => {
    assert.deepEqual(
      closingDraft(datePollWith([slotOption('a', [LEA]), slotOption('b', [NINA])])).optionIds,
      ['a']
    )
    assert.deepEqual(closingDraft(datePollWith([slotOption('a'), slotOption('b')])).optionIds, [])
  })

  it('ticks nothing once every slot has passed', () => {
    const poll = datePollWith([slotOption('a', [LEA], { is_past: true })])

    assert.deepEqual(closingDraft(poll).optionIds, [])
  })

  it('cuts a question longer than the title of an event', () => {
    const poll = datePollWith([slotOption('a')], { question: 'a'.repeat(300) })

    assert.equal(closingDraft(poll).title.length, 255)
  })
})

describe('stillOffered (#1646)', () => {
  it('lets go of a ticked slot that began while the dialog was open', () => {
    const poll = datePollWith([slotOption('begun', [], { is_past: true }), slotOption('ahead')])

    assert.deepEqual(stillOffered(['begun', 'ahead'], slotsToChoose(poll)), ['ahead'])
  })
})

describe('keptSlotsFromDraft (#1646)', () => {
  const draft = { optionIds: ['a', 'b'], title: ' Répétition ', location: ' Studio Bleu ' }

  it('is what the API takes, trimmed', () => {
    assert.deepEqual(keptSlotsFromDraft(draft), {
      option_ids: ['a', 'b'],
      title: 'Répétition',
      location: 'Studio Bleu'
    })
    assert.equal(keptSlotsFromDraft({ ...draft, location: ' ' }).location, null)
  })

  it('is nothing without a slot or a name', () => {
    assert.equal(keptSlotsFromDraft({ ...draft, optionIds: [] }), null)
    assert.equal(keptSlotsFromDraft({ ...draft, title: '  ' }), null)
  })
})
