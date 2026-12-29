/**
 * Generate a consistent background color from a username.
 * Uses a simple hash to always produce the same color for the same username.
 */

// Dark enough for the white initials on them: 4.5:1 at least, see avatar.test.js.
export const AVATAR_COLORS = [
  '#4f46e5', // indigo
  '#7c3aed', // violet
  '#9333ea', // purple
  '#a21caf', // fuchsia
  '#db2777', // pink
  '#e11d48', // rose
  '#dc2626', // red
  '#c2410c', // orange
  '#b45309', // amber
  '#4d7c0f', // lime
  '#15803d', // green
  '#0f766e', // teal
  '#0e7490', // cyan
  '#0369a1', // sky
  '#2563eb' // blue
]

/**
 * Simple hash function to convert a string to a number
 */
function hashString(str) {
  let hash = 0
  for (let i = 0; i < str.length; i++) {
    const char = str.charCodeAt(i)
    hash = (hash << 5) - hash + char
    hash = hash & hash // Convert to 32bit integer
  }
  return Math.abs(hash)
}

/**
 * Get a consistent color for a username
 * @param {string} username - The username to generate a color for
 * @returns {string} A hex color code
 */
export function getAvatarColor(username) {
  if (!username) return AVATAR_COLORS[0]
  const hash = hashString(username.toLowerCase())
  return AVATAR_COLORS[hash % AVATAR_COLORS.length]
}

/**
 * Get style object for Avatar component without profile picture
 * @param {string} username - The username to generate styles for
 * @returns {object} Style object with background color and text color
 */
export function getAvatarStyle(username) {
  return {
    backgroundColor: getAvatarColor(username),
    color: 'white'
  }
}
