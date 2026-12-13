# Scriptlog CodeCity Visualization Guide

CodeCity is a city-metaphor visualization of the Scriptlog codebase. It applies the CodeCity methodology by Wettel, Lanza, and Robbes to represent software structure as a 3D city. This guide explains what the visualization shows, how to view it, how to regenerate its data, and what the mapping means.

The original CodeCity work is available at https://wettel.github.io/codecity.html.

## 1. What CodeCity shows

The visualization turns the Scriptlog codebase into a city:

- Districts represent packages or directories.
- Buildings represent classes, interfaces, traits, or PHP files.
- Building height represents the number of methods or functions (NOM).
- Building base size represents the number of attributes or properties (NOA).
- Building color represents lines of code (LOC), from dark gray (low) to intense blue (high).
- District shade represents nesting depth, from dark root districts to lighter deeper districts.

The goal is to give a quick structural overview of the codebase. Large or dense areas are easy to spot at a glance, which can help with navigation, refactoring planning, and understanding code distribution.

## 2. City metaphor mapping

The table below describes how software elements map to city elements.

| City element | Software element | Metric | Visual encoding |
|---|---|---|---|
| City | Scriptlog project | - | The full codebase snapshot |
| District | Package or directory | Nesting level | Contained area; root dark, deeper light |
| Building | Class, interface, trait, or PHP file/module | - | Box shape |
| Height | NOM (number of methods/functions) | Identity mapping | Vertical size; formula `max(0.6, NOM * 0.55 + 0.6)`; floor applied so empty buildings stay visible |
| Base width and length | NOA (number of attributes/properties) | Identity mapping | Horizontal footprint; formula `max(1.4, NOA * 0.35 + 1.6)`; square base by default |
| Color | LOC (lines of code) | Identity mapping | Gradient from dark gray (low) through muted blue to intense blue (high) |

The mapping uses identity metric mapping, meaning the raw metric value drives the visual size directly, with small minimum floors so zero-value buildings remain visible.

## 3. Scope

The city includes the following parts of the Scriptlog project:

- `lib/` (excluding `lib/vendor/` and `lib/core/HTMLPurifier/`)
- `admin/`
- `api/`
- `install/`
- `public/themes/`
- Root PHP entry points

Excluded items:

- `lib/vendor/` - Composer dependencies, configured in `composer.json` under `config.vendor-dir`
- `lib/core/HTMLPurifier/` - embedded third-party library; excluded to keep the city manageable and fast
- `phproject.php` - standalone utility script, not part of Scriptlog
- `node_modules/`, `.git/`, `tmp/`, `tests/`, `e2e/`, `build/`, `benchmark/`, `docs/`, `codecity/`, `var/`

You can include the HTMLPurifier subtree by removing its exclusion fragment from `codecity/generate-codecity-data.php` and regenerating the data file.

## 4. Files in the codecity directory

| File | Purpose |
|---|---|
| `index.html` | Visualization UI, local importmap, error fallback |
| `codecity.css` | Styling for the UI |
| `codecity.js` | City renderer and interaction; WebGL via Three.js when available, 2D canvas fallback otherwise |
| `codecity-data.json` | Generated building and district dataset |
| `generate-codecity-data.php` | Data extraction script |
| `vendor/three/` | Local vendored Three.js modules, no CDN required |
| `assets/audio/happyrock.mp3` | Optional ambient audio, user-initiated only |

## 5. View the visualization locally

From the project root, run the built-in PHP server:

```bash
php -S 127.0.0.1:8123
```

Then open:

```
http://127.0.0.1:8123/codecity/
```

For production deployment, serve the `codecity/` folder as static files and allow `codecity-data.json` to be fetched by the browser.

## 6. Regenerate the data file

The dataset is generated from the current codebase. Regenerate it after code changes so the city stays accurate:

```bash
php codecity/generate-codecity-data.php
```

The script writes `codecity/codecity-data.json` and prints the file and building counts. It scans PHP files in the included directories, extracts namespaces, classes, interfaces, traits, functions, and properties using PHP's tokenizer, and computes NOM, NOA, and LOC for each building.

## 7. Interaction

### 3D view (WebGL)

When WebGL is available, the city renders in 3D using Three.js:

- Drag to orbit the camera
- Right-drag to pan
- Wheel to zoom
- Click to pin a building selection
- Double-click to reset the camera

### 2D fallback

When WebGL is unavailable, the city renders in 2D on a canvas:

- Drag to pan
- Wheel to zoom
- Click to pin a building selection
- Double-click to reset the view

The renderer auto-detects WebGL and switches automatically. The HUD shows which mode is active.

### Sidebar controls

- Mapping panel shows the district, building, height, base, color, and district shade definitions
- Scope stats show building and district counts plus summed LOC, NOM, and NOA
- Toggle to include embedded HTMLPurifier subtree if present in the dataset
- Toggle to show or hide district labels
- Toggle for dependency edges; edges are off by default because dependency visualization is not part of the CodeCity metaphor per the source theses and no dependency extraction is implemented
- Audio panel for optional ambient play, pause, and volume; audio never autoplays

### Selection panel

Clicking or hovering a building shows its name, path, kind, FQN, district, nesting level, NOM, NOA, and LOC values.

## 8. Data file structure

`codecity-data.json` contains a `meta` object and a `buildings` array.

The `meta` object includes:

- `project` - project name from `composer.json`
- `generatedAt` - generation timestamp
- `source` - methodology source description
- `mappings` - the city metaphor mapping definitions
- `scope` - included directory roots
- `excludedPathFragments` - excluded path fragments
- `sources` - composer and phpmetrics configuration references
- `autoloadPsr4` - PSR-4 autoload map from `composer.json`
- `fileCount` - number of PHP files scanned
- `buildingCount` - number of buildings generated

Each building object includes:

- `id` - unique building identifier
- `name` - class name or file basename
- `fqn` - fully qualified class name or file path
- `kind` - `class`, `interface`, `trait`, or `file`
- `file` - relative file path
- `namespace` - PHP namespace, empty for procedural files
- `nom` - number of methods or functions
- `noa` - number of attributes or properties
- `loc` - lines of code
- `package` - package or directory path
- `nestingLevel` - directory nesting depth

## 9. Limitations and adaptations

The following points describe how this implementation differs from or simplifies the original CodeCity methodology:

- Coarse-grained mapping only. Methods are not rendered as bricks or floors inside buildings. Fine-grained progressive bricks described in the thesis are not implemented.
- PHP adaptation. Scriptlog contains procedural PHP files and theme templates in addition to namespaced classes. Procedural files are represented as `file` or module buildings so the city reflects the complete codebase.
- LOC for class buildings uses file-level LOC for classes declared in that file, while NOM and NOA are class-level where detected. This keeps extraction simple and deterministic.
- Dependencies are not visualized. The source theses note that bundled edges are useful but not metaphor-compliant with the city metaphor. No dependency graph is extracted and no roads, bridges, or tunnels are rendered.
- Layout uses hierarchical district containment with simple rectangle packing and row packing. Items do not overlap; spacing and margins are included. This is an implementation simplification of the rectangle packing layout described in the thesis.

## 10. Related documentation

- Developer guide: `docs/dev-docs/DEVELOPER_GUIDE.md`
- CodeCity README: `codecity/README.md`

## 11. Regenerating after changes

Whenever you modify PHP files in the included scope, regenerate the dataset:

```bash
php codecity/generate-codecity-data.php
```

Then refresh the browser page at `http://127.0.0.1:8123/codecity/` to see the updated city. The counts and metrics in `codecity-data.json` reflect the new codebase snapshot.
