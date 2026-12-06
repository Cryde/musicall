/**
 * Whether the browser can draw the stage plot's 3D views, which need WebGL 2. Asked once, without
 * three.js so the 3D chunk stays unloaded, and the probe's context is handed back at once.
 *
 * @param {() => HTMLCanvasElement} createCanvas
 * @returns {() => boolean}
 */
export function webglProbe(createCanvas) {
  let available = null

  return () => {
    if (available !== null) return available

    try {
      const context = createCanvas().getContext('webgl2')
      available = Boolean(context)
      context?.getExtension('WEBGL_lose_context')?.loseContext()
    } catch {
      available = false
    }

    return available
  }
}

export const isWebglAvailable = webglProbe(() => document.createElement('canvas'))
