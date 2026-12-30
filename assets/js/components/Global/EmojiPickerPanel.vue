<template>
  <EmojiPicker
    v-if="languageOptions"
    v-bind="languageOptions"
    set="native"
    recent="recent"
    :theme="theme"
    :i18n="texts"
    class="[&_input::placeholder]:text-(--p-form-field-placeholder-color)"
    @select="(emoji) => emit('select', emoji.native)"
  />
</template>

<script setup>
import { computed, shallowRef } from 'vue'
import { useI18n } from 'vue-i18n'
import EmojiPicker from 'vue3-emoji-picker'
import 'vue3-emoji-picker/css'
import { useDarkMode } from '../../composables/useDarkMode.js'
import { applyPickerLanguage } from '../../emojiPicker/pickerLanguage.js'

/**
 * The full emoji picker, the same wherever one is offered: a note's icon, a chat reaction (#1477).
 * Emits the character picked. Other attributes fall through to vue3-emoji-picker.
 */
const emit = defineEmits(['select'])

const { t, locale } = useI18n()
const { isDarkMode } = useDarkMode()

// The picker's own `auto` theme follows the system setting, not the site's dark mode toggle.
const theme = computed(() => (isDarkMode.value ? 'dark' : 'light'))
const texts = computed(() => ({
  search: t('shared.emoji_picker.search'),
  searchLabel: t('shared.emoji_picker.search'),
  categoriesLabel: t('shared.emoji_picker.categories_label'),
  noResults: t('shared.emoji_picker.no_results'),
  skinTone: t('shared.emoji_picker.skin_tone'),
  // In the picker's own order.
  skinTones: [
    t('shared.emoji_picker.skin_tones.default'),
    t('shared.emoji_picker.skin_tones.light'),
    t('shared.emoji_picker.skin_tones.medium_light'),
    t('shared.emoji_picker.skin_tones.medium'),
    t('shared.emoji_picker.skin_tones.medium_dark'),
    t('shared.emoji_picker.skin_tones.dark')
  ],
  categories: {
    recent: t('shared.emoji_picker.categories.recent'),
    smileys_people: t('shared.emoji_picker.categories.smileys_people'),
    animals_nature: t('shared.emoji_picker.categories.animals_nature'),
    food_drink: t('shared.emoji_picker.categories.food_drink'),
    activities: t('shared.emoji_picker.categories.activities'),
    travel_places: t('shared.emoji_picker.categories.travel_places'),
    objects: t('shared.emoji_picker.categories.objects'),
    symbols: t('shared.emoji_picker.categories.symbols'),
    flags: t('shared.emoji_picker.categories.flags')
  }
}))

const languageOptions = shallowRef(null)
applyPickerLanguage({
  locale: locale.value,
  // Heavier than the picker itself: loaded here, and in French only.
  loadFrench: () => import('../../emojiPicker/frenchPicker.js'),
  titles: texts.value.categories,
  apply: (options) => {
    languageOptions.value = options
  }
})
</script>
