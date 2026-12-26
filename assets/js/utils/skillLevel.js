import { i18n } from '../i18n/index.js'

/** How many of the four bars a musician's level fills, as the profile and the teacher page draw it. */
const SKILL_STEPS = { beginner: 1, intermediate: 2, advanced: 3, professional: 4 }

export const SKILL_STEP_COUNT = 4

export function skillSteps(level) {
  return SKILL_STEPS[level] ?? 0
}

/** The levels a musician picks from, the lowest first. */
export function skillLevelOptions() {
  const { t } = i18n.global
  return [
    { value: 'beginner', label: t('profile.musician.skill_level.beginner') },
    { value: 'intermediate', label: t('profile.musician.skill_level.intermediate') },
    { value: 'advanced', label: t('profile.musician.skill_level.advanced') },
    { value: 'professional', label: t('profile.musician.skill_level.professional') }
  ]
}
