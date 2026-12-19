<template>
  <!-- Drawn rather than an emoji: Windows has no flag emoji and would print the letters « FR ». -->
  <svg
    viewBox="0 0 60 40"
    class="w-[18px] h-3 shrink-0 rounded-[2px] ring-1 ring-black/15 dark:ring-white/20"
    role="img"
    :aria-label="label"
  >
    <title>{{ label }}</title>
    <template v-if="riderLanguage === 'en'">
      <clipPath :id="counterchangeId">
        <path d="M30,20 h30 v20 z v20 h-30 z h-30 v-20 z v-20 h30 z" />
      </clipPath>
      <rect width="60" height="40" fill="#012169" />
      <path d="M0,0 L60,40 M60,0 L0,40" stroke="#fff" stroke-width="8" />
      <path
        d="M0,0 L60,40 M60,0 L0,40"
        :clip-path="`url(#${counterchangeId})`"
        stroke="#C8102E"
        stroke-width="5"
      />
      <path d="M30,0 v40 M0,20 h60" stroke="#fff" stroke-width="12" />
      <path d="M30,0 v40 M0,20 h60" stroke="#C8102E" stroke-width="7" />
    </template>
    <template v-else>
      <rect width="20" height="40" fill="#002395" />
      <rect x="20" width="20" height="40" fill="#fff" />
      <rect x="40" width="20" height="40" fill="#ED2939" />
    </template>
  </svg>
</template>

<script setup>
import { computed, useId } from 'vue'
import { languageLabel } from '../../../utils/announceLanguages.js'
import { asRiderLanguage } from '../../../utils/riderLanguage.js'

const props = defineProps({
  language: { type: String, default: null }
})

const riderLanguage = computed(() => asRiderLanguage(props.language))
const label = computed(() => languageLabel(riderLanguage.value))

// The selector draws one flag per rider, so each needs a clip path of its own.
const counterchangeId = useId()
</script>
