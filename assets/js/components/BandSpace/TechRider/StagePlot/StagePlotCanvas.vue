<template>
  <div class="flex flex-col gap-1 min-w-0">
    <!-- The stage box, at real scale (#1463): a query container, so everything inside is sized in
         `cqw`, a hundredth of the stage width, from metres. Aspect ratio drives the height so the
         stored fractions mean the same thing on a phone and on an A4 page. -->
    <div
      ref="stageRef"
      class="stage-plot-stage relative w-full rounded-lg border-2 border-surface-300 dark:border-surface-600 bg-white dark:bg-[#1a212b] overflow-hidden select-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
      :style="{ aspectRatio: String(stage.aspect_ratio) }"
      tabindex="-1"
      role="application"
      :aria-label="t('band_space_tech_rider.stage_canvas.label', { count: elements.length })"
      @pointerdown="handleStagePointerDown"
      @dragover.prevent
      @drop.prevent="handleDrop"
    >
      <!-- A line every metre, from the centre line across and from the front edge in depth, as the
           snap grid counts: the centre line a little stronger. Under every element. -->
      <svg
        class="absolute inset-0 w-full h-full pointer-events-none"
        :viewBox="`0 0 ${stageWidth} ${stageDepth}`"
        preserveAspectRatio="none"
        aria-hidden="true"
      >
        <path
          :d="planGrid.lines"
          stroke="currentColor"
          stroke-opacity="0.12"
          stroke-width="1"
          vector-effect="non-scaling-stroke"
        />
        <path
          :d="planGrid.centre"
          stroke="currentColor"
          stroke-opacity="0.3"
          stroke-width="1"
          vector-effect="non-scaling-stroke"
        />
      </svg>

      <!-- The wrapper is the element's footprint, turned with it. Never under 20px, so a microphone
           on a festival stage can still be grabbed. A floor element, a riser, sits under everything
           else, and what stands on a table, a rack or an amp over it, whatever order they were placed in. -->
      <div
        v-for="element in elements"
        :key="element.id"
        :ref="(el) => registerElement(element.id, el)"
        class="absolute rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
        :class="readOnly || isLocked(element) ? '' : 'cursor-move'"
        :style="elementStyle(element)"
        :tabindex="readOnly ? -1 : 0"
        role="button"
        :aria-label="describeElement(element, iconsBySlug)"
        :aria-pressed="element.id === selectedElement?.id"
        @pointerdown.stop="handleElementPointerDown($event, element)"
        @keydown="handleElementKeydown($event, element)"
        @focus="emit('select', element.id)"
        @dblclick.stop="emit('edit-label', element.id)"
      >
        <template v-if="iconsBySlug[element.icon]?.size_ranges">
          <!-- Nine slices, so the shadow keeps its size around any width and depth, and an outline
               of the ink every other picture is drawn with. -->
          <span
            class="stage-plot-sliced-fill pointer-events-none"
            :style="slicedFillStyle(iconsBySlug[element.icon])"
          />
          <span class="absolute inset-0 pointer-events-none" :style="outlineStyle(element)" />
        </template>
        <StagePlotIcon
          v-else
          :icon="modelOf(element, iconsBySlug) ?? null"
          :colour="techRiderColourHex(element.colour)"
          class="stage-plot-picture pointer-events-none"
          :style="pictureStyle(element)"
        />
      </div>

      <!-- Real text, not painted into a picture: selectable, sharp at any size, and the thing that
           carries the meaning when colour cannot. After every element, so no picture covers a label,
           on the side the label rule gave it. -->
      <span
        v-for="label in labels"
        :key="label.id"
        class="absolute z-20 text-[10px] leading-tight px-1 rounded bg-white/80 dark:bg-[#1a212b]/80 whitespace-nowrap pointer-events-none"
        :style="label.style"
      >
        {{ label.text }}
      </span>

      <!-- Each element's input channels, as the PDF prints them: bold and boxed, so a number never
           reads as part of a label, across from the label or on the first side free of it. -->
      <span
        v-for="channels in channelTexts"
        :key="`${channels.id}-channels`"
        class="absolute z-20 text-[10px] leading-tight px-1 font-bold border border-current rounded-sm bg-white dark:bg-[#1a212b] whitespace-nowrap pointer-events-none"
        :style="channels.style"
      >
        {{ channels.text }}
      </span>

      <!-- The selected element's distances to each edge and to its nearest neighbour, in metres. -->
      <template v-if="measurementLines.length > 0">
        <svg
          class="absolute inset-0 z-20 w-full h-full pointer-events-none text-primary-600 dark:text-primary-300"
          :viewBox="`0 0 ${stageWidth} ${stageDepth}`"
          aria-hidden="true"
        >
          <path
            v-for="line in measurementLines"
            :key="line.side"
            :d="line.path"
            fill="none"
            stroke="currentColor"
            stroke-width="1"
            vector-effect="non-scaling-stroke"
          />
        </svg>
        <span
          v-for="line in measurementLines"
          :key="`${line.side}-length`"
          class="absolute z-20 -translate-x-1/2 -translate-y-1/2 text-[9px] leading-none px-0.5 rounded-sm bg-white/90 dark:bg-[#1a212b]/90 text-primary-700 dark:text-primary-300 whitespace-nowrap pointer-events-none"
          :style="{ left: `${(line.middle.x / stageWidth) * 100}%`, top: `${(line.middle.y / stageDepth) * 100}%` }"
          aria-hidden="true"
        >
          {{ line.text }}
        </span>
      </template>

      <!-- The selection, over every picture and label, so a selected riser shows its grips without
           covering what stands on it. The footprint again, turned with the element; only the
           handles take the pointer. They duplicate a control in the inspector rather than replacing
           it: this is the direct manipulation shortcut, the panel is the accessible and precise path. -->
      <div
        v-if="selectedElement"
        class="absolute z-30 rounded-sm ring-2 ring-primary-500 pointer-events-none"
        :style="footprintStyle(selectedElement)"
      >
        <!-- A locked element has no grip: a padlock stands where they would be. Its accessible name
             says it is locked. -->
        <span
          v-if="isLocked(selectedElement)"
          class="absolute -top-2 -right-2 w-4 h-4 flex items-center justify-center rounded-full bg-primary text-primary-contrast shadow"
          aria-hidden="true"
        >
          <i class="pi pi-lock text-[8px]" />
        </span>
        <template v-else-if="!readOnly">
          <button
            type="button"
            class="absolute -top-2 -right-2 w-4 h-4 flex items-center justify-center rounded-full bg-primary text-primary-contrast shadow pointer-events-auto focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary-500"
            :aria-label="
              t('band_space_tech_rider.stage_canvas.rotate', {
                element: describeElement(selectedElement, iconsBySlug),
                degrees: selectedElement.rotation ?? 0
              })
            "
            v-tooltip.top="t('band_space_tech_rider.stage_canvas.rotate_tooltip')"
            @pointerdown.stop
            @click.stop="rotateElement(selectedElement)"
          >
            <i class="pi pi-refresh text-[8px]" aria-hidden="true" />
          </button>

          <!-- Free rotation. A drag grip, so aria-hidden: a pointer-only gesture has no keyboard
               meaning, and the inspector's slider is the equivalent that does. -->
          <span
            class="absolute -top-1.5 -left-1.5 w-3 h-3 rounded-full bg-primary border border-surface-0 dark:border-surface-950 cursor-grab pointer-events-auto"
            aria-hidden="true"
            @pointerdown.stop="handleRotatePointerDown($event, selectedElement)"
          />

          <!-- The sides a resizable element names, on the middle of the edge each one moves.
               aria-hidden for the same reason: the inspector's fields are the keyboard path. -->
          <span
            v-if="iconsBySlug[selectedElement.icon]?.size_ranges?.width"
            class="absolute top-1/2 -right-1.5 -mt-1.5 w-3 h-3 rounded-sm bg-primary border border-surface-0 dark:border-surface-950 cursor-ew-resize pointer-events-auto"
            aria-hidden="true"
            @pointerdown.stop="handleResizePointerDown($event, selectedElement, 'width')"
          />
          <span
            v-if="iconsBySlug[selectedElement.icon]?.size_ranges?.depth"
            class="absolute left-1/2 -bottom-1.5 -ml-1.5 w-3 h-3 rounded-sm bg-primary border border-surface-0 dark:border-surface-950 cursor-ns-resize pointer-events-auto"
            aria-hidden="true"
            @pointerdown.stop="handleResizePointerDown($event, selectedElement, 'depth')"
          />
        </template>
      </div>

      <!-- The element of the patch list row under the pointer, so a row can be found on the stage. -->
      <div
        v-if="pointedElement"
        class="absolute z-30 rounded-sm outline-2 outline-dashed outline-offset-4 outline-primary-500 pointer-events-none"
        :style="footprintStyle(pointedElement)"
        aria-hidden="true"
      />

      <!-- Alignment guides, drawn over the pictures. They only inform: the grid is what keeps a plot
           tidy, and a line that also pulled the element would fight it. -->
      <div
        v-if="alignmentGuides.x !== null"
        class="absolute top-0 bottom-0 z-20 w-px bg-primary-500/70 pointer-events-none"
        :style="{ left: `${alignmentGuides.x * 100}%` }"
        aria-hidden="true"
      />
      <div
        v-if="alignmentGuides.y !== null"
        class="absolute left-0 right-0 z-20 h-px bg-primary-500/70 pointer-events-none"
        :style="{ top: `${alignmentGuides.y * 100}%` }"
        aria-hidden="true"
      />

      <!-- The audience side. Everything on a rider is described relative to it, so an unlabelled
           box is ambiguous. -->
      <div
        class="absolute inset-x-0 bottom-0 z-10 flex items-center justify-center bg-surface-200/80 dark:bg-surface-800/80 text-[10px] uppercase tracking-wider text-surface-700 dark:text-surface-200 pointer-events-none"
        :style="{ height: `${FRONT_BAR_PX}px` }"
      >
        {{ t('band_space_tech_rider.stage_canvas.audience') }}
      </div>
    </div>

    <p class="text-xs text-surface-600 dark:text-surface-300">
      {{ t('band_space_tech_rider.stage_canvas.help') }}
    </p>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useDarkMode } from '../../../../composables/useDarkMode.js'
import { useStagePlotMetres } from '../../../../composables/useStagePlotMetres.js'
import {
  findAlignmentGuides,
  gridLines,
  nextQuarterTurn,
  RESIZABLE_OUTLINE_METRES,
  toFraction
} from '../../../../constants/stagePlot.js'
import { techRiderColourHex } from '../../../../constants/techRiderColours.js'
import { modelOf } from '../../../../stagePlot/variants.js'
import {
  alignmentTolerance,
  dropPlacement,
  elementKeyAction,
  isLocked,
  moveDraggedElement,
  resizeDraggedElement,
  rotateDraggedElement,
  snapsWith,
  startMoveDrag,
  startResizeDrag,
  startRotateDrag
} from '../../../../utils/stagePlotDrag.js'
import { inkColour } from '../../../../utils/stagePlotInk.js'
import { labelAnchor, textSides } from '../../../../utils/stagePlotLabels.js'
import { endTicks, measurementsFor, onFloor } from '../../../../utils/stagePlotMeasurements.js'
import { describeElement } from '../../../../utils/stagePlotNames.js'
import {
  footprintOf,
  percentOfStageWidth,
  rotatedHalfExtent,
  stageDepthOf,
  stageWidthOf,
  storedSize
} from '../../../../utils/stagePlotScale.js'
import { drawingLevels } from '../../../../utils/stagePlotStacking.js'
import StagePlotIcon from './StagePlotIcon.vue'

/** The Plan's labels, in pixels: what the label rule measures them by on screen. */
const LABEL_FONT_SIZE_PX = 10
const LABEL_PADDING_PX = 4
const LABEL_GAP_PX = 2

/** A channel box's border, `border` below: its padding is a label's. */
const CHANNELS_BORDER_PX = 1

/** The « Face public » bar's height, which labels and channels keep off. */
const FRONT_BAR_PX = 20

/** How a label hangs from its anchor on each side, as the printed page's CSS hangs it. */
const LABEL_HANG = {
  below: 'translateX(-50%)',
  above: 'translate(-50%, -100%)',
  right: 'translateY(-50%)',
  left: 'translate(-100%, -50%)'
}

/** A grip under this is too small to hit, so a footprint never draws smaller. */
const MIN_HIT_PIXELS = 20

const props = defineProps({
  /** Mutated in place: the parent owns the plot so it can diff the whole document at once. */
  elements: { type: Array, required: true },
  /** `{ width, aspect_ratio }`, the stage as the document stores it. */
  stage: { type: Object, required: true },
  /** The catalogue by slug, for an icon's pictures, its footprint, its traits and its label. */
  iconsBySlug: { type: Object, default: () => ({}) },
  selectedElement: { type: Object, default: null },
  /** The element a patch list row points at (#1466). */
  pointedElement: { type: Object, default: null },
  /** Each element's input channels as they read beside it, « 1-9 », by its id. */
  channelsByElement: { type: Object, default: () => ({}) },
  readOnly: { type: Boolean, default: false },
  /** « Magnétisme »: whether a drag, a drop and a turn land on the grid, Alt flipping it. */
  magnetism: { type: Boolean, default: true }
})

/**
 * `gesture-end` once a move, a turn or a resize by the pointer is over, the step the history keeps.
 * `resized` just before it at the end of a resize, with `{ id, previous }`, its size when grabbed.
 */
const emit = defineEmits(['select', 'place', 'edit-label', 'delete', 'resized', 'gesture-end'])

const { t } = useI18n()
const { isDarkMode } = useDarkMode()
const metres = useStagePlotMetres()

const stageRef = ref(null)
const elementRefs = new Map()

// Focus is the selection here: an element keeping focus once deselected (Échap, a delete) would still
// answer the arrows with an empty inspector, so focus moves to the stage. Before the render, which
// may take the focused element away.
watch(
  () => props.selectedElement,
  (selected) => {
    if (!selected && stageRef.value?.contains(document.activeElement)) stageRef.value.focus()
  }
)

let drag = null
let resizeDrag = null
let rotateDrag = null

/** Frozen because the same reference is assigned on every drag end; nothing may mutate it. */
const NO_GUIDES = Object.freeze({ x: null, y: null })

/** Only ever set while a move drag is running; resizing and rotating do not move an element. */
const alignmentGuides = ref(NO_GUIDES)

/** The stage's drawn width, for the label rule, which measures labels in pixels. */
const stagePixels = ref(0)
let resizeObserver = null

onMounted(() => {
  resizeObserver = new ResizeObserver(([entry]) => {
    stagePixels.value = entry.contentRect.width
  })
  resizeObserver.observe(stageRef.value)
})

onBeforeUnmount(() => resizeObserver?.disconnect())

const stageWidth = computed(() => stageWidthOf(props.stage))
const stageDepth = computed(() => stageDepthOf(props.stage))
const guideTolerance = computed(() => alignmentTolerance(props.stage))

/** Whether the gesture `event` belongs to lands on the grid. */
function snaps(event) {
  return snapsWith(props.magnetism, event.altKey)
}

/** The grid lines as SVG paths in metres, in the text colour so they follow the theme. */
const planGrid = computed(() => {
  const width = stageWidth.value
  const depth = stageDepth.value
  const { centre, across, depth: inDepth } = gridLines({ width, depth })
  const vertical = (x) => `M${x} 0V${depth}`

  return {
    centre: vertical(centre),
    lines: [...across.map(vertical), ...inDepth.map((y) => `M0 ${y}H${width}`)].join('')
  }
})

/** Metres as a length CSS draws inside the stage. */
function cqw(metres) {
  return `${percentOfStageWidth(metres, stageWidth.value)}cqw`
}

function footprint(element) {
  return footprintOf(element, modelOf(element, props.iconsBySlug), stageWidth.value)
}

/** Where an element covers the floor, turned with it. */
function footprintStyle(element) {
  const { width, depth } = footprint(element)

  return {
    left: `${element.x * 100}%`,
    top: `${element.y * 100}%`,
    width: `max(${MIN_HIT_PIXELS}px, ${cqw(width)})`,
    height: `max(${MIN_HIT_PIXELS}px, ${cqw(depth)})`,
    transform: `translate(-50%, -50%) rotate(${element.rotation ?? 0}deg)`
  }
}

/** The level each element is drawn at, under the labels' z-20. */
const drawingLevelById = computed(() =>
  drawingLevels(
    props.elements.map((element) => {
      const icon = modelOf(element, props.iconsBySlug)

      return {
        id: element.id,
        ...onFloor(element, icon, props.stage),
        isFloor: Boolean(icon?.is_floor),
        top: icon?.top_height ?? null
      }
    })
  )
)

function elementStyle(element) {
  return { ...footprintStyle(element), zIndex: drawingLevelById.value[element.id] }
}

/** A picture is its footprint plus its shadow, centred on the footprint. */
function pictureStyle(element) {
  const icon = modelOf(element, props.iconsBySlug)

  return {
    width: cqw(icon?.picture_width ?? 0),
    height: cqw(icon?.picture_depth ?? 0)
  }
}

/**
 * The slices' border is what keeps its size around any width and depth: the shadow, drawn outside the
 * footprint, and the ends of the model that do not stretch (a backdrop's stands), drawn inside it.
 */
function slicedFillStyle(icon) {
  const shadowX = (icon.picture_width - icon.footprint_width) / 2
  const shadowY = (icon.picture_depth - icon.footprint_depth) / 2

  return {
    borderImageSource: `url("${isDarkMode.value ? icon.dark_image_url : icon.image_url}")`,
    borderImageSlice: `${(icon.slice_depth / icon.picture_depth) * 100}% ${(icon.slice_width / icon.picture_width) * 100}% fill`,
    borderImageWidth: `${cqw(icon.slice_depth)} ${cqw(icon.slice_width)}`,
    borderImageOutset: `${cqw(shadowY)} ${cqw(shadowX)}`
  }
}

function outlineStyle(element) {
  return {
    border: `max(1px, ${cqw(RESIZABLE_OUTLINE_METRES)}) solid ${inkColour(techRiderColourHex(element.colour), isDarkMode.value)}`
  }
}

/** The side each element's label and channels take: the label rule's, then the PDF's for channels. */
const sidesById = computed(() => {
  if (stagePixels.value === 0) return { labels: {}, channels: {} }

  return textSides(props.elements, props.iconsBySlug, props.stage, {
    width: stagePixels.value,
    fontSize: LABEL_FONT_SIZE_PX,
    gap: LABEL_GAP_PX,
    padding: LABEL_PADDING_PX,
    frontBar: FRONT_BAR_PX,
    selectedId: props.selectedElement?.id ?? null,
    channelsById: props.channelsByElement,
    channelBorder: CHANNELS_BORDER_PX
  })
})

/** Where a text hangs from beside its element, in pixels: the very point the label rule checked. */
function anchorStyle(element, side) {
  const pixelsPerMetre = stagePixels.value / stageWidth.value
  const halfExtent = rotatedHalfExtent(footprint(element), element.rotation)
  // An offset from where the element itself is placed: the bordered stage is not exactly its width
  // over its aspect ratio tall, so a centre worked out in pixels would sit up to a pixel off it.
  const offset = labelAnchor(
    side,
    { x: 0, y: 0 },
    { x: halfExtent.x * pixelsPerMetre, y: halfExtent.y * pixelsPerMetre },
    LABEL_GAP_PX
  )

  return {
    left: `calc(${element.x * 100}% + ${offset.x}px)`,
    top: `calc(${element.y * 100}% + ${offset.y}px)`,
    transform: LABEL_HANG[side]
  }
}

function labelStyle(element) {
  const hex = techRiderColourHex(element.colour)

  return {
    ...anchorStyle(element, sidesById.value.labels[element.id]),
    color: hex ? inkColour(hex, isDarkMode.value) : undefined
  }
}

const labels = computed(() => {
  // Laid out once the stage has been measured: before that, every anchor is its corner.
  if (stagePixels.value === 0) return []

  return props.elements
    .filter((element) => element.label?.trim())
    .map((element) => ({
      id: element.id,
      text: element.label.trim(),
      style: labelStyle(element)
    }))
})

const channelTexts = computed(() => {
  if (stagePixels.value === 0) return []

  return props.elements
    .filter((element) => props.channelsByElement[element.id])
    .map((element) => ({
      id: element.id,
      text: props.channelsByElement[element.id],
      style: anchorStyle(element, sidesById.value.channels[element.id])
    }))
})

/** A dimension line with a tick across each end, in metres. */
function dimensionPath(line) {
  return [line, ...endTicks(line)]
    .map(({ from, to }) => `M${from.x} ${from.y}L${to.x} ${to.y}`)
    .join('')
}

const measurementLines = computed(() => {
  const selected = props.selectedElement
  if (!selected) return []

  const { lines } = measurementsFor(selected, props.elements, props.iconsBySlug, props.stage)

  return lines.map((line) => ({
    side: line.side,
    path: dimensionPath(line),
    middle: { x: (line.from.x + line.to.x) / 2, y: (line.from.y + line.to.y) / 2 },
    text: metres(line.length)
  }))
})

function registerElement(id, el) {
  if (el) {
    elementRefs.set(id, el)
  } else {
    elementRefs.delete(id)
  }
}

/** Where a pointer sits inside the stage, as fractions. */
function stageFractions(event) {
  const box = stageRef.value.getBoundingClientRect()
  return {
    x: toFraction((event.clientX - box.left) / box.width),
    y: toFraction((event.clientY - box.top) / box.height)
  }
}

/** An element's centre in client pixels, the pivot of a rotation or a resize. */
function clientCentre(element) {
  const box = stageRef.value.getBoundingClientRect()

  return {
    x: box.left + box.width * element.x,
    y: box.top + box.height * element.y
  }
}

function isGestureRunning() {
  return Boolean(drag || resizeDrag || rotateDrag)
}

function handleStagePointerDown() {
  if (props.readOnly) return
  emit('select', null)
}

function handleElementPointerDown(event, element) {
  if (props.readOnly || event.button !== 0) return
  // One drag at a time. A second pointer starting on another element would overwrite this state,
  // freezing the first element and leaving its stage listeners attached but inert.
  if (isGestureRunning()) return

  emit('select', element.id)
  // Selected, but nothing to drag: a press on a riser locked under a kit no longer moves it.
  if (isLocked(element)) return
  drag = startMoveDrag(element, stageFractions(event), event.pointerId)

  // Captured on the stage, so a fast drag that outruns the pointer keeps moving the element
  // instead of dropping it the moment the cursor leaves the icon.
  stageRef.value.setPointerCapture(event.pointerId)
  stageRef.value.addEventListener('pointermove', handlePointerMove)
  stageRef.value.addEventListener('pointerup', handlePointerUp)
  stageRef.value.addEventListener('pointercancel', handlePointerUp)
}

function endMoveDrag(pointerId) {
  drag = null
  alignmentGuides.value = NO_GUIDES

  stageRef.value.releasePointerCapture(pointerId)
  stageRef.value.removeEventListener('pointermove', handlePointerMove)
  stageRef.value.removeEventListener('pointerup', handlePointerUp)
  stageRef.value.removeEventListener('pointercancel', handlePointerUp)
  emit('gesture-end')
}

function handlePointerMove(event) {
  if (!drag || event.pointerId !== drag.pointerId) return

  const moved = moveDraggedElement(
    drag,
    props.elements,
    stageFractions(event),
    props.stage,
    snaps(event)
  )
  // The element left the list under the gesture, a reseed dropping it or a delete elsewhere. There
  // is nothing to move, so the gesture ends here rather than throwing on every further move.
  if (!moved) {
    endMoveDrag(event.pointerId)

    return
  }

  alignmentGuides.value = findAlignmentGuides(moved, props.elements, guideTolerance.value)
}

function handlePointerUp(event) {
  if (!drag || event.pointerId !== drag.pointerId) return

  const id = drag.elementId
  endMoveDrag(event.pointerId)

  // No change event to emit: the parent's dirty state is computed from the same reactive elements
  // this mutates, so it already knows. Focus follows the drag so the arrows act on what moved.
  elementRefs.get(id)?.focus()
}

/** The shortcut button: on to the next quarter turn, from wherever the element currently sits. */
function rotateElement(element) {
  element.rotation = nextQuarterTurn(element.rotation ?? 0)
}

/**
 * Rotation by drag: the element follows the pointer's bearing around its own centre, by 15 degrees
 * while « Magnétisme » is on and to the degree while it is off, Alt flipping it as for a move.
 */
function handleRotatePointerDown(event, element) {
  if (props.readOnly || isGestureRunning() || isLocked(element)) return

  const point = { x: event.clientX, y: event.clientY }
  rotateDrag = startRotateDrag(element, clientCentre(element), point, event.pointerId)

  stageRef.value.setPointerCapture(event.pointerId)
  stageRef.value.addEventListener('pointermove', handleRotatePointerMove)
  stageRef.value.addEventListener('pointerup', handleRotatePointerUp)
  stageRef.value.addEventListener('pointercancel', handleRotatePointerUp)
}

function endRotateDrag(pointerId) {
  rotateDrag = null

  stageRef.value.releasePointerCapture(pointerId)
  stageRef.value.removeEventListener('pointermove', handleRotatePointerMove)
  stageRef.value.removeEventListener('pointerup', handleRotatePointerUp)
  stageRef.value.removeEventListener('pointercancel', handleRotatePointerUp)
  emit('gesture-end')
}

function handleRotatePointerMove(event) {
  if (!rotateDrag || event.pointerId !== rotateDrag.pointerId) return

  const point = { x: event.clientX, y: event.clientY }
  const turned = rotateDraggedElement(rotateDrag, props.elements, point, snaps(event))
  if (!turned) endRotateDrag(event.pointerId)
}

function handleRotatePointerUp(event) {
  if (!rotateDrag || event.pointerId !== rotateDrag.pointerId) return

  const id = rotateDrag.elementId
  endRotateDrag(event.pointerId)

  elementRefs.get(id)?.focus()
}

/** A resizable element's width or depth by drag, both edges moving so it keeps its place. */
function handleResizePointerDown(event, element, axis) {
  if (props.readOnly || isGestureRunning() || isLocked(element)) return

  // An element not sized yet takes the size it is drawn at, so the grip starts from there.
  const icon = props.iconsBySlug[element.icon]
  Object.assign(element, storedSize(element, icon, stageWidth.value))

  const point = { x: event.clientX, y: event.clientY }
  // The content width, which `cqw` sizes against: the bordered box is a percent or so wider.
  const pixelsPerMetre = stagePixels.value / stageWidth.value
  resizeDrag = startResizeDrag(
    element,
    axis,
    icon.size_ranges[axis],
    clientCentre(element),
    point,
    pixelsPerMetre,
    event.pointerId
  )
  // The size it had when grabbed, which its backline line was named after.
  resizeDrag.previous = { width: element.width, depth: element.depth }

  stageRef.value.setPointerCapture(event.pointerId)
  stageRef.value.addEventListener('pointermove', handleResizePointerMove)
  stageRef.value.addEventListener('pointerup', handleResizePointerUp)
  stageRef.value.addEventListener('pointercancel', handleResizePointerUp)
}

function endResizeDrag(pointerId) {
  resizeDrag = null

  stageRef.value.releasePointerCapture(pointerId)
  stageRef.value.removeEventListener('pointermove', handleResizePointerMove)
  stageRef.value.removeEventListener('pointerup', handleResizePointerUp)
  stageRef.value.removeEventListener('pointercancel', handleResizePointerUp)
  emit('gesture-end')
}

function handleResizePointerMove(event) {
  if (!resizeDrag || event.pointerId !== resizeDrag.pointerId) return

  const point = { x: event.clientX, y: event.clientY }
  const resized = resizeDraggedElement(resizeDrag, props.elements, point)
  if (!resized) endResizeDrag(event.pointerId)
}

function handleResizePointerUp(event) {
  if (!resizeDrag || event.pointerId !== resizeDrag.pointerId) return

  const { elementId: id, previous } = resizeDrag
  // Before `gesture-end`, so what the resize changes elsewhere is in the same step.
  emit('resized', { id, previous })
  endResizeDrag(event.pointerId)

  elementRefs.get(id)?.focus()
}

/** Drop target for the picker's drag placement. */
function handleDrop(event) {
  if (props.readOnly) return

  const slug = event.dataTransfer?.getData('text/plain')
  if (!slug) return

  emit('place', dropPlacement(slug, stageFractions(event), props.stage, snaps(event)))
}

/**
 * The keyboard half of every pointer gesture. A canvas that only responds to dragging is unusable
 * without a mouse, which #688 treated as a defect elsewhere in the app.
 */
function handleElementKeydown(event, element) {
  if (props.readOnly) return

  const action = elementKeyAction(event, element, props.stage, props.magnetism)
  if (!action) return

  event.preventDefault()
  // 'delete' and 'edit-label' are the events the editor listens for.
  if (action.type === 'moved') Object.assign(element, action.position)
  else emit(action.type, element.id)
}

defineExpose({
  /** Lets the parent put focus on an element it just created, so arrows work immediately. */
  focusElement(id) {
    elementRefs.get(id)?.focus()
  },
  isGestureRunning
})
</script>

<style scoped>
.stage-plot-stage {
  container-type: inline-size;
}

.stage-plot-picture {
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
}

.stage-plot-sliced-fill {
  position: absolute;
  inset: 0;
  border: 0 solid transparent;
  border-image-repeat: stretch;
}
</style>
