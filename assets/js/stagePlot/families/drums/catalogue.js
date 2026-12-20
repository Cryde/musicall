export const TAGS = {
  drum_kit: {
    fr: 'batterie futs drums cymbales',
    en: 'drum kit drums shells cymbals'
  },
  drum_stool: {
    fr: 'siege de batterie tabouret batteur',
    en: 'drum throne stool seat drummer'
  },
  drum_kit_jazz: {
    fr: 'batterie jazz kit drums 4 futs quatre futs petite batterie bebop be-bop 18 pouces bois naturel acoustique',
    en: 'jazz kit drums 4 piece four piece small kit bebop be-bop 18 inch natural wood acoustic'
  },
  drum_kit_double: {
    fr: 'batterie double grosse caisse double kick deux grosses caisses metal drums toms china gros kit',
    en: 'double kick drum kit two bass drums double bass drum metal drums toms china big kit'
  },
  drum_kit_electronic: {
    fr: 'batterie electronique e-drum edrum electro pads mesh module silencieuse numerique drums',
    en: 'electronic drum kit e-drums edrums electric pads mesh module silent digital drums'
  },
  kick_drum: {
    fr: 'grosse caisse gc kick bass drum pedale 22 pouces fut',
    en: 'kick drum bass drum bd kick pedal 22 inch shell'
  },
  snare_drum: {
    fr: 'caisse claire cc snare pied de caisse claire timbre fut',
    en: 'snare drum sd snare stand shell'
  },
  floor_tom: {
    fr: 'tom basse floor tom tom 16 pouces fut',
    en: 'floor tom tom 16 inch shell'
  },
  tom_stand: {
    fr: 'tom sur pied tom alto tom 12 pouces pied de caisse claire panier fut',
    en: 'tom on stand rack tom 12 inch snare stand basket shell'
  },
  hi_hat: {
    fr: 'charleston hi-hat hihat hh cymbales pied pedale',
    en: 'hi-hat hihat hh hats cymbals stand pedal'
  },
  cymbal_straight: {
    fr: 'cymbale crash pied droit pied de cymbale',
    en: 'cymbal crash straight stand cymbal stand'
  },
  cymbal_boom: {
    fr: 'cymbale ride crash pied perche perchette boom pied de cymbale',
    en: 'cymbal ride crash boom stand cymbal stand'
  },
  overhead_mic: {
    fr: 'micro overhead oh overheads micros au-dessus de la batterie statique condensateur grand pied perche km184 km 184',
    en: 'overhead mic oh overheads drum overheads condenser pencil mic small diaphragm tall boom stand km184 km 184'
  },
  drum_rug: {
    fr: 'tapis de batterie moquette carpette antiderapant',
    en: 'drum rug carpet mat non-slip'
  },
  drum_shield: {
    fr: 'paravent plexiglas plexi ecran acoustique drum shield cabine batterie',
    en: 'drum shield plexiglass perspex screen acoustic screen drum booth'
  },
  drum_pad: {
    fr: 'pad electronique multipad multi-pad sample pad samples declencheur pads',
    en: 'electronic pad multipad multi-pad sample pad samples trigger pads'
  },
  double_pedal: {
    fr: 'double pedale double grosse caisse double kick pedale gc',
    en: 'double kick pedal double pedal bass drum pedal'
  }
}

/**
 * The choices an entry's element offers in « Propriétés » (#1528), each option's name the default
 * first, and the words it is labelled with. variants.js makes the variant from them.
 */
export const VARIANTS = {
  kick_drum: [
    {
      name: 'pedal',
      labelKey: 'band_space_tech_rider.inspector.variants.pedal',
      options: [
        {
          value: 'single_pedal',
          labelKey: 'band_space_tech_rider.inspector.variants.single_pedal'
        },
        { value: 'double_pedal', labelKey: 'band_space_tech_rider.inspector.variants.double_pedal' }
      ]
    },
    {
      name: 'toms',
      labelKey: 'band_space_tech_rider.inspector.variants.toms',
      options: [
        { value: 'no_tom', labelKey: 'band_space_tech_rider.inspector.variants.no_tom' },
        { value: 'one_tom', labelKey: 'band_space_tech_rider.inspector.variants.one_tom' },
        { value: 'two_toms', labelKey: 'band_space_tech_rider.inspector.variants.two_toms' }
      ]
    }
  ]
}

/**
 * How « Propriétés » names each row of a drum's sizes (#1537): a kick's toms by their part, the
 * element's own drum by its slug.
 */
export const PROPERTY_PARTS = {
  kick_drum: 'band_space_tech_rider.inspector.properties.kick_drum',
  snare_drum: 'band_space_tech_rider.inspector.properties.snare_drum',
  floor_tom: 'band_space_tech_rider.inspector.properties.floor_tom',
  tom_stand: 'band_space_tech_rider.inspector.properties.tom',
  hi_hat: 'band_space_tech_rider.inspector.properties.hi_hat',
  cymbal_straight: 'band_space_tech_rider.inspector.properties.cymbal',
  cymbal_boom: 'band_space_tech_rider.inspector.properties.cymbal',
  tom_1: 'band_space_tech_rider.inspector.properties.tom_1',
  tom_2: 'band_space_tech_rider.inspector.properties.tom_2'
}
