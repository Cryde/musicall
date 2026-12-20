// The choices « Propriétés » offers an element of an entry that comes in versions (#1528), each written
// once, whichever entries offer it: its options, the default first, and the words it is labelled with.
// A family's catalogue.js names the choices of each of its entries.

const CHOICES = {
  pedal: {
    labelKey: 'band_space_tech_rider.inspector.variants.pedal',
    options: [
      { value: 'single_pedal', labelKey: 'band_space_tech_rider.inspector.variants.single_pedal' },
      { value: 'double_pedal', labelKey: 'band_space_tech_rider.inspector.variants.double_pedal' }
    ]
  },
  toms: {
    labelKey: 'band_space_tech_rider.inspector.variants.toms',
    options: [
      { value: 'no_tom', labelKey: 'band_space_tech_rider.inspector.variants.no_tom' },
      { value: 'one_tom', labelKey: 'band_space_tech_rider.inspector.variants.one_tom' },
      { value: 'two_toms', labelKey: 'band_space_tech_rider.inspector.variants.two_toms' }
    ]
  },
  // A rack's height in units (#1539), the 12U on casters first since it was the only one before.
  rack_size: {
    labelKey: 'band_space_tech_rider.inspector.variants.rack_size',
    options: [
      { value: '12u', labelKey: 'band_space_tech_rider.inspector.variants.rack_12u' },
      { value: '2u', labelKey: 'band_space_tech_rider.inspector.variants.rack_2u' },
      { value: '4u', labelKey: 'band_space_tech_rider.inspector.variants.rack_4u' },
      { value: '6u', labelKey: 'band_space_tech_rider.inspector.variants.rack_6u' },
      { value: '8u', labelKey: 'band_space_tech_rider.inspector.variants.rack_8u' }
    ]
  },
  // Gear drawn on its own stand or table, or alone, to stand on a table or a rack (#1539).
  support: {
    labelKey: 'band_space_tech_rider.inspector.variants.support',
    options: [
      { value: 'on_stand', labelKey: 'band_space_tech_rider.inspector.variants.on_stand' },
      { value: 'no_stand', labelKey: 'band_space_tech_rider.inspector.variants.no_stand' }
    ]
  }
}

/** Each entry's choices, named by slug in `namesBySlug`, as variants.js and the inspector read them. */
export function choicesOf(namesBySlug) {
  return Object.fromEntries(
    Object.entries(namesBySlug).map(([slug, names]) => [
      slug,
      names.map((name) => {
        // A misspelt name would only fail later, deep in variants.js.
        if (!CHOICES[name]) throw new Error(`Unknown stage plot choice: ${name}`)

        return { name, ...CHOICES[name] }
      })
    ])
  )
}
