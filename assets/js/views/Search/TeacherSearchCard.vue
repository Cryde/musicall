<template>
  <article class="bg-surface-0 dark:bg-surface-900 shadow-sm rounded-2xl overflow-hidden h-full flex flex-col">
    <div class="p-4 flex flex-col flex-1">
      <div class="flex gap-3 md:gap-4">
        <router-link :to="teacherRoute" class="shrink-0" tabindex="-1" aria-hidden="true">
          <MemberAvatar :page="avatarPage" size="!w-12 !h-12 md:!w-16 md:!h-16" />
        </router-link>
        <div class="flex-1 min-w-0">
          <h3 class="m-0">
            <router-link
              :to="teacherRoute"
              class="block truncate font-medium text-base md:text-lg leading-tight text-surface-900 dark:text-surface-0 hover:text-primary transition-colors"
            >
              {{ teacher.name }}
            </router-link>
          </h3>
          <p class="mt-0.5 mb-0 truncate text-sm text-surface-500 dark:text-surface-400 first-letter:uppercase">{{ teachesLine }}</p>
        </div>
      </div>

      <p
        v-if="teacher.lesson_price != null || teacher.free_trial"
        class="mt-2.5 mb-0 flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm text-surface-600 dark:text-surface-400"
      >
        <template v-if="teacher.lesson_price != null">
          <span class="text-lg font-bold text-surface-900 dark:text-surface-0">
            {{ t('search.teacher.price_from', { price: formatLessonPrice(teacher.lesson_price) }) }}
          </span>
          <span>{{ t('search.teacher.per_minutes', { minutes: teacher.lesson_minutes }) }}</span>
        </template>
        <span
          v-if="teacher.free_trial"
          class="px-2 py-0.5 rounded-md font-medium bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-300"
        >
          {{ t('search.teacher.free_trial_badge') }}
        </span>
      </p>

      <StylePills :styles="teacher.styles" />
      <ResultPlaceLine :result="teacher" remote-word="online" />
      <p v-if="levelsLabel" class="mt-1 mb-0 flex items-center gap-1.5 text-sm text-surface-500 dark:text-surface-400">
        <i class="pi pi-graduation-cap text-xs" aria-hidden="true" />{{ levelsLabel }}
      </p>
      <button
        v-if="teacher.media"
        type="button"
        :aria-label="isPlaying ? undefined : t('search.teacher.listen_aria', { name: teacher.name })"
        :aria-expanded="isPlaying"
        class="mt-1 self-start inline-flex items-center gap-1.5 text-sm font-medium text-primary-700 dark:text-primary-300 hover:underline cursor-pointer"
        @click="emit('toggle-listen')"
      >
        <i :class="[isPlaying ? 'pi pi-times' : 'pi pi-play-circle', 'text-xs']" aria-hidden="true" />
        {{ isPlaying ? t('search.teacher.listen_close') : t('search.teacher.listen') }}
      </button>
      <div
        v-if="isPlaying && teacher.media"
        class="mt-3 overflow-hidden rounded-xl"
        :style="{ height: `${mediaEmbedHeight(teacher.media)}px` }"
      >
        <MediaEmbedFrame :media="teacher.media" autoplay compact />
      </div>

      <ServiceCardActions :result="teacher" :page-route="teacherRoute" :contact-origin="{ fromTeacherProfile: true }" />
    </div>
  </article>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import MediaEmbedFrame from '../../components/Media/MediaEmbedFrame.vue'
import ResultPlaceLine from '../../components/Search/Service/ResultPlaceLine.vue'
import ServiceCardActions from '../../components/Search/Service/ServiceCardActions.vue'
import StylePills from '../../components/Search/Service/StylePills.vue'
import MemberAvatar from '../../components/Service/Page/MemberAvatar.vue'
import { getStudentLevelLabel } from '../../constants/teacherProfile.js'
import { intlLocale } from '../../i18n/formatLocale.js'
import { mediaEmbedHeight } from '../../utils/mediaEmbed.js'
import { formatLessonPrice, levelsLine } from '../../utils/teacherPage.js'
import { teacherPageLocation } from '../../utils/teacherResults.js'
import { instrumentsOf } from '../../utils/teacherSearch.js'

/**
 * One teacher of the teacher search (#1314), on the musician card's model (#1456). « Écouter » plays their first
 * media in the card, one card at a time.
 */
const props = defineProps({
  teacher: { type: Object, required: true },
  isPlaying: { type: Boolean, default: false },
  /** The instrument the list was searched with, which the teacher page opens on (#1315). */
  instrumentSlug: { type: String, default: null }
})

const emit = defineEmits(['toggle-listen'])

const { t } = useI18n()

const avatarPage = computed(() => ({
  profile_picture_url: props.teacher.profile_picture_url,
  display_name: props.teacher.name,
  username: props.teacher.username
}))

const teachesLine = computed(() => {
  const names = props.teacher.instruments.map((instrument) => instrument.name)
  return names.length
    ? t('search.teacher.teaches', { instruments: instrumentsOf(names, intlLocale()) })
    : t('search.teacher.teaches_music')
})

// « Débutant à intermédiaire »: the second level reads inside the sentence, as on the teacher's page.
const lower = (level) => getStudentLevelLabel(level).toLocaleLowerCase(intlLocale())
const levelsLabel = computed(() => {
  const line = levelsLine(props.teacher.student_levels)
  switch (line?.key) {
    case 'all':
      return t('search.teacher.levels_all')
    case 'one':
      return getStudentLevelLabel(line.level)
    case 'range':
      return t('profile.teacher_page.level_range', {
        from: getStudentLevelLabel(line.from),
        to: lower(line.to)
      })
    case 'pair':
      return t('search.teacher.levels_pair', {
        first: getStudentLevelLabel(line.first),
        second: lower(line.second)
      })
    default:
      return null
  }
})

const teacherRoute = computed(() =>
  teacherPageLocation(props.teacher.username, props.instrumentSlug)
)
</script>
