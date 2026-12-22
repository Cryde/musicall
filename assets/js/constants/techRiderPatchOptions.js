/**
 * What the patch list offers in its « Pied » and monitor columns (#1466), as the microphones are
 * offered: picked from the list or typed over. Stored as written, so they print as they read here.
 * Each option in every rider language (#1498).
 */
export const PATCH_STANDS = Object.freeze([
  { fr: 'Grand pied perche', en: 'Tall boom stand' },
  { fr: 'Petit pied perche', en: 'Short boom stand' },
  { fr: 'Pied droit', en: 'Straight stand' },
  { fr: 'Pince', en: 'Clamp' },
  { fr: 'Suspendu', en: 'Hanging' },
  { fr: 'Aucun', en: 'None' }
])

export const MONITOR_TYPES = Object.freeze([
  { fr: 'Wedge 15"', en: 'Wedge 15"' },
  { fr: 'Wedge 12"', en: 'Wedge 12"' },
  { fr: 'In-ear HF stéréo', en: 'Wireless in-ear, stereo' },
  { fr: 'In-ear filaire', en: 'Wired in-ear' },
  { fr: 'Side-fill', en: 'Side-fill' },
  { fr: 'Sub batterie', en: 'Drum sub' }
])

/** The DI boxes and outs the stage plot proposes, which name themselves in each rider language. */
export const DI_TYPES = Object.freeze([
  { fr: 'DI active', en: 'Active DI' },
  { fr: 'DI passive', en: 'Passive DI' },
  { fr: 'DI stéréo', en: 'Stereo DI' },
  { fr: 'Sortie DI ampli', en: 'Amp DI out' }
])

/** The options of a list, written in `language`. */
export function patchOptionsIn(options, language) {
  return options.map((option) => option[language])
}

/** `value`, an entry of `options` as written in `from`, in `language`. A value off the list stays. */
export function patchOptionIn(options, value, language, from = 'fr') {
  return options.find((option) => option[from] === value)?.[language] ?? value
}
