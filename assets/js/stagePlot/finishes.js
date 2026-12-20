// « Finition » (#1537): each finish's 3D material by value, a grained one showing the wood under its
// colour. Mirrors App\Enum\BandSpace\TechRiderStagePlotFinish, pinned by its palette test.

export const STAGE_PLOT_FINISHES = Object.freeze({
  // Gloss: a touch of metal so the room's reflections keep it from reading as a flat silhouette.
  black: { colour: '#141519', roughness: 0.22, metalness: 0.45 },
  white: { colour: '#e6e4df', roughness: 0.25, metalness: 0.15 },
  cream: { colour: '#e4d6b4', roughness: 0.27, metalness: 0.1 },
  grey: { colour: '#767a82', roughness: 0.28, metalness: 0.35 },
  silver: { colour: '#b9bdc4', roughness: 0.3, metalness: 0.85 },
  red: { colour: '#9a1c24', roughness: 0.28, metalness: 0.3 },
  blue: { colour: '#1d4a8a', roughness: 0.28, metalness: 0.3 },
  green: { colour: '#2c6a3c', roughness: 0.3, metalness: 0.3 },
  natural_wood: { colour: '#ffffff', roughness: 0.34, metalness: 0.05, grain: true },
  dark_wood: { colour: '#7d4f33', roughness: 0.34, metalness: 0.05, grain: true }
})

/**
 * A finish's colour (#1540), what tolex and fabric take of it, or null for none or one this build
 * does not know. A grained finish's colour tints its grain: alone, natural wood reads as white.
 */
export function finishColour(value) {
  return Object.hasOwn(STAGE_PLOT_FINISHES, value) ? STAGE_PLOT_FINISHES[value].colour : null
}
