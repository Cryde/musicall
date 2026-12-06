import { backline, input } from '../../suggestionRows.js'

export const SUGGESTIONS = {
  drum_kit: {
    group: 'drums',
    role: 'kit',
    items: [
      input('kick-in', 'KICK IN', 'Beta 91A', { phantom: true }),
      input('kick-out', 'KICK OUT', 'Beta 52A', { stand: 'Petit pied perche' }),
      input('snare-top', 'SNARE TOP', 'SM57', { stand: 'Petit pied perche' }),
      input('snare-bottom', 'SNARE BOTTOM', 'e604', { stand: 'Pince', checked: false }),
      input('hi-hat', 'HI-HAT', 'SM81', { stand: 'Petit pied perche', phantom: true }),
      input('tom-1', 'TOM 1', 'e604', { stand: 'Pince' }),
      input('tom-2', 'TOM 2', 'e604', { stand: 'Pince' }),
      input('floor-tom', 'FLOOR TOM', 'e604', { stand: 'Pince' }),
      input('ride', 'RIDE', 'SM81', {
        stand: 'Petit pied perche',
        phantom: true,
        checked: false
      }),
      input('oh', 'OH', 'KM 184', { stand: 'Grand pied perche', phantom: true, stereo: true }),
      backline('kick', 'Grosse caisse 22" et sa pédale'),
      backline('snare', 'Caisse claire 14" et son pied'),
      backline('hi-hat', 'Charleston et son pied'),
      backline('toms', 'Toms 10", 12" et 16"'),
      backline('cymbals', 'Pieds de cymbale perche', { qty: 2 }),
      backline('rug', 'Tapis de batterie'),
      backline('throne', 'Siège de batterie')
    ]
  },
  // A part of a kit shares the kit's keys for the same gear, so beside a kit it starts unchecked.
  drum_stool: {
    group: 'drums',
    role: 'kit-part',
    items: [backline('throne', 'Siège de batterie')]
  },
  drum_kit_jazz: {
    group: 'drums',
    role: 'kit',
    items: [
      input('kick', 'KICK', 'Beta 52A', { stand: 'Petit pied perche' }),
      input('snare', 'SNARE', 'SM57', { stand: 'Petit pied perche' }),
      input('hi-hat', 'HI-HAT', 'SM81', {
        stand: 'Petit pied perche',
        phantom: true,
        checked: false
      }),
      input('tom', 'TOM', 'e604', { stand: 'Pince', checked: false }),
      input('floor-tom', 'FLOOR TOM', 'e604', { stand: 'Pince', checked: false }),
      input('oh', 'OH', 'KM 184', { stand: 'Grand pied perche', phantom: true, stereo: true }),
      backline('kick', 'Grosse caisse 18" et sa pédale'),
      backline('snare', 'Caisse claire 14" et son pied'),
      backline('toms', 'Tom 12" et tom basse 14"'),
      backline('hi-hat', 'Charleston et son pied'),
      backline('cymbals', 'Pieds de cymbale perche', { qty: 2 }),
      backline('rug', 'Tapis de batterie'),
      backline('throne', 'Siège de batterie')
    ]
  },
  drum_kit_double: {
    group: 'drums',
    role: 'kit',
    items: [
      input('kick-l', 'KICK L', 'Beta 91A', { phantom: true }),
      input('kick-r', 'KICK R', 'Beta 91A', { phantom: true }),
      input('snare-top', 'SNARE TOP', 'SM57', { stand: 'Petit pied perche' }),
      input('snare-bottom', 'SNARE BOTTOM', 'e604', { stand: 'Pince', checked: false }),
      input('hi-hat', 'HI-HAT', 'SM81', { stand: 'Petit pied perche', phantom: true }),
      input('tom-1', 'TOM 1', 'e604', { stand: 'Pince' }),
      input('tom-2', 'TOM 2', 'e604', { stand: 'Pince' }),
      input('floor-tom-1', 'FLOOR TOM 1', 'e604', { stand: 'Pince' }),
      input('floor-tom-2', 'FLOOR TOM 2', 'e604', { stand: 'Pince' }),
      input('ride', 'RIDE', 'SM81', {
        stand: 'Petit pied perche',
        phantom: true,
        checked: false
      }),
      input('oh', 'OH', 'KM 184', { stand: 'Grand pied perche', phantom: true, stereo: true }),
      backline('kicks', 'Grosse caisse 22" et sa pédale', { qty: 2 }),
      backline('snare', 'Caisse claire 14" et son pied'),
      backline('hi-hat', 'Charleston et son pied'),
      backline('toms', 'Toms 12" et 13"'),
      backline('floor-toms', 'Toms basses 16" et 18"'),
      backline('cymbals', 'Pieds de cymbale perche', { qty: 4 }),
      backline('rug', 'Grand tapis de batterie'),
      backline('throne', 'Siège de batterie')
    ]
  },
  drum_kit_electronic: {
    group: 'drums',
    role: 'kit',
    items: [
      input('drums', 'DRUMS', 'DI stéréo', { stereo: true }),
      backline('kit', 'Rack et pads de batterie électronique'),
      backline('module', 'Module de batterie électronique'),
      backline('pedals', 'Pédales de grosse caisse et de charleston'),
      backline('rug', 'Tapis de batterie', { checked: false }),
      backline('throne', 'Siège de batterie')
    ]
  },
  kick_drum: {
    group: 'drums',
    role: 'kit-part',
    items: [
      input('kick-in', 'KICK IN', 'Beta 91A', { phantom: true }),
      input('kick-out', 'KICK OUT', 'Beta 52A', { stand: 'Petit pied perche' }),
      backline('kick', 'Grosse caisse 22" et sa pédale')
    ]
  },
  snare_drum: {
    group: 'drums',
    role: 'kit-part',
    items: [
      input('snare-top', 'SNARE TOP', 'SM57', { stand: 'Petit pied perche' }),
      input('snare-bottom', 'SNARE BOTTOM', 'e604', { stand: 'Pince', checked: false }),
      backline('snare', 'Caisse claire 14" et son pied')
    ]
  },
  floor_tom: {
    group: 'drums',
    role: 'kit-part',
    items: [
      input('floor-tom', 'FLOOR TOM', 'e604', { stand: 'Pince' }),
      backline('toms', 'Tom basse 16"')
    ]
  },
  hi_hat: {
    group: 'drums',
    role: 'kit-part',
    items: [
      input('hi-hat', 'HI-HAT', 'SM81', { stand: 'Petit pied perche', phantom: true }),
      backline('hi-hat', 'Charleston 14" et son pied')
    ]
  },
  cymbal_straight: {
    group: 'drums',
    role: 'kit-part',
    items: [backline('cymbals', 'Pied de cymbale droit')]
  },
  cymbal_boom: {
    group: 'drums',
    role: 'kit-part',
    items: [backline('cymbals', 'Pied de cymbale perche')]
  },
  drum_rug: {
    group: 'drums',
    role: 'kit-part',
    items: [backline('rug', 'Tapis de batterie 2 × 1,8 m')]
  },
  drum_shield: {
    group: 'drums',
    items: [backline('shield', 'Paravent de batterie, 5 panneaux')]
  },
  drum_pad: {
    group: 'drums',
    items: [
      input('pad', 'PAD', 'DI stéréo', { stereo: true }),
      backline('stand', 'Pied de caisse claire pour le pad')
    ]
  },
  double_pedal: {
    group: 'drums',
    role: 'kit-part',
    items: [backline('pedal', 'Double pédale de grosse caisse')]
  }
}
