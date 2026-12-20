import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { fileCardMeta } from './chatFileCard.js'

describe('fileCardMeta', () => {
  it('names the version once the file has more than one', () => {
    assert.equal(
      fileCardMeta({ mime_type: 'audio/mpeg', size: 4_823_112, version_number: 3 }),
      '4.6 Mo · v3'
    )
  })

  it('leaves out a first version', () => {
    assert.equal(
      fileCardMeta({ mime_type: 'application/pdf', size: 120_000, version_number: 1 }),
      '117.2 Ko'
    )
  })

  it('leaves out a size nothing measured', () => {
    assert.equal(
      fileCardMeta({ mime_type: 'application/pdf', size: null, version_number: 2 }),
      'v2'
    )
    assert.equal(fileCardMeta({ mime_type: 'application/pdf', size: null, version_number: 1 }), '')
  })
})
