import { chatReactionLabel } from '../constants/chatReactions.js'
import { i18n } from '../i18n/index.js'
import { nameList } from './nameList.js'

/**
 * Who is behind a reaction pill, as the viewer reads them (#1476): in the order the server sends,
 * which puts the viewer first, and the viewer as « Toi » rather than by their own name.
 */

/** Somebody named inside a sentence, where the viewer reads « toi ». */
export function nameInSentence(user, viewerId) {
  return user.id === viewerId
    ? i18n.global.t('band_space_chat.reaction.you_in_list')
    : user.display_name
}

/**
 * One person behind a pill, as the sheet lists them.
 *
 * @param {{id: string, display_name: string}} user
 * @param {string|null} viewerId
 * @returns {string}
 */
export function reactorName(user, viewerId) {
  return user.id === viewerId ? i18n.global.t('band_space_chat.reaction.you') : user.display_name
}

/**
 * One name per person, for the tooltip.
 *
 * @param {{users?: {id: string, display_name: string}[]}} reaction
 * @param {string|null} viewerId
 * @returns {string[]}
 */
export function reactorNames(reaction, viewerId) {
  return (reaction.users ?? []).map((user) => reactorName(user, viewerId))
}

/**
 * The pill's accessible name: which reaction, how many, who, and what a tap does. An emoji carries no
 * accessible name of its own, and a PrimeVue tooltip gives none either (#688), so it is all here.
 *
 * @param {{key: string, count: number, has_reacted: boolean, users?: {id: string, display_name: string}[]}} reaction
 * @param {string|null} viewerId
 * @returns {string}
 */
export function reactionPillLabel(reaction, viewerId) {
  const params = {
    name: chatReactionLabel(reaction.key),
    count: reaction.count,
    people: nameList((reaction.users ?? []).map((user) => nameInSentence(user, viewerId)))
  }

  return reaction.has_reacted
    ? i18n.global.t('band_space_chat.reaction.pill_remove', params)
    : i18n.global.t('band_space_chat.reaction.pill_add', params)
}
