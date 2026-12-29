import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { parseTimeText } from './timeText.js'

describe('parseTimeText', () => {
  it('reads the hours and the minutes', () => {
    assert.deepEqual(parseTimeText('19:30'), { hours: 19, minutes: 30 })
    assert.deepEqual(parseTimeText('9:05'), { hours: 9, minutes: 5 })
    assert.deepEqual(parseTimeText('00:00'), { hours: 0, minutes: 0 })
  })

  it('is nothing for a field left blank, half typed or beyond the day', () => {
    for (const text of ['', null, undefined, '19:', '1_:__', '24:00', '19:60', '19:30:00']) {
      assert.equal(parseTimeText(text), null, String(text))
    }
  })
})
