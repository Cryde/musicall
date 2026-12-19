// Everything in the stage plot's 3D models is in metres, y up, the audience toward +z.

export const RISER_HEIGHT = 0.4

/**
 * What the « Lumières » switch shows (a lit lens, a beam, its pool), on a layer of its own: the 3D
 * view's camera sees it while the switch is on, no picture and no pointer ever does.
 */
export const LIGHTS_LAYER = 2

/** The stage deck's height above the audience's floor, in the 3D view. */
export const DECK_HEIGHT = 0.6

// The « 3D » and « Public » views: a lit stage on a floor, in either theme. `accent` draws the
// selection ring and the measurements.
export const SCENE_LOOKS = {
  light: {
    background: '#eef1f5',
    ground: '#e2e6ec',
    grid: '#c9d0d9',
    gridCentre: '#b8c1cc',
    deckTop: '#d3d8de',
    deckSide: '#3b4049',
    deckEdge: '#8b939e',
    deckGrid: '#a9b2bd',
    dimension: '#c2410c',
    audience: '#8a94a3',
    accent: '#3a6589'
  },
  dark: {
    background: '#0e131a',
    ground: '#111821',
    grid: '#1d2733',
    gridCentre: '#263241',
    deckTop: '#3b434e',
    deckSide: '#1a1f26',
    deckEdge: '#5b6573',
    deckGrid: '#56606d',
    dimension: '#fb923c',
    audience: '#5d6878',
    accent: '#6b97be'
  }
}

// The « Plan » view is a technical drawing: paper, ink, soft shadows, in either theme.
export const PLAN_LOOKS = {
  light: {
    surround: '#a9aeb5',
    paper: '#ffffff',
    fill: '#ffffff',
    ink: '#23272e',
    shadow: 0.55,
    audience: '#4d5561'
  },
  dark: {
    surround: '#090d12',
    paper: '#1a212b',
    fill: '#27303c',
    ink: '#d3dbe5',
    shadow: 0.85,
    audience: '#7c8797'
  }
}

// Creases sharper than this are inked; round parts get their outline from bake()'s silhouette().
export const PLAN_EDGE_ANGLE = 40
