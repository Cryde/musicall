// Everything in the stage plot's 3D models is in metres, y up, the audience toward +z.

export const RISER_HEIGHT = 0.4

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
