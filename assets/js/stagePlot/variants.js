// The versions an entry comes in (#1528), named by the options chosen away from each default. An
// element with every default names none, so a plot saved before reads unchanged, and
// TechRiderStagePlotIcon::variants() lists the same names. Kept free of three.js for the inspector.

const defaultOf = ({ options }) => options[0].value

/** The variant `chosen` (an option's value per choice, by name) makes, or null for the default model. */
export function variantFrom(choices, chosen) {
  const away = choices
    .filter((choice) => (chosen[choice.name] ?? defaultOf(choice)) !== defaultOf(choice))
    .map((choice) => chosen[choice.name])

  return away.length > 0 ? away.join('_') : null
}

/** Every option of every choice, each combination once, in the order the choices list them. */
function combinations(choices) {
  return choices.reduce(
    (made, { name, options }) =>
      made.flatMap((chosen) => options.map(({ value }) => ({ ...chosen, [name]: value }))),
    [{}]
  )
}

/** Every variant the choices make, the default model left out. */
export function variantsOf(choices) {
  return combinations(choices)
    .map((chosen) => variantFrom(choices, chosen))
    .filter((variant) => variant !== null)
}

/** The option of each choice a variant was made of: every default for none, or for one the choices do not make. */
export function choicesIn(choices, variant) {
  const all = combinations(choices)

  // The first combination is every default, the only one that makes no variant.
  return all.find((chosen) => variantFrom(choices, chosen) === variant) ?? all[0]
}

/** Whether gear offering its « Support » (#1539) is drawn on its stand or table in `variant`. */
export const isOnStand = (choices, variant) => choicesIn(choices, variant).support === 'on_stand'

/** What a model's pictures and its manifest entry are named: the slug, followed by the variant for one. */
export function modelName(slug, variant = null) {
  return variant ? `${slug}.${variant}` : slug
}

/** The catalogue's entry for an element's variant, or null: one it does not list draws as the default model, as the PDF prints it. */
function listedVariant(element, iconsBySlug) {
  if (!element.variant) return null

  return (
    iconsBySlug[element.icon]?.variants?.find((candidate) => candidate.value === element.variant) ??
    null
  )
}

/** The variant an element is drawn as: its own when the catalogue lists it, else null. */
export function drawnVariant(element, iconsBySlug) {
  return listedVariant(element, iconsBySlug)?.value ?? null
}

// One merged entry per variant of a loaded catalogue, so a drag hands each picture the same object.
const drawnModels = new WeakMap()

/** The catalogue entry an element is drawn from: its icon's, with its variant's name, pictures and size over it. */
export function modelOf(element, iconsBySlug) {
  const variant = listedVariant(element, iconsBySlug)
  if (!variant) return iconsBySlug[element.icon]

  if (!drawnModels.has(variant)) {
    const { value: _value, ...drawn } = variant
    drawnModels.set(variant, { ...iconsBySlug[element.icon], ...drawn })
  }

  return drawnModels.get(variant)
}
