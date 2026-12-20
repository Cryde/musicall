// « Couleur du faisceau » (#1540): the colour a light shines in 3D, its lit lens and its beam.
// Bright, where « Couleur sur le plan » is an ink for paper. Mirrors
// App\Enum\BandSpace\TechRiderStagePlotBeamColour, pinned by its palette test.

export const STAGE_PLOT_BEAM_COLOURS = Object.freeze({
  warm_white: '#ffd59a',
  cold_white: '#e2ebff',
  red: '#ff2b2b',
  orange: '#ff8a1f',
  yellow: '#ffd21a',
  green: '#2bd95a',
  cyan: '#22d3ee',
  blue: '#3366ff',
  purple: '#9b51ff',
  pink: '#ff4fae'
})

/** What a light shines without a colour of its own or one on the plan. */
export const WARM_LIGHT = STAGE_PLOT_BEAM_COLOURS.warm_white

/** A beam colour's hex, or null for none or one this build does not know. */
export function beamColourHex(value) {
  return Object.hasOwn(STAGE_PLOT_BEAM_COLOURS, value) ? STAGE_PLOT_BEAM_COLOURS[value] : null
}
