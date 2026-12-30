/** global: Routing */

import axios from 'axios'
import { mediaMessageForm } from '../../utils/chatMediaForm.js'
import { handleApiError } from '../utils/handleApiError.js'

export default {
  /**
   * The whole Hydra body, not just `member`: the store needs `totalItems` to know whether there is
   * older history left to load.
   */
  getMessages(bandSpaceId, { page } = {}) {
    return axios
      .get(Routing.generate('api_band_space_chat_messages_get_collection', { bandSpaceId }), {
        params: { page }
      })
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /**
   * A stretch of the conversation anchored on one message (#1039), oldest first: `around` to land on
   * it, `before` and `after` to read on from a window in either direction. Answers `messages`,
   * `has_older`, `has_newer` and `total_items`.
   *
   * @param {{around?: string, before?: string, after?: string}} anchor exactly one of the three
   */
  getMessageWindow(bandSpaceId, anchor) {
    return axios
      .get(Routing.generate('api_band_space_chat_message_window_get', { bandSpaceId }), {
        params: anchor
      })
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /**
   * The channel's pinned messages, newest pin first. Its own collection because a pinned message is
   * nearly always far up the history, so the pane has not loaded the page it lives on (#969).
   */
  getPinnedMessages(bandSpaceId) {
    return axios
      .get(Routing.generate('api_band_space_chat_pinned_messages_get_collection', { bandSpaceId }))
      .then((resp) => resp.data.member)
      .catch(handleApiError)
  },

  /** The polls that still take votes (#1647), those the member has not answered first. */
  getOpenPolls(bandSpaceId) {
    return axios
      .get(Routing.generate('api_band_space_chat_open_polls_get_collection', { bandSpaceId }))
      .then((resp) => resp.data.member)
      .catch(handleApiError)
  },

  /** Both answer with the message as it now stands, so the pane never has to guess what changed. */
  pinMessage(bandSpaceId, messageId) {
    return axios
      .post(Routing.generate('api_band_space_chat_messages_pin', { bandSpaceId, id: messageId }))
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  unpinMessage(bandSpaceId, messageId) {
    return axios
      .delete(
        Routing.generate('api_band_space_chat_messages_unpin', { bandSpaceId, id: messageId })
      )
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /**
   * Turns a message into a task (#979). Nothing to send: the title and the description are worked
   * out from the stored message, server side, because that is the only place its plain text exists.
   * Answers with the created task.
   */
  createTaskFromMessage(bandSpaceId, messageId) {
    return axios
      .post(
        Routing.generate('api_band_space_chat_messages_task_post', { bandSpaceId, id: messageId })
      )
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /** « I am writing » (#1040); throttled by the caller, see createTypingNotifier(). */
  sendTyping(bandSpaceId) {
    return axios
      .post(Routing.generate('api_band_space_chat_typing', { bandSpaceId }))
      .catch(handleApiError)
  },

  /**
   * « I have the chat open », answered with who else has (#1040). `tab` tells this page apart from the
   * member's other tabs, so closing one does not take them offline while another is still open.
   */
  beatPresence(bandSpaceId, tab) {
    return axios
      .post(Routing.generate('api_band_space_chat_presence', { bandSpaceId, tab }))
      .then((resp) => resp.data.online_user_ids ?? [])
      .catch(handleApiError)
  },

  /**
   * A beacon, because this runs as the page goes and a normal request would be cancelled with it. The
   * login rides the cookies, which a beacon sends. Best effort either way: the TTL catches the rest.
   */
  leavePresence(bandSpaceId, tab) {
    const url = Routing.generate('api_band_space_chat_presence_leave', { bandSpaceId, tab })
    if (globalThis.navigator?.sendBeacon?.(url)) return
    axios.post(url).catch(() => {})
  },

  markAsRead(bandSpaceId) {
    return axios
      .post(Routing.generate('api_band_space_chat_read', { bandSpaceId }))
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /**
   * `attachments` are the synthetic `<type>-<uuid>` identifiers the search endpoint handed out, which
   * is exactly what ChatMessageCreate accepts (#970): nothing is translated on the way.
   *
   * A message carrying an image (#973) or a voice note (#974) goes as multipart instead, to the
   * same endpoint.
   *
   * @param {{image?: File, voiceNote?: File}|null} media
   * @param {string|null} replyTo the id of the message this one answers (#1377)
   */
  postMessage(bandSpaceId, content, attachments = [], media = null, replyTo = null) {
    const url = Routing.generate('api_band_space_chat_messages_post', { bandSpaceId })
    const request = media
      ? axios.post(url, mediaMessageForm({ content, attachments, ...media, replyTo }), {
          headers: { Accept: 'application/ld+json' }
        })
      : axios.post(
          url,
          replyTo ? { content, attachments, reply_to: replyTo } : { content, attachments },
          { headers: { 'Content-Type': 'application/ld+json', Accept: 'application/ld+json' } }
        )

    return request.then((resp) => resp.data).catch(handleApiError)
  },

  /**
   * A question to vote on (#1644), or dates (#1646): a message like another, `question` being its text.
   *
   * @param {object} poll from pollFromDraft() or datePollFromDraft()
   * @param {string|null} replyTo the id of the message this one answers
   */
  postPoll(bandSpaceId, question, poll, replyTo = null) {
    return axios
      .post(
        Routing.generate('api_band_space_chat_messages_post', { bandSpaceId }),
        { content: question, poll, ...(replyTo && { reply_to: replyTo }) },
        { headers: { 'Content-Type': 'application/ld+json', Accept: 'application/ld+json' } }
      )
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /** The member's whole answer to a poll, an empty list to take it back. Answers with the message. */
  putPollVotes(bandSpaceId, messageId, optionIds) {
    return axios
      .put(
        Routing.generate('api_band_space_chat_message_poll_votes_put', {
          bandSpaceId,
          id: messageId
        }),
        { option_ids: optionIds },
        { headers: { 'Content-Type': 'application/ld+json', Accept: 'application/ld+json' } }
      )
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /**
   * One more answer on a poll that lets the members add some. Answers with the message.
   *
   * @param {{label: string}|{slot: object}} option a slot on a date poll
   */
  postPollOption(bandSpaceId, messageId, option) {
    return axios
      .post(
        Routing.generate('api_band_space_chat_message_poll_options_post', {
          bandSpaceId,
          id: messageId
        }),
        option,
        { headers: { 'Content-Type': 'application/ld+json', Accept: 'application/ld+json' } }
      )
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /**
   * Closes a poll for good (#1645). Answers with its message; the result is a message of its own.
   *
   * @param {{option_ids: string[], title: string, location: string|null}} [keptSlots] what a date poll puts
   *   in the agenda (#1646)
   */
  postPollClose(bandSpaceId, messageId, keptSlots = {}) {
    return axios
      .post(
        Routing.generate('api_band_space_chat_message_poll_close_post', {
          bandSpaceId,
          id: messageId
        }),
        keptSlots,
        { headers: { 'Content-Type': 'application/ld+json', Accept: 'application/ld+json' } }
      )
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /** Shows the hidden results of an open poll to everybody (#1646). Answers with its message. */
  postPollShowResults(bandSpaceId, messageId) {
    return axios
      .post(
        Routing.generate('api_band_space_chat_message_poll_show_results_post', {
          bandSpaceId,
          id: messageId
        })
      )
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /**
   * One pasted Band Space object resolved for the sender (#972), in the shape the attachment picker
   * hands the composer. A 404 means the message would refuse it.
   */
  getAttachmentPreview(bandSpaceId, identifier) {
    return axios
      .get(
        Routing.generate('api_band_space_chat_attachment_previews_get', {
          bandSpaceId,
          id: identifier
        })
      )
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /** Streamed inline by the backend, for the members of the space only. */
  imageUrl(bandSpaceId, fileId) {
    return Routing.generate('api_band_space_chat_images_get', { bandSpaceId, id: fileId })
  },

  /** Smaller, for the bubble. */
  imagePreviewUrl(bandSpaceId, fileId) {
    return Routing.generate('api_band_space_chat_images_get', {
      bandSpaceId,
      id: fileId,
      size: 'preview'
    })
  },

  /** The whole note as a blob, a couple of megabytes at most. */
  getVoiceNote(bandSpaceId, fileId) {
    return axios
      .get(Routing.generate('api_band_space_chat_voice_notes_get', { bandSpaceId, id: fileId }), {
        responseType: 'blob'
      })
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /** Answers with the whole message, reactions included, so the pill row can be re-read from it. */
  addReaction(bandSpaceId, messageId, emoji) {
    return axios
      .post(
        Routing.generate('api_band_space_chat_message_reactions_post', {
          bandSpaceId,
          id: messageId
        }),
        { emoji },
        { headers: { 'Content-Type': 'application/ld+json', Accept: 'application/ld+json' } }
      )
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  removeReaction(bandSpaceId, messageId, emoji) {
    return axios
      .delete(
        Routing.generate('api_band_space_chat_message_reactions_delete', {
          bandSpaceId,
          id: messageId,
          emoji
        })
      )
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /** The stored `@[uuid]` format, the same thing postMessage sends, never what is on screen. */
  updateMessage(bandSpaceId, messageId, content) {
    return axios
      .patch(
        Routing.generate('api_band_space_chat_messages_patch', { bandSpaceId, id: messageId }),
        { content },
        {
          headers: { 'Content-Type': 'application/merge-patch+json', Accept: 'application/ld+json' }
        }
      )
      .then((resp) => resp.data)
      .catch(handleApiError)
  },

  /** 204 with no body: the message stays in the list as a tombstone. */
  deleteMessage(bandSpaceId, messageId) {
    return axios
      .delete(
        Routing.generate('api_band_space_chat_messages_delete', { bandSpaceId, id: messageId })
      )
      .catch(handleApiError)
  }
}
