<template>
  <div class="flex flex-col gap-5">
    <div class="flex flex-col gap-1.5">
      <span :id="daysLabelId" class="text-sm font-semibold">
        {{ single ? t('band_space_chat.poll_slots.day') : t('band_space_chat.poll_slots.days') }}
      </span>
      <DatePicker
        ref="calendar"
        :model-value="single ? (days[0] ?? null) : days"
        inline
        :selection-mode="single ? 'single' : 'multiple'"
        :max-date-count="POLL_MAX_OPTIONS"
        :min-date="today"
        class="w-full"
        :aria-labelledby="daysLabelId"
        @update:model-value="chooseDays"
        @month-change="({ month, year }) => showMonth(year, month - 1)"
        @year-change="({ month, year }) => showMonth(year, month)"
      >
        <template #date="{ date }">
          <span class="relative">
            {{ date.day }}
            <span
              v-if="absencesOn(new Date(date.year, date.month, date.day)).length > 0"
              class="absolute -bottom-0.5 left-1/2 size-1.5 -translate-x-1/2 rounded-full bg-amber-500"
            />
          </span>
        </template>
      </DatePicker>
      <ul v-if="shownAbsences.length > 0" class="m-0 flex list-none flex-col gap-0.5 p-0 text-[0.8125rem] text-surface-600 dark:text-surface-300">
        <li v-for="absence in shownAbsences" :key="absence.id" class="flex items-center gap-2">
          <span class="size-1.5 shrink-0 rounded-full bg-amber-500" aria-hidden="true" />
          {{ absenceSentence(absence) }}
        </li>
      </ul>
    </div>

    <fieldset v-if="rows.length > 0" class="m-0 min-w-0 border-0 p-0">
      <legend class="mb-1.5 p-0 text-sm font-semibold">{{ t('band_space_chat.poll_slots.hours') }}</legend>
      <ul class="m-0 flex list-none flex-col gap-3.5 p-0">
        <li v-for="row in rows" :key="row.day.getTime()" class="flex flex-col gap-1.5">
          <div class="flex min-h-10 items-center gap-2">
            <span class="min-w-0 flex-1 text-sm font-semibold">{{ formatDayWithWeekday(row.day) }}</span>
            <template v-if="!row.isAllDay">
              <InputMask
                v-model="row.start"
                mask="99:99"
                class="w-[4.75rem] shrink-0"
                :invalid="!parseTimeText(row.start)"
                :placeholder="t('band_space_agenda.entry.time_placeholder')"
                :aria-label="t('band_space_chat.poll_slots.start', { day: dayLabel(row) })"
                :aria-describedby="problemId(row)"
                @focus="dayBeingTyped = row.day"
                @blur="dayBeingTyped = null"
              />
              <InputMask
                v-model="row.end"
                mask="99:99"
                class="w-[4.75rem] shrink-0"
                :invalid="Boolean(row.end) && !parseTimeText(row.end)"
                :placeholder="t('band_space_agenda.entry.time_placeholder')"
                :aria-label="t('band_space_chat.poll_slots.end', { day: dayLabel(row) })"
                :aria-describedby="problemId(row)"
              />
            </template>
            <Button
              v-if="!single"
              icon="pi pi-times"
              severity="secondary"
              text
              rounded
              class="shrink-0"
              :aria-label="t('band_space_chat.poll_slots.remove', { day: dayLabel(row) })"
              @click="chooseDays(days.filter((day) => day !== row.day))"
            />
          </div>
          <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[0.8125rem]">
            <span class="flex items-center gap-2">
              <Checkbox v-model="row.isAllDay" :input-id="`${id}-all-day-${row.day.getTime()}`" binary />
              <label :for="`${id}-all-day-${row.day.getTime()}`" class="select-none">
                {{ t('band_space_agenda.common.all_day') }}
              </label>
            </span>
            <span v-if="endsNextDay(row)" class="text-surface-600 dark:text-surface-300">
              {{ t('band_space_chat.poll_slots.ends_next_day') }}
            </span>
            <span v-if="absencesOn(row.day).length > 0" class="text-amber-800 dark:text-amber-300">
              {{ absentLabel(absencesOn(row.day)) }}
            </span>
            <!-- Always there, as a live region is only read when it changes. -->
            <span :id="problemId(row)" role="status" class="text-red-700 dark:text-red-400">{{ rowProblem(row, { isTypingStart: dayBeingTyped === row.day }) }}</span>
          </div>
        </li>
      </ul>
    </fieldset>
  </div>
</template>

<script setup>
import { addYears, endOfMonth, format, startOfMonth, startOfToday } from 'date-fns'
import Button from 'primevue/button'
import Checkbox from 'primevue/checkbox'
import DatePicker from 'primevue/datepicker'
import InputMask from 'primevue/inputmask'
import { computed, onMounted, ref, useId, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import bandSpaceAbsenceApi from '../../../api/bandSpace/band-space-absence.js'
import { dateFnsLocale } from '../../../i18n/formatLocale.js'
import { absenceSentence, absencesBetween } from '../../../utils/absenceRange.js'
import { endsNextDay, rowProblem, rowsForDays } from '../../../utils/chatDatePollDraft.js'
import { POLL_MAX_OPTIONS } from '../../../utils/chatPoll.js'
import { absentLabel } from '../../../utils/chatPollSlot.js'
import { formatDayWithWeekday } from '../../../utils/date.js'
import { parseTimeText } from '../../../utils/timeText.js'

/** The days a date poll proposes, tapped on a month, then the hours of each (#1646). */
const props = defineProps({
  bandSpaceId: { type: String, required: true },
  /** One slot only, for the one a member adds. */
  single: { type: Boolean, default: false }
})

/** From rowsForDays(). */
const rows = defineModel('rows', { type: Array, required: true })

const { t } = useI18n()
const id = useId()
const daysLabelId = `${id}-days`
const today = startOfToday()

const days = computed(() => rows.value.map((row) => row.day))
/** Spelled out for a screen reader, the row showing « ven. 8 janv. ». */
const dayLabel = (row) => format(row.day, 'EEEE d MMMM', { locale: dateFnsLocale() })

/** Whose start is being typed: emptied to be typed again, it is not missing yet. */
const dayBeingTyped = ref(null)
const problemId = (row) => `${id}-problem-${row.day.getTime()}`

function chooseDays(chosen) {
  rows.value = rowsForDays(rows.value, [chosen ?? []].flat())
}

const calendar = useTemplateRef('calendar')
const shownMonth = ref(startOfMonth(rows.value.at(-1)?.day ?? today))

function showMonth(year, month) {
  shownMonth.value = new Date(year, month)
}

// PrimeVue goes to the month of its last date whenever its value changes: taking a day back would turn the page.
watch(
  days,
  () => {
    calendar.value.currentMonth = shownMonth.value.getMonth()
    calendar.value.currentYear = shownMonth.value.getFullYear()
  },
  { flush: 'post' }
)

/** How far ahead the absences are read: past it, a day shows none. */
const ABSENCES_HORIZON_YEARS = 2
const absences = ref([])
const absencesOn = (day) => absencesBetween(absences.value, day, day)
const shownAbsences = computed(() =>
  absencesBetween(absences.value, shownMonth.value, endOfMonth(shownMonth.value))
)

onMounted(async () => {
  try {
    absences.value = await bandSpaceAbsenceApi.getAbsences(props.bandSpaceId, {
      from: format(today, 'yyyy-MM-dd'),
      to: format(addYears(today, ABSENCES_HORIZON_YEARS), 'yyyy-MM-dd')
    })
  } catch (e) {
    // They help choosing, and the card of the poll shows them again.
    console.error('Failed to load the absences:', e)
  }
})
</script>
