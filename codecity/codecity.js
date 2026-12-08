import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';

const DATA_URL = './codecity-data.json';
const wrap = document.getElementById('canvas-wrap');
const loading = document.getElementById('loading');
const tooltip = document.getElementById('tooltip');
const selectionEl = document.getElementById('selection');
const scopeStatsEl = document.getElementById('scope-stats');
const toggleVendorish = document.getElementById('toggle-vendorish');
const toggleLabels = document.getElementById('toggle-labels');
const toggleEdges = document.getElementById('toggle-edges');

const state = {
  data: null,
  buildings: [],
  districts: [],
  meshes: [],
  districtMeshes: [],
  labelSprites: [],
  edgeLines: null,
  pinned: null,
  hovered: null,
};

const scene = new THREE.Scene();
scene.fog = new THREE.Fog(0x0d1117, 120, 520);

const camera = new THREE.PerspectiveCamera(50, 1, 0.1, 2000);
camera.position.set(120, 120, 120);

let mode = 'webgl';
let renderer = null;
let controls = null;
let canvas2d = null;
let ctx2d = null;
const cam2d = { x: 0, y: 0, zoom: 1, dragging: false, dragButton: 0, lastX: 0, lastY: 0 };
let hovered2d = null;
let pinned2d = null;

function hasWebGL() {
  try {
    const c = document.createElement('canvas');
    return !!(window.WebGLRenderingContext && (c.getContext('webgl') || c.getContext('experimental-webgl')));
  } catch {
    return false;
  }
}

if (hasWebGL()) {
  try {
    renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'high-performance' });
  } catch {
    renderer = null;
  }
}

if (renderer) {
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.shadowMap.enabled = false;
  wrap.appendChild(renderer.domElement);
  controls = new OrbitControls(camera, renderer.domElement);
  controls.enableDamping = true;
  controls.dampingFactor = 0.08;
  controls.screenSpacePanning = true;
  controls.minDistance = 20;
  controls.maxDistance = 700;
  controls.maxPolarAngle = Math.PI * 0.49;
} else {
  mode = '2d';
  canvas2d = document.createElement('canvas');
  canvas2d.style.display = 'block';
  canvas2d.style.width = '100%';
  canvas2d.style.height = '100%';
  wrap.appendChild(canvas2d);
  ctx2d = canvas2d.getContext('2d');
  const hudSub = document.getElementById('hud-subtitle');
  if (hudSub) hudSub.textContent = '2D fallback view (WebGL unavailable)';
}

scene.add(new THREE.AmbientLight(0xffffff, 0.72));
const dir = new THREE.DirectionalLight(0xffffff, 0.95);
dir.position.set(80, 160, 60);
scene.add(dir);
const fill = new THREE.DirectionalLight(0x9fc5ff, 0.28);
fill.position.set(-120, 80, -100);
scene.add(fill);

const ground = new THREE.Mesh(
  new THREE.PlaneGeometry(2000, 2000),
  new THREE.MeshStandardMaterial({ color: 0x101722, roughness: 1, metalness: 0 })
);
ground.rotation.x = -Math.PI / 2;
ground.position.y = -0.05;
ground.receiveShadow = true;
scene.add(ground);

const grid = new THREE.GridHelper(2000, 200, 0x203047, 0x182334);
grid.position.y = -0.04;
grid.material.transparent = true;
grid.material.opacity = 0.25;
scene.add(grid);

const raycaster = new THREE.Raycaster();
const mouse = new THREE.Vector2();

function clamp(v, min, max) { return Math.max(min, Math.min(max, v)); }
function lerp(a, b, t) { return a + (b - a) * t; }

function normalize(value, min, max) {
  if (max <= min) return 0;
  return (value - min) / (max - min);
}

function locColor(loc, minLoc, maxLoc) {
  // Wettel: LOC mapped to building color, dark gray (low) to intense blue (high).
  const t = normalize(loc, minLoc, maxLoc);
  const low = { r: 85, g: 85, b: 85 };      // #555555
  const mid = { r: 61, g: 95, b: 143 };     // muted blue
  const high = { r: 31, g: 111, b: 235 };   // intense blue
  const c = t < 0.5
    ? { r: lerp(low.r, mid.r, t * 2), g: lerp(low.g, mid.g, t * 2), b: lerp(low.b, mid.b, t * 2) }
    : { r: lerp(mid.r, high.r, (t - 0.5) * 2), g: lerp(mid.g, high.g, (t - 0.5) * 2), b: lerp(mid.b, high.b, (t - 0.5) * 2) };
  return new THREE.Color(`rgb(${Math.round(c.r)}, ${Math.round(c.g)}, ${Math.round(c.b)})`);
}

function districtColor(nestingLevel, maxNesting) {
  // Wettel: nesting level mapped to district color saturation/shade;
  // root dark gray, deeper nested lighter gray.
  const t = maxNesting <= 0 ? 0 : clamp(nestingLevel / maxNesting, 0, 1);
  const v = Math.round(lerp(42, 122, t));
  return new THREE.Color(`rgb(${v}, ${v + 4}, ${v + 10})`);
}

function kindColor(kind) {
  switch (kind) {
    case 'interface': return 0xa78bfa;
    case 'trait': return 0xfbbf24;
    case 'file': return 0x34d399;
    default: return 0x60a5fa; // class
  }
}

function metricHeight(nom) {
  // Identity mapping for NOM->height, with small floor so zero-method buildings are visible.
  return Math.max(0.6, nom * 0.55 + 0.6);
}

function metricBase(noa) {
  // Identity mapping for NOA->base, with minimum footprint for visibility.
  return Math.max(1.4, noa * 0.35 + 1.6);
}

function buildingFootprint(b) {
  const base = metricBase(b.noa || 0);
  // Keep buildings square-ish by default (thesis footnote: NOA on width and length).
  return { w: base, d: base, h: metricHeight(b.nom || 0) };
}

function buildDistrictTree(buildings) {
  const root = { name: 'root', path: '', depth: 0, children: new Map(), buildings: [], parent: null };
  for (const b of buildings) {
    const pkg = b.package || 'root';
    const parts = pkg === 'root' ? [] : pkg.split('/');
    let node = root;
    let path = '';
    for (let i = 0; i < parts.length; i++) {
      const part = parts[i];
      path = path ? `${path}/${part}` : part;
      if (!node.children.has(part)) {
        node.children.set(part, { name: part, path, depth: i + 1, children: new Map(), buildings: [], parent: node });
      }
      node = node.children.get(part);
    }
    node.buildings.push(b);
  }
  return root;
}

function flattenDistricts(node, out = []) {
  out.push(node);
  for (const child of node.children.values()) flattenDistricts(child, out);
  return out;
}

function layoutItems(items, gap = 1.2) {
  // Simple rectangle packing: sort by area desc, place in rows, keep near-square.
  const sorted = items.slice().sort((a, b) => (b.w * b.d) - (a.w * a.d));
  const totalArea = sorted.reduce((s, it) => s + (it.w + gap) * (it.d + gap), 0);
  const targetWidth = Math.max(12, Math.sqrt(totalArea) * 1.25);

  let x = 0, y = 0, rowH = 0, maxX = 0;
  const placed = [];
  for (const it of sorted) {
    const iw = it.w + gap;
    const id = it.d + gap;
    if (x > 0 && x + iw > targetWidth) {
      x = 0;
      y += rowH;
      rowH = 0;
    }
    placed.push({ ...it, x: x + gap / 2, z: y + gap / 2 });
    x += iw;
    rowH = Math.max(rowH, id);
    maxX = Math.max(maxX, x);
  }
  const height = y + rowH;
  return {
    placed,
    width: Math.max(maxX, 1),
    depth: Math.max(height, 1),
  };
}

function layoutDistrict(node, padding = 2.2, gap = 1.0) {
  // Layout child districts first.
  const childLayouts = [];
  for (const child of node.children.values()) {
    childLayouts.push(layoutDistrict(child, padding, gap));
  }

  // Layout buildings in this district.
  const buildingLayouts = node.buildings.map(b => {
    const fp = buildingFootprint(b);
    return { type: 'building', b, w: fp.w, d: fp.d, h: fp.h };
  });

  const items = [];
  for (const childNode of childLayouts) items.push({ type: 'district', node: childNode, w: childNode.layout.width, d: childNode.layout.depth, h: childNode.layout.platformHeight });
  for (const bl of buildingLayouts) items.push(bl);

  const content = items.length ? layoutItems(items, gap) : { placed: [], width: 8, depth: 8 };
  const width = content.width + padding * 2;
  const depth = content.depth + padding * 2;
  const platformHeight = 0.45;

  node.layout = {
    width, depth, padding, platformHeight,
    contentWidth: content.width, contentDepth: content.depth,
    children: content.placed,
  };
  node.width = width;
  node.depth = depth;
  node.platformHeight = platformHeight;
  return node;
}

function positionDistrict(node, originX, originZ, level, outDistricts, outBuildings) {
  const l = node.layout;
  const x = originX;
  const z = originZ;
  const y = level * 0.55;
  outDistricts.push({ node, x, z, y, width: l.width, depth: l.depth, level });

  for (const item of l.children) {
    const ix = x - l.width / 2 + l.padding + item.x;
    const iz = z - l.depth / 2 + l.padding + item.z;
    if (item.type === 'district') {
      const child = item.node;
      const cx = ix + item.w / 2;
      const cz = iz + item.d / 2;
      child.layout.absX = cx;
      child.layout.absZ = cz;
      child.layout.absY = y + l.platformHeight;
      positionDistrict(child, cx, cz, level + 1, outDistricts, outBuildings);
    } else {
      outBuildings.push({
        ...item.b,
        x: ix + item.w / 2,
        z: iz + item.d / 2,
        y: y + l.platformHeight,
        w: item.w,
        d: item.d,
        h: item.h,
        districtPath: node.path || 'root',
        districtLevel: level,
      });
    }
  }
}

function clearScene() {
  for (const m of state.meshes) scene.remove(m);
  for (const m of state.districtMeshes) scene.remove(m);
  for (const s of state.labelSprites) scene.remove(s);
  if (state.edgeLines) { scene.remove(state.edgeLines); state.edgeLines.geometry.dispose(); state.edgeLines.material.dispose(); state.edgeLines = null; }
  state.meshes = [];
  state.districtMeshes = [];
  state.labelSprites = [];
  state.hovered = null;
  state.pinned = null;
  hovered2d = null;
  pinned2d = null;
}

function makeLabel(text, color = '#dbe7f3') {
  const canvas = document.createElement('canvas');
  const ctx = canvas.getContext('2d');
  const fontSize = 28;
  ctx.font = `600 ${fontSize}px IBM Plex Sans, sans-serif`;
  const pad = 20;
  const w = Math.ceil(ctx.measureText(text).width + pad * 2);
  const h = 56;
  canvas.width = w;
  canvas.height = h;
  const c2 = canvas.getContext('2d');
  c2.font = `600 ${fontSize}px IBM Plex Sans, sans-serif`;
  c2.fillStyle = 'rgba(13,17,23,0.72)';
  c2.strokeStyle = 'rgba(148,163,184,0.35)';
  c2.lineWidth = 2;
  c2.beginPath();
  c2.roundRect(2, 2, w - 4, h - 4, 10);
  c2.fill();
  c2.stroke();
  c2.fillStyle = color;
  c2.fillText(text, pad, 36);
  const tex = new THREE.CanvasTexture(canvas);
  tex.minFilter = THREE.LinearFilter;
  const mat = new THREE.SpriteMaterial({ map: tex, transparent: true, depthTest: true });
  const sprite = new THREE.Sprite(mat);
  const scale = 0.08;
  sprite.scale.set(w * scale, h * scale, 1);
  sprite.userData.isLabel = true;
  return sprite;
}

function updateStats(filtered, all) {
  const pkgs = new Set(filtered.map(b => b.package));
  const loc = filtered.reduce((s, b) => s + (b.loc || 0), 0);
  const nom = filtered.reduce((s, b) => s + (b.nom || 0), 0);
  const noa = filtered.reduce((s, b) => s + (b.noa || 0), 0);
  scopeStatsEl.innerHTML = `
    <div class="stat"><span class="value">${filtered.length}</span><span class="label">Buildings</span></div>
    <div class="stat"><span class="value">${pkgs.size}</span><span class="label">Districts</span></div>
    <div class="stat"><span class="value">${loc.toLocaleString()}</span><span class="label">LOC (sum)</span></div>
    <div class="stat"><span class="value">${nom.toLocaleString()}</span><span class="label">NOM (sum)</span></div>
    <div class="stat"><span class="value">${noa.toLocaleString()}</span><span class="label">NOA (sum)</span></div>
    <div class="stat"><span class="value">${all.length}</span><span class="label">Total buildings</span></div>
  `;
}

function renderSelection(b) {
  if (!b) {
    selectionEl.className = 'selection empty';
    selectionEl.textContent = 'Hover or click a building to inspect it.';
    return;
  }
  selectionEl.className = 'selection';
  selectionEl.innerHTML = `
    <div class="title">${escapeHtml(b.name)}</div>
    <div class="path">${escapeHtml(b.file)}</div>
    <div class="kv">
      <div class="k">Kind</div><div class="v">${escapeHtml(b.kind)}</div>
      <div class="k">FQN</div><div class="v">${escapeHtml(b.fqn || b.name)}</div>
      <div class="k">District</div><div class="v">${escapeHtml(b.package || 'root')}</div>
      <div class="k">Nesting</div><div class="v">${b.nestingLevel ?? 0}</div>
      <div class="k">Height (NOM)</div><div class="v">${b.nom ?? 0}</div>
      <div class="k">Base (NOA)</div><div class="v">${b.noa ?? 0}</div>
      <div class="k">Color (LOC)</div><div class="v">${b.loc ?? 0}</div>
    </div>
  `;
}

function escapeHtml(s) {
  return String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function buildCity() {
  clearScene();
  const allBuildings = state.data.buildings || [];
  const includePurifier = toggleVendorish.checked;
  const filtered = allBuildings.filter(b => includePurifier || !String(b.package).includes('lib/core/HTMLPurifier'));
  state.buildings = filtered;
  updateStats(filtered, allBuildings);

  const maxLoc = Math.max(1, ...filtered.map(b => b.loc || 0));
  const minLoc = Math.min(...filtered.map(b => b.loc || 0));
  const maxNesting = Math.max(0, ...filtered.map(b => b.nestingLevel || 0));

  const tree = buildDistrictTree(filtered);
  layoutDistrict(tree, 2.4, 1.0);

  const districts = [];
  const placedBuildings = [];
  positionDistrict(tree, 0, 0, 0, districts, placedBuildings);
  state.districts = districts;

  // District platforms
  for (const d of districts) {
    if (d.node.path === '') continue; // skip synthetic root platform
    const geom = new THREE.BoxGeometry(d.width, 0.45, d.depth);
    const mat = new THREE.MeshStandardMaterial({
      color: districtColor(d.level, maxNesting),
      roughness: 0.95,
      metalness: 0.02,
      transparent: true,
      opacity: 0.95,
    });
    const mesh = new THREE.Mesh(geom, mat);
    mesh.position.set(d.x, d.y + 0.225, d.z);
    mesh.userData.district = d;
    scene.add(mesh);
    state.districtMeshes.push(mesh);

    // district border
    const edges = new THREE.EdgesGeometry(geom);
    const line = new THREE.LineSegments(edges, new THREE.LineBasicMaterial({ color: 0x93a4b8, transparent: true, opacity: 0.22 }));
    line.position.copy(mesh.position);
    scene.add(line);
    state.districtMeshes.push(line);

    if (toggleLabels.checked && d.width > 10) {
      const label = makeLabel(d.node.path);
      label.position.set(d.x - d.width / 2 + 1.5, d.y + 1.8, d.z - d.depth / 2 + 1.5);
      scene.add(label);
      state.labelSprites.push(label);
    }
  }

  // Buildings
  state.placedBuildings = placedBuildings;
  if (mode === 'webgl') {
    for (const b of placedBuildings) {
      const geom = new THREE.BoxGeometry(b.w, b.h, b.d);
      const color = locColor(b.loc || 0, minLoc, maxLoc);
      const mat = new THREE.MeshStandardMaterial({ color, roughness: 0.72, metalness: 0.08 });
      const mesh = new THREE.Mesh(geom, mat);
      mesh.position.set(b.x, b.y + b.h / 2, b.z);
      mesh.userData.building = b;
      mesh.userData.baseColor = color.clone();
      scene.add(mesh);
      state.meshes.push(mesh);

      const edgeGeom = new THREE.EdgesGeometry(geom);
      const edgeMat = new THREE.LineBasicMaterial({ color: kindColor(b.kind), transparent: true, opacity: 0.35 });
      const edge = new THREE.LineSegments(edgeGeom, edgeMat);
      edge.position.copy(mesh.position);
      edge.userData.isEdge = true;
      scene.add(edge);
      state.districtMeshes.push(edge);
    }
  }

  // Optional dependency edges are intentionally off; placeholder to make the
  // methodological limitation explicit in UI. No dependency graph extracted.
  if (toggleEdges.checked) {
    document.getElementById('hud-subtitle').textContent = 'Dependency edges unavailable: CodeCity thesis notes relations as non-metaphor-compliant; no dependency extraction implemented.';
  } else {
    document.getElementById('hud-subtitle').textContent = 'Coarse-grained city view (identity mapping)';
  }

  frameCamera();
}

function frameCamera() {
  if (mode === '2d') {
    frameCamera2D();
    return;
  }
  const boxes = state.meshes;
  if (!boxes.length) return;
  const box = new THREE.Box3();
  for (const m of boxes) box.expandByObject(m);
  const size = new THREE.Vector3();
  const center = new THREE.Vector3();
  box.getSize(size);
  box.getCenter(center);
  const maxDim = Math.max(size.x, size.y, size.z);
  const dist = maxDim * 1.35 + 30;
  controls.target.copy(center);
  camera.position.set(center.x + dist, Math.max(40, dist * 0.75), center.z + dist);
  controls.update();
}

function frameCamera2D() {
  const items = state.placedBuildings || [];
  if (!items.length || !canvas2d) return;
  let minX = Infinity, minZ = Infinity, maxX = -Infinity, maxZ = -Infinity;
  for (const b of items) {
    minX = Math.min(minX, b.x - b.w / 2); maxX = Math.max(maxX, b.x + b.w / 2);
    minZ = Math.min(minZ, b.z - b.d / 2); maxZ = Math.max(maxZ, b.z + b.d / 2);
  }
  const w = maxX - minX || 1;
  const h = maxZ - minZ || 1;
  const pad = 40;
  const cw = canvas2d.clientWidth || 800;
  const ch = canvas2d.clientHeight || 600;
  cam2d.zoom = Math.min((cw - pad * 2) / w, (ch - pad * 2) / h);
  cam2d.x = (minX + maxX) / 2;
  cam2d.y = (minZ + maxZ) / 2;
}

function setHovered(mesh) {
  if (state.hovered && state.hovered !== state.pinned) {
    state.hovered.material.emissive.setHex(0x000000);
  }
  state.hovered = mesh;
  if (mesh && mesh !== state.pinned) {
    mesh.material.emissive.setHex(0x223344);
  }
}

function setPinned(mesh) {
  if (state.pinned) state.pinned.material.emissive.setHex(0x000000);
  state.pinned = mesh;
  if (mesh) mesh.material.emissive.setHex(0x335577);
  renderSelection(mesh ? mesh.userData.building : null);
}

function worldToScreen2D(wx, wz) {
  const cw = canvas2d.clientWidth;
  const ch = canvas2d.clientHeight;
  return {
    x: (wx - cam2d.x) * cam2d.zoom + cw / 2,
    y: (wz - cam2d.y) * cam2d.zoom + ch / 2,
  };
}
function screenToWorld2D(sx, sy) {
  const cw = canvas2d.clientWidth;
  const ch = canvas2d.clientHeight;
  return {
    x: (sx - cw / 2) / cam2d.zoom + cam2d.x,
    y: (sy - ch / 2) / cam2d.zoom + cam2d.y,
  };
}
function pick2D(e) {
  const rect = canvas2d.getBoundingClientRect();
  const sx = e.clientX - rect.left;
  const sy = e.clientY - rect.top;
  const w = screenToWorld2D(sx, sy);
  const items = state.placedBuildings || [];
  for (let i = items.length - 1; i >= 0; i--) {
    const b = items[i];
    if (w.x >= b.x - b.w / 2 && w.x <= b.x + b.w / 2 && w.y >= b.z - b.d / 2 && w.y <= b.z + b.d / 2) return b;
  }
  return null;
}

function onPointerMove(e) {
  if (mode === '2d') {
    const rect = canvas2d.getBoundingClientRect();
    if (cam2d.dragging) {
      const dx = e.clientX - cam2d.lastX;
      const dy = e.clientY - cam2d.lastY;
      cam2d.x -= dx / cam2d.zoom;
      cam2d.y -= dy / cam2d.zoom;
      cam2d.lastX = e.clientX;
      cam2d.lastY = e.clientY;
      return;
    }
    const hit = pick2D(e);
    hovered2d = hit;
    if (hit) {
      tooltip.hidden = false;
      tooltip.style.left = `${e.clientX - rect.left + 12}px`;
      tooltip.style.top = `${e.clientY - rect.top + 12}px`;
      tooltip.innerHTML = `<div class="tt-title">${escapeHtml(hit.name)}</div><div class="tt-sub">${escapeHtml(hit.package)} · NOM ${hit.nom} · NOA ${hit.noa} · LOC ${hit.loc}</div>`;
    } else {
      tooltip.hidden = true;
    }
    return;
  }
  const rect = renderer.domElement.getBoundingClientRect();
  mouse.x = ((e.clientX - rect.left) / rect.width) * 2 - 1;
  mouse.y = -((e.clientY - rect.top) / rect.height) * 2 + 1;
  raycaster.setFromCamera(mouse, camera);
  const hits = raycaster.intersectObjects(state.meshes, false);
  const hit = hits.length ? hits[0].object : null;
  setHovered(hit);
  if (hit) {
    const b = hit.userData.building;
    tooltip.hidden = false;
    tooltip.style.left = `${e.clientX - rect.left + 12}px`;
    tooltip.style.top = `${e.clientY - rect.top + 12}px`;
    tooltip.innerHTML = `<div class="tt-title">${escapeHtml(b.name)}</div><div class="tt-sub">${escapeHtml(b.package)} · NOM ${b.nom} · NOA ${b.noa} · LOC ${b.loc}</div>`;
  } else {
    tooltip.hidden = true;
  }
}

function onClick() {
  if (mode === '2d') {
    if (hovered2d) {
      pinned2d = pinned2d && pinned2d.id === hovered2d.id ? null : hovered2d;
      renderSelection(pinned2d);
    } else {
      pinned2d = null;
      renderSelection(null);
    }
    return;
  }
  if (state.hovered) {
    setPinned(state.hovered === state.pinned ? null : state.hovered);
  } else {
    setPinned(null);
  }
}

function onResize() {
  const w = wrap.clientWidth;
  const h = wrap.clientHeight;
  if (mode === '2d') {
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    canvas2d.width = Math.floor(w * dpr);
    canvas2d.height = Math.floor(h * dpr);
    canvas2d.style.width = w + 'px';
    canvas2d.style.height = h + 'px';
    ctx2d.setTransform(dpr, 0, 0, dpr, 0, 0);
    return;
  }
  camera.aspect = w / Math.max(1, h);
  camera.updateProjectionMatrix();
  renderer.setSize(w, h);
}

async function init() {
  try {
    loading.textContent = 'Loading city data...';
    const res = await fetch(DATA_URL, { cache: 'no-store' });
    if (!res.ok) throw new Error(`Failed to load ${DATA_URL}: ${res.status}`);
    loading.textContent = 'Parsing city data...';
    state.data = await res.json();
    loading.textContent = 'Building city...';
    // Yield to browser so loading text can render before heavy layout.
    await new Promise(resolve => requestAnimationFrame(resolve));
    buildCity();
    loading.style.display = 'none';
  } catch (err) {
    loading.textContent = `Error: ${err.message}. Serve this folder over HTTP (not file://) and ensure codecity-data.json exists.`;
    console.error(err);
  }
}

const activeCanvas = mode === '2d' ? canvas2d : renderer.domElement;
activeCanvas.addEventListener('pointermove', onPointerMove);
activeCanvas.addEventListener('mouseleave', () => { tooltip.hidden = true; if (mode === 'webgl') setHovered(null); hovered2d = null; });
activeCanvas.addEventListener('click', onClick);
activeCanvas.addEventListener('dblclick', () => frameCamera());
if (mode === '2d') {
  activeCanvas.addEventListener('mousedown', (e) => { cam2d.dragging = true; cam2d.dragButton = e.button; cam2d.lastX = e.clientX; cam2d.lastY = e.clientY; });
  window.addEventListener('mouseup', () => { cam2d.dragging = false; });
  activeCanvas.addEventListener('wheel', (e) => {
    e.preventDefault();
    const rect = canvas2d.getBoundingClientRect();
    const before = screenToWorld2D(e.clientX - rect.left, e.clientY - rect.top);
    const factor = e.deltaY < 0 ? 1.1 : 0.9;
    cam2d.zoom = clamp(cam2d.zoom * factor, 0.2, 12);
    const after = screenToWorld2D(e.clientX - rect.left, e.clientY - rect.top);
    cam2d.x += before.x - after.x;
    cam2d.y += before.y - after.y;
  }, { passive: false });
}
window.addEventListener('resize', onResize);

toggleVendorish.addEventListener('change', buildCity);
toggleLabels.addEventListener('change', buildCity);
toggleEdges.addEventListener('change', buildCity);

onResize();
init();

function draw2D() {
  if (!ctx2d) return;
  const w = canvas2d.clientWidth;
  const h = canvas2d.clientHeight;
  ctx2d.clearRect(0, 0, w, h);
  ctx2d.fillStyle = '#0d1117';
  ctx2d.fillRect(0, 0, w, h);

  const districts = state.districts || [];
  for (const d of districts) {
    if (d.node.path === '') continue;
    const p = worldToScreen2D(d.x - d.width / 2, d.z - d.depth / 2);
    const pw = d.width * cam2d.zoom;
    const ph = d.depth * cam2d.zoom;
    ctx2d.fillStyle = `rgba(70,80,100,${0.18 + Math.min(d.level, 5) * 0.03})`;
    ctx2d.strokeStyle = 'rgba(147,164,184,0.28)';
    ctx2d.lineWidth = 1;
    ctx2d.fillRect(p.x, p.y, pw, ph);
    ctx2d.strokeRect(p.x, p.y, pw, ph);
    if (toggleLabels.checked && pw > 80) {
      ctx2d.fillStyle = 'rgba(219,231,243,0.8)';
      ctx2d.font = '11px IBM Plex Sans, sans-serif';
      ctx2d.fillText(d.node.path, p.x + 4, p.y + 14, pw - 8);
    }
  }

  const items = state.placedBuildings || [];
  const minLoc = Math.min(...items.map(b => b.loc || 0), 0);
  const maxLoc = Math.max(...items.map(b => b.loc || 0), 1);
  for (const b of items) {
    const p = worldToScreen2D(b.x - b.w / 2, b.z - b.d / 2);
    const bw = b.w * cam2d.zoom;
    const bh = b.d * cam2d.zoom;
    const t = normalize(b.loc || 0, minLoc, maxLoc);
    const low = [85,85,85], mid = [61,95,143], high = [31,111,235];
    const c = t < 0.5
      ? [lerp(low[0],mid[0],t*2), lerp(low[1],mid[1],t*2), lerp(low[2],mid[2],t*2)]
      : [lerp(mid[0],high[0],(t-0.5)*2), lerp(mid[1],high[1],(t-0.5)*2), lerp(mid[2],high[2],(t-0.5)*2)];
    const isPinned = pinned2d && pinned2d.id === b.id;
    const isHover = hovered2d && hovered2d.id === b.id;
    ctx2d.fillStyle = `rgb(${c.map(v=>Math.round(v)).join(',')})`;
    ctx2d.fillRect(p.x, p.y, bw, bh);
    ctx2d.strokeStyle = isPinned ? '#fbbf24' : (isHover ? '#ffffff' : `rgba(${kindColor(b.kind)===0xa78bfa?'167,139,250':kindColor(b.kind)===0xfbbf24?'251,191,36':kindColor(b.kind)===0x34d399?'52,211,153':'96,165,250'},0.7)`);
    ctx2d.lineWidth = isPinned || isHover ? 2 : 1;
    ctx2d.strokeRect(p.x, p.y, bw, bh);
  }
}

function animate() {
  requestAnimationFrame(animate);
  if (mode === '2d') {
    draw2D();
    return;
  }
  controls.update();
  renderer.render(scene, camera);
}
animate();

function initAudio() {
  const audio = document.getElementById('bg-audio');
  const toggle = document.getElementById('audio-toggle');
  const volume = document.getElementById('audio-volume');
  const status = document.getElementById('audio-status');
  if (!audio || !toggle) return;

  const defaultSrc = audio.getAttribute('src') || './assets/audio/happyrock.mp3';
  const params = new URLSearchParams(window.location.search);
  const testSrc = params.get('audio');
  if (testSrc && /^[a-zA-Z0-9_./-]+$/.test(testSrc) && !testSrc.includes('..')) {
    audio.setAttribute('src', testSrc);
  } else {
    audio.setAttribute('src', defaultSrc);
  }

  const savedVolume = Number(localStorage.getItem('codecity.audio.volume'));
  const initialVolume = Number.isFinite(savedVolume) ? clamp(savedVolume, 0, 1) : Number(volume?.value ?? 0.35);
  audio.volume = initialVolume;
  if (volume) volume.value = String(initialVolume);

  function setStatus(text) { if (status) status.textContent = text; }
  function syncUi() {
    const playing = !audio.paused && !audio.ended;
    toggle.textContent = playing ? 'Pause ambient' : 'Play ambient';
    toggle.setAttribute('aria-pressed', playing ? 'true' : 'false');
    setStatus(playing ? 'Playing' : (audio.error ? 'Audio unavailable' : 'Paused'));
  }

  toggle.addEventListener('click', async () => {
    if (audio.paused) {
      try {
        await audio.play();
      } catch (err) {
        setStatus('Playback blocked or unavailable');
        console.warn('CodeCity audio playback failed', err);
      }
    } else {
      audio.pause();
    }
    syncUi();
  });

  volume?.addEventListener('input', () => {
    const v = clamp(Number(volume.value), 0, 1);
    audio.volume = v;
    localStorage.setItem('codecity.audio.volume', String(v));
  });

  audio.addEventListener('play', syncUi);
  audio.addEventListener('pause', syncUi);
  audio.addEventListener('ended', syncUi);
  audio.addEventListener('error', () => {
    setStatus('Audio unavailable');
    syncUi();
  });
  syncUi();
}

initAudio();
