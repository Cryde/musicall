/** Shared by « Messages » and the band's discussion, so the two cannot drift apart. */

/** The room for the card: what the window leaves under the page's title, from `md` up. */
export const CARD_AREA = 'md:relative md:min-h-[400px] md:flex-1'

/** Out of the flow, so a long conversation scrolls inside rather than making the page taller. */
export const CARD =
  'bg-surface-0 md:absolute md:inset-0 md:overflow-hidden md:rounded-2xl md:border md:border-surface-200 dark:bg-surface-900 md:dark:border-surface-700'

/** An open conversation on a phone, its composer at the bottom, as in the app. */
export const PHONE_SCREEN =
  'max-md:fixed max-md:inset-0 max-md:z-20 max-md:bg-surface-0 max-md:pb-[env(safe-area-inset-bottom)] max-md:dark:bg-surface-900'

/**
 * Of the list, the `@container`, whatever stands beside the message: a wide phone and the narrow pane of
 * a tablet leave the same room. Never past the column a picture leaves on a very narrow phone.
 */
export const MESSAGE_WIDTH = 'max-w-[min(100%,85cqw)] @2xl:max-w-[75cqw]'

/** A poll or its result takes the whole width on a phone: the answers need the room (#1644). */
export const POLL_WIDTH = 'max-w-full sm:max-w-[min(100%,85cqw)] @2xl:max-w-[75cqw]'
