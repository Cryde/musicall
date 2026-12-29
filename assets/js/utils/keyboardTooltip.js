/**
 * PrimeVue's tooltip listens either for hover or for focus, never both, so a keyboard reaching a control
 * replays the hover: `@focus="showTooltipOnKeyboardFocus" @blur="hideTooltip"`. Only for a visible focus:
 * a mouse click focuses the control as well, and the click is what hides the tooltip.
 */
export function showTooltipOnKeyboardFocus(event) {
  if (event.currentTarget.matches(':focus-visible'))
    event.currentTarget.dispatchEvent(new MouseEvent('mouseenter'))
}

export function hideTooltip(event) {
  event.currentTarget.dispatchEvent(new MouseEvent('mouseleave'))
}
