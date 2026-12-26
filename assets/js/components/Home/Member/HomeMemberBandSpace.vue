<template>
  <section
    class="flex flex-col gap-2 sm:gap-5 sm:rounded-2xl sm:border sm:border-surface-200 dark:sm:border-surface-700 sm:bg-surface-0 dark:sm:bg-surface-900 sm:p-5 lg:p-6"
    :aria-labelledby="TITLE_ID"
  >
    <!-- On a phone a heading over four lines, like the other blocks of the home: the band (tap to
         switch), what is next, the open tasks, the last setlist. -->
    <template v-if="space && isPhone">
      <div class="flex items-baseline justify-between gap-3">
        <h2 :id="TITLE_ID" tabindex="-1" class="m-0 text-[17px] font-semibold text-surface-900 dark:text-surface-0">
          {{ t('home.member.band_space.eyebrow') }}
        </h2>
        <router-link
          :to="{ name: 'app_band_dashboard', params: { id: space.id } }"
          :aria-label="t('home.member.band_space.open')"
          class="-my-3 inline-flex min-h-11 shrink-0 items-center gap-1.5 text-sm font-semibold text-primary hover:underline"
        >
          {{ t('home.member.band_space.open_short') }}
          <i class="pi pi-arrow-right text-xs" aria-hidden="true" />
        </router-link>
      </div>
      <p v-if="deletionText" :class="DELETION_NOTE">
        <i class="pi pi-exclamation-triangle mt-0.5" aria-hidden="true" />{{ deletionText }}
      </p>
      <ul class="m-0 p-0 list-none overflow-hidden rounded-2xl border border-surface-200 dark:border-surface-700 bg-surface-0 dark:bg-surface-900 divide-y divide-surface-200 dark:divide-surface-700">
        <li>
          <button
            v-if="hasSeveralSpaces"
            type="button"
            aria-haspopup="menu"
            :aria-expanded="isSwitcherOpen"
            :class="[PHONE_ROW, 'w-full cursor-pointer border-0 bg-transparent text-left']"
            @click="switcherMenu.toggle($event)"
          >
            <span class="size-8 shrink-0 rounded-lg bg-primary-600 dark:bg-primary-400" aria-hidden="true" />
            <span :class="PHONE_TEXT">
              <span :class="PHONE_TITLE">{{ space.name }}</span>
              <span :class="PHONE_SUB">{{ t('home.member.band_space.switch') }}</span>
            </span>
            <i class="pi pi-chevron-down text-xs text-surface-500 dark:text-surface-400" aria-hidden="true" />
          </button>
          <div v-else :class="PHONE_ROW">
            <span class="size-8 shrink-0 rounded-lg bg-primary-600 dark:bg-primary-400" aria-hidden="true" />
            <span :class="[PHONE_TEXT, PHONE_TITLE]">{{ space.name }}</span>
          </div>
        </li>
        <li v-for="row in phoneRows" :key="row.key">
          <div v-if="row.resource?.failed" :class="PHONE_ROW">
            <span :class="PHONE_ICON"><i :class="['pi', row.icon]" aria-hidden="true" /></span>
            <HomeLoadError inline class="flex-1" :message="row.loadError" :heading-id="TITLE_ID" @retry="row.resource.read()" />
          </div>
          <router-link v-else :to="row.to" :class="PHONE_ROW">
            <span v-if="row.date" class="flex w-9 shrink-0 flex-col items-center">
              <span class="text-[11px] font-medium uppercase text-primary">{{ weekdayOf(row.date) }}</span>
              <span class="text-lg leading-tight font-semibold tabular-nums text-surface-900 dark:text-surface-0">{{ format(row.date, 'dd') }}</span>
            </span>
            <span v-else :class="PHONE_ICON"><i :class="['pi', row.icon]" aria-hidden="true" /></span>
            <span :class="PHONE_TEXT">
              <span v-if="row.resource?.isLoading" :class="PHONE_PLACEHOLDER" />
              <template v-else>
                <span :class="PHONE_TITLE">{{ row.title }}</span>
                <span :class="PHONE_SUB"><template v-if="row.isLate"><span :class="LATE">{{ t('home.member.band_space.late') }}</span>{{ ` ${separator()} ` }}</template>{{ row.detail }}</span>
              </template>
            </span>
            <i :class="PHONE_CHEVRON" aria-hidden="true" />
          </router-link>
        </li>
      </ul>
    </template>

    <template v-else-if="space">
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-3.5 min-w-0">
          <span class="w-12 h-12 shrink-0 rounded-xl bg-primary-600 dark:bg-primary-400" aria-hidden="true" />
          <div class="flex flex-col min-w-0">
            <span class="text-sm text-surface-600 dark:text-surface-300">{{ t('home.member.band_space.eyebrow') }}</span>
            <!-- The name is the switcher: that is where the eye already is, and it does not repeat it. -->
            <h2 :id="TITLE_ID" tabindex="-1" class="m-0 min-w-0 text-xl lg:text-2xl font-semibold text-surface-900 dark:text-surface-0">
              <button
                v-if="hasSeveralSpaces"
                type="button"
                class="-mx-2 inline-flex max-w-[calc(100%+1rem)] items-center gap-2 rounded-lg px-2 py-0.5 cursor-pointer transition-colors duration-150 hover:bg-surface-100 dark:hover:bg-surface-800"
                aria-haspopup="menu"
                :aria-expanded="isSwitcherOpen"
                :aria-describedby="SWITCH_HINT_ID"
                @click="switcherMenu.toggle($event)"
              >
                <span class="truncate">{{ space.name }}</span>
                <i class="pi pi-chevron-down text-sm text-surface-500 dark:text-surface-400" aria-hidden="true" />
              </button>
              <span v-else class="block truncate">{{ space.name }}</span>
            </h2>
            <!-- Outside the heading, which would be read as part of the band's name. -->
            <span v-if="hasSeveralSpaces" :id="SWITCH_HINT_ID" hidden>{{ t('home.member.band_space.switch') }}</span>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <Button
            as="router-link"
            :to="{ name: 'app_band_dashboard', params: { id: space.id } }"
            :label="t('home.member.band_space.open')"
            icon="pi pi-arrow-right"
            icon-pos="right"
          />
        </div>
      </div>

      <p v-if="deletionText" :class="DELETION_NOTE">
        <i class="pi pi-exclamation-triangle mt-0.5" aria-hidden="true" />{{ deletionText }}
      </p>

      <div class="grid md:grid-cols-3 gap-3">
        <HomeMemberBandTile
          :label="t('home.member.band_space.next_event')"
          :to="nextEventLink"
          :resource="agenda"
          :load-error="t('home.member.band_space.agenda_load_error')"
          :heading-id="TITLE_ID"
          :empty="agendaEmpty"
        >
          <div class="flex items-center gap-3">
            <div class="flex flex-col items-center w-11 shrink-0">
              <span class="text-xs font-medium uppercase text-primary">{{ weekdayOf(shownDate(nextEvent)) }}</span>
              <span class="text-2xl font-semibold tabular-nums text-surface-900 dark:text-surface-0">{{ format(shownDate(nextEvent), 'dd') }}</span>
            </div>
            <div class="flex flex-col min-w-0">
              <span class="font-semibold truncate text-surface-900 dark:text-surface-0">{{ nextEvent.title }}</span>
              <span class="text-sm tabular-nums text-surface-600 dark:text-surface-300">{{ nextEventWhen }}</span>
            </div>
          </div>
          <span v-if="followingEvent" class="text-sm text-surface-600 dark:text-surface-300 truncate">{{ followingEvent }}</span>
        </HomeMemberBandTile>

        <HomeMemberBandTile
          :label="openTasksLabel"
          :to="moduleLink(BAND_SPACE_ROUTES.TASKS)"
          :resource="tasks"
          :load-error="t('home.member.band_space.tasks_load_error')"
          :heading-id="TITLE_ID"
          :empty="tasksEmpty"
          has-links
        >
          <ul class="m-0 p-0 list-none flex flex-col gap-2">
            <li v-for="{ task, due, isOverdue, owner } in nextTasks" :key="task.id" class="flex items-start gap-2.5 min-w-0">
              <span class="mt-[7px] size-1.5 shrink-0 rounded-full bg-surface-400 dark:bg-surface-500" aria-hidden="true" />
              <div class="flex min-w-0 flex-col">
                <router-link
                  :to="taskLink(task)"
                  class="line-clamp-2 [overflow-wrap:anywhere] text-sm text-surface-900 dark:text-surface-0 hover:underline focus-visible:underline"
                >
                  {{ task.title }}
                </router-link>
                <span class="truncate text-[13px] text-surface-600 dark:text-surface-300">
                  <template v-if="due"><span :class="isOverdue && LATE">{{ due }}</span>{{ ` ${separator()} ` }}</template>{{ owner }}
                </span>
              </div>
            </li>
          </ul>
        </HomeMemberBandTile>

        <HomeMemberBandTile
          :label="t('home.member.band_space.last_setlist')"
          :to="setlistLink"
          :resource="lastSetlist"
          :load-error="t('home.member.band_space.setlists_load_error')"
          :heading-id="TITLE_ID"
          :empty="setlistEmpty"
        >
          <span class="font-semibold truncate text-surface-900 dark:text-surface-0">{{ setlist.setlist.name }}</span>
          <span class="text-sm tabular-nums text-surface-600 dark:text-surface-300">{{ setlistSize(setlist) }}</span>
          <span class="text-sm text-surface-600 dark:text-surface-300">{{ setlistModified }}</span>
        </HomeMemberBandTile>
      </div>

      <router-link
        v-if="isAlone"
        :to="membersLink"
        class="inline-flex items-center gap-2 self-start text-sm font-semibold text-primary hover:underline focus-visible:underline"
      >
        <i class="pi pi-user-plus text-sm" aria-hidden="true" />
        {{ t('home.member.band_space.invite') }}
      </router-link>
      <!-- Out of sight until the roster says it is not a member alone, whose line is the one above. -->
      <p v-else :class="['m-0 flex items-center gap-2 text-sm text-surface-600 dark:text-surface-300', members.isLoading && 'invisible']">
        <i class="pi pi-lock text-xs" aria-hidden="true" />
        {{ t('home.member.band_space.private') }}
      </p>
    </template>

    <!-- PrimeVue's popup does not tell its button whether it is open, so the state is kept here. -->
    <Menu ref="switcherMenu" :model="switcherItems" popup :pt="switcherPt" @show="isSwitcherOpen = true" @hide="isSwitcherOpen = false" />
  </section>
</template>

<script setup>
import { useNow } from '@vueuse/core'
import { format } from 'date-fns'
import Button from 'primevue/button'
import Menu from 'primevue/menu'
import { computed, ref, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import bandSpaceAgendaApi from '../../../api/bandSpace/band-space-agenda.js'
import bandSpaceSetlistsApi from '../../../api/bandSpace/band-space-setlists.js'
import bandSpaceSettingsApi from '../../../api/bandSpace/band-space-settings.js'
import bandSpaceTasksApi from '../../../api/bandSpace/band-space-tasks.js'
import { useBandSpaceNavigation } from '../../../composables/useBandSpaceNavigation.js'
import { useBandSpaceResource } from '../../../composables/useBandSpaceResource.js'
import { useIsPhone } from '../../../composables/useIsPhone.js'
import { BAND_SPACE_ROUTES } from '../../../constants/bandSpace.js'
import relativeDate, { isToldAsDay } from '../../../helper/date/relative-date.js'
import { dateFnsLocale, separator } from '../../../i18n/formatLocale.js'
import { useBandSpaceStore } from '../../../store/bandSpace/bandSpace.js'
import { useNotificationStore } from '../../../store/notification/notification.js'
import { useUserSecurityStore } from '../../../store/user/security.js'
import { agendaItemLink, isAllDayItem } from '../../../utils/agendaItem.js'
import { upcomingAgendaWindow } from '../../../utils/agendaRange.js'
import { shownDate, upcomingDates, whenLabel } from '../../../utils/bandHomeStatus.js'
import { formatDateLong } from '../../../utils/date.js'
import { isLoneAdmin } from '../../../utils/inviteOffer.js'
import {
  dailySentence,
  emptyTile,
  HOME_AGENDA_DAYS,
  lastChangedSetlist,
  openTasks,
  PHONE_MENU_PT,
  pickBandSpace,
  setlistSize,
  taskDetail
} from '../../../utils/memberHome.js'
import HomeLoadError from '../HomeLoadError.vue'
import HomeMemberBandTile from './HomeMemberBandTile.vue'

/**
 * « Mon Band Space » on the logged in home (#1078): what matters today for the band, at a glance
 * (#1607). Only shown to a member with a space; one without gets HomeMemberBandSpaceStrip instead.
 */
const emit = defineEmits([
  /** The page's sentence of the day, null while it is unknown and when there is nothing to say. */
  'sentence'
])

const TITLE_ID = 'home-member-band-space-title'
const SWITCH_HINT_ID = 'home-member-band-space-switch'
const TASKS_SHOWN = 3
// As on every screen of a space pending deletion (AppBandLayout).
const DELETION_NOTE =
  'm-0 flex items-start gap-2.5 rounded-xl border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-300'
const LATE = 'font-semibold text-red-700 dark:text-red-400'
const PHONE_ROW =
  'flex items-center gap-3 px-4 py-2.5 hover:bg-surface-50 dark:hover:bg-surface-800/60'
const PHONE_ICON =
  'inline-flex size-9 shrink-0 items-center justify-center rounded-lg bg-surface-100 dark:bg-surface-800 text-sm text-surface-600 dark:text-surface-300'
const PHONE_TEXT = 'flex min-w-0 flex-1 flex-col'
const PHONE_TITLE = 'truncate text-[15px] font-semibold text-surface-900 dark:text-surface-0'
const PHONE_SUB = 'truncate text-[13px] text-surface-600 dark:text-surface-300'
const PHONE_CHEVRON = 'pi pi-chevron-right text-xs text-surface-500 dark:text-surface-400'
const PHONE_PLACEHOLDER = 'h-9 rounded-md bg-surface-100 dark:bg-surface-800 animate-pulse'

const { t } = useI18n()
const isPhone = useIsPhone()
const bandSpaceStore = useBandSpaceStore()
const notificationStore = useNotificationStore()
const userSecurityStore = useUserSecurityStore()
const { getLastSpaceId, setLastSpaceId } = useBandSpaceNavigation()

// A page left open still drops a date once it has started, and turns « Demain » into « Aujourd'hui ».
const now = useNow({ interval: 60 * 1000 })

// The page loaded the spaces to choose this layout, so there is at least one to pick from.
const space = ref(pickBandSpace(bandSpaceStore.spaces, getLastSpaceId()))
const spaceId = () => space.value.id
const hasSeveralSpaces = computed(() => bandSpaceStore.spaces.length > 1)

// Each tile reads for itself, so that one failing says nothing false about the others.
const agenda = useBandSpaceResource({
  bandSpaceId: spaceId,
  modules: ['agenda'],
  load: (id) => bandSpaceAgendaApi.getAgenda(id, upcomingAgendaWindow(new Date(), HOME_AGENDA_DAYS))
})
const tasks = useBandSpaceResource({ bandSpaceId: spaceId, modules: ['task'], load: loadTasks })
const lastSetlist = useBandSpaceResource({
  bandSpaceId: spaceId,
  modules: ['setlist'],
  load: async (id) => lastChangedSetlist(await bandSpaceSetlistsApi.getSetlists(id))
})
const members = useBandSpaceResource({
  bandSpaceId: spaceId,
  modules: ['settings'],
  load: loadInviterRoster
})

const userId = computed(() => userSecurityStore.userProfile?.id ?? null)
const nextEvents = computed(() => upcomingDates(agenda.data ?? [], now.value))
const nextEvent = computed(() => nextEvents.value[0] ?? null)
const allOpenTasks = computed(() => openTasks(tasks.data?.list ?? [], userId.value))
const nextTasks = computed(() =>
  allOpenTasks.value
    .slice(0, TASKS_SHOWN)
    .map((task) => ({ task, ...taskDetail(task, userId.value, now.value) }))
)
const setlist = computed(() => lastSetlist.data)
const isAlone = computed(() => isLoneAdmin(members.data))

const sentence = computed(() => {
  // The first true one wins, so a read still on its way could take the place of what is shown.
  if (agenda.isLoading || tasks.isLoading) return null
  return dailySentence({
    space: space.value,
    dates: nextEvents.value,
    tasks: allOpenTasks.value,
    userId: userId.value,
    unreadMessages: notificationStore.unreadMessages,
    now: now.value
  })
})
watch(sentence, (value) => emit('sentence', value), { immediate: true })

// The tiles open what they show (#1159), and the module when they show nothing.
function moduleLink(routeName, query = {}) {
  return { name: routeName, params: { id: space.value.id }, query }
}

function taskLink(task) {
  return moduleLink(BAND_SPACE_ROUTES.TASKS, { task: task.id })
}

const nextEventLink = computed(
  () =>
    (nextEvent.value && agendaItemLink(nextEvent.value, space.value.id)) ||
    moduleLink(BAND_SPACE_ROUTES.AGENDA)
)
const setlistLink = computed(() =>
  moduleLink(BAND_SPACE_ROUTES.SETLIST, setlist.value ? { setlist: setlist.value.setlist.id } : {})
)
const membersLink = computed(() => moduleLink(BAND_SPACE_ROUTES.PARAMETERS, { section: 'members' }))

const nextEventWhen = computed(() =>
  joined(
    whenLabel(shownDate(nextEvent.value), now.value),
    isAllDayItem(nextEvent.value)
      ? t('home.member.band_space.all_day')
      : format(shownDate(nextEvent.value), 'HH:mm')
  )
)
const followingEvent = computed(() => {
  const following = nextEvents.value[1]
  if (!following) return null
  return t('home.member.band_space.then', {
    title: following.title,
    date: format(shownDate(following), 'EEE d', { locale: dateFnsLocale() })
  })
})
const openTasksLabel = computed(() => {
  const label = t('home.member.band_space.open_tasks')
  return allOpenTasks.value.length > 0 ? joined(label, allOpenTasks.value.length) : label
})
const setlistModified = computed(() => {
  const { changedAt } = setlist.value
  const date = relativeDate(changedAt, { showHours: false })
  return isToldAsDay(changedAt)
    ? t('home.member.band_space.modified_on', { date })
    : t('home.member.band_space.modified', { date })
})
const deletionText = computed(() => {
  const date = space.value.deletion_scheduled_datetime
  return date ? t('home.member.band_space.pending_deletion', { date: formatDateLong(date) }) : null
})

// Nothing is « empty » before its read says so: neither loading nor failed.
function hasAnswered(resource) {
  return !resource.isLoading && !resource.failed
}

const agendaEmpty = computed(() =>
  hasAnswered(agenda) && !nextEvent.value ? emptyTile(BAND_SPACE_ROUTES.AGENDA, space.value) : null
)
const tasksEmpty = computed(() =>
  hasAnswered(tasks) && allOpenTasks.value.length === 0
    ? emptyTile(BAND_SPACE_ROUTES.TASKS, space.value, { isAllDone: tasks.data.hasHadTasks })
    : null
)
const setlistEmpty = computed(() =>
  hasAnswered(lastSetlist) && !setlist.value
    ? emptyTile(BAND_SPACE_ROUTES.SETLIST, space.value)
    : null
)

// On a phone, one line per module: what a tile shows over three, or the action that fills it.
const phoneRows = computed(() =>
  [agendaRow(), tasksRow(), setlistRow(), isAlone.value ? inviteRow() : null].filter(Boolean)
)

function agendaRow() {
  const row = {
    key: 'agenda',
    icon: 'pi-calendar',
    resource: agenda,
    loadError: t('home.member.band_space.agenda_load_error')
  }
  if (!nextEvent.value) {
    return {
      ...row,
      ...emptyRow(agendaEmpty.value, t('home.member.band_space.next_event'), nextEventLink.value)
    }
  }
  return {
    ...row,
    date: shownDate(nextEvent.value),
    to: nextEventLink.value,
    title: nextEvent.value.title,
    detail: joined(nextEventWhen.value, followingEvent.value)
  }
}

function tasksRow() {
  const row = {
    key: 'tasks',
    icon: 'pi-check-square',
    resource: tasks,
    loadError: t('home.member.band_space.tasks_load_error')
  }
  if (nextTasks.value.length === 0) {
    return {
      ...row,
      ...emptyRow(tasksEmpty.value, openTasksLabel.value, moduleLink(BAND_SPACE_ROUTES.TASKS))
    }
  }
  const [{ task, due, isOverdue, owner }] = nextTasks.value
  return {
    ...row,
    to: taskLink(task),
    title: task.title,
    isLate: isOverdue,
    detail: joined(
      isOverdue ? null : due,
      owner,
      t('home.member.band_space.open_tasks_count', { count: allOpenTasks.value.length })
    )
  }
}

function setlistRow() {
  const row = {
    key: 'setlist',
    icon: 'pi-list',
    resource: lastSetlist,
    loadError: t('home.member.band_space.setlists_load_error')
  }
  const label = t('home.member.band_space.last_setlist')
  if (!setlist.value) {
    return { ...row, ...emptyRow(setlistEmpty.value, label, setlistLink.value) }
  }
  return {
    ...row,
    to: setlistLink.value,
    title: setlist.value.setlist.name,
    detail: joined(label, setlistSize(setlist.value))
  }
}

function inviteRow() {
  return {
    key: 'invite',
    icon: 'pi-user-plus',
    to: membersLink.value,
    title: t('home.member.band_space.invite'),
    detail: t('band_space.alone.text')
  }
}

/** `empty` is null while the row loads, when it only leads to its module. */
function emptyRow(empty, label, to) {
  return { to: empty?.step?.to ?? to, title: empty?.step?.label ?? label, detail: empty?.text }
}

const switcherMenu = useTemplateRef('switcherMenu')
const isSwitcherOpen = ref(false)
// The blank fixed-width icon keeps every name on the same column as the ticked one.
const switcherItems = computed(() =>
  bandSpaceStore.spaces.map((bandSpace) => {
    const isCurrent = bandSpace.id === space.value?.id
    return {
      label: bandSpace.name,
      isCurrent,
      icon: isCurrent ? 'pi pi-fw pi-check' : 'pi pi-fw',
      command: () => switchTo(bandSpace.id)
    }
  })
)
// The tick, for who does not see it.
const switcherPt = {
  ...PHONE_MENU_PT,
  item: ({ context }) => ({
    role: 'menuitemradio',
    'aria-checked': String(context.item.isCurrent)
  })
}

function switchTo(id) {
  space.value = bandSpaceStore.getById(id) ?? space.value
  setLastSpaceId(id)
  for (const resource of [agenda, tasks, lastSetlist, members]) resource.read()
}

// A band that archives what it finishes has an empty board too, and « première tâche » would be wrong.
async function loadTasks(id) {
  const list = await bandSpaceTasksApi.getTasks(id, { archived: false })
  const hasHadTasks =
    list.length > 0 || (await bandSpaceTasksApi.getTasks(id, { archived: true })).length > 0
  return { list, hasHadTasks }
}

// Only somebody who may invite needs to know they are alone: an admin, in a space that stays.
async function loadInviterRoster(id) {
  const canInvite = space.value.role === 'admin' && !space.value.deletion_scheduled_datetime
  return canInvite ? bandSpaceSettingsApi.getMembers(id) : null
}

function joined(...parts) {
  return parts.filter(Boolean).join(` ${separator()} `)
}

function weekdayOf(date) {
  return format(date, 'EEE', { locale: dateFnsLocale() }).replace('.', '')
}
</script>
