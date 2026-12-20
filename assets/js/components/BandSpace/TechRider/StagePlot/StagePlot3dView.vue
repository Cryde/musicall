<template>
  <div class="flex flex-col gap-1 min-w-0">
    <!-- The scene's canvas and its labels are put in here by stageScene.js. Square, so the editor's
         narrow column still frames the stage across its width without a tall empty sky. -->
    <div
      ref="containerRef"
      class="relative w-full aspect-square max-h-[36rem] overflow-hidden rounded-lg border-2 border-surface-300 dark:border-surface-600 touch-none select-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
      tabindex="0"
      role="application"
      :aria-label="t('band_space_tech_rider.stage_3d.label', { count: elements.length })"
      @pointerdown.capture="handlePointerDown"
      @pointermove="handlePointerMove"
      @pointerup="handlePointerUp"
      @pointercancel="handlePointerUp"
      @dblclick="handleDoubleClick"
      @keydown="handleKeydown"
      @dragover.prevent
      @drop.prevent="handleDrop"
    />

    <p class="text-xs text-surface-600 dark:text-surface-300">
      {{ t('band_space_tech_rider.stage_3d.help') }}
      {{ t('band_space_tech_rider.stage_3d.help_selection') }}
    </p>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch, watchEffect } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDarkMode } from '../../../../composables/useDarkMode.js'
import { useStagePlotMetres } from '../../../../composables/useStagePlotMetres.js'
import { techRiderColourHex } from '../../../../constants/techRiderColours.js'
import { intlLocale } from '../../../../i18n/formatLocale.js'
import { DECK_HEIGHT } from '../../../../stagePlot/constants.js'
import { storedProps } from '../../../../stagePlot/properties.js'
import { BUILDERS } from '../../../../stagePlot/registry.js'
import { createStageScene } from '../../../../stagePlot/stageScene.js'
import { drawnVariant, modelOf } from '../../../../stagePlot/variants.js'
import {
  fromPlanMetres,
  keySelection,
  scenePoint,
  stageFractions,
  toPlanAxes
} from '../../../../utils/stagePlot3d.js'
import {
  applyPlacements,
  carriedElements,
  dropPlacement,
  isLocked,
  moveDraggedElement,
  selectionKeyAction,
  snapsWith,
  startMoveDrag,
  startTurnDrag,
  turnDraggedSelection
} from '../../../../utils/stagePlotDrag.js'
import { idsLabelledByGroup, labelledGroups } from '../../../../utils/stagePlotElementGroups.js'
import { inkColour } from '../../../../utils/stagePlotInk.js'
import {
  endTicks,
  selectionCentre,
  selectionMeasurements
} from '../../../../utils/stagePlotMeasurements.js'
import {
  footprintOf,
  stageDepthOf,
  stageWidthOf,
  storedSize
} from '../../../../utils/stagePlotScale.js'
import {
  isSelectAllKey,
  isToggleKey,
  pressedSelection,
  selectionStops,
  unitOf
} from '../../../../utils/stagePlotSelection.js'

/** A press that travels further than this, in pixels, orbited rather than clicked. */
const CLICK_SLOP = 5

const props = defineProps({
  /** Mutated in place, as the Plan does: the editor owns the plot and saves it as a whole. */
  elements: { type: Array, required: true },
  /** `{ width, aspect_ratio }`, the stage as the document stores it. */
  stage: { type: Object, required: true },
  /** The catalogue by slug, for an icon's traits and footprint. */
  iconsBySlug: { type: Object, default: () => ({}) },
  /** The selected elements' ids, in plot order (#1536). */
  selectedIds: { type: Array, default: () => [] },
  /** The plot's element groups, `{ id, label }`, whose label stands for their members'. */
  groups: { type: Array, default: () => [] },
  /** The element of the dock's row under the pointer, ringed by a pulse. */
  pointedElement: { type: Object, default: null },
  readOnly: { type: Boolean, default: false },
  /** « 3D » orbits above the stage, « Public » stands in the audience. */
  view: { type: String, default: '3d', validator: (value) => ['3d', 'front'].includes(value) },
  /** « Lumières »: the lights shine and the stage goes dark. Shown only, never saved. */
  lights: { type: Boolean, default: false },
  /** « Magnétisme »: whether a drag, a drop and a turn land on the grid, Alt flipping it. */
  magnetism: { type: Boolean, default: true }
})

/**
 * `select` with the ids the selection is now, `delete` with the ids to remove, as the Plan sends them.
 * `gesture-end` once a move or a turn by the pointer is over, the step the history keeps.
 */
const emit = defineEmits([
  'select',
  'place',
  'double-click',
  'edit-label',
  'delete',
  'unavailable',
  'gesture-end'
])

const { t } = useI18n()
const { isDarkMode } = useDarkMode()
const metres = useStagePlotMetres()

const containerRef = ref(null)
let scene = null
let stopSync = null

/** The running move or turn, from its pointerdown to its pointerup. */
let gesture = null
let press = null

function stageSize() {
  return { width: stageWidthOf(props.stage), depth: stageDepthOf(props.stage) }
}

/** Whether the gesture `event` belongs to lands on the grid. */
function snaps(event) {
  return snapsWith(props.magnetism, event.altKey)
}

/**
 * An element as the scene draws it, its traits read from the catalogue, never from its slug. A member
 * of a group with a label draws none of its own: the group's stands for it.
 */
function sceneItem(element, stage, labelledByGroup) {
  const icon = modelOf(element, props.iconsBySlug)
  const hex = techRiderColourHex(element.colour)

  return {
    id: element.id,
    slug: element.icon,
    variant: drawnVariant(element, props.iconsBySlug),
    // Its sizes and finish (#1537): the model takes them, the Plan and the PDF draw the default.
    props: storedProps(element.props),
    colour: hex,
    labelColour: hex ? inkColour(hex, isDarkMode.value) : null,
    size: icon?.is_resizable ? storedSize(element, icon, stage.width) : null,
    footprint: footprintOf(element, icon, stage.width),
    centre: scenePoint(element, stage),
    rotation: element.rotation ?? 0,
    label: labelledByGroup.has(element.id) ? '' : (element.label?.trim() ?? ''),
    isFloor: Boolean(icon?.is_floor),
    top: icon?.top_height ?? null,
    locked: isLocked(element)
  }
}

const selectedIdSet = computed(() => new Set(props.selectedIds))

const selectedElements = computed(() =>
  props.elements.filter((element) => selectedIdSet.value.has(element.id))
)

/** Where the selection turns about, on the deck, and so where its ring sits; null for none. */
const selectionPivot = computed(() =>
  selectedElements.value.length === 0
    ? null
    : fromPlanMetres(
        selectionCentre(selectedElements.value, props.iconsBySlug, props.stage),
        stageSize()
      )
)

/** The elements a move carries, as the list stands now, or an empty list once one is gone or locked. */
function carriedByMove() {
  if (gesture?.kind !== 'move') return []

  return carriedElements(gesture.drag, props.elements) ?? []
}

/** The Plan's dimension lines for what is being moved, on the deck. Only while it moves. */
function measuredMove(stage) {
  const moving = carriedByMove()
  if (moving.length === 0) return null

  const { lines, outline } = selectionMeasurements(
    moving,
    props.elements,
    props.iconsBySlug,
    props.stage
  )
  const onDeck = (point) => fromPlanMetres(point, stage)

  return {
    lines: lines.map((line) => ({
      segments: [line, ...endTicks(line)].map(({ from, to }) => ({
        from: onDeck(from),
        to: onDeck(to)
      })),
      middle: onDeck({ x: (line.from.x + line.to.x) / 2, y: (line.from.y + line.to.y) / 2 }),
      text: metres(line.length)
    })),
    outline: outline.map(onDeck),
    base: Math.min(...moving.map((element) => scene.baseOf(element.id)))
  }
}

const pointedId = computed(() => props.pointedElement?.id ?? null)

/** Every field read here is tracked, so any edit, from here or from the Plan's panel, redraws. */
function syncScene() {
  const stage = stageSize()
  const labelled = labelledGroups(props.elements, props.groups)
  const labelledByGroup = idsLabelledByGroup(labelled)
  scene.setStage(stage)
  // Before the elements, whose layout places the group labels.
  scene.setGroupLabels(
    labelled.map(({ id, label, members }) => ({
      id,
      label,
      memberIds: members.map((member) => member.id),
      centre: fromPlanMetres(selectionCentre(members, props.iconsBySlug, props.stage), stage)
    }))
  )
  scene.setElements(props.elements.map((element) => sceneItem(element, stage, labelledByGroup)))
  scene.setMeasurements(measuredMove(stage))
}

onMounted(() => {
  try {
    scene = createStageScene(containerRef.value, {
      view: props.view,
      dark: isDarkMode.value,
      lights: props.lights,
      audienceText: t('band_space_tech_rider.stage_canvas.audience').toLocaleUpperCase(
        intlLocale()
      ),
      formatMetres: metres,
      onContextLost: () => emit('unavailable')
    })
  } catch {
    // The probe said yes, yet the browser refused a context: too many open, or the GPU went away.
    // Whatever the scene put in before failing goes too.
    containerRef.value?.replaceChildren()
    emit('unavailable')
    return
  }
  stopSync = watchEffect(syncScene)
  scene.setSelected(props.selectedIds, selectionPivot.value)
  scene.setPointed(pointedId.value)
})

watch(isDarkMode, (dark) => scene?.setTheme(dark))
// Apart from syncScene: a row hovered redraws one ring, not every element and their shadows.
watch(pointedId, (id) => scene?.setPointed(id))
// A selection change moves the ring alone, without redrawing the elements.
watch([() => props.selectedIds, selectionPivot], ([ids, centre]) => scene?.setSelected(ids, centre))
watch(
  () => props.view,
  (view) => scene?.setMode(view)
)
watch(
  () => props.lights,
  (on) => scene?.setLights(on)
)

defineExpose({
  // The keys act on the selection, so focusing the scene is enough. It scrolls into view:
  // below lg the catalogue that placed the element sits under it.
  focusElement() {
    containerRef.value?.focus()
  },
  isGestureRunning: () => gesture !== null
})

onBeforeUnmount(() => {
  stopSync?.()
  gesture = null
  scene?.dispose()
  scene = null
})

function findElement(id) {
  return props.elements.find((element) => element.id === id) ?? null
}

/** What a gesture drags: `element` and the rest of the selection, `others`, turned about its centre. */
function gestureDrag(kind, element, others, point, pointerId) {
  const stage = stageSize()
  if (kind === 'move') {
    return startMoveDrag(element, stageFractions(point, stage), pointerId, others)
  }

  const selection = [element, ...others]
  const pivot = selectionCentre(selection, props.iconsBySlug, props.stage)

  return startTurnDrag(
    selection,
    toPlanAxes(fromPlanMetres(pivot, stage)),
    toPlanAxes(point),
    pointerId,
    pivot
  )
}

function startGesture(event, kind, element, others = []) {
  const height = scene.baseOf(element.id)
  const point = scene.floorAt(event, height)
  if (!point) return

  gesture = {
    kind,
    height,
    pointerId: event.pointerId,
    drag: gestureDrag(kind, element, others, point, event.pointerId)
  }
  // Ahead of OrbitControls, which this capture listener runs before: the press moves the element,
  // not the camera.
  scene.setGestureRunning(true)
  event.target.setPointerCapture(event.pointerId)
  syncScene()
}

function endGesture(event) {
  if (event.target.hasPointerCapture?.(event.pointerId)) {
    event.target.releasePointerCapture(event.pointerId)
  }
  gesture = null
  scene.setGestureRunning(false)
  syncScene()
  emit('gesture-end')
}

function handlePointerDown(event) {
  if (!event.isPrimary) {
    // A second finger: the pinch is OrbitControls', and lifting a finger must not clear the selection.
    press = null
    return
  }
  if (!scene || event.button !== 0 || gesture || event.target.tagName !== 'CANVAS') return

  containerRef.value.focus({ preventScroll: true })
  const toggle = isToggleKey(event)
  press = { x: event.clientX, y: event.clientY, hit: false, toggle }
  if (props.readOnly) return

  // The ring first: it lies round the selection, which would otherwise take the press. The scene
  // never finds the ring of a selection holding a locked element.
  const [first, ...others] = selectedElements.value
  if (first && !toggle && scene.isOnRing(event)) {
    press.hit = true
    startGesture(event, 'rotate', first, others)
    return
  }

  const element = findElement(scene.elementAt(event))
  if (!element) return

  press.hit = true
  const { selectedIds, moving, locked } = pressedSelection(
    props.selectedIds,
    element.id,
    props.elements,
    toggle
  )
  if (selectedIds !== props.selectedIds) emit('select', selectedIds)
  if (toggle) {
    // A Shift press on an element adds it, rather than panning the view as it does on empty space.
    event.stopPropagation()
    return
  }

  // Selected, but nothing to drag: the press orbits the view instead.
  if (locked) return
  startGesture(
    event,
    'move',
    element,
    moving.filter((candidate) => candidate !== element)
  )
}

function handlePointerMove(event) {
  if (!gesture) {
    if (event.pointerType === 'mouse' && !props.readOnly) scene?.hover(event)
    return
  }
  if (event.pointerId !== gesture.pointerId) return

  const point = scene.floorAt(event, gesture.height)
  if (!point) return

  // The Plan's own moves, so the grid, Alt and the rotation steps are the same in every view.
  const snap = snaps(event)
  const { drag } = gesture
  let changed
  if (gesture.kind === 'move') {
    changed = moveDraggedElement(
      drag,
      props.elements,
      stageFractions(point, stageSize()),
      props.stage,
      snap
    )
  } else {
    changed = turnDraggedSelection(drag, props.elements, toPlanAxes(point), snap, props.stage)
  }
  // The element left the plot under the gesture, a reseed or a delete elsewhere.
  if (!changed) endGesture(event)
}

function handlePointerUp(event) {
  if (gesture && event.pointerId === gesture.pointerId) {
    endGesture(event)
  } else if (
    press &&
    !press.hit &&
    !press.toggle &&
    !props.readOnly &&
    Math.hypot(event.clientX - press.x, event.clientY - press.y) < CLICK_SLOP
  ) {
    // A click on empty space clears the selection; an orbit, or a Shift click that missed, does not.
    emit('select', [])
  }
  press = null
}

function handleDoubleClick(event) {
  if (props.readOnly || !scene) return
  const id = scene.elementAt(event)
  if (id) emit('double-click', id)
}

/** Where Space stops among the elements the scene draws: once on a group, as Tab does on the Plan. */
const drawnStops = computed(() =>
  selectionStops(props.elements.filter((element) => BUILDERS[element.icon]))
)

/** The stop the selection is at, or null. */
const currentStop = computed(
  () =>
    drawnStops.value.find((id) =>
      unitOf(id, props.elements).some((unitId) => selectedIdSet.value.has(unitId))
    ) ?? null
)

/**
 * Space selects an element, or its group, as a click does, then the Plan's keys act on the selection,
 * so the view works without a pointer too. The camera's keys are OrbitControls', set up by the scene.
 */
function handleKeydown(event) {
  if (props.readOnly) return

  if (isSelectAllKey(event)) {
    event.preventDefault()
    emit(
      'select',
      props.elements.map(({ id }) => id)
    )
    return
  }

  const picked = keySelection(event, drawnStops.value, currentStop.value)
  if (picked) {
    event.preventDefault()
    emit('select', unitOf(picked, props.elements))
    return
  }

  const action = selectionKeyAction(event, selectedElements.value, props.stage, props.magnetism)
  if (!action) return

  event.preventDefault()
  // 'delete' and 'edit-label' are the events the editor listens for.
  if (action.type === 'moved') applyPlacements(props.elements, action.placements)
  else emit(action.type, action.ids ?? action.id)
}

/** The picker's drag placement, where the pointer meets the deck. */
function handleDrop(event) {
  if (props.readOnly || !scene) return

  const slug = event.dataTransfer?.getData('text/plain')
  const point = slug ? scene.floorAt(event, DECK_HEIGHT) : null
  if (!point) return

  emit('place', dropPlacement(slug, stageFractions(point, stageSize()), props.stage, snaps(event)))
}
</script>
