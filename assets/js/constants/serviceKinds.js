/**
 * Each kind of service a member can offer (#683, #1406), in the order « Ajouter un service » and the menus list them:
 * its icon, its colours, its name and what it is (as full keys for the i18n check), its public page and its search.
 *
 * A search with `testerOnly` is merged but not yet announced: its menu entries show to ROLE_TESTER accounts only.
 * Announcing it is setting it to false. `countKey` is what its tile in the annuaire says (#1414), `tileKey` names the
 * kind on it, `tileShortKey` on a phone, where « Un photographe » does not fit (#1456).
 */
export const SERVICE_KINDS = {
  teaching: {
    icon: 'pi pi-graduation-cap',
    iconClass: 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
    labelKey: 'profile.services.kinds.teaching.label',
    descriptionKey: 'profile.services.kinds.teaching.description',
    pageRoute: 'app_user_teacher_profile',
    search: {
      route: 'app_search_teacher',
      menuKey: 'menu.search_teachers',
      countKey: 'search.teacher.count',
      tileKey: 'search.directory.tile.teaching',
      tileShortKey: 'search.directory.tile_short.teaching',
      testerOnly: false
    }
  },
  sound_engineering: {
    icon: 'pi pi-sliders-v',
    iconClass: 'bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300',
    labelKey: 'profile.services.kinds.sound_engineering.label',
    descriptionKey: 'profile.services.kinds.sound_engineering.description',
    pageRoute: 'app_user_sound_engineer',
    search: {
      route: 'app_search_sound_engineer',
      menuKey: 'menu.search_sound_engineers',
      countKey: 'search.sound_engineer.count',
      tileKey: 'search.directory.tile.sound_engineering',
      tileShortKey: 'search.directory.tile_short.sound_engineering',
      testerOnly: true
    }
  },
  photography: {
    icon: 'pi pi-camera',
    iconClass: 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
    labelKey: 'profile.services.kinds.photography.label',
    descriptionKey: 'profile.services.kinds.photography.description',
    pageRoute: 'app_user_photographer',
    search: {
      route: 'app_search_photographer',
      menuKey: 'menu.search_photographers',
      countKey: 'search.photographer.count',
      tileKey: 'search.directory.tile.photography',
      tileShortKey: 'search.directory.tile_short.photography',
      testerOnly: true
    }
  },
  video: {
    icon: 'pi pi-video',
    iconClass: 'bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300',
    labelKey: 'profile.services.kinds.video.label',
    descriptionKey: 'profile.services.kinds.video.description',
    pageRoute: 'app_user_videographer',
    search: {
      route: 'app_search_videographer',
      menuKey: 'menu.search_videographers',
      countKey: 'search.videographer.count',
      tileKey: 'search.directory.tile.video',
      tileShortKey: 'search.directory.tile_short.video',
      testerOnly: true
    }
  },
  graphic_design: {
    icon: 'pi pi-palette',
    iconClass: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
    labelKey: 'profile.services.kinds.graphic_design.label',
    descriptionKey: 'profile.services.kinds.graphic_design.description',
    pageRoute: 'app_user_graphic_designer',
    search: {
      route: 'app_search_graphic_designer',
      menuKey: 'menu.search_graphic_designers',
      countKey: 'search.graphic_designer.count',
      tileKey: 'search.directory.tile.graphic_design',
      tileShortKey: 'search.directory.tile_short.graphic_design',
      testerOnly: true
    }
  },
  web: {
    icon: 'pi pi-desktop',
    iconClass: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300',
    labelKey: 'profile.services.kinds.web.label',
    descriptionKey: 'profile.services.kinds.web.description',
    pageRoute: 'app_user_webmaster',
    search: {
      route: 'app_search_webmaster',
      menuKey: 'menu.search_webmasters',
      countKey: 'search.webmaster.count',
      tileKey: 'search.directory.tile.web',
      tileShortKey: 'search.directory.tile_short.web',
      testerOnly: true
    }
  },
  production: {
    icon: 'pi pi-wave-pulse',
    iconClass: 'bg-fuchsia-100 text-fuchsia-700 dark:bg-fuchsia-500/15 dark:text-fuchsia-300',
    labelKey: 'profile.services.kinds.production.label',
    descriptionKey: 'profile.services.kinds.production.description',
    pageRoute: 'app_user_producer',
    search: {
      route: 'app_search_producer',
      menuKey: 'menu.search_producers',
      countKey: 'search.producer.count',
      tileKey: 'search.directory.tile.production',
      tileShortKey: 'search.directory.tile_short.production',
      testerOnly: true
    }
  }
}

/**
 * The « Annuaire » (#1414), the page leading to every kind's search. While `testerOnly`, only a ROLE_TESTER account
 * finds it in the menu, which keeps the announced searches for everyone else; the page itself stays open.
 */
export const DIRECTORY = {
  route: 'app_directory',
  menuKey: 'menu.directory',
  icon: 'pi pi-id-card',
  testerOnly: true
}

/** How « Mes services » says what a service still needs before it can be published. */
export const SERVICE_PART_KEYS = {
  headline: 'profile.services.parts.headline',
  description: 'profile.services.parts.description',
  specialities: 'profile.services.parts.specialities',
  places: 'profile.services.parts.places',
  offers: 'profile.services.parts.offers'
}
