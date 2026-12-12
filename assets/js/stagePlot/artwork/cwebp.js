// The light fill and the ink as lossless WebP, through libwebp's own encoder at its best effort:
// Chrome's lossless WebP weighs more than a well filtered PNG of the same grey pixels.
import { execFile } from 'node:child_process'
import { promisify } from 'node:util'

const run = promisify(execFile)

// The release the committed pictures were encoded with: another one may write other bytes.
const CWEBP_VERSION = '1.5.0'
// No -mt: it settles on another encoding for some pictures, so their bytes would change.
const CWEBP_ARGUMENTS = ['-quiet', '-lossless', '-z', '9', '-o', '-', '--', '-']

/** Before any render: a missing cwebp would only fail minutes in, another release rewrites every file. */
export async function checkCwebp() {
  const { stdout } = await run('cwebp', ['-version']).catch((error) => {
    if (error.code === 'ENOENT')
      throw new Error('cwebp is not installed: see public/images/band_space/stage_plot/README.md.')
    throw error
  })
  const version = stdout.split('\n')[0]
  if (version !== CWEBP_VERSION)
    console.warn(
      `cwebp ${version}, not ${CWEBP_VERSION}: every light fill and ink may be rewritten.`
    )
}

/** A PAM of `pixels`, two bytes a pixel, the grey and its alpha: cwebp reads it as it is. */
export function greyAlphaPam(width, height, pixels) {
  const header = `P7\nWIDTH ${width}\nHEIGHT ${height}\nDEPTH 2\nMAXVAL 255\nTUPLTYPE GRAYSCALE_ALPHA\nENDHDR\n`
  return Buffer.concat([Buffer.from(header, 'latin1'), pixels])
}

/** The lossless WebP of `pixels`. */
export async function losslessWebp(width, height, pixels) {
  const encoding = run('cwebp', CWEBP_ARGUMENTS, {
    encoding: 'buffer',
    maxBuffer: Number.POSITIVE_INFINITY
  })
  // A cwebp that exits early breaks the pipe: its own message comes with the rejection below.
  encoding.child.stdin.on('error', () => {})
  encoding.child.stdin.end(greyAlphaPam(width, height, pixels))
  return (await encoding).stdout
}
