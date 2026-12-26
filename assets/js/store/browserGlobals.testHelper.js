/**
 * What the router reads from the browser as it is created. Imported before a store that imports the
 * router, which `node --test` could not load otherwise.
 */
const location = { protocol: 'https:', host: 'musicall.test', pathname: '/', search: '', hash: '' }
const history = { state: null, replaceState() {}, pushState() {} }

globalThis.location = location
globalThis.history = history
globalThis.window = { location, history, addEventListener() {}, removeEventListener() {} }
