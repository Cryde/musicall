/**
 * The language a rider is written in (#1498), as App\Enum\BandSpace\TechRiderLanguage: the PDF prints
 * in it and the stage plot writes its rows in it.
 */
export const RIDER_LANGUAGES = Object.freeze(['fr', 'en'])

export const DEFAULT_RIDER_LANGUAGE = 'fr'

/**
 * `language` when a rider can be written in it, else French: a rider the server answered before the
 * field existed, or a member whose interface language no rider is written in.
 */
export function asRiderLanguage(language) {
  return RIDER_LANGUAGES.includes(language) ? language : DEFAULT_RIDER_LANGUAGE
}

/** A text the plot writes, in `language`: one string for every language, or `{ fr, en }`. */
export function inRiderLanguage(text, language) {
  return typeof text === 'string' ? text : text[language]
}
