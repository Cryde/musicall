<template>
  <!-- Inside clickable rows: a click here answers, it must not also open the entry. -->
  <div
    class="flex items-center gap-1.5"
    :class="{ 'flex-wrap': stacked }"
    role="group"
    :aria-label="t('band_space_agenda.availability.my_availability_for', { title: item.title })"
    @click.stop
    @keydown.enter.stop
    @keydown.space.stop
  >
    <span
      v-if="myAnswer === 'absent'"
      class="text-xs text-amber-700 dark:text-amber-300"
      :class="{ 'basis-full': stacked }"
    >
      {{ t('band_space_agenda.availability.absence_declared') }}
    </span>
    <!-- Busy rather than "loading" or disabled, which would drop the focus. -->
    <Button
      v-for="choice in CHOICES"
      :key="choice.value"
      type="button"
      size="small"
      :icon="savingAnswer === choice.value ? 'pi pi-spin pi-spinner' : choice.icon"
      :label="t(choice.labelKey)"
      :severity="choice.severity"
      :outlined="myAnswer !== choice.value"
      :aria-pressed="myAnswer === choice.value"
      :aria-busy="savingAnswer === choice.value"
      :class="roomy ? 'h-9! px-3.5! text-sm! pointer-coarse:h-11!' : 'py-0.5! px-2! text-xs!'"
      @click="handleAnswer(choice.value)"
    />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import { useToast } from 'primevue/usetoast'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import bandSpaceAgendaApi from '../../../api/bandSpace/band-space-agenda.js'

const props = defineProps({
  bandSpaceId: { type: String, required: true },
  // An agenda feed item: a manual entry that asks, on a date still ahead (canAnswerFromAgenda).
  item: { type: Object, required: true },
  // For a thumb: 44px high under a finger, 36px with a mouse. The compact pair is about 26px.
  roomy: { type: Boolean, default: false },
  // « Absence déclarée » on its own line above the buttons, for a narrow card.
  stacked: { type: Boolean, default: false }
})

const emit = defineEmits(['answered'])

const CHOICES = [
  {
    value: 'yes',
    labelKey: 'band_space_agenda.availability.quick_yes',
    icon: 'pi pi-check',
    severity: 'success'
  },
  {
    value: 'no',
    labelKey: 'band_space_agenda.availability.quick_no',
    icon: 'pi pi-times',
    severity: 'danger'
  }
]

const { t } = useI18n()
const toast = useToast()
const savingAnswer = ref(null)

// `absent` comes from a declared absence, not an answer, so neither button is pressed for it.
const myAnswer = computed(() => props.item.metadata?.my_availability ?? null)

async function handleAnswer(answer) {
  if (myAnswer.value === answer || savingAnswer.value !== null) return

  savingAnswer.value = answer
  try {
    const availability = await bandSpaceAgendaApi.answerAvailability(
      props.bandSpaceId,
      props.item.source_id,
      props.item.metadata.occurrence_date,
      answer
    )
    emit('answered', {
      entryId: props.item.source_id,
      occurrenceDate: props.item.metadata.occurrence_date,
      availability
    })
  } catch (error) {
    toast.add({
      severity: 'error',
      summary: t('band_space_agenda.availability.answer_failed'),
      detail: error?.message ?? t('band_space_agenda.availability.retry_soon'),
      life: 5000
    })
  } finally {
    savingAnswer.value = null
  }
}
</script>
