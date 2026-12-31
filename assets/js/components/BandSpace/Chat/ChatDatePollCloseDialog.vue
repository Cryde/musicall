<template>
  <Dialog
    v-model:visible="visible"
    modal
    :header="t('band_space_chat.poll_dates_close.header')"
    :closable="!isBusy"
    :close-on-escape="!isBusy"
    v-bind="sheetDialog"
  >
    <template v-if="poll.are_results_hidden">
      <p class="m-0 text-base font-semibold">{{ t('band_space_chat.poll_dates_close.show_results_question') }}</p>
      <p class="m-0 mt-1.5 text-[0.9375rem]">{{ t('band_space_chat.poll_dates_close.show_results_text') }}</p>
      <p class="m-0 mt-2 text-[0.8125rem] text-surface-600 dark:text-surface-300">
        {{ t('band_space_chat.poll_close.not_answered', { names: notAnsweredNames(poll, viewerId) }) }}
      </p>
    </template>

    <div v-else class="flex flex-col gap-5">
      <p v-if="slots.length === 0" class="m-0 text-[0.9375rem]">{{ t('band_space_chat.poll_dates_close.no_slot') }}</p>
      <template v-else>
        <fieldset class="m-0 min-w-0 border-0 p-0" :aria-describedby="`${id}-slots-hint`">
          <legend class="mb-1.5 p-0 text-sm font-semibold">{{ t('band_space_chat.poll_dates_close.slots') }}</legend>
          <div class="flex flex-col gap-2">
            <label
              v-for="option in slots"
              :key="option.id"
              class="flex cursor-pointer items-start gap-2.5 rounded-[0.5625rem] border px-3 py-2.5 text-[0.90625rem] has-disabled:cursor-default has-disabled:opacity-60"
              :class="
                draft.optionIds.includes(option.id)
                  ? 'border-primary bg-primary-50 dark:bg-primary-400/10'
                  : 'border-surface-300 dark:border-surface-700'
              "
            >
              <Checkbox
                v-model="draft.optionIds"
                :value="option.id"
                :disabled="isFull && !draft.optionIds.includes(option.id)"
              />
              <span class="min-w-0 flex-1 leading-snug">
                <span class="block font-semibold">{{ slotLabel(option.slot) }}</span>
                <small v-if="option.slot.absent.length > 0" class="block text-[0.8125rem] text-amber-800 dark:text-amber-300">
                  {{ absentLabel(option.slot.absent) }}
                </small>
              </span>
              <span class="shrink-0 text-[0.84375rem] font-semibold tabular-nums">
                {{ t('band_space_chat.poll_dates_close.slot_votes', { count: option.vote_count, total: pollMemberCount(poll) }) }}
              </span>
            </label>
          </div>
          <small :id="`${id}-slots-hint`" class="mt-1.5 block text-[0.8125rem] text-surface-600 dark:text-surface-300">
            {{ t('band_space_chat.poll_dates_close.slots_hint', { max: MAX_KEPT_SLOTS }) }}
          </small>
        </fieldset>

        <div class="flex flex-col gap-1.5">
          <label :for="`${id}-title`" class="text-sm font-semibold">{{ t('band_space_chat.poll_dates_close.event') }}</label>
          <InputText :id="`${id}-title`" v-model="draft.title" class="w-full" :maxlength="EVENT_TITLE_MAX_LENGTH" />
        </div>

        <div class="flex flex-col gap-1.5">
          <label :for="`${id}-location`" class="text-sm font-semibold">{{ t('band_space_chat.poll_dates_close.location') }}</label>
          <InputText :id="`${id}-location`" v-model="draft.location" class="w-full" :maxlength="EVENT_LOCATION_MAX_LENGTH" />
        </div>
      </template>

      <p class="m-0 flex items-start gap-2 text-[0.8125rem] text-surface-600 dark:text-surface-300">
        <i class="pi pi-info-circle pt-0.5 text-[0.8125rem]!" aria-hidden="true" />
        <span>{{ t('band_space_chat.poll_dates_close.result_note') }} {{ availableNote }}</span>
      </p>
    </div>

    <template #footer>
      <template v-if="poll.are_results_hidden">
        <Button
          :label="t('band_space_chat.poll_dates_close.cancel')"
          class="max-md:min-h-11"
          severity="secondary"
          text
          :disabled="isBusy"
          @click="visible = false"
        />
        <BusyButton
          :label="t('band_space_chat.poll_dates_close.show_results')"
          class="max-md:min-h-11"
          :busy="isBusy"
          @click="emit('show-results')"
        />
      </template>
      <template v-else>
        <BusyButton
          :label="t('band_space_chat.poll_dates_close.without_date')"
          class="max-md:min-h-11"
          severity="secondary"
          text
          :busy="isBusy && !isKeepingSlots"
          :disabled="isBusy && isKeepingSlots"
          @click="close()"
        />
        <BusyButton
          v-if="slots.length > 0"
          :label="t('band_space_chat.poll_dates_close.create_events', draft.optionIds.length)"
          class="max-md:min-h-11"
          :busy="isBusy && isKeepingSlots"
          :disabled="!keptSlots || (isBusy && !isKeepingSlots)"
          @click="close(keptSlots)"
        />
      </template>
    </template>
  </Dialog>
</template>

<script setup>
import Button from 'primevue/button'
import Checkbox from 'primevue/checkbox'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import { computed, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSheetDialog } from '../../../composables/useSheetDialog.js'
import {
  closingDraft,
  EVENT_LOCATION_MAX_LENGTH,
  EVENT_TITLE_MAX_LENGTH,
  keptSlotsFromDraft,
  MAX_KEPT_SLOTS,
  slotsToChoose,
  stillOffered
} from '../../../utils/chatDatePollClosing.js'
import { notAnsweredNames, pollMemberCount } from '../../../utils/chatPoll.js'
import { absentLabel, slotLabel } from '../../../utils/chatPollSlot.js'
import { nameInSentence } from '../../../utils/chatReactors.js'
import { nameList } from '../../../utils/nameList.js'
import BusyButton from '../../Global/BusyButton.vue'

/**
 * « Quel créneau garder ? » (#1646): what closing a date poll puts in the agenda. The votes are what one
 * chooses by, so hidden results are shown to everybody first, or not at all.
 */
const props = defineProps({
  poll: { type: Object, required: true },
  viewerId: { type: String, default: null },
  isBusy: { type: Boolean, default: false }
})

const emit = defineEmits({
  'show-results': null,
  /** The slots to keep, or nothing to close without a date. */
  'close-poll': null
})
const visible = defineModel('visible', { type: Boolean, default: false })

const { t } = useI18n()
const id = useId()
const sheetDialog = useSheetDialog('30rem')

const slots = computed(() => slotsToChoose(props.poll))
const draft = ref(closingDraft(props.poll))
const isFull = computed(() => draft.value.optionIds.length >= MAX_KEPT_SLOTS)
const keptSlots = computed(() => keptSlotsFromDraft(draft.value))
/** Which of the two ways to close was chosen: that button waits, and the other is turned off. */
const isKeepingSlots = ref(false)

function close(slotsToKeep) {
  isKeepingSlots.value = slotsToKeep !== undefined
  emit('close-poll', slotsToKeep)
}

// Once the votes can be read, and afresh each time the dialog opens: they may have changed in between.
watch([visible, () => props.poll.are_results_hidden], () => {
  if (visible.value) draft.value = closingDraft(props.poll)
})

watch(slots, () => {
  draft.value.optionIds = stillOffered(draft.value.optionIds, slots.value)
})

/** Who finds « Dispo » already answered. Several events have each their own, too many to name. */
const availableNote = computed(() => {
  if (draft.value.optionIds.length > 1)
    return t('band_space_chat.poll_dates_close.available_each_note')
  const kept = slots.value.find((option) => option.id === draft.value.optionIds[0])

  return kept?.vote_count > 0
    ? t(
        'band_space_chat.poll_dates_close.available_note',
        { names: nameList(kept.voters.map((voter) => nameInSentence(voter, props.viewerId))) },
        kept.voters.length
      )
    : ''
})
</script>
