<template>
  <div class="flex flex-col gap-3 px-4 py-3" aria-hidden="true">
    <div v-for="i in count" :key="i" class="flex items-center gap-3">
      <Skeleton shape="circle" size="3rem" />
      <div class="flex flex-1 flex-col gap-2">
        <Skeleton width="50%" height="0.875rem" />
        <Skeleton width="80%" height="0.75rem" />
      </div>
    </div>
  </div>
</template>

<script setup>
import Skeleton from 'primevue/skeleton'

/** The place of the conversations while they load. */
defineProps({
  count: { type: Number, required: true }
})
</script>
