<template>
  <Dialog
    v-model:visible="isVisible"
    modal
    :header="createdSpace ? t('band_space.create_modal.invite_title') : t('band_space.selector.create')"
    :style="{ width: '25rem' }"
    :closable="!isBusy"
    :closeOnEscape="!isBusy"
  >
    <div v-if="createdSpace" class="flex flex-col gap-4">
      <p class="m-0 text-surface-600 dark:text-surface-300 [overflow-wrap:anywhere]">
        {{ t('band_space.create_modal.invite_intro', { name: createdSpace.name }) }}
      </p>
      <InviteMembersForm
        ref="inviteForm"
        v-model:sending="isInviting"
        :band-space-id="createdSpace.id"
        keep-sent
        @invited="hasInvited = true"
      />
      <div class="flex justify-end mt-4">
        <Button
          type="button"
          :label="hasInvited ? t('band_space.create_modal.invite_done') : t('band_space.create_modal.invite_later')"
          :severity="hasInvited ? undefined : 'secondary'"
          :disabled="isInviting"
          @click="close"
        />
      </div>
    </div>
    <form v-else @submit.prevent="handleSubmit">
      <div class="flex flex-col gap-4">
        <div class="flex flex-col gap-2">
          <label for="bandSpaceName" class="font-medium">{{ t('band_space.create_modal.name_label') }}</label>
          <InputText
            id="bandSpaceName"
            v-model="name"
            :placeholder="t('band_space.create_modal.name_placeholder')"
            :disabled="bandSpaceStore.isCreating"
            class="w-full"
            autofocus
          />
          <small v-if="error" class="text-red-500">{{ error }}</small>
        </div>
        <div class="flex justify-end gap-2 mt-4">
          <Button
            type="button"
            :label="t('band_space.common.cancel')"
            severity="secondary"
            @click="close"
            :disabled="bandSpaceStore.isCreating"
          />
          <Button
            type="submit"
            :label="t('band_space.create_modal.submit')"
            :loading="bandSpaceStore.isCreating"
            :disabled="!name.trim()"
          />
        </div>
      </div>
    </form>
  </Dialog>
</template>

<script setup>
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import { useToast } from 'primevue/usetoast'
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useBandSpaceStore } from '../../store/bandSpace/bandSpace.js'
import InviteMembersForm from './InviteMembersForm.vue'

/**
 * Two steps in one dialog (#1563): the name creates the space, since an invitation needs one to exist, then the
 * member invites the band. `finished` comes once, with the new space, however the second step is left.
 */
const emit = defineEmits(['finished'])

const bandSpaceStore = useBandSpaceStore()
const toast = useToast()
const { t } = useI18n()

const name = ref('')
const error = ref('')

// The space just created, which puts the dialog on its second step.
const createdSpace = ref(null)
const inviteForm = useTemplateRef('inviteForm')
const isInviting = ref(false)
const hasInvited = ref(false)
const isBusy = computed(() => bandSpaceStore.isCreating || isInviting.value)

const isVisible = computed({
  get: () => bandSpaceStore.isCreateModalOpen,
  set: (value) => {
    if (!value) {
      close()
    }
  }
})

// Immediate because the pages outside the band layout open the dialog before navigating, so it can already be
// open when the layout mounts this component. The name too: a create resumed after sign-in can prefill a dialog
// the member has already opened.
watch(
  () => [isVisible.value, bandSpaceStore.createModalName],
  ([visible]) => {
    if (visible) {
      name.value = bandSpaceStore.createModalName
      error.value = ''
      createdSpace.value = null
      hasInvited.value = false
    }
  },
  { immediate: true }
)

// The step is reset on opening, not here, so the dialog does not show the first one again as it fades out.
function close() {
  if (!isVisible.value) return
  bandSpaceStore.closeCreateModal()
  if (createdSpace.value) {
    emit('finished', createdSpace.value)
  }
}

async function handleSubmit() {
  if (!name.value.trim()) {
    error.value = t('band_space.create_modal.name_required')
    return
  }

  error.value = ''

  try {
    const newSpace = await bandSpaceStore.createBandSpace(name.value.trim())
    toast.add({
      severity: 'success',
      summary: t('band_space.create_modal.created_summary'),
      detail: t('band_space.create_modal.created_detail', { name: newSpace.name }),
      life: 3000
    })
    createdSpace.value = newSpace
    await nextTick()
    inviteForm.value?.focus()
  } catch (e) {
    // Use field-specific error if available, otherwise use aggregated message
    const fieldError = e.violationsByField?.name?.[0]?.message
    error.value = fieldError || e.message

    // Only show toast for non-validation errors (validation errors are shown inline)
    if (!e.isValidationError) {
      toast.add({
        severity: 'error',
        summary: t('band_space.common.error'),
        detail: e.message,
        life: 5000
      })
    }
  }
}
</script>
