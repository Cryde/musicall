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
local Chrome (`playwright-core`, no browser download), encodes the pictures the PDF prints with
`cwebp` (libwebp's tools: `apt install webp`, `brew install webp`) and writes:

- `plan/light/{slug}.webp`: the model seen from straight above in the light Plan's fill, with its
  soft shadow, on a transparent background;
- `plan/dark/{slug}.webp`: the same in the dark Plan's fill, over the same metres in fewer pixels;
- `plan/ink/{slug}.webp`: its ink alone, as an alpha mask, the size of the light fill. It is filled
  with the element's colour, or the theme's ink, where it is drawn, so one mask serves every colour;
- `thumb/{slug}.webp`: the catalogue tile, the model in three quarters at a size relative to the
  others, from 0.6 of the tile up (`artwork/tile.js`); a model on a stand may frame only the part it
  names with `tileSubject()`;
- `manifest.json`: each model's footprint, `width` and `depth` in metres, and the pictures'
  `pixels_per_metre`. A plan picture is centred on its footprint, and its size in metres is its size
  in pixels divided by `pixels_per_metre`: wider than the footprint, by its shadow. A model that
  carries what stands on it adds its `top`, and a resizable one the `ends` it keeps as it stretches
  (`fixedEnds()`).

The output is deterministic: a second run changes no file unless a model changed. It runs on a
developer's machine, never in CI, and its output is committed. The light fill and the ink were
encoded by the cwebp release `CWEBP_VERSION` names in `artwork/cwebp.js`: another one may encode the
same pixels to other bytes and rewrite every one of them without any model changing, so the script
warns when it finds another.

## Formats, and their weight

The pictures are committed, so the script warns when they pass 5 MiB (5,242,880 bytes) together,
the manifest included. 149 models (135 icons and 14 variants) weigh 4,346,783 bytes (4.15 MiB):
896,097 bytes (0.85 MiB) under the budget, room for about 30 more models at today's average of
29,173 bytes (#1539). A variant weighs less than an icon, having no tile: from 7,818 bytes for the
pad sampler without its stand to 21,332 for the DJ controller without its table.

| Set | Format | Bytes |
|---|---|---|
| `plan/light` | lossless WebP, by cwebp | 2,578,648 |
| `plan/dark` | lossy WebP, 0.4 of the light fill's density | 1,238,994 |
| `plan/ink` | lossless WebP, by cwebp | 315,814 |
| `thumb` | lossy WebP, 168 pixels square | 202,522 |
| `manifest.json` | JSON, counted in the budget too | 10,805 |
| Total | | 4,346,783 |

- **The light fill and the ink mask are lossless**, because the PDF reads them with GD, which tints
  the ink and puts a resizable element's slices together: every pixel has to come back as it was drawn. GD reads
  a lossless WebP with alpha as truecolour, which the ink's tint needs. They are encoded by libwebp's
  own encoder at its best effort (`cwebp -lossless -z 9`, `artwork/cwebp.js`), fed the grey and the
  alpha as a PAM. Chrome's lossless WebP is larger than a well filtered PNG of the same pixels, while
  cwebp's weighs 65 % of the PNG for the light fill and 46 % for the ink. cwebp adds no colour profile.
- **The dark fill and the thumbnail are lossy**: only browsers draw them. Both are Chrome's WebP at
  a quality of 0.8, which shows no artefact on their smooth shading, and are written without the
  colour profile Chrome tags them with (`artwork/webp.js`), since a browser draws an untagged picture
  as sRGB. The dark fill is at 0.4 of the light fill's density, which the Plan does not show: the ink
  draws its edges at full density, the browser scales the fill to the same metres, and a resizable
  element's slices are cut in percentages. The tile is a tile's width at 2x on a 390 px phone, 84 CSS pixels
  three to a row; a desktop tile is narrower.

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
- **A resizable element** (the riser, the drum rug, the rug, the backdrop's width) is sized by the
  plot, within the range its catalogue entry gives as `size_ranges`. Its picture is drawn from its
  nine slices, so its shadow keeps its size around any width and depth, and so do the `ends` of its
  model that must not stretch: a backdrop's stands, a rug's fringe and border. The catalogue serves
  the slices' border as `slice_width` and `slice_depth`. Its outline is drawn as a border of the ink's
  line width. The Plan slices it with CSS `border-image`; the PDF prints the slices put together into
  one picture at the element's size, because nine pictures side by side print a dark line along every
  seam through the shadow. That picture is written in the export's own directory, which the renderer
  deletes: any size a client sends would otherwise add a file the cache never drops.

## Variants (#1528)

An entry may come in versions, which an element names as `variant`: a kick drum with a double pedal,
with one or two rack toms, a rack in 2U to 12U, gear without its stand (#1539). The choices
« Propriétés » offers are written once in `stagePlot/variantChoices.js`, and a family's
`catalogue.js` names the ones each of its entries offers (`VARIANTS`). Each option away from the
default, joined in order, names the variant (`stagePlot/variants.js`), and
`TechRiderStagePlotIcon::variants()` lists the same names. The manifest pins the two: `registry.test.js`
compares it with the JS models, `TechRiderStagePlotIconArtworkTest` with the enum. An element without
the key is the default model, as every plot saved before.

Each variant is a model of its own, filed as `{slug}.{variant}`: its three plan pictures and its
manifest entry take that name, and the catalogue serves them under the entry's `variants`. It has no
tile: the catalogue tile stays the default model's.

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
   the order the enum declares them. Give it its `family()` and its `trans()` key, named in both
   `translations/reference+intl-icu.{fr,en}.yaml`; its `category()` comes from the family.
2. Add its builder to `BUILDERS` in its family's `models.js` and its tags to its `catalogue.js`, then
   run `npm run stage-plot-artwork`.

`TechRiderStagePlotIconArtworkTest` fails if a case is missing a picture or a footprint, or if a
picture is on disk for no case; `assets/js/stagePlot/catalogue.test.js` if a model has no tags.
