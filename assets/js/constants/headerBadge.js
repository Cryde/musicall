/**
 * Keeps an unread count of the header beside its icon, which it half hid. It grows to the right: added to PrimeVue's
 * own half badge, this leaves the same few pixels over the icon for « 1 » and « 99+ ».
 */
export const HEADER_BADGE_PT = {
  pcBadge: { root: { class: 'translate-x-[calc(50%-0.375rem)] -translate-y-1' } }
}
