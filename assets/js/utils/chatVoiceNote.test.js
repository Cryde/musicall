import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  formatVoiceNoteDuration,
  pickRecordingMimeType,
  playerTimeLabel,
  recordingErrorMessage,
  recordingExtension,
  voiceNoteEnvelopePath
} from './chatVoiceNote.js'

/**
 * Run with `npm test`.
 */

describe('pickRecordingMimeType', () => {
  it('prefers WebM Opus, which Chrome and Firefox record', () => {
    assert.equal(
      pickRecordingMimeType(() => true),
      'audio/webm;codecs=opus'
    )
  })

  it('falls back to MP4, the only format Safari records', () => {
    assert.equal(
      pickRecordingMimeType((type) => type === 'audio/mp4'),
      'audio/mp4'
    )
  })

  it('answers null when the browser records nothing we know', () => {
    assert.equal(
      pickRecordingMimeType(() => false),
      null
    )
  })
})

describe('recordingExtension', () => {
  it('follows the container', () => {
    assert.equal(recordingExtension('audio/webm;codecs=opus'), 'webm')
    assert.equal(recordingExtension('audio/mp4'), 'm4a')
    assert.equal(recordingExtension('audio/ogg;codecs=opus'), 'ogg')
  })
})

describe('formatVoiceNoteDuration', () => {
  it('reads minutes and zero padded seconds', () => {
    assert.equal(formatVoiceNoteDuration(0), '0:00')
    assert.equal(formatVoiceNoteDuration(7.9), '0:07')
    assert.equal(formatVoiceNoteDuration(299), '4:59')
    assert.equal(formatVoiceNoteDuration(300), '5:00')
  })

  it('never goes negative', () => {
    assert.equal(formatVoiceNoteDuration(-3), '0:00')
  })
})

describe('recordingErrorMessage', () => {
  it('explains a refused permission', () => {
    assert.equal(
      recordingErrorMessage({ name: 'NotAllowedError' }),
      "L'accès au micro a été refusé. Autorise-le dans les réglages du navigateur pour enregistrer une note vocale."
    )
  })

  it('explains a missing microphone', () => {
    assert.equal(recordingErrorMessage({ name: 'NotFoundError' }), 'Aucun micro détecté.')
  })

  it('falls back to a generic sentence', () => {
    assert.equal(recordingErrorMessage(new Error('boom')), "L'enregistrement n'a pas pu démarrer.")
    assert.equal(recordingErrorMessage(undefined), "L'enregistrement n'a pas pu démarrer.")
  })
})

describe('voiceNoteEnvelopePath', () => {
  it('mirrors each peak around the middle line, from left to right and back', () => {
    assert.equal(
      voiceNoteEnvelopePath([255, 0, 255], 100, 20),
      'M0,0 L50,9.2 L100,0 L100,20 L50,10.8 L0,20 Z'
    )
  })

  it('draws a flat line when a note has no peaks', () => {
    assert.equal(voiceNoteEnvelopePath([], 100, 20), 'M0,9.2 L100,9.2 L100,10.8 L0,10.8 Z')
  })

  it('never goes past the edges, whatever the API sends', () => {
    assert.equal(voiceNoteEnvelopePath([999, -5], 10, 20), 'M0,0 L10,9.2 L10,10.8 L0,20 Z')
  })
})

describe('playerTimeLabel', () => {
  it('shows a voice note length until it plays, then how far it has played', () => {
    assert.equal(playerTimeLabel({ currentSeconds: 0, totalSeconds: 42, isPlaying: false }), '0:42')
    assert.equal(playerTimeLabel({ currentSeconds: 0, totalSeconds: 42, isPlaying: true }), '0:00')
    assert.equal(
      playerTimeLabel({ currentSeconds: 7.6, totalSeconds: 42, isPlaying: false }),
      '0:07'
    )
  })

  it('shows a file both how far it has played and its length', () => {
    assert.equal(
      playerTimeLabel(
        { currentSeconds: 63, totalSeconds: 195, isPlaying: true },
        { withTotal: true }
      ),
      '1:03 / 3:15'
    )
  })

  it('shows a file nothing before it loads, and only how far it has played until its length is known', () => {
    assert.equal(
      playerTimeLabel(
        { currentSeconds: 0, totalSeconds: 0, isPlaying: false },
        { withTotal: true }
      ),
      ''
    )
    assert.equal(
      playerTimeLabel(
        { currentSeconds: 0.4, totalSeconds: 0, isPlaying: true },
        { withTotal: true }
      ),
      '0:00'
    )
  })

  it('shows a file length again once it has played to the end', () => {
    assert.equal(
      playerTimeLabel(
        { currentSeconds: 0, totalSeconds: 195, isPlaying: false },
        { withTotal: true }
      ),
      '3:15'
    )
  })
})
