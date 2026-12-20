import { choicesOf } from '../../variantChoices.js'

export const TAGS = {
  keyboard: {
    fr: 'clavier piano synthe synthetiseur orgue',
    en: 'keyboard keys piano synth synthesizer organ'
  },
  keyboard_stand: {
    fr: 'stand support clavier',
    en: 'keyboard stand keys support'
  },
  keyboard_double: {
    fr: 'clavier double deux claviers double clavier stand 2 niveaux stand double etage piano de scene stage piano synthe synthetiseur 88 touches 61 touches clavieriste',
    en: 'two keyboards double keyboard 2 tier stand double stand stage piano synth synthesizer 88 keys 61 keys keyboardist'
  },
  grand_piano: {
    fr: 'piano a queue grand piano queue demi-queue quart de queue piano de concert piano acoustique',
    en: 'grand piano baby grand concert grand acoustic piano'
  },
  upright_piano: {
    fr: 'piano droit piano acoustique piano mural upright',
    en: 'upright piano acoustic piano'
  },
  organ: {
    fr: 'orgue orgue electrique orgue a roues phoniques tirettes drawbars cabine rotative haut-parleur tournant console pedalier jazz gospel soul',
    en: 'organ electric organ tonewheel drawbars rotary speaker console pedals jazz gospel soul'
  },
  electric_piano: {
    fr: 'piano electrique ep piano a lames vintage 73 touches pieds chromes pedale de sustain',
    en: 'electric piano ep tine piano vintage 73 keys chrome legs sustain pedal'
  },
  synth: {
    fr: 'synthetiseur synthe synth analogique monophonique clavier compact molettes pitch modulation 37 touches',
    en: 'synthesizer synth analog monophonic compact keyboard wheels pitch modulation 37 keys'
  },
  accordion: {
    fr: 'accordeon piano a bretelles soufflet clavier basses chromatique musette chaise',
    en: 'accordion piano accordion bellows keyboard bass buttons chromatic chair'
  }
}

/** The choices an entry's element offers in « Propriétés »: on its stand, or alone (#1539). */
export const VARIANTS = choicesOf({ keyboard: ['support'], synth: ['support'] })
