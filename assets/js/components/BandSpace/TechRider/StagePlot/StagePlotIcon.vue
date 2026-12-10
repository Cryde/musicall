<template>
  <!-- The plan picture: the theme's fill, and over it the ink mask filled with one colour, so a
       single mask serves every colour an element can take. Sized by whatever class the caller puts
       on it; both layers fit inside without stretching. -->
  <span class="stage-plot-icon" aria-hidden="true">
    <template v-if="icon">
      <img :src="isDarkMode ? icon.dark_image_url : icon.image_url" alt="" draggable="false" />
      <span class="stage-plot-icon-ink" :style="inkStyle" />
    </template>
  </span>
</template>

<script setup>
import { computed } from 'vue'
import { useDarkMode } from '../../../../composables/useDarkMode.js'
import { inkColour } from '../../../../utils/stagePlotInk.js'

const props = defineProps({
  /** The catalogue entry, null while the catalogue is loading. */
  icon: { type: Object, default: null },
  /** The element's own colour, as hex; without one the picture takes the theme's ink. */
  colour: { type: String, default: null }
})

const { isDarkMode } = useDarkMode()

const inkStyle = computed(() => {
  const mask = `url("${props.icon.ink_mask_url}")`

  return {
    backgroundColor: inkColour(props.colour, isDarkMode.value),
    maskImage: mask,
    WebkitMaskImage: mask
  }
})
</script>

<style scoped>
.stage-plot-icon {
  position: relative;
  display: block;
}

.stage-plot-icon > img,
.stage-plot-icon-ink {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
}

.stage-plot-icon > img {
  object-fit: contain;
}

.stage-plot-icon-ink {
  mask-size: contain;
  mask-position: center;
  mask-repeat: no-repeat;
  -webkit-mask-size: contain;
  -webkit-mask-position: center;
  -webkit-mask-repeat: no-repeat;
}
</style>
