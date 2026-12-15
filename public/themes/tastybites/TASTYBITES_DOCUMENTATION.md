# TastyBites Theme — User & Developer Guide

**Version:** 1.1.1 | **Last Updated:** December 14, 2026

> **TastyBites** is a food blogging theme for Scriptlog PHP Blog Engine. It features a warm red-and-mint color palette, Google Fonts (Playfair Display + Poppins), full i18n support (7 languages), password-protected posts, progressive-enhancement search, GDPR cookie consent, and a comprehensive download system. Listing, sidebar, navigation, and download helpers now use the same typed ViewModel/controller pipelines as the blog theme while preserving the TastyBites visual design.

---

## Table of Contents

1. [Theme Evaluation](#1-theme-evaluation)
2. [Quick Start for Users](#2-quick-start-for-users)
3. [Theme Architecture](#3-theme-architecture)
4. [Template Reference](#4-template-reference)
5. [Asset Management](#5-asset-management)
6. [Internationalization (i18n)](#6-internationalization-i18n)
7. [Known Issues & Roadmap](#7-known-issues--roadmap)
8. [Developer Enhancement Guide](#8-developer-enhancement-guide)
9. [Fix Log](TASTYBITES_FIX_LOG.md)

---

## 1. Theme Evaluation

### 1.1 General Assessment

| Dimension               | Rating              | Notes                                                                                                                             |
| ----------------------- | ------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| **Template Coverage**   | ✅ Complete (24/24) | All required templates present                                                                                                    |
| **Security**            | ✅ Strong           | SCRIPTLOG guards, single escaping boundary, CSRF, htmLawed, CSP nonce/SRI on assets                                               |
| **Accessibility**       | ✅ Premium          | ARIA labels, `sr-only`, semantic HTML5, `aria-live` regions                                                                       |
| **i18n**                | ✅ Full             | 7 languages × 140 keys, `t()` interpolation, English fallback, browser detection                                                  |
| **Responsiveness**      | ✅ Full             | Bootstrap 4 grid, mobile breakpoints                                                                                              |
| **Performance**         | ✅ Good             | Minified assets, lazy loading, batched ViewModel preparation, CSP-compliant stylesheet links                                      |
| **Asset Minification**  | ✅ Complete         | `.min.css`/`.min.js` for all assets                                                                                               |
| **Password Protection** | ✅ Complete         | AES-256-CBC + bcrypt, rate limiting, AJAX unlock                                                                                  |
| **Download System**     | ✅ Complete         | Controller-backed UUID links, expiration, copy-to-clipboard                                                                       |
| **Search**              | ✅ Complete         | Real GET form + AJAX enhancement, controller-provided pagination, rate-limit/error/empty states                                   |
| **Cookie Consent**      | ✅ Complete         | GDPR-compliant, Accept/Reject/Learn More                                                                                          |
| **Navigation**          | ✅ Fixed            | Shared `theme_navigation()` rows converted to `MenuViewModel` nodes; no theme-local SQL                                           |
| **Placeholders**        | ✅ Fixed            | All placeholder _images_ use inline SVGs (brand wordmark / 🍽 emoji); the optional hero fallback and Google Fonts remain external |
| **Listing Consistency** | ✅ Fixed (Nov 2026) | `category.php`, `archive.php`, `blog.php`, `tag.php`, `home.php` render through shared card/meta/paginator partials               |
| **ViewModel Pipeline**  | ✅ Complete         | `prepare_post_card()`, `prepare_sidebar()`, and menu tree builders use shared typed view models                                   |
| **Author Priority**     | ✅ Fixed            | All files prefer `user_fullname` over `user_login`                                                                                |
| **i18n Gaps**           | ✅ Fixed            | All seven locale files share the same 140-key set                                                                                 |
| **PHPDoc**              | ✅ Complete         | Every named theme function declares complete `@param`/`@return` docs                                                              |
| **Layout**              | ✅ Fixed            | `blog.php` nested containers flattened                                                                                            |

### 1.2 File Inventory

| File                            | Status      | Notes                                                                                                                       |
| ------------------------------- | ----------- | --------------------------------------------------------------------------------------------------------------------------- |
| `theme.ini`                     | ✅ Complete | Metadata set, including `theme_version = "1.1.1"`                                                                           |
| `CHANGELOG.md`                  | ✅ Complete | Release history in Keep a Changelog format with compare links                                                               |
| `screenshot.png`                | ✅ Complete | Theme browser preview image                                                                                                 |
| `LICENSE`                       | ✅ Complete | GNU GPL-2.0 license preserved and committed                                                                                 |
| `TASTYBITES_FIX_LOG.md`         | ✅ Complete | Historical fixes, changes, commit hashes, and verification notes                                                            |
| `functions.php`                 | ✅ Complete | Thin aggregator: shared escaping, ViewModel layer, five helper modules                                                      |
| `functions-i18n.php`            | ✅ Complete | `t()`, locale detection, language switcher helpers, complete PHPDoc                                                         |
| `functions-nav.php`             | ✅ Complete | `MenuViewModel` tree builders; uses shared `theme_navigation()` with no local SQL                                           |
| `functions-post.php`            | ✅ Complete | URL helpers, `prepare_post_card()`, `prepare_sidebar()`, DAO-backed topic helpers, escaping utilities                       |
| `functions-media.php`           | ✅ Complete | Registry-first download data, thumbnail helper, blog-aligned slideshow/gallery helpers                                      |
| `functions-comments.php`        | ✅ Complete | `render_comments_section()`, comment helpers                                                                                |
| `partials/card.php`             | ✅ Complete | Shared listing/home card rendered from a prepared `PostViewModel`                                                           |
| `partials/meta.php`             | ✅ Complete | Shared author/date/comment footer for listing cards                                                                         |
| `partials/paginator.php`        | ✅ Complete | Shared labelled `<nav>` wrapper around `Paginator::page_links()` output                                                     |
| `partials/comments.php`         | ✅ Complete | Shared comments section partial (included by `functions-comments.php`)                                                      |
| `header.php`                    | ✅ Complete | Navigation, CSP nonce, SRI/CSP-compliant CSS links, language switcher                                                       |
| `footer.php`                    | ✅ Complete | SRI-protected scripts, cookie consent, footer nav                                                                           |
| `home.php`                      | ✅ Complete | Hero, search form, latest posts rendered through the shared `home` card variant                                             |
| `single.php`                    | ✅ Premium  | Inline not-found markup, protected posts, a11y, plain-text image alt                                                        |
| `page.php`                      | ✅ Fixed    | Inline not-found markup, inline SVG placeholder, author priority                                                            |
| `sidebar.php`                   | ✅ Complete | Renders a prepared `SidebarViewModel`; search, latest, categories, archives, tags                                           |
| `category.php`                  | ✅ Premium  | Header and shared card/meta/paginator partials                                                                              |
| `archive.php`                   | ✅ Premium  | Header and shared card/meta/paginator partials                                                                              |
| `archives.php`                  | ✅ Premium  | Year-grouped, permalink-aware, i18n                                                                                         |
| `tag.php`                       | ✅ Fixed    | Archive header (tag slug h1) and shared card/meta/paginator partials                                                        |
| `blog.php`                      | ✅ Fixed    | Archive header (`blog.title`) and shared card/meta/paginator partials                                                       |
| `search.php`                    | ✅ Complete | Real GET form, server-rendered results/pagination, AJAX enhancement                                                         |
| `404.php`                       | ✅ Complete | i18n, back-to-home                                                                                                          |
| `privacy.php`                   | ✅ Complete | Database-driven, theme-tokens, a11y                                                                                         |
| `download.php`                  | ✅ Complete | Controller-backed file info, copy link, expiration                                                                          |
| `download_file.php`             | ✅ Complete | Secure download delivery                                                                                                    |
| `cookie-consent.php`            | ✅ Complete | GDPR-compliant                                                                                                              |
| `render-comments.php`           | ⚠️ Legacy   | Dead code — defines a guarded duplicate of `render_comments_section()` but is never included; `functions-comments.php` wins |
| `index.php`                     | ✅ Complete | Empty guard file                                                                                                            |
| `lang/en.json`                  | ✅ Complete | 140 keys (preferred English source)                                                                                         |
| `lang/{ar,zh,fr,ru,es,id}.json` | ✅ Complete | Full 140-key parity with `en.json`; non-empty translations preserved                                                        |

### 1.3 Design Tokens

Defined in `assets/css/style.css:root`:

| Token               | Value                          | Usage                                |
| ------------------- | ------------------------------ | ------------------------------------ |
| `--primary-color`   | `#e63946`                      | Red accent, buttons, links, headings |
| `--secondary-color` | `#f1faee`                      | Mint background                      |
| `--accent-color`    | `#a8dadc`                      | Pale blue, subtle highlights         |
| `--dark-color`      | `#1d3557`                      | Deep navy text                       |
| `--shadow-sm`       | `0 2px 10px rgba(0,0,0,0.1)`   | Cards                                |
| `--shadow-md`       | `0 5px 15px rgba(0,0,0,0.1)`   | Hover states                         |
| `--shadow-lg`       | `0 10px 25px rgba(0,0,0,0.15)` | Elevated                             |

---

## 2. Quick Start for Users

### 2.1 Installation

1. **Admin Panel** → **Appearance** → **Themes**
2. Click **Activate** on the "TastyBites" theme card
3. Visit the homepage to verify rendering

### 2.2 Setting Up Navigation Menus

1. **Admin Panel** → **Appearance** → **Menus**
2. Create menu items with `menu_visibility`:
   - `public` — appears in the top navigation bar
   - `footer` — appears in the footer Quick Links column
3. Order by drag-and-drop (lower `menu_sort` = higher position)

### 2.3 Adding Footer Social Links

Edit `footer.php` lines 53-57 to replace `#` with your social URLs:

```php
<a href="https://facebook.com/yourpage" aria-label="Facebook"><i class="fa fa-facebook"></i></a>
```

### 2.4 Customizing the Color Palette

Edit CSS custom properties in `assets/css/style.css` lines 6-18. After modifying, regenerate minified files:

```bash
php tmp/minify.php
```

### 2.5 Changing the Hero Fallback Image

In `home.php` line 21, replace the Unsplash URL with your preferred fallback:

```php
'https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=1920&q=80'
```

### 2.6 Managing Translations

Edit JSON files in `public/themes/tastybites/lang/`. Each file follows this structure:

```json
{
  "nav.home": "Home",
  "nav.blog": "Blog",
  "sidebar.search.title": "Search"
}
```

### 2.7 Supported Languages

| Code | Language         | Direction | File           |
| ---- | ---------------- | --------- | -------------- |
| en   | English          | LTR       | `lang/en.json` |
| ar   | العربية          | RTL       | `lang/ar.json` |
| zh   | 中文             | LTR       | `lang/zh.json` |
| fr   | Français         | LTR       | `lang/fr.json` |
| ru   | Русский          | LTR       | `lang/ru.json` |
| es   | Español          | LTR       | `lang/es.json` |
| id   | Bahasa Indonesia | LTR       | `lang/id.json` |

---

## 3. Theme Architecture

### 3.1 Request Flow

```
Request → Dispatcher → validates content (404 check) → ThemeRenderer:
  1. header.php   → HTML head, navigation, CSP nonce, CSS with SRI
  2. matched route template → home.php / single.php / page.php / etc.
  3. footer.php   → scripts with SRI, close tags, cookie banner
```

> **CRITICAL**: Never include `call_theme_header()` or `call_theme_footer()` in template files — `ThemeRenderer` loads the header, content template, and footer automatically.

### 3.2 Template Hierarchy

| Route                         | Template            | Dependencies                                                                                       |
| ----------------------------- | ------------------- | -------------------------------------------------------------------------------------------------- |
| `/` (home)                    | `home.php`          | `functions.php`, `partials/card.php`, `header.php`, `footer.php`                                   |
| `/post/{id}/{slug}`           | `single.php`        | `functions.php`, `sidebar.php`, `partials/comments.php`                                            |
| `/page/{slug}`                | `page.php`          | `functions.php`, `sidebar.php`                                                                     |
| `/category/{slug}`            | `category.php`      | `functions.php`, `partials/card.php`, `partials/meta.php`, `partials/paginator.php`, `sidebar.php` |
| `/tag/{tag}`                  | `tag.php`           | `functions.php`, `partials/card.php`, `partials/meta.php`, `partials/paginator.php`, `sidebar.php` |
| `/archive/{mm}/{yyyy}`        | `archive.php`       | `functions.php`, `partials/card.php`, `partials/meta.php`, `partials/paginator.php`, `sidebar.php` |
| `/archives`                   | `archives.php`      | `functions.php`, `sidebar.php`                                                                     |
| `/blog`                       | `blog.php`          | `functions.php`, `partials/card.php`, `partials/meta.php`, `partials/paginator.php`, `sidebar.php` |
| `/search?q={keyword}`         | `search.php`        | `functions.php`, `sidebar.php`, `SearchController` globals                                         |
| `/privacy`                    | `privacy.php`       | `functions.php`                                                                                    |
| `/download/{identifier}`      | `download.php`      | `functions.php`, `DownloadController`                                                              |
| `/download/{identifier}/file` | `download_file.php` | Bypasses header/footer                                                                             |
| 404                           | `404.php`           | `functions.php`                                                                                    |

### 3.3 Dependency Graph

```
functions.php (thin aggregator loaded by templates)
  ├── lib/utility/theme-escape.php (single escaping boundary)
  ├── shared ViewModel layer (PostViewModel, SidebarViewModel, MenuViewModel)
  ├── functions-i18n.php
  ├── functions-nav.php
  │    └── build_menu_tree() / render_menu_tree() → MenuViewModel
  ├── functions-post.php
  │    ├── prepare_post_card() → PostViewModel
  │    ├── prepare_sidebar() → SidebarViewModel
  │    └── theme_post_url() / theme_page_url() / theme_topic_url() /
  │        theme_tag_url() / theme_archive_url() / theme_search_url()
  ├── functions-media.php
  │    └── Registry::get('downloadController') → DownloadController
  └── functions-comments.php
       └── partials/comments.php (ob_start()/ob_get_clean() capture)

Listing templates
  ├── prepare_post_card()
  ├── partials/card.php
  │    └── partials/meta.php
  └── partials/paginator.php

home.php
  └── prepare_post_card() → partials/card.php ("home" variant)

sidebar.php
  └── prepare_sidebar() → SidebarViewModel

footer.php
  └── cookie-consent.php (conditional include)
```

### 3.4 Key Global Functions Available

Provided by `functions.php` (with `function_exists()` guards for safe coexistence with the blog theme):

All theme-owned functions are guarded with `function_exists()` and carry complete PHPDoc.

| Category               | Functions                                                                                                                                               |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **i18n**               | `t()`, `locale_url()`, `get_locale()`, `available_locales()`, `get_language_name()`, `language_switcher()`                                              |
| **Locale**             | `detect_browser_locale()`, `is_rtl()`, `get_html_dir()`, `get_default_locale()`, `is_locale_prefix_enabled()`                                           |
| **Content**            | `featured_post()`, `get_slideshow()`, `sticky_page()`, `random_posts()`, `latest_posts()`                                                               |
| **Template**           | `retrieve_blog_posts()`, `retrieve_detail_post()`, `posts_by_archive()`, `archive_index()`                                                              |
| **Single**             | `posts_by_tag()`, `searching_by_tag()`, `posts_by_category()`, `retrieve_page()`                                                                        |
| **Comments**           | `total_comment()`, `block_csrf()`, `render_comments_section()`                                                                                          |
| **Navigation**         | `front_navigation()`, `build_menu_tree()`, `render_menu_tree()`, `convert_menu_link()`, `link_tag()`, `link_topic()`                                    |
| **Category**           | `retrieves_topic_simple()`, `retrieves_topic_prepared()`, `tastybites_post_topics()`, `tastybites_topic_links()`, `format_topics()`, `sidebar_topics()` |
| **Tags**               | `retrieve_tags()`, `link_tag()`                                                                                                                         |
| **Archives**           | `retrieve_archives()`, `posts_by_archive()`, `archive_index()`                                                                                          |
| **Gallery / Media**    | `display_galleries()`, `get_post_thumbnail()`                                                                                                           |
| **Download**           | `get_download_page_data()`                                                                                                                              |
| **View Models**        | `prepare_post_card()`, `prepare_sidebar()`                                                                                                              |
| **URLs**               | `theme_post_url()`, `theme_page_url()`, `theme_topic_url()`, `theme_tag_url()`, `theme_archive_url()`, `theme_search_url()`                             |
| **Escaping / Utility** | `theme_escape_html()`, `theme_escape_title()`, `theme_text()`, `make_date()`, `nothing_found()`, `retrieve_site_url()`                                  |
| **Adjacent posts**     | `previous_post()`, `next_post()`                                                                                                                        |

Global functions (from `lib/utility/`):
| Function | Source | Purpose |
|----------|--------|---------|
| `theme_navigation()` | `lib/utility/theme-navigation.php` | Menu retrieval by visibility + locale |
| `app_url()` | `lib/utility/app-info.php` | Site base URL |
| `app_sitename()` | `lib/utility/app-info.php` | Site name from settings |
| `app_tagline()` | `lib/utility/app-info.php` | Site tagline from settings |
| `permalinks()` | `lib/utility/permalinks.php` | URL generation |
| `is_permalink_enabled()` | `lib/utility/permalinks.php` | Permalink status check |
| `rewrite_status()` | `lib/utility/permalinks.php` | Rewrite engine status |
| `theme_dir()` | `lib/utility/theme-caller.php` | Theme directory URL |
| `invoke_frontimg()` | `lib/utility/invoke-frontimg.php` | Featured image HTML |
| `invoke_responsive_image()` | `lib/utility/invoke-responsive-image.php` | Responsive `<picture>` element |
| `invoke_gallery_image()` | `lib/utility/invoke-responsive-image.php` | Gallery image with lazy loading |
| `invoke_webp_image()` | `lib/utility/invoke-webp-image.php` | WebP URL with JPEG fallback |
| `htmLawed()` | `lib/vendor/htmLawed/htmLawed.php` | HTML sanitization |
| `escape_html()` | `lib/utility/escape-html.php` | HTML escaping |
| `safe_html()` | `lib/utility/safe-html.php` | Safe HTML output |
| `db_prepared_query()` | `lib/utility/db-mysqli.php` | Prepared database queries |
| `db_instance()` | `lib/utility/db-mysqli.php` | Database connection instance |

> `theme_navigation()` is intentionally **not** redefined by TastyBites. `functions-nav.php` consumes the shared helper's `items`/`parents` arrays and converts them to typed menu nodes, matching the blog theme.

### 3.5 Permalink-Aware URL Patterns

All archive templates handle both URL schemes:

| Scheme           | Post URL            | Page URL       | Category URL       | Archive URL            |
| ---------------- | ------------------- | -------------- | ------------------ | ---------------------- |
| **SEO-friendly** | `/post/{id}/{slug}` | `/page/{slug}` | `/category/{slug}` | `/archive/{mm}/{yyyy}` |
| **Query string** | `?p={id}`           | `?pg={id}`     | `?cat={id}`        | `?a={yyyymm}`          |

New theme code should use `theme_post_url()`, `theme_page_url()`, `theme_topic_url()`, `theme_tag_url()`, `theme_archive_url()`, and `theme_search_url()`. These helpers centralize the permalink check, escaping, and query-string fallback; legacy `permalinks($id)['post']` / `['page']` / `['cat']` / `['archive']` calls remain available for compatibility.

---

## 4. Template Reference

### 4.1 home.php — Hero Section

The hero section displays:

- Background image from the featured headline post (or Unsplash fallback)
- Gradient overlay (`rgba(29,53,87,0.8)`)
- Site welcome text
- Real GET search form (`action=theme_search_url()`, `name=q`) with `#hero-search-form`
- Progressive AJAX enhancement via `#hero-search-results` (300ms debounce)
- The native submit path remains usable when JavaScript is unavailable

### 4.2 single.php — Post Detail

Features:

- **Not-found guard**: Validates the post row before rendering and emits inline "Post not found." markup; HTTP status handling remains with the Dispatcher
- **Protected posts**: Password form with AJAX unlock, rate limiting (5 attempts/15 min/IP)
- **Content sanitization**: Double `html_entity_decode()`, inline style stripping via regex, `htmLawed()` with `deny_attribute`
- **Author**: Prefers `user_fullname`, falls back to `user_login`
- **Date**: Shows `post_date` (published), not `post_modified`
- **SEO**: `<a rel="bookmark">` with `fa-link` on title
- **Comments**: Full form with CSRF, side-by-side name/email, CTA submit button; list rendered via shared `partials/comments.php`
- **Responsive image alt**: Supplies decoded plain text to `invoke_responsive_image()` so entity-bearing titles are escaped exactly once
- **Post navigation**: `previous_post()` / `next_post()` with icons — nav markup renders **only when at least one adjacent post exists** (prevents stray empty-nav borders)

### 4.3 page.php — Static Page

Structure:

- Featured image with responsive support
- Author display, date, tags
- **Not-found guard**: Validates the page row before rendering inline not-found markup (same pattern as `single.php`)

### 4.4 category.php, archive.php, blog.php, tag.php — Archive Templates

Shared structure through the ViewModel/partial pipeline:

- `.archive-header` with `h1` and post count
- `prepare_post_card()` normalizes and escapes every row into a `PostViewModel`
- `partials/card.php` renders the 2-column post grid (`.col-xl-6`) and card-style posts with hover lift
- Responsive images via `invoke_responsive_image()` with decoded alt text
- Inline SVG data URI placeholder (no external requests)
- `partials/meta.php` renders author/date/comment metadata
- `partials/paginator.php` adds the labelled `<nav>` only when links exist
- Empty state widget with icon and `t('archive.empty')`
- Permalink-aware URLs from `theme_*_url()` helpers
- i18n via `t()` for all user-facing strings, including the card author label

### 4.5 archives.php — Archive Index

Features:

- Year-grouped layout
- Month names with post count badges
- Permalink-aware links (`/archive/{mm}/{yyyy}` or `?a={yyyymm}`)
- Singular/plural with `t('archive.post')` / `t('archive.posts')`

### 4.6 tag.php — Tag Archive

Same design as category/archive pages through the shared card partial:

- `.archive-header` with the tag slug as `h1` + post count
- 2-column card grid, inline SVG placeholder, sr-only icon labels
- Empty-state widget; `partials/paginator.php` renders only when links exist
- Uses `posts_by_tag()` from `FrontContentModel`

### 4.7 blog.php — Blog Listing

Full blog post listing, same shared card design as category/tag/archive:

- `.archive-header` with `t('blog.title')` + post count
- Prepared cards via `retrieve_blog_posts()` and `prepare_post_card()`, empty state, conditional pagination

### 4.8 sidebar.php — Widgets

`sidebar.php` renders a `SidebarViewModel` prepared once by `prepare_sidebar()`; it no longer repeats permalink lookups inside the template.

| Widget       | Prepared source                                        | Section                    |
| ------------ | ------------------------------------------------------ | -------------------------- |
| Search       | `theme_search_url()` action; AJAX via `/api/v1/search` | `.widget.search`           |
| Latest Posts | `latest_posts(5, 'sidebar')` → `PostViewModel` items   | `.widget.latest-posts`     |
| Categories   | `sidebar_topics()` → escaped rows                      | `.widget.categories`       |
| Archives     | `retrieve_archives()` → escaped rows                   | `.widget.categories` (2nd) |
| Tags         | `FrontService::getTagLists()` → escaped rows           | `.widget.tags`             |

### 4.9 search.php — Search Results

Supports:

- Server-side rendering from `SearchController` globals (`search_results`, `search_keyword`, `search_pagination`, `search_rate_limited`)
- A real GET form with `name="q"` and `theme_search_url()` action; JavaScript enhances it rather than intercepting it
- Controller-provided pagination HTML printed directly — `Paginator::page_links()` already emits the complete `<ul class="pagination">`
- AJAX fallback via `/api/v1/search` with escaped client-side rendering
- Rate-limit, error, no-results, and enter-keyword states
- Result URLs built with `theme_post_url()` / `theme_page_url()`

### 4.10 download.php — File Download

Features:

- `get_download_page_data()` resolves a registered `DownloadController` from `Registry` first, with a service-backed fallback
- File type detection with appropriate Font Awesome icon
- File info metadata (name, type, size)
- Download button with UUID-based URL
- Copy-to-clipboard with clipboard API + fallback
- Expiration countdown
- Optional support section

### 4.11 privacy.php — Privacy Policy

Sources from database (`PrivacyPolicyDao`) with locale-aware fallback:

- `findByLocale($currentLocale)` → `findDefault()` → static fallback content
- Theme-token styling (no external fonts)
- Entrances animation via `privacyFadeInUp`

### 4.12 404.php — Error Page

- Centered layout with `t('404.title')` and `t('404.message')`
- Back-to-Home button
- `role="alert"` and `aria-live="assertive"`

### 4.13 cookie-consent.php — GDPR Banner

- Hidden by default (`cookie-consent-banner.hidden`)
- JavaScript controls visibility based on consent cookie
- API endpoint for consent management
- Accept / Reject / Learn More buttons with ARIA labels

---

## 5. Asset Management

### 5.1 CSS Files (8 stylesheets + minified twins)

| File                              | Purpose                                                                        | Load                            |
| --------------------------------- | ------------------------------------------------------------------------------ | ------------------------------- |
| `style.css` / `.min.css`          | Main theme styles                                                              | Plain `<link rel="stylesheet">` |
| `custom.css` / `.min.css`         | Overrides, password-protected posts, language switcher, listing footer spacing | Same                            |
| `comment.css` / `.min.css`        | Comment section                                                                | Same                            |
| `cookie-consent.css` / `.min.css` | Cookie banner                                                                  | Same                            |
| `privacy.css` / `.min.css`        | Privacy page                                                                   | Same                            |
| `not-found.css` / `.min.css`      | 404 page                                                                       | Same                            |
| `fonts.css` / `.min.css`          | Google Fonts `@import`                                                         | Same                            |
| `rtl.css` / `.min.css`            | RTL overrides                                                                  | Conditional on `is_rtl()`       |

> **CSP note (Aug 2026):** Stylesheets are loaded as plain `<link rel="stylesheet">` tags. The old `media="print" onload="this.media='all'"` async pattern was removed because the security hardening (`lib/utility/secure-http-headers.php`) sets `script-src-attr 'none'`, which blocked inline `onload` handlers and left the theme unstyled (white page). See [Fix Log entry 64](TASTYBITES_FIX_LOG.md).

> **SRI note (Nov 2026):** `header.php` and `footer.php` emit versioned asset URLs with `sha384` integrity hashes and `crossorigin` attributes. Use `tmp/minify.php` after asset changes so generated files and template hashes stay synchronized.

### 5.2 JS Files (12 files, including conditional RTL)

Every script emitted by `footer.php` carries `integrity`/`crossorigin`; jQuery is intentionally synchronous so deferred Popper/Bootstrap and later scripts can depend on it.

| File                                                | Purpose                 | Load                         |
| --------------------------------------------------- | ----------------------- | ---------------------------- |
| `vendor/jquery/jquery.min.js`                       | DOM foundation          | Synchronous (required first) |
| `vendor/popper.js/umd/popper.min.js`                | Bootstrap positioning   | `defer`                      |
| `vendor/bootstrap/js/bootstrap.min.js`              | UI components           | `defer`                      |
| `validator.min.js`                                  | Form validation         | `defer`                      |
| `front.min.js`                                      | Core frontend logic     | `defer`                      |
| `vendor/@fancyapps/fancybox/jquery.fancybox.min.js` | Gallery lightbox        | `defer`                      |
| `search.min.js`                                     | Progressive AJAX search | `defer`                      |
| `unlock-post.min.js`                                | Protected post unlock   | `defer`                      |
| `comment-submission.min.js`                         | AJAX comments           | `defer`                      |
| `load-comment.min.js`                               | Dynamic comment loading | `defer`                      |
| `cookie-consent.min.js`                             | Cookie consent          | `defer`                      |
| `rtl.min.js`                                        | RTL support             | Conditional on `is_rtl()`    |

### 5.3 Vendor Libraries (5 directories)

| Library        | Location                      | Used For                     |
| -------------- | ----------------------------- | ---------------------------- |
| Bootstrap 4    | `vendor/bootstrap/`           | Grid, components, responsive |
| jQuery 3       | `vendor/jquery/`              | DOM, AJAX                    |
| Font Awesome 4 | `vendor/font-awesome/`        | Icons                        |
| Fancybox 3     | `vendor/@fancyapps/fancybox/` | Lightbox                     |
| Popper.js      | `vendor/popper.js/`           | Dropdown positioning         |

### 5.4 Minification

After modifying source CSS/JS:

```bash
php tmp/minify.php
```

This regenerates all `*.min.css` and `*.min.js` files across all themes; pass `tastybites` to scope the run to this theme (`php tmp/minify.php tastybites`).

---

## 6. Internationalization (i18n)

### 6.1 Architecture

```
t(key, params)
  ├── detect_browser_locale() → session → cookie → Accept-Language → 'en'
  ├── load_theme_translations(locale) → lang/{locale}.json (cached)
  ├── load_theme_translations('en') → lang/en.json (cached fallback, loaded whenever locale != 'en')
  └── parameter interpolation (%key%) via str_replace()
```

> **Fallback behavior:** a key missing from the active locale falls back to `en.json`; if still missing, the raw key is returned.

### 6.2 Translation Key Namespace Convention

```
namespace.key          →  "sidebar.search.title"
namespace.sub.key      →  "cookie_consent.buttons.accept"
```

### 6.3 Available Keys (140 entries per locale)

`lang/en.json` is the preferred English source. All seven locale files now share the same key set; the Nov 2026 alignment preserved every non-empty translation and filled gaps with the English source text.

| Prefix                         | Example Keys                                                                                  |
| ------------------------------ | --------------------------------------------------------------------------------------------- |
| `nav.*`                        | `nav.home`, `nav.blog`, `nav.categories`, `nav.author`, `nav.posted_on`                       |
| `form.*`                       | `form.name.label`, `form.email.label`, `form.password`                                        |
| `blog.*`                       | `blog.title`, `blog.latest`, `blog.no_posts`                                                  |
| `home.*`                       | `home.hero.discover_more`, `home.latest_posts.title`                                          |
| `sidebar.*`                    | `sidebar.search.title`, `sidebar.latest_posts.title`, `sidebar.categories.title`              |
| `single.*`                     | `single.comment.leave_reply`, `single.comment.submit`                                         |
| `archive.*`                    | `archive.title`, `archive.posts_count`, `archive.browse_all`, `archive.post`, `archive.posts` |
| `category.*`                   | `category.title`, `category.uncategorized`, `category.posts_count`                            |
| `search.*`                     | `search.title`, `search.form.label`, `search.page_x_of_y`, `search.type.page`                 |
| `cookie_consent.*`             | `cookie_consent.banner.title`, `cookie_consent.buttons.accept`                                |
| `privacy.*`                    | `privacy.page_title`, `privacy.last_updated`, `privacy.information_we_collect`                |
| `404.*`                        | `404.title`, `404.message`, `404.back_home`                                                   |
| `footer.*`                     | `footer.powered_by`, `footer.navigation.aria_label`                                           |
| `protected.*` / `visibility.*` | `protected.post.description`, `visibility.password`                                           |
| `button.*` / `status.*`        | `button.unlock`, `status.loading`                                                             |
| `pagination.*`                 | `pagination.navigation`                                                                       |

### 6.4 Language Switcher Behavior

Located in `header.php` (lines 90-141) with an inline button in the navbar:

- **Permalinks disabled**: `?switch-lang={code}&redirect={current_url}`
- **Permalinks enabled**: `locale_url(current_url, code)` — adds locale prefix for non-default languages

The `language_switcher()` function in `functions-i18n.php` (loaded by `functions.php`) provides the same logic as a reusable helper.

---

## 7. Known Issues & Roadmap

### 7.1 Confirmed Issues

| #   | Severity  | File                | Issue                                                                                                                                                                                                                | Status                                                                                        |
| --- | --------- | ------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| 1   | 🔴 Medium | `en.json`           | Missing `search.*` translation keys: `search.title`, `search.found_results`, `search.no_results`, `search.read_more`, `search.try_different_keywords`, `search.enter_keyword` will show raw keys as English fallback | ✅ Fixed (756e0c95)                                                                           |
| 2   | 🟡 Minor  | `tag.php:43`        | Author prefers `user_login` over `user_fullname` (inconsistent)                                                                                                                                                      | ✅ Fixed                                                                                      |
| 3   | 🟡 Minor  | `blog.php:28`       | Author prefers `user_login` over `user_fullname` (inconsistent)                                                                                                                                                      | ✅ Fixed                                                                                      |
| 4   | 🟡 Minor  | `page.php:10-16`    | Author overwrites `user_fullname` with `user_login` (inconsistent)                                                                                                                                                   | ✅ Fixed                                                                                      |
| 5   | 🟡 Minor  | `page.php:36`       | Uses external placeholder URLs                                                                                                                                                                                       | ✅ Fixed (inline SVG)                                                                         |
| 6   | 🟡 Minor  | `tag.php:49`        | Uses external placeholder URLs                                                                                                                                                                                       | ✅ Fixed (inline SVG)                                                                         |
| 7   | 🟡 Minor  | `blog.php:34`       | Uses external placeholder URLs                                                                                                                                                                                       | ✅ Fixed (inline SVG)                                                                         |
| 8   | 🟡 Minor  | `blog.php:13-16`    | Nested/duplicate containers within `<main>`                                                                                                                                                                          | ✅ Fixed                                                                                      |
| 9   | 🟡 Minor  | `page.php`          | Missing 404 guard                                                                                                                                                                                                    | ✅ Fixed                                                                                      |
| 10  | 🟢 Low    | `functions-nav.php` | Former local `theme_navigation()` raw-SQL fallback diverged from the blog pipeline                                                                                                                                   | ✅ Fixed (`c4ffb7916`): fallback removed; shared menu rows converted to `MenuViewModel` nodes |
| 11  | 🟡 Medium | Listing templates   | Duplicated card/meta/pagination markup and repeated permalink lookups                                                                                                                                                | ✅ Fixed (`3c5e37c57`): shared partials + `prepare_post_card()`                               |
| 12  | 🟡 Medium | `sidebar.php`       | Per-item lookups performed during template rendering                                                                                                                                                                 | ✅ Fixed (`3c5e37c57`): `prepare_sidebar()` + `SidebarViewModel`                              |
| 13  | 🟡 Medium | `search.php`        | AJAX-dependent form and externally constructed pagination wrapper                                                                                                                                                    | ✅ Fixed (`3c5e37c57`): real GET form and controller-provided pagination                      |
| 14  | 🟢 Low    | Theme PHPDoc        | Missing `@param`/`@return` documentation on many named functions                                                                                                                                                     | ✅ Fixed (`c4ffb7916`): theme-wide audit test added                                           |

### 7.2 Enhancement Roadmap

| Phase       | Items                                                                                | Priority              |
| ----------- | ------------------------------------------------------------------------------------ | --------------------- |
| **Phase 1** | Fix missing `en.json` search keys (#1)                                               | ✅ Done (756e0c95)    |
| **Phase 2** | Fix author priority in `tag.php`, `blog.php`, `page.php` (#2, #3, #4)                | ✅ Done               |
| **Phase 3** | Replace external placeholders with inline SVGs (#5, #6, #7)                          | ✅ Done               |
| **Phase 4** | Fix `blog.php` nested containers (#8)                                                | ✅ Done               |
| **Phase 5** | Replace template `http_response_code()`/`exit` with inline not-found markup (#9)     | ✅ Done               |
| **Phase 6** | Replace the local navigation fallback with the shared `MenuViewModel` pipeline (#10) | ✅ Done (`c4ffb7916`) |
| **Phase 7** | Add missing translation keys across all 7 `lang/*.json` files                        | ✅ Done (`3c5e37c57`) |
| **Phase 8** | Unify listing/home cards, metadata, and pagination through shared partials           | ✅ Done (`3c5e37c57`) |
| **Phase 9** | Complete theme PHPDoc and align nav/media helpers with the blog theme                | ✅ Done (`c4ffb7916`) |

---

## 8. Developer Enhancement Guide

### 8.1 Coding Standards

```php
// 1. Always guard against direct access
defined('SCRIPTLOG') || die('Direct access not permitted');

// 2. Use the single escaping boundary; never chain htmlout() with safe_html()
<?= theme_escape_html($variable); ?>
<?= theme_escape_title($title); ?>   // decode once, then escape for HTML text
<?= theme_text($decodedText); ?>     // decoded, unescaped text for helpers that re-escape

// 3. Sanitize HTML content with an explicit compatibility flag
<?= htmLawed($content, ['deny_attribute' => 'style,onclick', 'keep_bad' => 0]); ?>

// 4. Use CSRF on forms
<?= block_csrf(); ?>

// 5. Use i18n for user-facing strings
<?= theme_escape_html(t('nav.home')); ?>
<?= theme_escape_html(t('archive.title', ['month' => $month, 'year' => $year])); ?>
```

Every new or modified named function must have complete PHPDoc (`@param` for each parameter and `@return`). `tests/unit/TastybitesPhpdocTest.php` enforces this theme-wide.

### 8.2 Adding a New Template

1. Create the file (e.g., `sitemap.php`)
2. Use the standard opening guard
3. Do NOT include `call_theme_header()` or `call_theme_footer()`
4. Add route to `lib/core/Bootstrap.php` (core file, not theme)

### 8.3 Adding a New Translation Key

1. Add to `lang/en.json`:

```json
"mymodule.greeting": "Hello, %name%!"
```

2. Add to all 6 other `lang/*.json` files
3. Use in templates:

```php
<?= t('mymodule.greeting', ['name' => $userName]); ?>
```

### 8.4 Working with CSS Custom Properties

Always use theme design tokens instead of hardcoded values:

```css
/* ✅ Correct */
.btn-custom {
  background-color: var(--primary-color);
  border-radius: 28px;
}

/* ❌ Wrong */
.btn-custom {
  background-color: #e63946;
  border-radius: 28px;
}
```

### 8.5 Adding a New JavaScript Feature

```javascript
// Use scriptlog_vars for config (auto-loaded in header.php)
var apiUrl = scriptlog_vars.api_url; // /api/v1
var siteUrl = scriptlog_vars.site_url;

// Add to footer.php: versioned URL + defer, and an SRI hash generated by tmp/minify.php
<script
  src="<?= theme_dir(); ?>assets/js/your-script.min.js?v=VERSION"
  integrity="sha384-GENERATED_HASH"
  crossorigin="anonymous"
  defer
></script>;
```

### 8.6 Password-Protected Posts Flow

```
Template: single.php
  1. Check $post_visibility === 'protected'
  2. Show password form with #password-protected-{id}
  3. JS sends POST to /api/v1/posts/{id}/unlock
  4. On success: API returns decrypted content
  5. JS hides form, shows #unlocked-content-{id}
  6. Store in $_SESSION['unlocked_posts'][{id}] for same-session access
```

Rate limiting: 5 failed attempts per 15 minutes per IP (tracked in `public/log/unlock_attempts/`).

### 8.7 Adding a Search Endpoint

The theme uses `/api/v1/search?q={keyword}&type=all`. To add custom search:

1. Add route in `api/index.php`
2. Create controller in `lib/controller/api/`
3. Make AJAX call from theme JS

### 8.8 Testing Your Changes

```bash
# PHP syntax check
php -l path/to/file.php

# PHP 7.4 compatibility sniff on changed PHP files
lib/vendor/bin/phpcs --standard=phpcs-compatibility.xml -s path/to/file.php

# PHPUnit (full error reporting)
php -d error_reporting='E_ALL' lib/vendor/bin/phpunit --no-coverage

# Static analysis gates
composer phpstan
composer psalm

# TastyBites browser contract
npm run test:e2e:tb:chromium -- --reporter=line
npm run test:e2e:tb:typecheck

# Minify assets after CSS/JS changes
php tmp/minify.php tastybites

# Verify working tree
git status
```

The pre-commit hook requires the PHP 7.4 compatibility sniff and blocks SQL/non-class files in `lib/`; never bypass it with `--no-verify`.

---

## 9. Fix Log

The complete historical fix and change record is in [TASTYBITES_FIX_LOG.md](TASTYBITES_FIX_LOG.md). It includes issue numbers, what was wrong, what changed, commit hashes, and verification notes.
