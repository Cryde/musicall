import Popover from 'primevue/popover'
import { overlayAbove } from '../../utils/overlayAbove.js'

/**
 * A Popover that opens above what it was opened from, where PrimeVue only goes for want of room below. With
 * no room above either, PrimeVue places it. Its arrow is not moved: hide it with `before:hidden! after:hidden!`.
 */
export default {
  // PrimeVue finds its styles and its `pt` by this name.
  name: 'Popover',
  extends: Popover,
  methods: {
    // PrimeVue calls it as the popover opens, then each time its content changes size.
    alignOverlay() {
      const { style, offsetWidth, offsetHeight } = this.container
      const above = overlayAbove({
        anchor: this.target.getBoundingClientRect(),
        width: offsetWidth,
        height: offsetHeight,
        windowWidth: window.innerWidth,
        windowHeight: window.innerHeight
      })

      if (!above) {
        Object.assign(style, { position: 'absolute', bottom: 'auto', margin: '' })
        Popover.methods.alignOverlay.call(this)
        return
      }
      Object.assign(style, {
        position: 'fixed',
        top: 'auto',
        bottom: `${above.bottom}px`,
        insetInlineStart: `${above.left}px`,
        margin: '0',
        transformOrigin: 'bottom'
      })
    }
  }
}
