// A deterministic grey and alpha PNG encoder: a third of the weight of Chrome's RGBA PNGs.
import { crc32, deflateSync } from 'node:zlib'

const SIGNATURE = Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a])
const GREY_ALPHA = 4
const BYTES_PER_PIXEL = 2

function chunk(type, data) {
  const length = Buffer.alloc(4)
  length.writeUInt32BE(data.length)
  const body = Buffer.concat([Buffer.from(type, 'latin1'), data])
  const crc = Buffer.alloc(4)
  crc.writeUInt32BE(crc32(body))
  return Buffer.concat([length, body, crc])
}

function paeth(left, up, upLeft) {
  const estimate = left + up - upLeft
  const toLeft = Math.abs(estimate - left)
  const toUp = Math.abs(estimate - up)
  const toUpLeft = Math.abs(estimate - upLeft)
  if (toLeft <= toUp && toLeft <= toUpLeft) return left
  return toUp <= toUpLeft ? up : upLeft
}

/** What each of the five filters, as PNG numbers them, predicts a byte from. */
const PREDICTORS = [
  () => 0,
  (left) => left,
  (_left, up) => up,
  (left, up) => (left + up) >> 1,
  paeth
]

function filtered(row, previous, filter) {
  const predict = PREDICTORS[filter]
  const out = new Uint8Array(row.length)
  for (let i = 0; i < row.length; i++) {
    const left = i >= BYTES_PER_PIXEL ? row[i - BYTES_PER_PIXEL] : 0
    const upLeft = i >= BYTES_PER_PIXEL ? previous[i - BYTES_PER_PIXEL] : 0
    out[i] = (row[i] - predict(left, previous[i], upLeft)) & 0xff
  }
  return out
}

/** The usual heuristic: the filter whose bytes, read as signed, sum smallest compresses best. */
function cost(bytes) {
  let sum = 0
  for (const byte of bytes) sum += byte < 128 ? byte : 256 - byte
  return sum
}

/** A grey and alpha PNG from `pixels`, two bytes a pixel, row by row from the top. */
export function greyAlphaPng(width, height, pixels) {
  const stride = width * BYTES_PER_PIXEL
  const rows = []
  let previous = new Uint8Array(stride)
  for (let y = 0; y < height; y++) {
    const row = pixels.subarray(y * stride, (y + 1) * stride)
    let best = null
    for (let filter = 0; filter < PREDICTORS.length; filter++) {
      const bytes = filtered(row, previous, filter)
      const score = cost(bytes)
      if (!best || score < best.score) best = { filter, bytes, score }
    }
    rows.push(Buffer.from([best.filter]), best.bytes)
    previous = row
  }
  const header = Buffer.alloc(13)
  header.writeUInt32BE(width, 0)
  header.writeUInt32BE(height, 4)
  header.set([8, GREY_ALPHA, 0, 0, 0], 8)
  const data = deflateSync(Buffer.concat(rows), { level: 9, memLevel: 9 })
  return Buffer.concat([
    SIGNATURE,
    chunk('IHDR', header),
    chunk('IDAT', data),
    chunk('IEND', Buffer.alloc(0))
  ])
}
