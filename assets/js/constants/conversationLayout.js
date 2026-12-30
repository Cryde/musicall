/** Shared by « Messages » and the band's discussion, so the two cannot drift apart. */

/** The id of the messages, for what sits around them to give them the focus. */
export const MESSAGES_ID = 'conversation-messages'

/** The room for the card: what the window leaves under the page's title, from `md` up. */
export const CARD_AREA = 'md:relative md:min-h-[400px] md:flex-1'

/** Out of the flow, so a long conversation scrolls inside rather than making the page taller. */
export const CARD =
  'bg-surface-0 md:absolute md:inset-0 md:overflow-hidden md:rounded-2xl md:border md:border-surface-200 dark:bg-surface-900 md:dark:border-surface-700'

/** An open conversation on a phone, its composer at the bottom, as in the app. */
export const PHONE_SCREEN =
  'max-md:fixed max-md:inset-0 max-md:z-20 max-md:bg-surface-0 max-md:pb-[env(safe-area-inset-bottom)] max-md:dark:bg-surface-900'

/**
 * A message stops at 33rem, about 75 characters a line. Where a finger opens a sheet, also at a share of
 * the list, the `@container`, and never past the column a picture leaves on a very narrow phone.
 */
export const MESSAGE_WIDTH = 'max-w-[min(33rem,100%,85cqw)]'

/** There, a poll or its result takes the whole column: the answers need the room (#1644). */
export const POLL_WIDTH = 'max-w-full'

/** Where there is a hover, any message leaves beside it the room of MessageHoverActions: 3 buttons and a gap. */
export const WIDTH_BESIDE_ACTIONS = 'max-w-[min(33rem,100%-6.5rem)]'
