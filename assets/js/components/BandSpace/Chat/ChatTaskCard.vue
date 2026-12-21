<template>
  <!-- Solid in every bubble, the reader's own included, like the agenda card, so the red « En retard »
       keeps its contrast on the dark bubble. -->
  <article
    class="w-80 max-w-full overflow-hidden rounded-xl border border-surface-200 bg-surface-0 text-surface-900 dark:border-surface-700 dark:bg-surface-900 dark:text-surface-0"
  >
    <RouterLink
      :to="route"
      class="flex items-center gap-3 px-3 py-2.5 text-inherit no-underline! hover:bg-surface-50 dark:hover:bg-surface-800"
      :aria-label="t('band_space_chat.message_attachments.task.open', { title: attachment.label })"
    >
      <TaskStatusMark :status="task.status" />
      <span class="min-w-0 flex-1 truncate font-semibold">{{ attachment.label }}</span>
      <i class="pi pi-chevron-right shrink-0 text-xs text-surface-400" aria-hidden="true" />
    </RouterLink>

    <div
      class="flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-surface-200 px-3 py-2 text-sm dark:border-surface-700"
    >
      <span
        v-if="task.is_archived"
        class="rounded-full bg-surface-100 px-2 py-0.5 text-xs font-semibold text-surface-600 dark:bg-surface-800 dark:text-surface-300"
      >
        {{ t('band_space_chat.message_attachments.task.archived') }}
      </span>
      <button
        v-else-if="task.can_change_status"
        type="button"
        :class="[PILL_CLASS, statusClass, 'cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 disabled:cursor-wait']"
        :disabled="isSaving"
        :aria-label="
          t('band_space_chat.message_attachments.task.change_status', {
            status: statusLabel,
            title: attachment.label
          })
        "
        aria-haspopup="menu"
        @click="statusMenu?.toggle($event)"
      >
        {{ statusLabel }}
        <i
          :class="['pi text-[0.625rem]', isSaving ? 'pi-spin pi-spinner' : 'pi-chevron-down']"
          aria-hidden="true"
        />
      </button>
      <span v-else :class="[PILL_CLASS, statusClass]">{{ statusLabel }}</span>
      <Menu v-if="task.can_change_status" ref="statusMenu" :model="statusItems" popup>
        <template #item="{ item, props: itemProps }">
          <a v-bind="itemProps.action" class="flex items-center gap-2">
            <TaskStatusMark :status="item.status" />
            <span>{{ item.label }}</span>
            <i v-if="item.status === task.status" class="pi pi-check ml-auto text-xs" aria-hidden="true" />
          </a>
        </template>
      </Menu>

      <span
        v-if="view.dueDate"
        class="flex items-center gap-1.5 text-surface-600 tabular-nums dark:text-surface-300"
      >
        <i class="pi pi-calendar text-xs" aria-hidden="true" />
        <span class="sr-only">{{ t('band_space_tasks.field.due') }}</span>
        {{ view.dueDate }}
        <span v-if="view.isOverdue" class="font-semibold text-red-600 dark:text-red-400">
          {{ t('band_space_chat.message_attachments.task.overdue') }}
        </span>
      </span>

      <span
        v-if="view.assignees.length"
        class="ml-auto flex items-center -space-x-1.5"
        role="img"
        :aria-label="t('band_space_chat.message_attachments.task.assigned_to', { names: assigneeNames })"
      >
        <span
          v-for="assignee in view.assignees"
          :key="assignee.user_id"
          class="rounded-full border-2 border-surface-0 dark:border-surface-900"
        >
          <Avatar
            :username="assignee.display_name"
            :picture-url="assignee.profile_picture_url"
            size="sm"
          />
        </span>
        <span
          v-if="view.hiddenAssigneeCount > 0"
          class="flex h-6 min-w-6 items-center justify-center rounded-full border-2 border-surface-0 bg-surface-200 px-1 text-[10px] font-semibold text-surface-600 dark:border-surface-900 dark:bg-surface-700 dark:text-surface-300"
        >
          +{{ view.hiddenAssigneeCount }}
        </span>
      </span>
    </div>
  </article>
</template>

<script setup>
import Menu from 'primevue/menu'
import { useToast } from 'primevue/usetoast'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { TASK_STATUSES } from '../../../constants/taskStatuses.js'
import { useBandSpaceChatStore } from '../../../store/bandSpace/bandSpaceChat.js'
import { taskCardView } from '../../../utils/chatTaskCard.js'
import Avatar from '../../User/Avatar.vue'
import TaskStatusMark from '../Task/TaskStatusMark.vue'

/**
 * A task in a message (#1550): the top opens it on the board, the pill changes its status from the
 * chat, which then shows the new status on every card of the task.
 */
const props = defineProps({
  /** A ChatMessage attachment carrying `task`. */
  attachment: { type: Object, required: true },
  bandSpaceId: { type: String, required: true },
  /** The task on the board. */
  route: { type: Object, required: true }
})

const PILL_CLASS = 'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold'
const STATUS_CLASS = {
  todo: 'bg-surface-100 text-surface-700 dark:bg-surface-800 dark:text-surface-200',
  in_progress: 'bg-primary-50 text-primary-700 dark:bg-primary-900/40 dark:text-primary-200',
  done: 'bg-teal-50 text-teal-800 dark:bg-teal-900/40 dark:text-teal-200'
}

const { t } = useI18n()
const toast = useToast()
const chatStore = useBandSpaceChatStore()
const statusMenu = ref()
const isSaving = ref(false)

const task = computed(() => props.attachment.task)
const view = computed(() => taskCardView(task.value))
const statusLabel = computed(() =>
  t(TASK_STATUSES.find((status) => status.value === task.value.status)?.labelKey ?? '')
)
const statusClass = computed(() => STATUS_CLASS[task.value.status] ?? STATUS_CLASS.todo)
const assigneeNames = computed(() =>
  task.value.assignees.map((assignee) => assignee.display_name).join(', ')
)

const statusItems = computed(() =>
  TASK_STATUSES.map((status) => ({
    status: status.value,
    label: t(status.labelKey),
    command: () => changeStatus(status.value)
  }))
)

async function changeStatus(status) {
  if (status === task.value.status) return

  isSaving.value = true
  try {
    await chatStore.changeTaskStatus(props.bandSpaceId, props.attachment.target_id, status)
  } catch (error) {
    toast.add({
      severity: 'error',
      summary: t('band_space_chat.message_attachments.task.status_failed'),
      detail: error?.message,
      life: 5000
    })
  } finally {
    isSaving.value = false
  }
}
</script>
