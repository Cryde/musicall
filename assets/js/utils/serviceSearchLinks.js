/**
 * The kinds whose search the viewer may see (#1410, #1411), in their order, as `[kind, config]`: a search not yet
 * announced (`testerOnly`) shows to ROLE_TESTER accounts only, in the menus as in the annuaire (#1414).
 */
export function visibleServiceSearches(kinds, isTester) {
  return Object.entries(kinds).filter(([, kind]) => !kind.search.testerOnly || isTester)
}

/**
 * What the menus offer after « Musiciens », as `{ key, menuKey, icon, route }`: the annuaire alone once it shows
 * (#1414), since it leads to every kind's search; until then, each visible kind's search.
 */
export function serviceMenuEntries(kinds, directory, isTester) {
  if (isDirectoryVisible(directory, isTester)) {
    return [
      { key: 'directory', menuKey: directory.menuKey, icon: directory.icon, route: directory.route }
    ]
  }

  return visibleServiceSearches(kinds, isTester).map(([key, kind]) => ({
    key,
    menuKey: kind.search.menuKey,
    icon: kind.icon,
    route: kind.search.route
  }))
}

/** Whether the annuaire shows in the menus (#1414), and so in a search's breadcrumb (#1456). */
export function isDirectoryVisible(directory, isTester) {
  return !directory.testerOnly || isTester
}

// Where the visitor searches means the same to every kind; the other filters belong to the kind they were set on.
const PLACE_QUERY_KEYS = ['lat', 'lng', 'location', 'radius']

/**
 * The query a switch to another kind's search keeps (#1456): the city and its radius, and the style when that
 * search has a style filter.
 */
export function kindSwitchQuery(query, keepsStyle) {
  const keys = keepsStyle ? [...PLACE_QUERY_KEYS, 'style'] : PLACE_QUERY_KEYS
  return Object.fromEntries(
    keys.filter((key) => query[key] !== undefined).map((key) => [key, query[key]])
  )
}
