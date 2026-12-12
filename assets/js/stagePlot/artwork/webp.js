// Chrome tags every WebP it encodes with its sRGB profile, 464 bytes a file and 92 KiB over the
// catalogue, while a browser draws an untagged picture as sRGB anyway.
const HEADER_BYTES = 12
const CHUNK_HEADER_BYTES = 8
const PROFILE_FLAG = 0x20

function chunks(webp) {
  const found = []
  for (let offset = HEADER_BYTES; offset < webp.length; ) {
    const size = webp.readUInt32LE(offset + 4)
    // A chunk of odd size is padded to an even one.
    const end = offset + CHUNK_HEADER_BYTES + size + (size % 2)
    found.push({
      type: webp.toString('latin1', offset, offset + 4),
      bytes: webp.subarray(offset, end)
    })
    offset = end
  }
  return found
}

/** The same WebP without its ICC profile, and its extended header no longer announcing one. */
export function withoutColourProfile(webp) {
  const kept = chunks(webp)
    .filter(({ type }) => type !== 'ICCP')
    .map(({ type, bytes }) => {
      if (type !== 'VP8X') return bytes
      const header = Buffer.from(bytes)
      header[CHUNK_HEADER_BYTES] &= ~PROFILE_FLAG
      return header
    })
  const stripped = Buffer.concat([webp.subarray(0, HEADER_BYTES), ...kept])
  // The RIFF size counts everything after itself.
  stripped.writeUInt32LE(stripped.length - 8, 4)
  return stripped
}
