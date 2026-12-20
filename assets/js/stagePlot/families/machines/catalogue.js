import { choicesOf } from '../../variantChoices.js'

export const TAGS = {
  dj_decks: {
    fr: 'dj platines vinyles table mixage',
    en: 'dj decks turntables vinyl mixer'
  },
  dj_controller: {
    fr: 'controleur dj controleur djing dj set jog jogs jog wheels pads mixette laptop ordinateur portable table dj platines numeriques',
    en: 'dj controller djing dj set jog wheels pads mixer laptop digital decks'
  },
  sampler: {
    fr: 'sampler echantillonneur pads 16 pads beatmaker beat making groovebox boite a pads live electro hip-hop pied de sampler',
    en: 'pad sampler 16 pads beatmaker beatmaking groovebox live electro hip-hop sampler stand'
  },
  drum_machine: {
    fr: 'boite a rythmes boite a rythme drum machine rythmique sequenceur pas a pas 16 pas step sequencer groovebox electro techno',
    en: 'drum machine beat box rhythm machine step sequencer 16 steps groovebox electro techno'
  }
}

/** The choices an entry's element offers in « Propriétés »: on its stand or table, or alone (#1539). */
export const VARIANTS = choicesOf({
  dj_controller: ['support'],
  sampler: ['support'],
  drum_machine: ['support']
})
