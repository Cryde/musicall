<template>
  <template v-if="!userSecurityStore.isAuthenticatedLoading">
    <div class="flex items-center gap-2">
      <LocaleSwitcher v-if="CAN_CHOOSE_LOCALE" />
      <template v-if="userSecurityStore.isAuthenticated">
        <NavbarInbox />
        <button
          type="button"
          class="cursor-pointer rounded-full"
          :aria-label="t('user_menu.open', { username: userSecurityStore.user.username })"
          aria-haspopup="menu"
          :aria-expanded="isUserMenuOpen"
          @click="userMenu?.toggle($event)"
        >
          <Avatar
            v-if="userSecurityStore.profilePictureUrl"
            :image="userSecurityStore.profilePictureUrl"
            :pt="{ image: { alt: '' } }"
            class="align-top"
            shape="circle"
          />
          <Avatar
            v-else
            :label="userSecurityStore.user.username.charAt(0).toUpperCase()"
            :style="getAvatarStyle(userSecurityStore.user.username)"
            class="align-top"
            shape="circle"
          />
        </button>
        <!-- PrimeVue's popup does not tell its button whether it is open, so the state is kept here. -->
        <Menu ref="userMenu" :popup="true" :model="menuItems" @show="isUserMenuOpen = true" @hide="isUserMenuOpen = false" />
      </template>
      <template v-else>
        <Button asChild v-slot="slotProps" severity="info" outlined>
          <RouterLink :to="signInRouteFrom('app_login', route)" :class="slotProps.class">{{ t('common.login') }}</RouterLink>
        </Button>
        <Button asChild v-slot="slotProps" severity="primary">
          <RouterLink :to="signInRouteFrom('app_register', route)" :class="slotProps.class">{{ t('common.register') }}</RouterLink>
        </Button>
      </template>
    </div>
  </template>
</template>

<script setup>
import Avatar from 'primevue/avatar'
import Button from 'primevue/button'
import Menu from 'primevue/menu'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { CAN_CHOOSE_LOCALE } from '../composables/useLocaleChoice.js'
import { useUserMenu } from '../composables/useUserMenu.js'
import { useUserSecurityStore } from '../store/user/security.js'
import { getAvatarStyle } from '../utils/avatar.js'
import { signInRouteFrom } from '../utils/unauthenticatedRedirect.js'
import LocaleSwitcher from './Global/LocaleSwitcher.vue'
import NavbarInbox from './Global/NavbarInbox.vue'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const userSecurityStore = useUserSecurityStore()
const { entries, logout } = useUserMenu()

const userMenu = ref(null)
const isUserMenuOpen = ref(false)

// The rules between the profile, the member's content, the settings and the administration.
const SEPARATED_BEFORE = new Set(['services', 'settings', 'admin'])

const menuItems = computed(() => [
  {
    label: userSecurityStore.user?.username,
    items: [
      ...entries.value.flatMap((entry) => [
        ...(SEPARATED_BEFORE.has(entry.key) ? [{ separator: true }] : []),
        { label: entry.label, icon: entry.icon, command: () => router.push(entry.to) }
      ]),
      { separator: true },
      { label: t('user_menu.logout'), icon: 'pi pi-sign-out', command: logout }
    ]
  }
])
</script>
