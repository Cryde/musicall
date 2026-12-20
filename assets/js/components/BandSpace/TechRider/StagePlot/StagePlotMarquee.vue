<template>
  <template v-if="rectangle">
    <div
      v-for="element in caught"
      :key="`${element.id}-caught`"
      class="absolute z-30 rounded-sm outline-1 outline-dashed outline-offset-2 outline-primary-500 pointer-events-none"
      :style="footprintStyle(element)"
      aria-hidden="true"
    />
    <div
      class="absolute z-40 border border-primary-500 bg-primary-500/10 pointer-events-none"
      :style="percentStyle(rectangle)"
      aria-hidden="true"
    />
  </template>
</template>

<script setup>
import { computed, shallowRef } from 'vue'
import { percentStyle } from '../../../../utils/stagePlotScale.js'
import { elementsInRectangle } from '../../../../utils/stagePlotSelection.js'

/**
 * The rectangle that selects on the Plan (#1536) and what it would catch. Its own component, so each
 * move of the pointer redraws these alone rather than every element of the stage.
 */
const props = defineProps({
  elements: { type: Array, required: true },
  stage: { type: Object, required: true },
  iconsBySlug: { type: Object, default: () => ({}) },
  /** The Plan's own footprint style, so an element caught is outlined where it is drawn. */
  footprintStyle: { type: Function, required: true }
})

/** In fractions of the stage, `{ left, top, right, bottom }`, or null while none is drawn. */
const rectangle = shallowRef(null)

const caughtIds = computed(() =>
  rectangle.value
    ? elementsInRectangle(rectangle.value, props.elements, props.iconsBySlug, props.stage)
    : []
)

const caught = computed(() => {
  const ids = new Set(caughtIds.value)

  return props.elements.filter(({ id }) => ids.has(id))
})

defineExpose({
  draw(next) {
    rectangle.value = next
  },
  /** The ids the rectangle drawn last catches, in plot order. */
  caughtIds: () => caughtIds.value
})
</script>
