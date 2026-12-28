<template>
  <span class="flex shrink-0 flex-col items-center leading-tight uppercase" aria-hidden="true">
    <span class="text-[0.625rem] font-semibold">{{ tile.weekday }}</span>
    <span class="font-extrabold tabular-nums" :class="small ? 'text-lg/5' : 'text-xl'">{{ tile.day }}</span>
    <span class="text-[0.625rem] font-semibold">{{ tile.month }}</span>
  </span>
</template>

<script setup>
/** The leaf of a calendar beside a date. Whoever shows it says the day to a screen reader. */
defineProps({
  /** From agendaDateTile(). */
  tile: { type: Object, required: true },
  small: { type: Boolean, default: false }
})
</script>
