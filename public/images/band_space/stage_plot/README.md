# Stage Plot Pictures

Every picture of the stage plot is rendered from the project's 3D models (#1462), one per case of
`App\Enum\BandSpace\TechRiderStagePlotIcon`. The enum value is the filename, so there is a single
string to get right per icon, and `TechRiderStagePlotIcon::picturePath()` is the only place that
builds a URL, from a case of `TechRiderStagePlotPicture`.

They live under `public/` rather than `assets/` on purpose. Vite fingerprints anything in `assets/`
at build time, and a hashed filename would mean the editor, the catalogue endpoint and the PDF
renderer, which reads them from disk, could each end up naming a different file. An unhashed path
keeps one name, and a renderer reading from disk can predict it.

## What is here

`npm run stage-plot-artwork` renders every model of `assets/js/stagePlot/registry.js` through the
local Chrome (`playwright-core`, no browser download) and writes:

- `plan/light/{slug}.png`: the model seen from straight above in the light Plan's fill, with its
  soft shadow, on a transparent background;
- `plan/dark/{slug}.webp`: the same in the dark Plan's fill, over the same metres in fewer pixels;
- `plan/ink/{slug}.png`: its ink alone, as an alpha mask, the size of the light fill. It is filled
  with the element's colour, or the theme's ink, where it is drawn, so one mask serves every colour;
- `thumb/{slug}.webp`: the catalogue tile, the model in three quarters;
- `manifest.json`: each model's footprint, `width` and `depth` in metres, and the pictures'
  `pixels_per_metre`. A plan picture is centred on its footprint, and its size in metres is its size
  in pixels divided by `pixels_per_metre`: wider than the footprint, by its shadow.

The output is deterministic: a second run changes no file unless a model changed. It runs on a
developer's machine, never in CI, and its output is committed.

## Formats, and their weight

The pictures are committed, so the script warns when they pass 5 MiB (5,242,880 bytes) together,
the manifest included. 102 models weigh 4,524,647 bytes (4.32 MiB), about a fifth of Chrome's own
RGBA PNGs: 718,233 bytes (701 KiB) under the budget, room for about 16 more models at today's
average of 44,290 bytes (#1494).

| Set | Format | Bytes |
|---|---|---|
| `plan/light` | grey and alpha PNG | 2,880,628 |
| `plan/dark` | lossy WebP, 0.4 of the light fill's density | 886,952 |
| `plan/ink` | grey and alpha PNG | 533,645 |
| `thumb` | lossy WebP, 168 pixels square | 216,336 |
| `manifest.json` | JSON, counted in the budget too | 7,086 |
| Total | | 4,524,647 |

- **The light fill and the ink mask stay PNG**, because the PDF reads them with GD in production. The
  Plan is grey, so they are grey with an alpha, written by `artwork/png.js` with each row's filter
  chosen and zlib at its best. GD reads that as truecolour, which the ink's tint needs.
- **The dark fill and the thumbnail are WebP**: only browsers draw them. Both are lossy at a quality
  of 0.8, which shows no artefact on their smooth shading, and are written without the colour profile
  Chrome tags them with (`artwork/webp.js`), since a browser draws an untagged picture as sRGB. The
  dark fill is at 0.4 of the light fill's density, which the Plan does not show: the ink draws its
  edges at full density, the browser scales the fill to the same metres, and the riser's slices are
  cut in percentages. The tile is a tile's width at 2x on a 390 px phone, 84 CSS pixels three to
  a row; a desktop tile is narrower.
- **The light fill and the ink as lossless WebP** would weigh 1,874,460 and 247,598 bytes, 1,292,215
  bytes (1.23 MiB) less, once production's GD is known to read WebP. It would take libwebp's own encoder at its best
  effort (`cwebp -lossless -z 9`): Chrome's lossless WebP is larger than these PNGs.
- **Fewer alpha levels in the ink buy little**: Chrome's 4x multisampling leaves it five already
  (0, 64, 128, 192, 255), and three would save 88,665 bytes by rounding every partly covered edge pixel.

## How they are drawn at real scale (#1463)

A plot stores the stage's width in metres, and every element is drawn its footprint's width over the
stage's, in the Plan as in the PDF. The catalogue endpoint serves each icon's pictures, footprint and
picture size, so the editor needs no pixel arithmetic of its own.

- **The Plan** stacks the theme's fill and the ink mask filled with the element's colour (lightened
  on the dark Plan), or the theme's ink.
- **The PDF** uploads the light fill and, over it, the ink already tinted in its colour, which
  `TechRiderStagePlotArtwork` writes once per icon and colour under the cache directory. A CSS mask
  does not do: Gotenberg serves an uploaded one from `file://`, where Chromium never applies it, and
  one inlined as a data URI prints a hairline of its colour along the edges of its box.
- **The riser** is the one element the plot sizes. Its picture is a 1 m square drawn from its nine
  slices, so its shadow keeps its size around any width and depth, with its outline drawn as a border
  of the ink's line width. The Plan slices it with CSS `border-image`; the PDF prints the slices put
  together into one picture at the riser's size, because nine pictures side by side print a dark line
  along every seam through the shadow. That picture is written in the export's own directory, which
  the renderer deletes: any size a client sends would otherwise add a file the cache never drops.

## Licence

A stage plot is printed in a document that leaves the band, so the licence of what is printed has to
be known.

| File | Source | Licence |
|---|---|---|
| `plan/`, `thumb/`, `manifest.json` | rendered from this project's 3D models | this repository |

## Adding an icon

The models are filed by family under `assets/js/stagePlot/families/{family}/`: `models.js` builds
them with three.js, `catalogue.js` holds the words a search matches, which the picker reads without
three.js, and `suggestions.js`, when the family has one, the rows each element suggests for the
patch list.

1. Add a case to `TechRiderStagePlotIcon`, in its family's place: the catalogue lists the icons in
   the order the enum declares them. Give it its `family()` and French `label()`; its `category()`
   comes from the family.
2. Add its builder to `BUILDERS` in its family's `models.js` and its tags to its `catalogue.js`, then
   run `npm run stage-plot-artwork`.

`TechRiderStagePlotIconArtworkTest` fails if a case is missing a picture or a footprint, or if a
picture is on disk for no case; `assets/js/stagePlot/catalogue.test.js` if a model has no tags.
