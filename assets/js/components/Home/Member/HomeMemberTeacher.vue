<template>
  <section
    class="flex flex-col gap-3 rounded-2xl border border-surface-200 dark:border-surface-700 bg-surface-0 dark:bg-surface-900 p-4 sm:p-5"
    aria-labelledby="home-member-teacher-title"
  >
    <div class="flex flex-col gap-0.5">
      <h2 id="home-member-teacher-title" class="m-0 text-base font-semibold text-surface-900 dark:text-surface-0">{{ t('home.member.teacher.title') }}</h2>
      <p class="m-0 text-sm text-surface-700 dark:text-surface-300">{{ t('home.member.teacher.intro') }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
      <router-link
        :to="{ name: 'app_search_teacher' }"
        class="inline-flex items-center gap-1.5 text-sm font-semibold text-primary hover:underline"
      >
        {{ t('home.member.teacher.find_teacher') }}
        <i class="pi pi-arrow-right text-xs" aria-hidden="true" />
      </router-link>
      <router-link
        v-if="hasTeacherProfile !== null"
        :to="hasTeacherProfile ? { name: 'app_user_teacher_profile', params: { username } } : { name: 'app_user_services' }"
        class="text-sm font-medium text-primary hover:underline"
      >
        {{ hasTeacherProfile ? t('home.member.teacher.view_profile') : t('home.member.teacher.create_profile') }}
      </router-link>
    </div>
  </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import teacherProfileApi from '../../../api/user/teacherProfile.js'
import { useUserSecurityStore } from '../../../store/user/security.js'

/** The teachers, for a member (#1078): their search, then the member's own profile or the way to create one. */
const { t } = useI18n()
const userSecurityStore = useUserSecurityStore()
const username = computed(() => userSecurityStore.user?.username)
// null until known, so the link does not flip from « Créer » to « Voir » under the reader.
const hasTeacherProfile = ref(null)

onMounted(async () => {
  try {
    await teacherProfileApi.getMyTeacherProfile()
    hasTeacherProfile.value = true
  } catch {
    // A member without one gets a 404.
    hasTeacherProfile.value = false
  }
})
</script>
