<template>
  <!-- The lines of HomeAnnounceCard, at their height, so the page does not jump when the cards land. -->
  <div class="flex flex-col gap-3 rounded-2xl border border-surface-200 dark:border-surface-700 bg-surface-0 dark:bg-surface-900 p-5">
    <div class="flex items-center gap-3">
      <Skeleton shape="circle" size="3rem" class="shrink-0" />
      <div class="flex flex-1 flex-col gap-2">
        <Skeleton width="50%" height="1rem" />
        <Skeleton width="35%" height="0.875rem" />
      </div>
    </div>
    <Skeleton width="80%" height="1.75rem" />
    <div class="flex gap-1.5">
      <Skeleton width="5rem" height="1.75rem" border-radius="9999px" />
      <Skeleton width="4rem" height="1.75rem" border-radius="9999px" />
    </div>
    <Skeleton width="100%" height="2.5rem" />
    <div class="flex h-12 items-center justify-between border-t border-surface-200 dark:border-surface-700 pt-3">
      <Skeleton width="40%" height="1rem" />
      <Skeleton width="25%" height="1rem" />
    </div>
  </div>
</template>

<script setup>
import Skeleton from 'primevue/skeleton'
</script>
