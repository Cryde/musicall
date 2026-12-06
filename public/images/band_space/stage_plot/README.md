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

- `plan/light/{slug}.png` and `plan/dark/{slug}.png`: the model seen from straight above in that
  theme's Plan fill, with its soft shadow, on a transparent background;
- `plan/ink/{slug}.png`: its ink alone, as an alpha mask, the same size as the fills. It is filled
  with the element's colour, or the theme's ink, where it is drawn, so one mask serves every colour;
- `thumb/{slug}.png`: the catalogue tile, the model in three quarters;
- `manifest.json`: each model's footprint, `width` and `depth` in metres, and the pictures'
  `pixels_per_metre`. A plan picture is centred on its footprint, and its size in metres is its size
  in pixels divided by `pixels_per_metre`: wider than the footprint, by its shadow.

The output is deterministic: a second run changes no file unless a model changed. It runs on a
developer's machine, never in CI, and its output is committed.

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

1. Add a case to `TechRiderStagePlotIcon` with its `category()` and French `label()`.
2. Add its model to `BUILDERS` in `assets/js/stagePlot/registry.js` and run `npm run stage-plot-artwork`.

`TechRiderStagePlotIconArtworkTest` fails if a case is missing a picture or a footprint, or if a
picture is on disk for no case.
