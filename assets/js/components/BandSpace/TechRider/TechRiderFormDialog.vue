<template>
  <Dialog
    v-model:visible="visible"
    :header="t(HEADER_KEYS[mode])"
    modal
    :style="{ width: '28rem' }"
    @hide="resetForm"
  >
    <form class="flex flex-col gap-4" @submit.prevent="handleSubmit">
      <div>
        <label for="techRiderName" class="block text-sm font-medium mb-1">
          {{ t('band_space_tech_rider.form_dialog.name_label') }} <span class="text-red-600 dark:text-red-400">*</span>
        </label>
        <InputText
          id="techRiderName"
          v-model="name"
          autofocus
          :placeholder="t('band_space_tech_rider.form_dialog.name_placeholder')"
          class="w-full"
          :invalid="!!violation"
          :aria-describedby="violation ? 'techRiderNameError' : undefined"
        />
        <small v-if="violation" id="techRiderNameError" role="alert" class="text-red-600 dark:text-red-400">
          {{ violation }}
        </small>
      </div>

      <!-- A duplicate keeps its source's language: the band translates the copy. -->
      <div v-if="!isDuplicate">
        <span id="techRiderLanguageLabel" class="block text-sm font-medium mb-1">
          {{ t('band_space_tech_rider.form_dialog.language_label') }}
        </span>
        <SelectButton
          v-model="language"
          :options="languageOptions"
          option-label="label"
          option-value="value"
          :allow-empty="false"
          aria-labelledby="techRiderLanguageLabel"
          aria-describedby="techRiderLanguageHelp"
        />
        <small id="techRiderLanguageHelp" class="block mt-1 text-surface-600 dark:text-surface-300">
          {{ t('band_space_tech_rider.form_dialog.language_help') }}
        </small>
      </div>

      <div class="flex justify-end gap-2 pt-2">
        <Button
          :label="t('band_space_tech_rider.common.cancel')"
          severity="secondary"
          text
          type="button"
          @click="visible = false"
        />
        <Button :label="t(SUBMIT_LABEL_KEYS[mode])" type="submit" :loading="isSubmitting" />
      </div>
    </form>
  </Dialog>
</template>

<script setup>
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import SelectButton from 'primevue/selectbutton'
import { useToast } from 'primevue/usetoast'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useBandTechRidersStore } from '../../../store/bandSpace/bandSpaceTechRiders.js'
import { languageLabel } from '../../../utils/announceLanguages.js'
import {
  asRiderLanguage,
  DEFAULT_RIDER_LANGUAGE,
  RIDER_LANGUAGES
} from '../../../utils/riderLanguage.js'

const props = defineProps({
  bandSpaceId: { type: String, required: true },
  /** create, edit (the name and the language) or duplicate. */
  mode: { type: String, default: 'create' },
  riderId: { type: String, default: null },
  initialName: { type: String, default: '' },
  /** The rider's language, which edit starts from (#1498). */
  initialLanguage: { type: String, default: DEFAULT_RIDER_LANGUAGE }
})

const emit = defineEmits(['saved'])
const visible = defineModel('visible', { type: Boolean, default: false })

const { t, locale } = useI18n()
const techRidersStore = useBandTechRidersStore()
const toast = useToast()

const name = ref('')
const language = ref(DEFAULT_RIDER_LANGUAGE)
const isSubmitting = ref(false)
const violation = ref(null)

// Named in the interface's language, which the page is read in: « Anglais », "English".
const languageOptions = computed(() =>
  RIDER_LANGUAGES.map((value) => ({ value, label: languageLabel(value) }))
)

const HEADER_KEYS = {
  create: 'band_space_tech_rider.common.new_rider',
  edit: 'band_space_tech_rider.form_dialog.edit_header',
  duplicate: 'band_space_tech_rider.form_dialog.duplicate_header'
}

const SUBMIT_LABEL_KEYS = {
  create: 'band_space_tech_rider.form_dialog.create',
  edit: 'band_space_tech_rider.common.save',
  duplicate: 'band_space_tech_rider.common.duplicate'
}

const SUCCESS_SUMMARY_KEYS = {
  create: 'band_space_tech_rider.form_dialog.created',
  edit: 'band_space_tech_rider.form_dialog.updated',
  duplicate: 'band_space_tech_rider.form_dialog.duplicated'
}

const isEdit = computed(() => props.mode === 'edit')
const isDuplicate = computed(() => props.mode === 'duplicate')

watch(visible, (isOpen) => {
  if (!isOpen) return
  // Edit starts from the current name; duplicate starts from the caller's suggestion, which is
  // the source name so the band edits a year rather than retyping the lot.
  name.value = isEdit.value || isDuplicate.value ? props.initialName : ''
  // A new rider starts in the member's own language, which is most likely the one they write in.
  language.value = isEdit.value ? props.initialLanguage : asRiderLanguage(locale.value)
  violation.value = null
})

function resetForm() {
  name.value = ''
  violation.value = null
}

async function handleSubmit() {
  const trimmed = name.value.trim()
  if (!trimmed) {
    violation.value = t('band_space_tech_rider.form_dialog.name_required')
    return
  }
  isSubmitting.value = true
  violation.value = null
  try {
    const saved = isEdit.value
      ? await techRidersStore.updateTechRider(props.bandSpaceId, props.riderId, {
          name: trimmed,
          language: language.value
        })
      : isDuplicate.value
        ? await techRidersStore.duplicateTechRider(props.bandSpaceId, props.riderId, trimmed)
        : await techRidersStore.createTechRider(props.bandSpaceId, trimmed, language.value)
    toast.add({
      severity: 'success',
      summary: t(SUCCESS_SUMMARY_KEYS[props.mode]),
      life: 3000
    })
    emit('saved', saved)
    visible.value = false
  } catch (e) {
    // A name violation belongs next to the field; anything else is not about this input.
    if (e.isValidationError && e.violationsByField?.name?.[0]?.message) {
      violation.value = e.violationsByField.name[0].message
    } else {
      toast.add({
        severity: 'error',
        summary: t('band_space_tech_rider.common.error'),
        detail: e.message,
        life: 5000
      })
    }
  } finally {
    isSubmitting.value = false
  }
}
</script>
