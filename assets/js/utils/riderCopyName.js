import { COPY_SUFFIXES, MAX_NAME_LENGTH } from '../constants/techRider.js'

/** The name proposed for a copy in `language`, as TechRiderDuplicateProcedure::defaultName() writes and caps it. */
export function copyNameIn(language, sourceName) {
  const suffix = COPY_SUFFIXES[language]

  return sourceName.slice(0, MAX_NAME_LENGTH - suffix.length) + suffix
}
