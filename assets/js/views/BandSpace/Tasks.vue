<template>
  <div>
    <!-- Loading skeleton -->
    <div v-if="tasksStore.isLoading">
      <div class="flex gap-3 mb-4">
        <Skeleton v-for="i in 4" :key="i" width="5rem" height="1.75rem" borderRadius="9999px" />
        <div class="flex-1"></div>
        <Skeleton width="8rem" height="2rem" borderRadius="0.375rem" />
      </div>
      <div class="flex gap-4">
        <div
          v-for="i in 3"
          :key="i"
          class="flex-1 md:min-w-[280px] bg-surface-100 dark:bg-surface-800 rounded-xl p-3"
          :class="{ 'max-md:hidden': i > 1 }"
        >
          <Skeleton width="40%" height="1rem" class="mb-3" />
          <div class="flex flex-col gap-2">
            <Skeleton v-for="j in 3" :key="j" width="100%" height="5rem" borderRadius="0.5rem" />
          </div>
        </div>
      </div>
    </div>

    <!-- Error state -->
    <div v-else-if="tasksStore.loadError" class="flex flex-col items-center justify-center min-h-[400px] p-8 gap-4">
      <Message severity="error" :closable="false">{{ tasksStore.loadError }}</Message>
      <Button :label="t('band_space_tasks.board.retry')" icon="pi pi-refresh" severity="secondary" @click="handleRetry" />
    </div>

    <!-- Main content -->
    <div v-else>
      <!-- A phone gets the app's screen: one status at a time, the filters in a sheet. -->
      <TaskPhoneBoard
        v-if="isPhone"
        :show-tabs="!tasksStore.filters.showArchived && !showAllDone"
        :tasks-by-status="tasksStore.tasksByStatus"
        :categories="tasksStore.categories"
        :members="tasksStore.members"
        :filters="tasksStore.filters"
        :band-space-id="bandSpaceId"
        @open-task="handleOpenTask"
        @reorder="handleReorder"
        @status-change="handleStatusChange"
        @show-all-done="showAllDone = true"
        @update-filter="handleFilterUpdate"
        @open-categories="categoryManagerVisible = true"
        @create-task="createFormVisible = true"
      />
      <TaskFilterBar
        v-else
        :categories="tasksStore.categories"
        :members="tasksStore.members"
        :filters="tasksStore.filters"
        @update-filter="handleFilterUpdate"
        @open-categories="categoryManagerVisible = true"
        @create-task="createFormVisible = true"
      />

      <!-- Archived list view -->
      <div v-if="tasksStore.filters.showArchived">
        <div class="flex flex-col gap-2">
          <!-- The row opens the drawer read-only: the description, the comments, the activity and
               the attachments of an archived task were otherwise unreachable without taking it out
               of the archive first. A button rather than a clickable div, so it is operable from
               the keyboard without borrowing a role from the one sitting next to it. -->
          <div
            v-for="task in tasksStore.archivedTasks"
            :key="task.id"
            class="flex items-center justify-between p-3 rounded-lg bg-surface-0 dark:bg-surface-900 border border-surface-200 dark:border-surface-700"
          >
            <button
              type="button"
              class="flex-1 min-w-0 text-left rounded focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
              :aria-label="t('band_space_tasks.board.open_archived', { title: task.title })"
              @click="handleOpenTask(task.id)"
            >
              <span class="block text-sm font-medium text-surface-800 dark:text-surface-100 truncate">
                {{ task.title }}
              </span>
              <span class="block text-xs text-surface-400">
                {{ t('band_space_tasks.board.archived_on', { date: formatDate(task.archive_datetime) }) }}
              </span>
            </button>
            <Button
              :label="t('band_space_tasks.common.unarchive')"
              icon="pi pi-replay"
              text
              size="small"
              @click="handleUnarchive(task.id)"
            />
          </div>
          <p v-if="tasksStore.archivedTasks.length === 0" class="text-sm text-surface-400 italic text-center py-8">
            {{ t('band_space_tasks.board.no_archived') }}
          </p>
        </div>
      </div>

      <!-- All done list view -->
      <div v-else-if="showAllDone">
        <div class="flex items-center gap-2 mb-4">
          <Button
            icon="pi pi-arrow-left"
            :aria-label="t('band_space_tasks.board.back')"
            text
            rounded
            size="small"
            @click="showAllDone = false"
          />
          <h3 class="text-sm font-semibold text-surface-700 dark:text-surface-200">
            {{ t('band_space_tasks.board.all_done', { count: tasksStore.tasksByStatus.done.length }) }}
          </h3>
        </div>
        <div class="flex flex-col gap-2">
          <div
            v-for="task in tasksStore.tasksByStatus.done"
            :key="task.id"
            class="flex items-center justify-between p-3 rounded-lg bg-surface-0 dark:bg-surface-900 border border-surface-200 dark:border-surface-700 cursor-pointer hover:ring-1 hover:ring-primary-300"
            @click="handleOpenTask(task.id)"
          >
            <div class="flex-1 min-w-0">
              <p class="text-sm font-medium text-surface-800 dark:text-surface-100 truncate">{{ task.title }}</p>
              <span v-if="task.category_name" class="text-xs text-surface-400">{{ task.category_name }}</span>
            </div>
            <span class="text-xs text-surface-400">
              {{ formatDate(task.update_datetime || task.creation_datetime) }}
            </span>
          </div>
        </div>
      </div>

      <!-- Kanban board -->
      <div v-else-if="!isPhone">
        <Message
          v-if="tasksStore.isReorderDisabled"
          severity="info"
          :closable="false"
          class="mb-3"
        >
          {{ t('band_space_tasks.board.reorder_disabled') }}
        </Message>
        <TaskBoard
          :tasks-by-status="tasksStore.tasksByStatus"
          :categories="tasksStore.categories"
          :band-space-id="bandSpaceId"
          @open-task="handleOpenTask"
          @reorder="handleReorder"
          @status-change="handleStatusChange"
          @show-all-done="showAllDone = true"
        />
      </div>
    </div>

    <!-- Task detail drawer -->
    <TaskDetail
      v-model:visible="detailVisible"
      :task-id="tasksStore.activeTaskId"
      :band-space-id="bandSpaceId"
      @deleted="handleTaskDeleted"
    />

    <!-- Category manager drawer -->
    <TaskCategoryManager
      v-model:visible="categoryManagerVisible"
      :band-space-id="bandSpaceId"
    />

    <!-- Create task drawer -->
    <TaskCreateForm
      v-model:visible="createFormVisible"
      :band-space-id="bandSpaceId"
      @created="handleTaskCreated"
    />

    <!-- Bulk action bar (visible only in selection mode) -->
    <TaskBulkActionBar
      :band-space-id="bandSpaceId"
      :categories="tasksStore.categories"
      :members="tasksStore.members"
    />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import Message from 'primevue/message'
import Skeleton from 'primevue/skeleton'
import { useToast } from 'primevue/usetoast'
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import TaskBoard from '../../components/BandSpace/Task/TaskBoard.vue'
import TaskBulkActionBar from '../../components/BandSpace/Task/TaskBulkActionBar.vue'
import TaskCategoryManager from '../../components/BandSpace/Task/TaskCategoryManager.vue'
import TaskCreateForm from '../../components/BandSpace/Task/TaskCreateForm.vue'
import TaskDetail from '../../components/BandSpace/Task/TaskDetail.vue'
import TaskFilterBar from '../../components/BandSpace/Task/TaskFilterBar.vue'
import TaskPhoneBoard from '../../components/BandSpace/Task/TaskPhoneBoard.vue'
import { useBandSpaceLiveRefresh } from '../../composables/useBandSpaceLiveRefresh.js'
import { useIsBelowMd } from '../../composables/useIsPhone.js'
import { intlLocale } from '../../i18n/formatLocale.js'
import { useBandTasksStore } from '../../store/bandSpace/bandSpaceTasks.js'

const route = useRoute()
const router = useRouter()
const toast = useToast()
const { t } = useI18n()
const tasksStore = useBandTasksStore()
// Wipe any previous space's board synchronously before first render. The
// :key on <router-view> remounts this view on space switch but Pinia keeps
// A's tasks until cleared, which would flash for the duration of B's fetch.
tasksStore.clear()

// The dashboard's « N en retard » lands here with ?overdue=1 (#1164). Read once, before the first
// fetch, then taken out of the URL, which would otherwise keep saying so after the filter is
// switched off on the board.
if (route.query.overdue) {
  tasksStore.setFilter('overdue', true)
  router.replace({ query: { ...route.query, overdue: undefined } })
}

const bandSpaceId = route.params.id
const detailVisible = ref(false)
const categoryManagerVisible = ref(false)
const createFormVisible = ref(false)
const showAllDone = ref(false)
// Below `md` the board's three columns do not fit side by side.
const isPhone = useIsBelowMd()

useBandSpaceLiveRefresh({
  bandSpaceId,
  modules: ['task'],
  refresh: () => tasksStore.refreshFromLiveSignal(bandSpaceId),
  isBusy: () => tasksStore.isDragging
})

// Deep link: ?task={id}
watch(
  () => route.query.task,
  (taskId) => {
    if (taskId) {
      tasksStore.setActiveTask(taskId, bandSpaceId)
      detailVisible.value = true
    } else {
      tasksStore.setActiveTask(null)
      detailVisible.value = false
    }
  },
  { immediate: true }
)

// Sync detail visibility back to URL
watch(detailVisible, (val) => {
  if (!val && route.query.task) {
    router.replace({ query: { ...route.query, task: undefined } })
  }
})

// Load archived tasks when toggle is activated
watch(
  () => tasksStore.filters.showArchived,
  (val) => {
    if (val) {
      tasksStore.fetchArchivedTasks(bandSpaceId)
      showAllDone.value = false
    }
  }
)

// Refetch tasks from the server when any server-side filter changes
watch(
  () => [
    tasksStore.filters.query,
    tasksStore.filters.dueDateFrom,
    tasksStore.filters.dueDateTo,
    tasksStore.filters.overdue
  ],
  () => {
    tasksStore.fetchTasks(bandSpaceId)
  }
)

function handleOpenTask(taskId) {
  router.replace({ query: { ...route.query, task: taskId } })
}

function handleTaskDeleted() {
  router.replace({ query: { ...route.query, task: undefined } })
}

function handleTaskCreated() {
  // Task was added to store already
}

function handleFilterUpdate(key, value) {
  tasksStore.setFilter(key, value)
}

/**
 * The server refuses a payload that no longer matches the column, which is what happens when
 * somebody else archived, deleted or moved one of its tasks since this board was loaded. The board
 * is stale rather than wrong, so it is reloaded before the user tries again: retrying against the
 * same stale column would only be refused a second time.
 */
async function resyncAfterRejectedDrag(summary) {
  toast.add({
    severity: 'warn',
    summary,
    detail: t('band_space_tasks.board.board_changed'),
    life: 5000
  })

  try {
    await tasksStore.fetchTasks(bandSpaceId)
  } catch {
    toast.add({ severity: 'error', summary: t('band_space_tasks.board.reload_failed'), life: 5000 })
  }
}

async function handleReorder(status, visibleOrderedIds, movedTaskId) {
  try {
    await tasksStore.reorderTasks(bandSpaceId, status, visibleOrderedIds, movedTaskId)
  } catch {
    await resyncAfterRejectedDrag(t('band_space_tasks.board.reorder_failed'))
  }
}

async function handleStatusChange(taskId, newStatus, visibleIndex) {
  try {
    await tasksStore.moveTaskToColumn(bandSpaceId, taskId, newStatus, visibleIndex)
  } catch {
    await resyncAfterRejectedDrag(t('band_space_tasks.common.move_failed'))
  }
}

async function handleUnarchive(taskId) {
  try {
    await tasksStore.unarchiveTask(bandSpaceId, taskId)
    toast.add({
      severity: 'success',
      summary: t('band_space_tasks.common.task_unarchived'),
      life: 3000
    })
  } catch (e) {
    toast.add({ severity: 'error', summary: e.message, life: 5000 })
  }
}

function handleRetry() {
  tasksStore.fetchTasks(bandSpaceId)
  tasksStore.fetchCategories(bandSpaceId)
}

function formatDate(dateStr) {
  if (!dateStr) return ''
  return new Date(dateStr).toLocaleDateString(intlLocale(), {
    day: 'numeric',
    month: 'short',
    year: 'numeric'
  })
}

onMounted(() => {
  tasksStore.fetchTasks(bandSpaceId)
  tasksStore.fetchCategories(bandSpaceId)
  tasksStore.fetchMembers(bandSpaceId)

  // « Ajouter une première tâche » on the logged in home: straight to the form.
  if (route.query.new) {
    createFormVisible.value = true
    router.replace({ query: { ...route.query, new: undefined } })
  }
})

onUnmounted(() => {
  tasksStore.clear()
})
</script>
