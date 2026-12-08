# Scriptlog CodeCity

A city-metaphor visualization of the current Scriptlog codebase, implemented from the CodeCity methodology by Wettel, Lanza, and Robbes.

## Sources reviewed

Primary methodology sources in this directory:

- `Wettel10a-usi-tr.txt` - *Software Systems as Cities: A Controlled Experiment* (2010). Confirms core mapping and experiment configuration: classes as buildings, packages as districts, NOM->height, NOA->base size, LOC->color (gray low to intense blue high), nesting level->district saturation.
- `Wettel10b-PhDThesis.txt` - *Software Systems as Cities* (PhD thesis, 2010). Detailed mapping, identity/box-plot/threshold mapping strategies, rectangle packing layout, progressive bricks/fine-grained representation, evolution/disharmony maps, interaction rationale, limitations.
- `Wettel11a-icse.txt` - ICSE 2011 controlled experiment paper. Concise mapping summary and empirical validation.
- `ToolBuildingOnTheShouldersOfOthers.txt` - IEEE Software column mentioning CodeCity as a 3D Smalltalk visualization.

## Mapping (implemented)

| City entity / property | Scriptlog/software entity | Metric | Notes |
|---|---|---|---|
| City | Scriptlog project | - | Current codebase snapshot |
| District | Package / directory | Nesting level -> district shade | Root districts darker, deeper districts lighter |
| Building | Class, interface, trait, or PHP file/module | - | Coarse-grained CodeCity mapping |
| Height | - | NOM (number of methods/functions) | Identity mapping, `max(0.6, NOM*0.55+0.6)` for visibility |
| Base width/length | - | NOA (number of attributes/properties) | Identity mapping, square base; thesis footnote: distinguishability favors same horizontal metric |
| Color | - | LOC (lines of code) | Dark gray (low) -> muted blue -> intense blue (high) |

## Scope

Included:

- `lib/` (excluding `lib/vendor/` and `lib/core/HTMLPurifier/`)
- `admin/`
- `api/`
- `install/`
- `public/themes/`
- Root PHP entry points

Excluded (aligned with project config):

- `lib/vendor/` (from `composer.json` `config.vendor-dir`)
- `lib/core/HTMLPurifier/` (embedded third-party, aligned with `bin/phpmetrics`)
- `phproject.php` (standalone utility script, not part of Scriptlog)
- `node_modules/`, `.git/`, `tmp/`, `tests/`, `e2e/`, `build/`, `benchmark/`, `docs/`, `codecity/`, `var/`

`lib/core/HTMLPurifier/` is excluded by default because it is an embedded third-party library and made the city large/slow. You can include it by removing that fragment from `codecity/generate-codecity-data.php` and regenerating.

## Faithfulness and adaptations

- **Coarse-grained mapping**: follows Wettel's class-as-building/package-as-district model. Methods are not rendered as bricks/floors (fine-grained/progressive bricks are described in the thesis but not implemented here).
- **PHP adaptation**: Scriptlog contains procedural PHP files and theme templates in addition to namespaced classes. Procedural files are represented as `file/module` buildings so the city reflects the real codebase completely.
- **Identity mapping**: used for NOM/NOA/height/base, consistent with the thesis default after evaluating mapping strategies.
- **Layout**: hierarchical district containment with simple rectangle packing/squarified row packing. This is an implementation simplification; Wettel's thesis describes a rectangle packing layout for code cities. No overlap between placed items; spacing/margins are included.
- **Dependencies**: not visualized. Wettel thesis notes bundled edges are useful but not metaphor-compliant with the city metaphor; roads/bridges/tunnels were not adopted as CodeCity mappings. The UI exposes an explicit disabled note.
- **LOC for class buildings**: file LOC is used as the building LOC metric for classes declared in that file; NOM/NOA are class-level where detected. This keeps extraction simple and deterministic.

## Files

- `index.html` - visualization UI, local importmap, error fallback
- `codecity.css` - styling
- `codecity.js` - city renderer/interaction; WebGL (Three.js) when available, automatic 2D canvas fallback when WebGL is unavailable
- `generate-codecity-data.php` - data extraction script (aligned with `composer.json`, `bin/phpmetrics`, `phpmetrics.json`)
- `codecity-data.json` - generated building/district dataset
- `vendor/three/` - local vendored Three.js modules (no CDN required)
- `assets/audio/happyrock.mp3` - optional ambient audio (user-initiated play/pause)

## Regenerate data

```bash
php codecity/generate-codecity-data.php
```

## Documentation

- User/developer guide: `docs/user-docs/codecity-visualization-guide.md`

## View locally

From the project root:

```bash
php -S 127.0.0.1:8123
# open http://127.0.0.1:8123/codecity/
```

For production deployment (e.g. CloudPanel/Nginx), serve the `codecity/` folder as static files and allow `/codecity/codecity-data.json` to be fetched.

## Interaction

- **3D (WebGL):** drag orbit, right-drag pan, wheel zoom, click pin selection, double-click reset camera.
- **2D fallback (no WebGL):** drag pan, wheel zoom, click pin selection, double-click reset view.
- **Sidebar:** toggle labels/edges note, optional ambient audio play/pause + volume.
- **Rendering:** auto-detects WebGL; falls back to 2D canvas for browsers/environments where WebGL is unavailable.

## Current snapshot

Generated from the current workspace snapshot (HTMLPurifier and `phproject.php` excluded by default):

- 755 PHP files in scope
- 755 buildings
- 50 districts

Regenerate after code changes with `php codecity/generate-codecity-data.php`; totals and building metrics are stored in `codecity-data.json` meta/buildings.
