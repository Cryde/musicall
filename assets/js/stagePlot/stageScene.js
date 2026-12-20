// The stage plot's « 3D » and « Public » views (#1465): the deck, one view per element, the ring and the
// measurements. StagePlot3dView.vue owns the document and the gestures; dispose() gives the GPU back.
import * as THREE from 'three'
import { OrbitControls } from 'three/addons/controls/OrbitControls.js'
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js'
import { CSS2DObject, CSS2DRenderer } from 'three/addons/renderers/CSS2DRenderer.js'
import { gridLines } from '../constants/stagePlot.js'
import {
  CAMERA_KEYS,
  cameraPose,
  floorHit,
  modelKey,
  pointerPulse,
  radiusAround,
  selectionRingRadius,
  standingHeights,
  toPlanAxes,
  visibleLabels,
  withoutShortcutKeys,
  yaw
} from '../utils/stagePlot3d.js'
import { withRollback } from '../utils/withRollback.js'
import { DECK_HEIGHT, LIGHTS_LAYER, SCENE_LOOKS } from './constants.js'
import { SHOW_WORK_LIGHT, stageLights } from './lights.js'
import { setBeamsHazy } from './materials.js'
import { BUILDERS, buildModel, COLOURED_SLUGS, releaseModelCaches } from './registry.js'
import { TEXTURES } from './textures.js'

const FOV = 40
const TWEEN_MS = 550
/** Pixels kept between two labels. */
const LABEL_GAP = 3
/** The four edges and the neighbour. */
const MEASUREMENT_LABELS = 5
/** Each dimension line and its two end ticks, then the four sides of the footprint. */
const GUIDE_SEGMENTS = MEASUREMENT_LABELS * 3 + 4
/** Above the deck, so a line never fights the deck's own surface. */
const LINE_LIFT = 0.015
const ENVIRONMENT_INTENSITY = 0.5

// Glows and the editing aids sit on layer 1, what lights up on LIGHTS_LAYER: drawn, never picked by a click.
const DRAWN_ONLY = 1

/** How high a hazer's haze fills the air over the deck, in metres. */
const HAZE_HEIGHT = 4.5

const LABEL_CLASS =
  'inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-semibold leading-snug whitespace-nowrap shadow-sm bg-white/95 border-surface-200 text-surface-900 dark:bg-surface-900/95 dark:border-surface-700 dark:text-surface-0'
const LABEL_DOT_CLASS = 'inline-block w-2 h-2 rounded-full shrink-0'
const MEASURE_CLASS =
  'text-[10.5px] font-bold leading-snug whitespace-nowrap rounded px-1 bg-white/95 dark:bg-surface-900/95'
const DIMENSION_CLASS =
  'text-[11px] font-bold leading-snug whitespace-nowrap rounded-md px-1.5 bg-white/95 dark:bg-surface-900/95'

function lines(points, material) {
  const geometry = new THREE.BufferGeometry()
  geometry.setAttribute('position', new THREE.Float32BufferAttribute(points, 3))
  return new THREE.LineSegments(geometry, material)
}

function cssLabel(className) {
  const node = document.createElement('div')
  node.className = className
  return new CSS2DObject(node)
}

/**
 * A scene that fails halfway gives back what it took before throwing: a WebGL context is scarce, and
 * an observer or a listener left on the container would keep the whole scene alive.
 *
 * @param {HTMLElement} container Sized by the page; the canvas and the labels fill it.
 * @param {{view: '3d'|'front', dark: boolean, lights: boolean, audienceText: string, formatMetres: (metres: number) => string, onContextLost: () => void}} options
 */
export function createStageScene(container, options) {
  return withRollback((onRollback) => buildStageScene(container, options, onRollback))
}

function buildStageScene(
  container,
  { view, dark, lights, audienceText, formatMetres, onContextLost },
  onRollback
) {
  // The scene's look, and the labels', which sit on pills in the page's theme.
  let look
  let labelLook
  let isDarkPage = dark
  let lightsOn = lights
  let mode = view
  let stageSize = null
  let selectedIds = []
  let selectedSet = new Set()
  /** The point the selection turns about, on the deck: its ring circles it. */
  let selectionCentre = null
  let pointedId = null
  let tween = null
  let gestureRunning = false
  let frame = 0

  /* ---------- Renderer, scene, camera ---------- */

  const renderer = new THREE.WebGLRenderer({ antialias: true })
  renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2))
  renderer.shadowMap.enabled = true
  renderer.shadowMap.type = THREE.PCFShadowMap
  // Redrawn only when a caster moves, by layout() and buildStage(): orbiting leaves the map as it is.
  renderer.shadowMap.autoUpdate = false
  renderer.domElement.className = 'absolute inset-0 block'
  // A GPU reset after mount would leave a blank square: the view hands over to the Plan instead.
  renderer.domElement.addEventListener('webglcontextlost', onContextLost)
  container.append(renderer.domElement)
  onRollback(releaseRenderer)

  const labelRenderer = new CSS2DRenderer()
  labelRenderer.domElement.className = 'absolute inset-0 pointer-events-none'
  container.append(labelRenderer.domElement)

  const scene = new THREE.Scene()
  // Coloured by applyLook(), placed by updateFog().
  scene.fog = new THREE.Fog()
  const pmrem = new THREE.PMREMGenerator(renderer)
  const room = new RoomEnvironment()
  scene.environment = pmrem.fromScene(room, 0.04).texture
  scene.environmentIntensity = ENVIRONMENT_INTENSITY
  room.dispose()

  const { sky, sun } = stageLights()
  // As stageLights() sets them, for setLights() to dim and restore.
  const workLight = [sky, sun].map((light) => [light, light.intensity])
  sun.castShadow = true
  sun.shadow.mapSize.set(2048, 2048)
  sun.shadow.camera.near = 1
  sun.shadow.camera.far = 45
  sun.shadow.bias = -0.0005
  sun.shadow.normalBias = 0.02
  scene.add(sky, sun, sun.target)

  const groundMaterial = new THREE.MeshStandardMaterial({ roughness: 1 })
  const ground = new THREE.Mesh(new THREE.PlaneGeometry(240, 240), groundMaterial)
  ground.rotation.x = -Math.PI / 2
  ground.receiveShadow = true
  scene.add(ground)
  let groundGrid = null

  const camera = new THREE.PerspectiveCamera(FOV, 1, 0.1, 200)
  camera.layers.enable(DRAWN_ONLY)

  const controls = new OrbitControls(camera, renderer.domElement)
  controls.enableDamping = true
  controls.dampingFactor = 0.08
  controls.maxPolarAngle = Math.PI / 2 - 0.04
  controls.minDistance = 2.5
  controls.maxDistance = 45
  // Fired while the camera moves, damping included, so each step asks for the next frame.
  controls.addEventListener('change', requestRender)
  // The arrows move the selected element and Tab leaves the view: the camera has keys of its own.
  controls.keys = CAMERA_KEYS
  controls.listenToKeyEvents(withoutShortcutKeys(container))
  onRollback(() => controls.dispose())

  /** One frame, unless one is already coming: an idle plot runs nothing at all. */
  function requestRender() {
    frame ||= requestAnimationFrame(renderFrame)
  }

  /* ---------- The stage: deck, grid, dimensions, the audience side ---------- */

  const stageMaterials = {
    top: new THREE.MeshStandardMaterial({ roughness: 0.92 }),
    side: new THREE.MeshStandardMaterial({ roughness: 0.95 }),
    edge: new THREE.LineBasicMaterial(),
    grid: new THREE.LineBasicMaterial({ transparent: true, opacity: 0.45 }),
    gridCentre: new THREE.LineBasicMaterial({ transparent: true, opacity: 0.85 }),
    dimension: new THREE.LineBasicMaterial()
  }
  // BoxGeometry's faces: +x, -x, +y (the deck's floor), -y, +z, -z.
  const deckFaces = [
    stageMaterials.side,
    stageMaterials.side,
    stageMaterials.top,
    stageMaterials.side,
    stageMaterials.side,
    stageMaterials.side
  ]

  const audienceCanvas = document.createElement('canvas')
  audienceCanvas.width = 1024
  audienceCanvas.height = 256
  const audienceTexture = new THREE.CanvasTexture(audienceCanvas)
  audienceTexture.colorSpace = THREE.SRGBColorSpace
  const audienceMaterial = new THREE.MeshBasicMaterial({
    map: audienceTexture,
    transparent: true,
    depthWrite: false
  })

  function drawAudience() {
    const ctx = audienceCanvas.getContext('2d')
    ctx.clearRect(0, 0, audienceCanvas.width, audienceCanvas.height)
    ctx.fillStyle = look.audience
    ctx.textAlign = 'center'
    ctx.textBaseline = 'middle'
    ctx.letterSpacing = '24px'
    // As large as fits, however long the words are in the page's language.
    let size = 120
    do {
      ctx.font = `700 ${size}px ${getComputedStyle(container).fontFamily}`
      size -= 8
    } while (ctx.measureText(audienceText).width > audienceCanvas.width - 40 && size > 40)
    ctx.fillText(audienceText, audienceCanvas.width / 2 + 12, audienceCanvas.height / 2)
    audienceTexture.needsUpdate = true
  }

  const stageGroup = new THREE.Group()
  scene.add(stageGroup)
  let dimensionLabels = []
  let audienceMark = null

  // A hazer's haze: an even veil over the whole deck, shown with the « Lumières » switch while one is
  // placed. Sized with the stage, which it is rebuilt with. Both faces, half as dense, so a camera
  // zoomed in inside it still sees it, and one outside sees the same veil as through one face.
  const hazeMaterial = new THREE.MeshBasicMaterial({
    color: '#c9cfd8',
    transparent: true,
    opacity: 0.05,
    side: THREE.DoubleSide,
    depthWrite: false
  })
  let haze = null
  let hazy = false

  function clearStage() {
    for (const child of [...stageGroup.children]) {
      stageGroup.remove(child)
      child.geometry?.dispose()
    }
    for (const label of dimensionLabels) scene.remove(label)
  }

  function dimensionLabel(text) {
    const label = cssLabel(DIMENSION_CLASS)
    label.element.textContent = text
    label.element.style.color = labelLook.dimension
    return label
  }

  function buildStage({ width: W, depth: D }) {
    clearStage()

    const deck = new THREE.Mesh(new THREE.BoxGeometry(W, DECK_HEIGHT, D), deckFaces)
    deck.position.y = DECK_HEIGHT / 2
    deck.castShadow = true
    deck.receiveShadow = true
    const edges = new THREE.LineSegments(
      new THREE.EdgesGeometry(deck.geometry),
      stageMaterials.edge
    )
    edges.position.copy(deck.position)
    stageGroup.add(deck, edges)

    haze = new THREE.Mesh(new THREE.BoxGeometry(W, HAZE_HEIGHT, D), hazeMaterial)
    haze.position.y = DECK_HEIGHT + HAZE_HEIGHT / 2
    haze.layers.set(LIGHTS_LAYER)
    haze.visible = hazy
    stageGroup.add(haze)

    // The Plan's lines, every metre from the centre line and from the front edge, the centre stronger.
    const top = DECK_HEIGHT + 0.002
    const { centre, across, depth } = gridLines({ width: W, depth: D })
    const acrossLine = (x) => [x - W / 2, top, -D / 2, x - W / 2, top, D / 2]
    const grid = [
      ...across.flatMap(acrossLine),
      ...depth.flatMap((z) => [-W / 2, top, z - D / 2, W / 2, top, z - D / 2])
    ]
    const addDeckLines = (points, material) => {
      const deckLines = lines(points, material)
      deckLines.layers.set(DRAWN_ONLY)
      stageGroup.add(deckLines)
    }
    // A small stage may have no line but its centre.
    if (grid.length > 0) addDeckLines(grid, stageMaterials.grid)
    addDeckLines(acrossLine(centre), stageMaterials.gridCentre)

    // The stage's width and depth, on the floor in front of it and to its left.
    const gap = 0.75
    const y = 0.01
    // biome-ignore format: one segment per row, the width line and its ends, then the depth line and its ends
    const dimensions = lines([
      -W / 2, y, D / 2 + gap, W / 2, y, D / 2 + gap,
      -W / 2, y, D / 2 + 0.1, -W / 2, y, D / 2 + gap + 0.15,
      W / 2, y, D / 2 + 0.1, W / 2, y, D / 2 + gap + 0.15,
      -W / 2 - gap, y, -D / 2, -W / 2 - gap, y, D / 2,
      -W / 2 - 0.1, y, -D / 2, -W / 2 - gap - 0.15, y, -D / 2,
      -W / 2 - 0.1, y, D / 2, -W / 2 - gap - 0.15, y, D / 2
    ], stageMaterials.dimension)
    dimensions.layers.set(DRAWN_ONLY)
    stageGroup.add(dimensions)
    const widthLabel = dimensionLabel(formatMetres(W))
    widthLabel.position.set(0, 0.02, D / 2 + gap)
    const depthLabel = dimensionLabel(formatMetres(D))
    depthLabel.position.set(-W / 2 - gap, 0.02, 0)
    scene.add(widthLabel, depthLabel)
    dimensionLabels = [widthLabel, depthLabel]

    audienceMark = new THREE.Mesh(new THREE.PlaneGeometry(4, 1), audienceMaterial)
    audienceMark.rotation.x = -Math.PI / 2
    audienceMark.position.set(0, 0.012, D / 2 + gap + 1.25)
    audienceMark.layers.set(DRAWN_ONLY)
    audienceMark.visible = mode !== 'front'
    stageGroup.add(audienceMark)

    const reach = Math.max(W, D) / 2 + 3
    Object.assign(sun.shadow.camera, { left: -reach, right: reach, top: reach, bottom: -reach })
    sun.shadow.camera.updateProjectionMatrix()
    renderer.shadowMap.needsUpdate = true
    requestRender()
  }

  /* ---------- Elements: one view (group, glow, label) per element ---------- */

  const views = new Map()
  const prototypes = new Map()
  const glowGeometry = new THREE.PlaneGeometry(1, 1)

  /** Built once per key and shared: each element draws a clone, which shares its geometry and materials. */
  function prototypeFor(item, key) {
    if (!prototypes.has(key)) {
      prototypes.set(
        key,
        buildModel(item.slug, {
          variant: item.variant,
          colour: item.colour,
          width: item.size?.width,
          depth: item.size?.depth,
          props: item.props
        })
      )
    }
    return prototypes.get(key)
  }

  function createView(id) {
    const group = new THREE.Group()
    group.userData.elementId = id
    const glow = new THREE.Mesh(
      glowGeometry,
      new THREE.MeshBasicMaterial({
        map: TEXTURES.glow,
        transparent: true,
        depthWrite: false,
        opacity: 0.9
      })
    )
    glow.rotation.x = -Math.PI / 2
    glow.layers.set(DRAWN_ONLY)
    glow.renderOrder = 1
    group.add(glow)

    const label = cssLabel(LABEL_CLASS)
    const dot = document.createElement('i')
    dot.className = LABEL_DOT_CLASS
    const text = document.createElement('span')
    label.element.append(dot, text)

    scene.add(group, label)
    return { group, glow, label, dot, text, model: null, key: null, labelSize: null }
  }

  function setModel(view, item, key) {
    const prototype = prototypeFor(item, key)
    if (view.model) view.group.remove(view.model)
    view.model = prototype.clone()
    view.key = key
    view.radius = prototype.userData.radius
    view.height = prototype.userData.size.y
    view.group.add(view.model)
  }

  function fillLabel(view, item) {
    if (view.text.textContent !== item.label) {
      view.text.textContent = item.label
      view.labelSize = null
    }
    view.dot.style.background = item.colour ?? 'currentColor'
    view.dot.style.opacity = item.colour ? '1' : '0.45'
    view.label.element.style.color = item.labelColour ?? ''
  }

  function removeView(id, view) {
    scene.remove(view.group, view.label)
    // Its own glow material only: the model's materials are shared by every other element.
    view.glow.material.dispose()
    views.delete(id)
  }

  /** A model no element draws any more gives its geometry back; its materials stay shared. */
  function sweepPrototypes() {
    const drawn = new Set([...views.values()].map((view) => view.key))
    for (const [key, prototype] of prototypes) {
      if (drawn.has(key)) continue
      prototype.traverse((object) => object.geometry?.dispose())
      prototypes.delete(key)
    }
  }

  /**
   * @param {Array<{id: string, slug: string, variant: string|null, props: object, colour: string|null, labelColour: string|null, size: {width: number, depth: number}|null, footprint: {width: number, depth: number}, centre: {x: number, z: number}, rotation: number, label: string, isFloor: boolean, top: number|null, locked: boolean}>} items
   */
  function setElements(items) {
    const present = new Set()
    let hazes = false
    for (const item of items) {
      // An icon the server knows and this build does not draw yet stays on the Plan only.
      if (!BUILDERS[item.slug]) continue

      present.add(item.id)
      const key = modelKey(item, COLOURED_SLUGS.has(item.slug))
      let view = views.get(item.id)
      if (!view) {
        view = createView(item.id)
        views.set(item.id, view)
      }
      if (view.key !== key) setModel(view, item, key)
      view.item = item
      fillLabel(view, item)
      if (view.model.userData.hazes) hazes = true
    }
    for (const [id, view] of views) {
      if (!present.has(id)) removeView(id, view)
    }
    sweepPrototypes()
    setHazy(hazes)
    layout()
  }

  /** While a hazer is placed the deck fills with haze, in which every beam reads stronger. */
  function setHazy(on) {
    if (on === hazy) return
    hazy = on
    if (haze) haze.visible = on
    setBeamsHazy(on)
  }

  /** Each element on the deck, lifted onto what it stands on: a riser, a rug, a table, an amp. */
  function layout() {
    const heights = standingHeights(
      [...views.values()].map(({ item, height }) => ({
        id: item.id,
        centre: toPlanAxes(item.centre),
        size: item.footprint,
        rotation: item.rotation,
        isFloor: item.isFloor,
        top: item.top,
        height
      }))
    )

    for (const view of views.values()) {
      const { item } = view
      const base = DECK_HEIGHT + heights[item.id]
      view.group.position.set(item.centre.x, base, item.centre.z)
      view.group.rotation.y = yaw(item.rotation)

      view.glow.visible = Boolean(item.colour)
      if (item.colour) {
        const size = (view.radius * 1.3 + 0.3) * 2
        view.glow.material.color.set(item.colour)
        view.glow.scale.set(size, size, 1)
        // On a riser the glow lies on the deck around it, not floating at the riser's height.
        view.glow.position.y = DECK_HEIGHT - base + 0.006
      }

      view.label.visible = item.label !== ''
      view.label.position.set(item.centre.x, base + view.height + 0.3, item.centre.z)
    }
    layoutGroupLabels()
    updateSelection()
    renderer.shadowMap.needsUpdate = true
    requestRender()
  }

  /* ---------- Element groups (#1536): a group's label over its members, in place of theirs ---------- */

  const groupLabels = new Map()

  /**
   * The groups with a label, `{ id, label, memberIds, centre }`, `centre` on the deck: the view leaves
   * the members' own labels out, so it shows once, above the tallest of them.
   */
  function setGroupLabels(groups) {
    const present = new Set()
    for (const { id, label, memberIds, centre } of groups) {
      present.add(id)
      let entry = groupLabels.get(id)
      if (!entry) {
        const object = cssLabel(LABEL_CLASS)
        const text = document.createElement('span')
        object.element.append(text)
        scene.add(object)
        entry = { label: object, text, size: null }
        groupLabels.set(id, entry)
      }
      if (entry.text.textContent !== label) {
        entry.text.textContent = label
        entry.size = null
      }
      entry.memberIds = memberIds
      entry.centre = centre
    }
    for (const [id, entry] of groupLabels) {
      if (present.has(id)) continue
      scene.remove(entry.label)
      groupLabels.delete(id)
    }
  }

  function layoutGroupLabels() {
    for (const entry of groupLabels.values()) {
      const members = entry.memberIds.map((id) => views.get(id)).filter(Boolean)
      entry.label.visible = members.length > 0
      if (members.length === 0) continue

      const { centre } = entry
      const top = Math.max(...members.map((view) => view.group.position.y + view.height))
      entry.label.position.set(centre.x, top + 0.3, centre.z)
      entry.radius = radiusAround(centre, members.map(ringItem))
    }
  }

  /** An element's view as radiusAround() reads it. */
  function ringItem(view) {
    return { x: view.group.position.x, z: view.group.position.z, radius: view.radius }
  }

  /* ---------- Selection: a ring on the floor with a grip, dragged round to rotate ---------- */

  const selection = new THREE.Group()
  selection.visible = false
  scene.add(selection)
  const ringMaterial = new THREE.MeshBasicMaterial({
    transparent: true,
    opacity: 0.95,
    depthTest: false
  })
  const ringHitMaterial = new THREE.MeshBasicMaterial({ visible: false })
  let ringRadius = 0
  let ringHit = null
  let ringGrip = null

  function buildRing(radius) {
    for (const child of [...selection.children]) {
      selection.remove(child)
      child.geometry.dispose()
    }
    const ring = new THREE.Mesh(new THREE.TorusGeometry(radius, 0.02, 8, 72), ringMaterial)
    ring.rotation.x = -Math.PI / 2
    const grip = new THREE.Mesh(new THREE.SphereGeometry(0.07, 16, 12), ringMaterial)
    grip.position.set(0, 0, radius)
    ringGrip = grip
    for (const mesh of [ring, grip]) {
      mesh.layers.set(DRAWN_ONLY)
      mesh.renderOrder = 10
      selection.add(mesh)
    }
    // Wider than the ring it stands for, so a finger finds it.
    ringHit = new THREE.Mesh(new THREE.TorusGeometry(radius, 0.09, 6, 48), ringHitMaterial)
    ringHit.rotation.x = -Math.PI / 2
    selection.add(ringHit)
    ringRadius = radius
  }

  /** Whether the selection holds a locked element: nothing turns it, so its ring has no grip. */
  let selectionLocked = false

  /**
   * One ring round the whole selection (#1536), about the centre it turns about, and turned with its
   * first element, so its grip follows a turn.
   */
  function updateSelection() {
    const selected = selectedIds.map((id) => views.get(id)).filter(Boolean)
    selection.visible = selected.length > 0 && selectionCentre !== null
    if (!selection.visible) return

    const centre = selectionCentre
    const wanted = selectionRingRadius(radiusAround(centre, selected.map(ringItem)))
    if (Math.abs(wanted - ringRadius) > 0.001) buildRing(wanted)
    // A locked element keeps the ring that marks it selected, without the grip that turns it.
    selectionLocked = selected.some((view) => view.item.locked)
    ringGrip.visible = !selectionLocked
    const floor = Math.min(...selected.map((view) => view.group.position.y))
    selection.position.set(centre.x, floor + 0.012, centre.z)
    selection.rotation.y = selected[0].group.rotation.y
  }

  /* ---------- Pointed: a ring pulsing outward round the element of the row under the pointer ---------- */

  const pointerMaterial = new THREE.MeshBasicMaterial({ transparent: true, depthTest: false })
  // Radius 1, scaled to each element on every frame of its pulse.
  const pointerRing = new THREE.Mesh(new THREE.TorusGeometry(1, 0.03, 8, 72), pointerMaterial)
  pointerRing.rotation.x = -Math.PI / 2
  pointerRing.layers.set(DRAWN_ONLY)
  pointerRing.renderOrder = 11
  pointerRing.visible = false
  scene.add(pointerRing)

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)')

  /**
   * Places the ring for this frame. True while it pulses, so the next frame is asked for: with reduced
   * motion it holds still, drawn once.
   */
  function pulsePointer(now) {
    const view = pointedId ? views.get(pointedId) : null
    pointerRing.visible = Boolean(view)
    if (!view) return false

    const still = reducedMotion.matches
    const { radius, opacity } = pointerPulse(still ? 0 : now, view.radius)
    const { position } = view.group
    pointerRing.scale.setScalar(radius)
    pointerRing.position.set(position.x, position.y + 0.016, position.z)
    pointerMaterial.opacity = opacity
    return !still
  }

  /* ---------- Measurements while an element moves ---------- */

  const guideMaterial = new THREE.LineBasicMaterial({ depthTest: false, transparent: true })
  // Allocated once at its largest and rewritten in place, since it changes on every pointer move.
  const guidePositions = new THREE.BufferAttribute(new Float32Array(GUIDE_SEGMENTS * 6), 3)
  guidePositions.setUsage(THREE.DynamicDrawUsage)
  const guides = new THREE.LineSegments(
    new THREE.BufferGeometry().setAttribute('position', guidePositions),
    guideMaterial
  )
  guides.visible = false
  guides.layers.set(DRAWN_ONLY)
  guides.renderOrder = 20
  guides.frustumCulled = false
  scene.add(guides)
  const measureLabels = Array.from({ length: MEASUREMENT_LABELS }, () => {
    const label = cssLabel(MEASURE_CLASS)
    label.visible = false
    // CSS2DRenderer stacks a higher renderOrder on top: a measurement wins over the labels it crosses.
    label.renderOrder = 1
    scene.add(label)
    return label
  })

  /**
   * The moving element's dimension lines on the deck, and its footprint where it stands, in scene
   * metres. Null clears them.
   *
   * @param {{lines: Array<{segments: Array<{from: {x: number, z: number}, to: {x: number, z: number}}>, middle: {x: number, z: number}, text: string}>, outline: Array<{x: number, z: number}>, base: number}|null} measured
   */
  function setMeasurements(measured) {
    // Most syncs measure nothing, and there is nothing to clear while the guides are hidden.
    if (!measured && !guides.visible) return

    const lines = measured?.lines ?? []
    const deckY = DECK_HEIGHT + LINE_LIFT
    let vertices = 0
    const write = ({ from, to }, y) => {
      guidePositions.setXYZ(vertices++, from.x, y, from.z)
      guidePositions.setXYZ(vertices++, to.x, y, to.z)
    }
    for (const line of lines) {
      for (const segment of line.segments) write(segment, deckY)
    }
    if (measured) {
      const { outline, base } = measured
      outline.forEach((corner, index) => {
        write({ from: corner, to: outline[(index + 1) % outline.length] }, base + LINE_LIFT)
      })
    }
    guides.geometry.setDrawRange(0, vertices)
    guidePositions.needsUpdate = true
    guides.visible = Boolean(measured)

    measureLabels.forEach((label, index) => {
      const line = lines[index]
      label.visible = Boolean(line)
      if (!line) return
      label.element.textContent = line.text
      label.position.set(line.middle.x, deckY, line.middle.z)
    })
    requestRender()
  }

  /* ---------- Camera modes: « 3D » orbits, « Public » stands in the audience ---------- */

  function updateFog() {
    const reach = Math.max(stageSize?.width ?? 0, stageSize?.depth ?? 0)
    scene.fog.near = camera.position.distanceTo(controls.target) + reach
    scene.fog.far = scene.fog.near + 30
  }

  function setMode(next, { instant = false } = {}) {
    mode = next
    if (audienceMark) audienceMark.visible = mode !== 'front'
    if (!stageSize) return

    const pose = cameraPose(mode, stageSize, { fov: FOV, aspect: camera.aspect })
    const position = new THREE.Vector3(pose.position.x, pose.position.y, pose.position.z)
    const target = new THREE.Vector3(pose.target.x, pose.target.y, pose.target.z)
    if (instant) {
      camera.position.copy(position)
      controls.target.copy(target)
      controls.update()
      requestRender()
      return
    }
    controls.enabled = false
    tween = {
      from: camera.position.clone(),
      to: position,
      fromTarget: controls.target.clone(),
      toTarget: target,
      start: performance.now()
    }
    requestRender()
  }

  function stepTween(now) {
    const t = Math.min(1, (now - tween.start) / TWEEN_MS)
    const eased = t < 0.5 ? 4 * t * t * t : 1 - (-2 * t + 2) ** 3 / 2
    camera.position.lerpVectors(tween.from, tween.to, eased)
    controls.target.lerpVectors(tween.fromTarget, tween.toTarget, eased)
    camera.lookAt(controls.target)
    if (t === 1) {
      tween = null
      controls.enabled = !gestureRunning
      controls.update()
    }
  }

  /* ---------- Pointer: what is under it, and where it meets the floor ---------- */

  const raycaster = new THREE.Raycaster()
  const pointer = new THREE.Vector2()

  function aim(event) {
    const box = renderer.domElement.getBoundingClientRect()
    pointer.set(
      ((event.clientX - box.left) / box.width) * 2 - 1,
      -((event.clientY - box.top) / box.height) * 2 + 1
    )
    scene.updateMatrixWorld()
    raycaster.setFromCamera(pointer, camera)
  }

  /** The element under the pointer, by its id. Glows, beams and the ring are not on its layer. */
  function elementAt(event) {
    aim(event)
    const groups = [...views.values()].map((view) => view.group)
    for (const hit of raycaster.intersectObjects(groups, true)) {
      let object = hit.object
      while (object && !object.userData.elementId) object = object.parent
      if (object) return object.userData.elementId
    }
    return null
  }

  /** Selected like any other element, but nothing moves or turns it. */
  function isLockedView(id) {
    return Boolean(views.get(id)?.item.locked)
  }

  function isOnRing(event) {
    if (!selection.visible || selectionLocked) return false
    aim(event)
    return raycaster.intersectObject(ringHit, false).length > 0
  }

  /** Where the pointer meets the level floor at `height`, or null when it points above the horizon. */
  function floorAt(event, height) {
    aim(event)
    return floorHit(raycaster.ray, height)
  }

  /** How high an element stands, the floor its drag slides on. */
  function baseOf(id) {
    return views.get(id)?.group.position.y ?? DECK_HEIGHT
  }

  function setGestureRunning(running) {
    gestureRunning = running
    controls.enabled = !running && !tween
    renderer.domElement.style.cursor = running ? 'grabbing' : ''
  }

  let hoverEvent = null
  let hoverFrame = 0
  onRollback(cancelFrames)

  /** The cursor says what a press would do: grab the ring, move an element, or orbit. */
  function hover(event) {
    hoverEvent = event
    hoverFrame ||= requestAnimationFrame(() => {
      hoverFrame = 0
      if (gestureRunning) return
      const id = elementAt(hoverEvent)
      const cursor = isOnRing(hoverEvent) ? 'grab' : id && !isLockedView(id) ? 'move' : ''
      renderer.domElement.style.cursor = cursor
    })
  }

  /* ---------- Theme and rendering ---------- */

  function setTheme(isDark) {
    isDarkPage = isDark
    applyLook()
  }

  /** « Lumières »: what lights up shows, the work light dims, and the venue goes dark in either theme. */
  function setLights(on) {
    lightsOn = on
    if (on) camera.layers.enable(LIGHTS_LAYER)
    else camera.layers.disable(LIGHTS_LAYER)
    const share = on ? SHOW_WORK_LIGHT : 1
    for (const [light, intensity] of workLight) light.intensity = intensity * share
    scene.environmentIntensity = ENVIRONMENT_INTENSITY * share
    applyLook()
  }

  function applyLook() {
    const sceneLook = SCENE_LOOKS[isDarkPage || lightsOn ? 'dark' : 'light']
    const pageLook = SCENE_LOOKS[isDarkPage ? 'dark' : 'light']
    // On a dark page the lights change nothing here: spare the grid and the banner a redraw.
    if (sceneLook === look && pageLook === labelLook) {
      requestRender()
      return
    }
    look = sceneLook
    labelLook = pageLook
    scene.background = new THREE.Color(look.background)
    scene.fog.color.set(look.background)
    groundMaterial.color.set(look.ground)
    if (groundGrid) {
      scene.remove(groundGrid)
      groundGrid.geometry.dispose()
      groundGrid.material.dispose()
    }
    groundGrid = new THREE.GridHelper(50, 50, look.gridCentre, look.grid)
    groundGrid.position.y = 0.002
    groundGrid.layers.set(DRAWN_ONLY)
    scene.add(groundGrid)
    stageMaterials.top.color.set(look.deckTop)
    stageMaterials.side.color.set(look.deckSide)
    stageMaterials.edge.color.set(look.deckEdge)
    stageMaterials.grid.color.set(look.deckGrid)
    stageMaterials.gridCentre.color.set(look.deckGrid)
    stageMaterials.dimension.color.set(look.dimension)
    for (const label of dimensionLabels) label.element.style.color = labelLook.dimension
    for (const material of [ringMaterial, pointerMaterial, guideMaterial]) {
      material.color.set(look.accent)
    }
    for (const label of measureLabels) label.element.style.color = labelLook.accent
    drawAudience()
    requestRender()
  }

  function resize() {
    const width = container.clientWidth
    const height = container.clientHeight
    if (!width || !height) return
    renderer.setSize(width, height)
    labelRenderer.setSize(width, height)
    camera.aspect = width / height
    camera.updateProjectionMatrix()
    requestRender()
  }

  const halfScreen = { width: 0, height: 0 }
  const projected = new THREE.Vector3()

  /**
   * Labels never cover each other: the selection's first, then the bigger elements' and groups'. A
   * group's label is ranked as big as the ring round its members.
   */
  function declutterLabels() {
    halfScreen.width = container.clientWidth / 2
    halfScreen.height = container.clientHeight / 2
    const candidates = []
    const consider = (key, object, size, radius, isSelected) => {
      object.getWorldPosition(projected).project(camera)
      candidates.push({
        id: key,
        object,
        x: (projected.x + 1) * halfScreen.width,
        y: (1 - projected.y) * halfScreen.height,
        ...size,
        rank: isSelected ? Number.POSITIVE_INFINITY : radius,
        pinned: isSelected
      })
    }
    for (const [id, view] of views) {
      const node = view.label.element
      if (!view.label.visible || node.style.display === 'none') continue
      view.labelSize ??= { width: node.offsetWidth, height: node.offsetHeight }
      consider(id, view.label, view.labelSize, view.radius, selectedSet.has(id))
    }
    for (const [id, entry] of groupLabels) {
      const node = entry.label.element
      if (!entry.label.visible || node.style.display === 'none') continue
      entry.size ??= { width: node.offsetWidth, height: node.offsetHeight }
      const isSelected = entry.memberIds.some((memberId) => selectedSet.has(memberId))
      consider(`group:${id}`, entry.label, entry.size, entry.radius, isSelected)
    }
    const shown = visibleLabels(candidates, LABEL_GAP)
    for (const { id, object } of candidates) {
      object.element.style.visibility = shown.has(id) ? '' : 'hidden'
    }
  }

  const resizeObserver = new ResizeObserver(resize)
  resizeObserver.observe(container)
  onRollback(() => resizeObserver.disconnect())
  resize()
  setLights(lightsOn)

  /**
   * The tween, the controls' damping and the pointer's pulse step on, and ask for the next frame while
   * they run.
   */
  function renderFrame(now) {
    frame = 0
    if (tween) {
      stepTween(now)
      if (tween) requestRender()
    } else {
      controls.update()
    }
    if (pulsePointer(now)) requestRender()
    updateFog()
    renderer.render(scene, camera)
    labelRenderer.render(scene, camera)
    declutterLabels()
  }

  /** Gives the WebGL context back without telling the view, which asked for it or is failing already. */
  function releaseRenderer() {
    // Before forceContextLoss(), which fires the same event.
    renderer.domElement.removeEventListener('webglcontextlost', onContextLost)
    renderer.dispose()
    renderer.forceContextLoss()
    renderer.domElement.remove()
  }

  /** Drops the frames asked for, the render's and the hover's. */
  function cancelFrames() {
    cancelAnimationFrame(frame)
    cancelAnimationFrame(hoverFrame)
  }

  /** Gives back every geometry, material and texture this scene drew, and its WebGL context. */
  function dispose() {
    cancelFrames()
    resizeObserver.disconnect()
    controls.dispose()

    const geometries = new Set([glowGeometry])
    const materials = new Set([audienceMaterial, ringHitMaterial, hazeMaterial])
    const textures = new Set([audienceTexture])
    const collect = (object) => {
      if (object.geometry) geometries.add(object.geometry)
      for (const material of [object.material ?? []].flat()) materials.add(material)
    }
    // Every model kept is drawn by a clone in the scene, which shares its geometry and materials.
    scene.traverse(collect)
    for (const material of materials) {
      for (const value of Object.values(material)) {
        if (value?.isTexture) textures.add(value)
      }
    }
    for (const disposable of [...geometries, ...materials, ...textures]) disposable.dispose()
    scene.environment.dispose()
    pmrem.dispose()
    releaseModelCaches()

    releaseRenderer()
    labelRenderer.domElement.remove()
    views.clear()
    groupLabels.clear()
    prototypes.clear()
  }

  return {
    setStage(size) {
      if (stageSize?.width === size.width && stageSize?.depth === size.depth) return
      const first = !stageSize
      stageSize = { ...size }
      buildStage(stageSize)
      if (first) setMode(mode, { instant: true })
    },
    setElements,
    setGroupLabels,
    /** The selected elements' ids, ringed together about `centre` on the deck, null for none. */
    setSelected(ids, centre) {
      const isSame =
        ids.length === selectedIds.length &&
        ids.every((id, index) => id === selectedIds[index]) &&
        centre?.x === selectionCentre?.x &&
        centre?.z === selectionCentre?.z
      if (isSame) return

      selectedIds = [...ids]
      selectedSet = new Set(ids)
      selectionCentre = centre
      updateSelection()
      requestRender()
    },
    /** The element a row points at, or null: an element this build does not draw gets no ring. */
    setPointed(id) {
      if (id === pointedId) return
      pointedId = id
      requestRender()
    },
    setMeasurements,
    setMode,
    setTheme,
    setLights,
    elementAt,
    isOnRing,
    floorAt,
    baseOf,
    setGestureRunning,
    hover,
    dispose
  }
}
