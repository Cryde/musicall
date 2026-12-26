import { identifyUmamiSession } from '@jaseeey/vue-umami-plugin'
import { defineStore } from 'pinia'
import { computed, readonly, ref } from 'vue'
import securityApi from '../../api/user/security.js'
import { i18n } from '../../i18n/index.js'
import router from '../../router/index.js'
import { clearPendingAction, openPendingActionStorage } from '../../utils/pendingAction.js'
import { clearRequestDrafts, openRequestDraftStorage } from '../../utils/requestDraft.js'
import { requestFailureMessage } from '../../utils/requestFailure.js'
import { isSafeReturnUrl } from '../../utils/returnUrl.js'
import { grantsAdmin, grantsTester } from '../../utils/roles.js'
import { createSessionKeeper } from '../../utils/sessionKeeper.js'
import { hasLiveToken } from '../../utils/sessionRefresh.js'
import { routeReturningTo } from '../../utils/unauthenticatedRedirect.js'
import { clearUnsentDrafts } from '../../utils/unsentDrafts.js'

export const useUserSecurityStore = defineStore('userSecurity', () => {
  const isAuthenticated = ref(false)
  // Who is signed in is not known yet: true until the first checkAuthInfo() settles, never again, so a
  // renewal mid-session does not blank everything keyed on it (#1022).
  const isAuthenticatedLoading = ref(true)
  const user = ref(null)
  const userProfile = ref(null)
  const authError = ref(null)

  const sessionKeeper = createSessionKeeper({
    session: {
      isSignedIn: () => isAuthenticated.value,
      signedIn(payload) {
        user.value = { roles: payload.roles, username: payload.username }
        isAuthenticated.value = true
        isAuthenticatedLoading.value = false
        // Fetch full user profile for additional data like profile picture
        fetchUserProfile()
      },
      signedOut() {
        isAuthenticated.value = false
        isAuthenticatedLoading.value = false
        user.value = null
        userProfile.value = null
      },
      expired() {
        clearUnsentDrafts()
        authError.value = i18n.global.t('auth.session.expired')
      }
    }
  })

  /** @returns {Promise<string>} why the login was refused, empty when they are on their way to another page */
  async function login(login, password, returnUrl = null) {
    authError.value = null
    try {
      await securityApi.login(login, password)
      await checkAuthInfo()
      // Hard reload (rather than router.replace) to start from a clean Pinia state:
      // prevents any stale data from a prior session (different user on the same browser,
      // expired token) from surviving into the new one.
      window.location.href = signedInUrl(returnUrl)
      return ''
    } catch (e) {
      if (e?.response?.status !== 401) {
        return requestFailureMessage(e)
      }

      const data = e.response.data
      if (data.message === 'account_not_verified' && data.email) {
        await router.replace(routeReturningTo('app_verify_email', returnUrl, { email: data.email }))
        return ''
      }
      return data.message === 'account_suspended'
        ? i18n.global.t('auth.session.account_suspended')
        : data.message
    }
  }

  /** `returnUrl` comes from the query string: only a same-origin path is followed (open redirect). */
  function signedInUrl(returnUrl) {
    return isSafeReturnUrl(returnUrl) ? returnUrl : router.resolve({ name: 'app_home' }).href
  }

  /**
   * The API answers the same whether or not confirming an email opened a session (#1616), so the
   * cookie tells. Not checkAuthInfo(): it would load the profile into a page about to be replaced.
   *
   * @returns {boolean} whether they are signed in, and the page is about to be replaced
   */
  function enterOnceConfirmed(returnUrl) {
    const isSignedIn = hasLiveToken()
    if (isSignedIn) {
      // The hard reload of login(), but replacing this page: Back would restore it, still « connexion en cours ».
      window.location.replace(signedInUrl(returnUrl))
    }

    return isSignedIn
  }

  /**
   * Works out who is signed in, renewing the token when it is missing or nearly out, and keeps them
   * so: see createSessionKeeper().
   */
  function checkAuthInfo() {
    authError.value = null

    return sessionKeeper.check()
  }

  /**
   * The refresh token was refused, so the session is over and cannot be renewed.
   *
   * Marking the store unauthenticated is not cosmetic: `app_login` is `isGuestOnly`, so a redirect
   * sent while this still reads as signed in is bounced straight back to the home page by the router
   * guard and the member never reaches the login form.
   */
  function expireSession() {
    sessionKeeper.expire()
  }

  async function fetchUserProfile() {
    try {
      userProfile.value = await securityApi.getSelf()
      identifyUmamiSession(userProfile.value.id)
    } catch (e) {
      console.error('Failed to fetch user profile:', e)
    }
  }

  const profilePictureUrl = computed(() => {
    return userProfile.value?.profile_picture?.small || null
  })

  /**
   * Both flags read the JWT claim rather than userProfile, because a route guard needs the answer
   * immediately: checkAuthInfo() fills `user` from the token and then calls fetchUserProfile()
   * WITHOUT awaiting it, so userProfile is still empty on the first navigation. Reading it in a
   * guard bounces a legitimate admin whenever they load a gated URL directly or hit reload.
   *
   * isAdmin goes through grantsAdmin rather than includes() because roles arrive unexpanded from
   * both sources, so anything the server hierarchy would have added has to be added client side
   * (#940).
   */
  const isAdmin = computed(() => grantsAdmin(user.value?.roles))

  /**
   * Sees modules that are merged but not yet announced. Presentation only: the APIs behind them
   * stay open, so this draws a curtain rather than protecting anything.
   *
   * Independent of isAdmin, deliberately. A tester is an ordinary account with a flag, so a preview
   * can go to a band member without also giving them the back office (#942).
   */
  const isTester = computed(() => grantsTester(user.value?.roles))

  async function logout() {
    try {
      await securityApi.logout()
    } catch (e) {
      console.error('Logout API error:', e)
    }

    user.value = null
    userProfile.value = null
    sessionKeeper.end()
    clearRequestDrafts(openRequestDraftStorage())
    clearPendingAction(openPendingActionStorage())
    // The Band Space draft name kept before #1304: remove once old drafts have aged out.
    try {
      localStorage.removeItem('band-space-draft-name')
    } catch {
      // Blocked storage holds no draft.
    }

    isAuthenticated.value = false
    isAuthenticatedLoading.value = false

    // Hard reload wipes all Pinia stores so no user-scoped data (messages,
    // drafts, band space, etc.) leaks to the next user on a shared browser.
    window.location.href = router.resolve({ name: 'app_home' }).href
  }

  async function refreshUserProfile() {
    if (isAuthenticated.value) {
      await fetchUserProfile()
    }
  }

  function clearAuthError() {
    authError.value = null
  }

  return {
    login,
    enterOnceConfirmed,
    checkAuthInfo,
    expireSession,
    logout,
    refreshUserProfile,
    clearAuthError,
    user: readonly(user),
    userProfile: readonly(userProfile),
    profilePictureUrl,
    isAdmin,
    isTester,
    isAuthenticated: readonly(isAuthenticated),
    isAuthenticatedLoading: readonly(isAuthenticatedLoading),
    authError: readonly(authError)
  }
})
