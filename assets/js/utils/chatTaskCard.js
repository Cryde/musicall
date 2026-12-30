import { format } from 'date-fns'
import { TASK_STATUSES } from '../constants/taskStatuses.js'
import { i18n } from '../i18n/index.js'
import { withCardsChanged } from './chatCardChanges.js'
import { formatDateCompactInYear } from './date.js'

/**
 * What a task card in the chat shows (#1550), from the `task` object the API adds to an attachment
 * that points at a task.
 */

const DONE_STATUS = 'done'

/** The board's card draws three avatars, then « +2 ». */
const MAX_AVATARS = 3

/**
 * « En retard »: due before the reader's today and not « Terminé ». `due_date` is a date only
 * `yyyy-MM-dd`, compared with the reader's own calendar day, so no offset can move it.
 */
export function isTaskOverdue(task, now = new Date()) {
  return (
    Boolean(task.due_date) &&
    task.status !== DONE_STATUS &&
    task.due_date < format(now, 'yyyy-MM-dd')
  )
}

/** What the card works out from `task`; the rest it reads as it comes. */
export function taskCardView(task, now = new Date()) {
  return {
    assignees: task.assignees.slice(0, MAX_AVATARS),
    hiddenAssigneeCount: Math.max(0, task.assignees.length - MAX_AVATARS),
    // A bare `yyyy-MM-dd` reads as that local day.
    dueDate: task.due_date ? formatDateCompactInYear(task.due_date, now) : null,
    isOverdue: isTaskOverdue(task, now)
  }
}

/** The task's status, « À faire », in the board's words. */
export function taskStatusLabel(status) {
  const labelKey = TASK_STATUSES.find(({ value }) => value === status)?.labelKey

  return labelKey ? i18n.global.t(labelKey) : ''
}

/** The names of whoever the task is assigned to, or null when it is nobody's. */
export function taskAssigneesText(task) {
  return task.assignees.length > 0
    ? i18n.global.t('band_space_chat.message_attachments.task.assigned_to', {
        names: task.assignees.map((assignee) => assignee.display_name).join(', ')
      })
    : null
}

/** The card in words, for whoever hears it: « Réparer l'ampli, En cours, Échéance 4 janv., En retard ». */
export function taskCardText(attachment, now = new Date()) {
  const { task } = attachment
  const { dueDate, isOverdue } = taskCardView(task, now)

  return [
    attachment.label,
    task.is_archived
      ? i18n.global.t('band_space_chat.message_attachments.task.archived')
      : taskStatusLabel(task.status),
    dueDate && `${i18n.global.t('band_space_tasks.field.due')} ${dueDate}`,
    isOverdue && i18n.global.t('band_space_chat.message_attachments.task.overdue'),
    taskAssigneesText(task)
  ]
    .filter(Boolean)
    .join(', ')
}

/**
 * The card of a task just created from a message (#979), from the task the API answered with, in the
 * shape a read of the message brings: a chip without `task` would miss the next task signal.
 */
export function taskAttachmentFor(task) {
  return {
    type: 'task',
    target_id: task.id,
    label: task.title,
    is_available: true,
    task: {
      status: task.status,
      due_date: task.due_date,
      assignees: task.assignees.map((assignee) => ({
        user_id: assignee.id,
        display_name: assignee.display_name,
        profile_picture_url: assignee.profile_picture_url
      })),
      is_archived: false,
      // The task was just written, so the space takes writes.
      can_change_status: true
    }
  }
}

/** The messages with every card of one task showing a new status. */
export function withTaskStatus(messages, taskId, status) {
  return withCardsChanged(messages, (attachment) =>
    attachment.task && attachment.target_id === taskId && attachment.task.status !== status
      ? { ...attachment, task: { ...attachment.task, status } }
      : attachment
  )
}
