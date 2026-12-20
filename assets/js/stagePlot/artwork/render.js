// `npm run stage-plot-artwork`: renders every model of the registry into the stage plot's pictures
// and their manifest, through the local Chrome and cwebp. A developer runs it and commits the output; CI never
// does. The output is deterministic, so a second run changes no file unless a model changed.
import { mkdir, readdir, readFile, rm, writeFile } from 'node:fs/promises'
import { dirname, extname, join, normalize } from 'node:path'
import { fileURLToPath } from 'node:url'
import { chromium } from 'playwright-core'
import { checkCwebp, losslessWebp } from './cwebp.js'
import { withoutColourProfile } from './webp.js'

const ROOT = fileURLToPath(new URL('../../../../', import.meta.url))
const OUTPUT = join(ROOT, 'public/images/band_space/stage_plot')

const SETTINGS = {
  // An A4 print, 300 dpi, a 4 m stage across the page: about 530 pixels per metre stays sharp.
  pixelsPerMetre: 530,
  // About 0.25 mm on that print, the weight the stage plot's symbols were calibrated to.
  inkWidth: 3,
  // A catalogue tile at 2x: on a 390 px phone it is 84 CSS pixels wide, three to a row.
  thumbnailSize: 168,
  // The dark fill and the tile: smooth shading, where a lossy WebP this good shows no artefact.
  webpQuality: 0.8,
  // The dark fill is only drawn on screens, under the ink drawn at full density, which keeps the
  // edges sharp: its soft shading looks the same at 0.4 of the print density, a sixth of the pixels.
  darkScale: 0.4
}
// Past this, lower the density or the WebP quality: the pictures ship with every deploy.
const SIZE_BUDGET_BYTES = 5 * 1024 * 1024

// The page only reaches three.js and the engine, both read from this checkout.
const ORIGIN = 'http://stage-plot-artwork.test'
const SERVED = ['node_modules/three/', 'assets/js/stagePlot/']
const PAGE = `<!doctype html>
<meta charset="utf-8">
<script type="importmap">
  { "imports": { "three": "/node_modules/three/build/three.module.js", "three/addons/": "/node_modules/three/examples/jsm/" } }
</script>
<script type="module">
  import { renderPictures, MODELS } from '/assets/js/stagePlot/artwork/pictures.js'
  window.stagePlotArtwork = { renderPictures, MODELS }
</script>`

// A JSON module is refused unless served as JSON: the drums read their property schema (#1537).
const CONTENT_TYPES = { '.js': 'text/javascript', '.json': 'application/json' }

async function serve(route) {
  const path = normalize(decodeURIComponent(new URL(route.request().url()).pathname)).slice(1)
  if (path === '') return route.fulfill({ contentType: 'text/html', body: PAGE })
  if (!SERVED.some((prefix) => path.startsWith(prefix))) return route.fulfill({ status: 404 })
  return route.fulfill({
    contentType: CONTENT_TYPES[extname(path)] ?? 'application/octet-stream',
    body: await readFile(join(ROOT, path))
  })
}

/** Writes only what changed, so an unchanged model keeps its file untouched. */
async function writeIfChanged(path, bytes) {
  const current = await readFile(path).catch(() => null)
  if (current?.equals(bytes)) return false
  await writeFile(path, bytes)
  return true
}

/** A picture of a model the registry no longer builds would be served for nothing. */
async function removeStale(written) {
  for (const directory of new Set([...written].map(dirname))) {
    for (const file of await readdir(join(OUTPUT, directory))) {
      const path = `${directory}/${file}`
      if (!written.has(path)) await rm(join(OUTPUT, path))
    }
  }
}

await checkCwebp()
const browser = await chromium.launch({
  channel: 'chrome',
  args: ['--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist']
})
try {
  const page = await browser.newPage()
  // An error the page throws outside a render would still let the run end green.
  page.on('pageerror', (error) => {
    console.error(error)
    process.exitCode = 1
  })
  await page.route(`${ORIGIN}/**`, serve)
  await page.goto(`${ORIGIN}/`)
  await page.waitForFunction(() => window.stagePlotArtwork !== undefined)
  const models = await page.evaluate(() => window.stagePlotArtwork.MODELS)

  const footprints = {}
  const written = new Set()
  let totalBytes = 0
  let changed = 0
  for (const model of models) {
    const { files, footprint, top, ends } = await page.evaluate(
      ([rendered, settings]) => window.stagePlotArtwork.renderPictures(rendered, settings),
      [model, SETTINGS]
    )
    // cwebp at its best effort takes seconds a picture, so a model's pictures are encoded side by side.
    const encoded = await Promise.all(
      Object.entries(files).map(async ([path, picture]) => [path, await encode(picture)])
    )
    for (const [path, bytes] of encoded) {
      await mkdir(dirname(join(OUTPUT, path)), { recursive: true })
      if (await writeIfChanged(join(OUTPUT, path), bytes)) changed++
      written.add(path)
      totalBytes += bytes.length
    }
    footprints[model.name] = { width: round(footprint.width), depth: round(footprint.depth) }
    if (top !== null) footprints[model.name].top = round(top)
    if (ends !== null) {
      footprints[model.name].ends = Object.fromEntries(
        Object.entries(ends).map(([side, metres]) => [side, round(metres)])
      )
    }
  }
  await removeStale(written)

  const manifest = { pixels_per_metre: SETTINGS.pixelsPerMetre, footprints }
  const manifestBytes = Buffer.from(`${JSON.stringify(manifest, null, 2)}\n`)
  if (await writeIfChanged(join(OUTPUT, 'manifest.json'), manifestBytes)) changed++
  totalBytes += manifestBytes.length

  console.log(
    `${models.length} models, ${written.size + 1} files, ${(totalBytes / 1024 / 1024).toFixed(2)} MB, ${changed} changed.`
  )
  if (totalBytes > SIZE_BUDGET_BYTES)
    console.warn('Over 5 MB: lower the density or the WebP quality.')
} finally {
  await browser.close()
}

/** Chrome's lossy WebP for what only browsers draw, libwebp's lossless one for what the PDF prints. */
function encode(picture) {
  if (picture.webp) return withoutColourProfile(Buffer.from(picture.webp, 'base64'))
  return losslessWebp(picture.width, picture.height, Buffer.from(picture.greyAlpha, 'base64'))
}

/** To the millimetre, so the manifest reads as sizes rather than float noise. */
function round(metres) {
  return Math.round(metres * 1000) / 1000
}
