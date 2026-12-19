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
      @keydown="handleStageKeydown"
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
        :tabindex="readOnly || !tabStops.has(element.id) ? -1 : 0"
        role="button"
        :aria-label="ariaLabels[element.id]"
        :aria-pressed="selectedIdSet.has(element.id)"
        @pointerdown.stop="handleElementPointerDown($event, element)"
        @mousedown="keepFocusOnToggle"
        @keydown="handleElementKeydown($event, element)"
        @focus="handleElementFocus(element)"
        @dblclick.stop="emit('double-click', element.id)"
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

      <!-- The selection's distances to each edge and to its nearest neighbour, in metres: one
           element's footprint, or the box around several. -->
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
            @click.stop="turnSelectionQuarter"
          >
            <i class="pi pi-refresh text-[8px]" aria-hidden="true" />
          </button>

          <!-- Free rotation. A drag grip, so aria-hidden: a pointer-only gesture has no keyboard
               meaning, and the inspector's slider is the equivalent that does. -->
          <span
            class="absolute -top-1.5 -left-1.5 w-3 h-3 rounded-full bg-primary border border-surface-0 dark:border-surface-950 cursor-grab pointer-events-auto"
            aria-hidden="true"
            @pointerdown.stop="handleTurnPointerDown"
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

      <!-- Several elements (#1536): one dashed box around them all, with the same grips as one element
           but the resize ones. They turn about its centre; a locked one holds them all still. -->
      <div
        v-else-if="selectedElements.length > 1"
        class="absolute z-30 rounded-sm outline-2 outline-dashed outline-offset-2 outline-primary-500 pointer-events-none"
        :style="selectionBoxStyle"
      >
        <span
          v-if="isSelectionLocked"
          class="absolute -top-2 -right-2 w-4 h-4 flex items-center justify-center rounded-full bg-primary text-primary-contrast shadow"
          aria-hidden="true"
        >
          <i class="pi pi-lock text-[8px]" />
        </span>
        <template v-else-if="!readOnly">
          <button
            type="button"
            class="absolute -top-2 -right-2 w-4 h-4 flex items-center justify-center rounded-full bg-primary text-primary-contrast shadow pointer-events-auto focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary-500"
            :aria-label="t('band_space_tech_rider.stage_canvas.turn_selection')"
            v-tooltip.top="t('band_space_tech_rider.stage_canvas.turn_selection')"
            @pointerdown.stop
            @click.stop="turnSelectionQuarter"
          >
            <i class="pi pi-refresh text-[8px]" aria-hidden="true" />
          </button>
          <span
            class="absolute -top-1.5 -left-1.5 w-3 h-3 rounded-full bg-primary border border-surface-0 dark:border-surface-950 cursor-grab pointer-events-auto"
            aria-hidden="true"
            @pointerdown.stop="handleTurnPointerDown"
          />
        </template>
      </div>

      <!-- What the rectangle being drawn would select, and the rectangle itself. -->
      <StagePlotMarquee
        ref="marqueeRef"
        :elements="elements"
        :stage="stage"
        :icons-by-slug="iconsBySlug"
        :footprint-style="footprintStyle"
      />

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
      {{ t('band_space_tech_rider.stage_canvas.help_selection') }}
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
  RESIZABLE_OUTLINE_METRES,
  toFraction
} from '../../../../constants/stagePlot.js'
import { techRiderColourHex } from '../../../../constants/techRiderColours.js'
import { modelOf } from '../../../../stagePlot/variants.js'
import {
  alignmentTolerance,
  anyLocked,
  applyPlacements,
  carriedElements,
  dropPlacement,
  isLocked,
  moveDraggedElement,
  quarterTurned,
  resizeDraggedElement,
  selectionKeyAction,
  snapsWith,
  startMoveDrag,
  startResizeDrag,
  startTurnDrag,
  turnDraggedSelection
} from '../../../../utils/stagePlotDrag.js'
import {
  groupMembers,
  idsLabelledByGroup,
  labelledGroups
} from '../../../../utils/stagePlotElementGroups.js'
import { inkColour } from '../../../../utils/stagePlotInk.js'
import { groupLabelKey, labelAnchor, textSides } from '../../../../utils/stagePlotLabels.js'
import {
  boxCentre,
  endTicks,
  onFloor,
  selectionBox,
  selectionCentre,
  selectionMeasurements
} from '../../../../utils/stagePlotMeasurements.js'
import { describeElement, describeGroup } from '../../../../utils/stagePlotNames.js'
import {
  footprintOf,
  fromMetres,
  percentOfStageWidth,
  percentStyle,
  rotatedHalfExtent,
  stageDepthOf,
  stageWidthOf,
  storedSize
} from '../../../../utils/stagePlotScale.js'
import {
  isSelectAllKey,
  isToggleKey,
  pressedSelection,
  rectangleBetween,
  selectedGroupId,
  selectionAfterPress,
  selectionAfterRectangle,
  selectionStops
} from '../../../../utils/stagePlotSelection.js'
import { drawingLevels } from '../../../../utils/stagePlotStacking.js'
import StagePlotIcon from './StagePlotIcon.vue'
import StagePlotMarquee from './StagePlotMarquee.vue'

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

/** A press that travels less than this, in pixels, is a click rather than a rectangle. */
const CLICK_SLOP = 4

const props = defineProps({
  /** Mutated in place: the parent owns the plot so it can diff the whole document at once. */
  elements: { type: Array, required: true },
  /** `{ width, aspect_ratio }`, the stage as the document stores it. */
  stage: { type: Object, required: true },
  /** The catalogue by slug, for an icon's pictures, its footprint, its traits and its label. */
  iconsBySlug: { type: Object, default: () => ({}) },
  /** The selected elements' ids, in plot order (#1536). */
  selectedIds: { type: Array, default: () => [] },
  /** The plot's element groups, `{ id, label }`, whose label stands for their members'. */
  groups: { type: Array, default: () => [] },
  /** The element a patch list row points at (#1466). */
  pointedElement: { type: Object, default: null },
  /** Each element's input channels as they read beside it, « 1-9 », by its id. */
  channelsByElement: { type: Object, default: () => ({}) },
  readOnly: { type: Boolean, default: false },
  /** « Magnétisme »: whether a drag, a drop and a turn land on the grid, Alt flipping it. */
  magnetism: { type: Boolean, default: true }
})

/**
 * `select` with the ids the selection is now. `delete` with the ids to remove. `double-click` and
 * `edit-label` with an element's id, the editor deciding what they open.
 * `gesture-end` once a move, a turn or a resize by the pointer is over, the step the history keeps.
 * `resized` just before it at the end of a resize, with `{ id, previous }`, its size when grabbed.
 */
const emit = defineEmits([
  'select',
  'place',
  'double-click',
  'edit-label',
  'delete',
  'resized',
  'gesture-end'
])

const { t } = useI18n()
const { isDarkMode } = useDarkMode()
const metres = useStagePlotMetres()

const stageRef = ref(null)
const marqueeRef = ref(null)
const elementRefs = new Map()

const selectedIdSet = computed(() => new Set(props.selectedIds))
const selectedElements = computed(() =>
  props.elements.filter((element) => selectedIdSet.value.has(element.id))
)
const selectedElement = computed(() =>
  selectedElements.value.length === 1 ? selectedElements.value[0] : null
)
/** A selection holding a locked element neither moves nor turns. */
const isSelectionLocked = computed(() => anyLocked(selectedElements.value))

/** Tab stops once on a group, at its first member (#1536). */
const tabStops = computed(() => new Set(selectionStops(props.elements)))

/** What a screen reader hears of each element, of a group where Tab stops on it. */
const ariaLabels = computed(() => {
  const labelOf = new Map(props.groups.map((group) => [group.id, group.label]))

  return Object.fromEntries(
    props.elements.map((element) => {
      const members = groupMembers(props.elements, element.group)

      return [
        element.id,
        members.length > 1 && tabStops.value.has(element.id)
          ? describeGroup(members, labelOf.get(element.group))
          : describeElement(element, props.iconsBySlug)
      ]
    })
  )
})

// Focus is the selection here: an element keeping focus once deselected (Échap, a delete) would still
// answer the arrows with an empty inspector, so focus moves to the stage. Before the render, which
// may take the focused element away.
watch(
  () => props.selectedIds.length === 0,
  (none) => {
    if (none && stageRef.value?.contains(document.activeElement)) stageRef.value.focus()
  }
)

let drag = null
let resizeDrag = null
let rotateDrag = null

/**
 * The rectangle being drawn from an empty part of the stage, or from a locked element. Not reactive:
 * StagePlotMarquee draws it, so a move of the pointer does not redraw the stage.
 */
let marquee = null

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

const selectionBoxStyle = computed(() => {
  const { left, right, back, front } = selectionBox(
    selectedElements.value,
    props.iconsBySlug,
    props.stage
  )

  return percentStyle({
    left: left / stageWidth.value,
    right: right / stageWidth.value,
    top: back / stageDepth.value,
    bottom: front / stageDepth.value
  })
})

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

/** The label the rule keeps where it is: the selected group's, else the selected element's. */
const selectedLabelKey = computed(() => {
  const groupId = selectedGroupId(props.selectedIds, props.elements)

  return groupId ? groupLabelKey(groupId) : (selectedElement.value?.id ?? null)
})

/** The side each element's label and channels take: the label rule's, then the PDF's for channels. */
const sidesById = computed(() => {
  if (stagePixels.value === 0) return { labels: {}, groupLabels: {}, channels: {} }

  return textSides(props.elements, props.iconsBySlug, props.stage, {
    width: stagePixels.value,
    fontSize: LABEL_FONT_SIZE_PX,
    gap: LABEL_GAP_PX,
    padding: LABEL_PADDING_PX,
    frontBar: FRONT_BAR_PX,
    selectedId: selectedLabelKey.value,
    channelsById: props.channelsByElement,
    channelBorder: CHANNELS_BORDER_PX,
    groups: props.groups
  })
})

/**
 * Where a text hangs from beside a box, in pixels: the very point the label rule checked. `centre` in
 * stage fractions, `halfExtent` in metres.
 */
function anchorStyleAt(centre, halfExtent, side) {
  const pixelsPerMetre = stagePixels.value / stageWidth.value
  // An offset from where the element itself is placed: the bordered stage is not exactly its width
  // over its aspect ratio tall, so a centre worked out in pixels would sit up to a pixel off it.
  const offset = labelAnchor(
    side,
    { x: 0, y: 0 },
    { x: halfExtent.x * pixelsPerMetre, y: halfExtent.y * pixelsPerMetre },
    LABEL_GAP_PX
  )

  return {
    left: `calc(${centre.x * 100}% + ${offset.x}px)`,
    top: `calc(${centre.y * 100}% + ${offset.y}px)`,
    transform: LABEL_HANG[side]
  }
}

function anchorStyle(element, side) {
  return anchorStyleAt(element, rotatedHalfExtent(footprint(element), element.rotation), side)
}

/** A group's label hangs from the box around its members. */
function groupAnchorStyle(members, side) {
  const box = selectionBox(members, props.iconsBySlug, props.stage)

  return anchorStyleAt(
    fromMetres(boxCentre(box), props.stage),
    { x: (box.right - box.left) / 2, y: (box.front - box.back) / 2 },
    side
  )
}

/** The groups whose label stands for their members' (#1536). */
const groupsWithLabel = computed(() => labelledGroups(props.elements, props.groups))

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

  const byGroup = idsLabelledByGroup(groupsWithLabel.value)

  return [
    ...props.elements
      .filter((element) => element.label?.trim() && !byGroup.has(element.id))
      .map((element) => ({
        id: element.id,
        text: element.label.trim(),
        style: labelStyle(element)
      })),
    ...groupsWithLabel.value.map(({ id, label, members }) => ({
      id: `group-${id}`,
      text: label,
      style: groupAnchorStyle(members, sidesById.value.groupLabels[id])
    }))
  ]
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
  if (selectedElements.value.length === 0) return []

  const { lines } = selectionMeasurements(
    selectedElements.value,
    props.elements,
    props.iconsBySlug,
    props.stage
  )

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

/** A point of the stage, in fractions, in client pixels: an element's centre, the pivot of a turn. */
function clientCentre(point) {
  const box = stageRef.value.getBoundingClientRect()

  return {
    x: box.left + box.width * point.x,
    y: box.top + box.height * point.y
  }
}

/** Whether a move, a turn or a resize is running: the step the history waits for. */
function isGestureRunning() {
  return Boolean(drag || resizeDrag || rotateDrag)
}

/** One gesture at a time, the rectangle included, which changes nothing the history keeps. */
function isBusy() {
  return isGestureRunning() || marquee !== null
}

function select(ids) {
  if (ids !== props.selectedIds) emit('select', ids)
}

/** Ctrl or Cmd + A selects every element, wherever the focus is on the stage (#1536). */
function handleStageKeydown(event) {
  if (props.readOnly || !isSelectAllKey(event)) return

  event.preventDefault()
  select(props.elements.map(({ id }) => id))
}

function handleStagePointerDown(event) {
  if (props.readOnly || event.button !== 0 || isBusy()) return
  startMarquee(event, false)
}

/** A focus on an element selects it as a press does: Tab lands on a group's first member, the group. */
function handleElementFocus(element) {
  select(selectionAfterPress(props.selectedIds, element.id, props.elements))
}

/** A Shift, Ctrl or Cmd press toggles an element without the focus, which would select it again. */
function keepFocusOnToggle(event) {
  if (isToggleKey(event)) event.preventDefault()
}

function handleElementPointerDown(event, element) {
  if (props.readOnly || event.button !== 0) return
  // One drag at a time. A second pointer starting on another element would overwrite this state,
  // freezing the first element and leaving its stage listeners attached but inert.
  if (isBusy()) return

  const toggle = isToggleKey(event)
  const { selectedIds, moving, locked } = pressedSelection(
    props.selectedIds,
    element.id,
    props.elements,
    toggle
  )
  select(selectedIds)
  if (toggle) return

  // Nothing to drag: a press on a riser locked under a kit, or on a selection holding a locked
  // element, draws a rectangle instead, so the pieces standing on it can be caught.
  if (locked) {
    startMarquee(event, true)
    return
  }
  drag = startMoveDrag(
    element,
    stageFractions(event),
    event.pointerId,
    moving.filter((candidate) => candidate !== element)
  )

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

  alignmentGuides.value = movedGuides()
}

/**
 * The guides of what a drag moves, by the centre of its box, which is an element's own centre, lined
 * up with the elements left where they stand.
 */
function movedGuides() {
  const moving = carriedElements(drag, props.elements)
  const centre = fromMetres(selectionCentre(moving, props.iconsBySlug, props.stage), props.stage)

  return findAlignmentGuides(
    centre,
    props.elements.filter((element) => !moving.includes(element)),
    guideTolerance.value
  )
}

/** The rectangle (#1536): from an empty part of the stage, or from a locked element. */
function startMarquee(event, fromElement) {
  marquee = {
    from: stageFractions(event),
    start: { x: event.clientX, y: event.clientY },
    pointerId: event.pointerId,
    additive: isToggleKey(event),
    before: props.selectedIds,
    fromElement
  }

  stageRef.value.setPointerCapture(event.pointerId)
  stageRef.value.addEventListener('pointermove', handleMarqueeMove)
  stageRef.value.addEventListener('pointerup', handleMarqueeUp)
  stageRef.value.addEventListener('pointercancel', handleMarqueeUp)
}

function handleMarqueeMove(event) {
  if (event.pointerId !== marquee?.pointerId) return
  marqueeRef.value.draw(rectangleBetween(marquee.from, stageFractions(event)))
}

function handleMarqueeUp(event) {
  const drawn = marquee
  if (event.pointerId !== drawn?.pointerId) return

  // What the rectangle drawn last caught, before it goes.
  const caught = marqueeRef.value.caughtIds()
  marquee = null
  marqueeRef.value.draw(null)
  stageRef.value.releasePointerCapture(event.pointerId)
  stageRef.value.removeEventListener('pointermove', handleMarqueeMove)
  stageRef.value.removeEventListener('pointerup', handleMarqueeUp)
  stageRef.value.removeEventListener('pointercancel', handleMarqueeUp)

  const travelled = Math.hypot(event.clientX - drawn.start.x, event.clientY - drawn.start.y)
  if (travelled < CLICK_SLOP) {
    // A click: on an empty part of the stage it deselects, on a locked element it selected it already.
    if (!drawn.fromElement && !drawn.additive && event.type === 'pointerup') select([])
    return
  }
  if (event.type !== 'pointerup') return

  select(selectionAfterRectangle(drawn.before, caught, drawn.additive, props.elements))
}

function handlePointerUp(event) {
  if (!drag || event.pointerId !== drag.pointerId) return

  const id = drag.elementId
  endMoveDrag(event.pointerId)

  // No change event to emit: the parent's dirty state is computed from the same reactive elements
  // this mutates, so it already knows. Focus follows the drag so the arrows act on what moved.
  elementRefs.get(id)?.focus()
}

/** The pivot a selection turns about: the centre of its box, an element's own centre for one. */
function selectionPivot() {
  return selectionCentre(selectedElements.value, props.iconsBySlug, props.stage)
}

/**
 * The shortcut button: the first element on to its next quarter turn, the others with it, unless it
 * would take one off the stage.
 */
function turnSelectionQuarter() {
  if (isSelectionLocked.value) return

  const placements = quarterTurned(selectedElements.value, selectionPivot(), props.stage)
  if (placements) applyPlacements(props.elements, placements)
}

/**
 * Rotation by drag, one element or several: the first follows the pointer's bearing about the
 * selection's centre, by 15 degrees while « Magnétisme » is on and to the degree while it is off,
 * Alt flipping it as for a move. The others turn by as much.
 */
function handleTurnPointerDown(event) {
  if (props.readOnly || isBusy() || isSelectionLocked.value) return

  const pivot = selectionPivot()
  rotateDrag = startTurnDrag(
    selectedElements.value,
    clientCentre(fromMetres(pivot, props.stage)),
    { x: event.clientX, y: event.clientY },
    event.pointerId,
    pivot
  )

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
  const turned = turnDraggedSelection(rotateDrag, props.elements, point, snaps(event), props.stage)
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
  if (props.readOnly || isBusy() || isLocked(element)) return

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
 * without a mouse, which #688 treated as a defect elsewhere in the app. The arrows and Delete act on
 * the whole selection the element is in (#1536).
 */
function handleElementKeydown(event, element) {
  if (props.readOnly) return

  const selection = selectedIdSet.value.has(element.id) ? selectedElements.value : [element]
  const action = selectionKeyAction(event, selection, props.stage, props.magnetism)
  if (!action) return

  event.preventDefault()
  // 'delete' and 'edit-label' are the events the editor listens for.
  if (action.type === 'moved') applyPlacements(props.elements, action.placements)
  else emit(action.type, action.ids ?? action.id)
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
