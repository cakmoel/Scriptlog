# TastyBites Fix Log and Change Record

This file records the historical fixes and changes made to the TastyBites theme. It is kept separate from the main guide so the guide stays focused on setup, templates, assets, translations, and development work.

For current documentation, read [TASTYBITES_DOCUMENTATION.md](TASTYBITES_DOCUMENTATION.md).

## Contents

- [June and July 2026, single post page fixes](#june-and-july-2026-single-post-page-fixes)
- [June 2026, comment form redesign](#june-2026-comment-form-redesign)
- [June 2026, icon fixes](#june-2026-icon-fixes)
- [June 2026, search widget redesign](#june-2026-search-widget-redesign)
- [June 2026, hero search and search page](#june-2026-hero-search-and-search-page)
- [June 2026, archive, archives, and category pages](#june-2026-archive-archives-and-category-pages)
- [June 2026, privacy page](#june-2026-privacy-page)
- [June 2026, spacing and footer links](#june-2026-spacing-and-footer-links)
- [July 2026, translations, authors, placeholders, and layout](#july-2026-translations-authors-placeholders-and-layout)
- [August 2026, rendering, spacing, and listing fixes](#august-2026-rendering-spacing-and-listing-fixes)
- [Commit summary](#commit-summary)
- [September 2026, page lookup, links, and testing](#september-2026-page-lookup-links-and-testing)
- [September 2026, navigation and translation parity](#september-2026-navigation-and-translation-parity)
- [November 2026, shared partials and view models](#november-2026-shared-partials-and-view-models)
- [November 2026, PHPDoc, navigation, and media](#november-2026-phpdoc-navigation-and-media)
- [November 2026, verification](#november-2026-verification)
- [November 2026, search widget icon cleanup](#november-2026-search-widget-icon-cleanup)

## June and July 2026, single post page fixes

| # | What was wrong | What changed | Commit |
|---|----------------|--------------|--------|
| 1 | The post page could show PHP warnings when a post did not exist | Added a check that confirms the post row exists before rendering | `a13b9a64` |
| 2 | Some variables were used before they were set | Set default values with `isset()` | `a13b9a64` |
| 3 | The author area showed the login name instead of the full name | The full name is now shown first, with the login name as a fallback | `a13b9a64` |
| 4 | The post date used the modified date | The post now shows the published date | `a13b9a64` |
| 5 | The page did not have a main container | Wrapped the post in `<article class="container py-4">` | `a13b9a64` |
| 6 | The thumbnail class name had a typo | Changed `post-thumbnal` to `post-thumbnail` | `a13b9a64` |
| 7 | The page structure was flat | Added article, header, section, navigation, and footer elements with ARIA support | `a13b9a64` |
| 8 | Icons did not have readable text for screen readers | Added `<span class="sr-only">` labels | `a13b9a64` |
| 9 | Live updates were not announced to assistive technology | Added `role="alert"`, `role="status"`, and `aria-live="polite"` | `a13b9a64` |
| 10 | The placeholder image came from an external site | Replaced it with an inline SVG food image | `a13b9a64` |
| 11 | The post title did not link to itself | Added a bookmark link with a link icon | `a13b9a64` |
| 12 | Form fields were missing labels and accessibility attributes | Added `novalidate`, `aria-label`, and `for` attributes | `a13b9a64` |
| 13 | The background did not match the theme colors | Switched to `var(--secondary-color)` | `a13b9a64` |

## June 2026, comment form redesign

| # | What was wrong | What changed | Commit |
|---|----------------|--------------|--------|
| 14 | The form used inline styles | Removed them and used the existing comment form styles | `9cf9d93a` |
| 15 | The form heading had the wrong level | Changed it to a proper `h2` with a red underline | `9cf9d93a` |
| 16 | Name and email fields were stacked | Placed them side by side with `.col-md-6` | `9cf9d93a` |
| 17 | The submit button had low contrast | Changed it to the red primary button with a pill shape and hover lift | `9cf9d93a` |
| 18 | Hidden fields were mixed with visible fields | Moved hidden fields after the visible controls | `9cf9d93a` |
| 19 | The message box was too tall | Changed `rows="10"` to `rows="6"` | `9cf9d93a` |
| 20 | The required marker used a generic style | Added a custom marker that uses the theme red color | `9cf9d93a` |
| 21 | The submit button looked flat | Added a hover lift and shadow | `9cf9d93a` |
| 22 | Spacing was inconsistent | Used the same spacing values across the form | `9cf9d93a` |

## June 2026, icon fixes

| # | What was wrong | What changed | Commit |
|---|----------------|--------------|--------|
| 23 | The search icon used a font that the theme did not include | Replaced it with Font Awesome in 7 files, 8 places | `5e9e137f` |
| 24 | The comment icon used a font that the theme did not include | Replaced it with Font Awesome | `5e9e137f` |

## June 2026, search widget redesign

| # | What was wrong | What changed | Commit |
|---|----------------|--------------|--------|
| 25 | Two CSS files had conflicting search styles | Removed 126 lines of conflicting CSS from `custom.css` | `1e9e3448` |
| 26 | The search box did not keep its pill shape | Added a focus state and a 28 pixel border radius | `1e9e3448` |
| 27 | The results dropdown had no motion | Added a fade and slide animation | `1e9e3448` |
| 28 | The widget used an old blue color | Switched to the theme red color | `1e9e3448` |

## June 2026, hero search and search page

| # | What was wrong | What changed | Commit |
|---|----------------|--------------|--------|
| 29 | The recipe search link pointed to a route that did not work | Replaced it with an AJAX search form and inline JavaScript | `4e065379` |
| 30 | There was no search results page | Added `search.php` with server and AJAX rendering | `4e065379` |
| 31 | The footer search link pointed to the homepage | Changed it to the site home URL | `4e065379` |

## June 2026, archive, archives, and category pages

| # | What was wrong | What changed | Commit |
|---|----------------|--------------|--------|
| 32 | The monthly archive page had no header | Added an archive header with a heading | `019bf042` |
| 33 | The archive page used an external placeholder image | Replaced it with an inline SVG image | `019bf042` |
| 34 | The author area used the login name first | The full name is now shown first | `019bf042` |
| 35 | The date came from the wrong column | The page now uses the preferred date column | `019bf042` |
| 36 | Icons did not have screen reader labels | Added hidden text labels | `019bf042` |
| 37 | Some text was hardcoded | Wrapped user facing text in `t()` | `019bf042` |
| 38 | The archives page had no title | Added an archive header with the title Archives | `fa57863c` |
| 39 | Archive links always used the SEO style | Added a check for the permalink setting | `fa57863c` |
| 40 | The post count label was hardcoded | Added singular and plural translation keys | `fa57863c` |
| 41 | The archives page had no empty state | Added a widget for months with no posts | `fa57863c` |
| 42 | The category query ran twice | Stored the result once and reused it | `753b717c` |
| 43 | The category page had no header | Added an archive header with the category title | `753b717c` |
| 44 | The category page used an external placeholder image | Replaced it with an inline SVG image | `753b717c` |

## June 2026, privacy page

| # | What was wrong | What changed | Commit |
|---|----------------|--------------|--------|
| 45 | The page loaded an external font | Removed the import and used the theme fonts | `e7743e27` |
| 46 | The page defined colors that clashed with the theme | Removed them and used theme design tokens | `e7743e27` |
| 47 | The page used a navy color that did not match the theme | Switched to the theme red color | `e7743e27` |
| 48 | The card style did not match the rest of the theme | Used a solid white card with theme spacing and shadow | `e7743e27` |
| 49 | The back button used clashing colors | Switched to the theme red color and pill shape | `e7743e27` |
| 50 | The footer did not announce its role | Added `role="contentinfo"` | `e20c5797` |

## June 2026, spacing and footer links

| # | What was wrong | What changed | Commit |
|---|----------------|--------------|--------|
| 51 | Nine pages were missing top spacing | Added the standard container spacing | `0521794c`, `f83fc272` |
| 52 | The footer had three hardcoded quick links | Replaced them with menu links from the database | `a1f86c33` |
| 53 | The search link pointed to the homepage | Removed the hardcoded link | `a4c6d3bb` |
| 54 | The archives link did not follow the permalink setting | Let the shared menu helper build the link | `67101ccb` |

## July 2026, translations, authors, placeholders, and layout

| # | What was wrong | What changed | Commit |
|---|----------------|--------------|--------|
| 55 | Six search translation keys were missing from English | Added the missing keys | `756e0c95` |
| 56 | The tag page showed the login name before the full name | Changed the order and added a non empty check | `756e0c95` |
| 57 | The blog page had the same author order problem | Applied the same fix | `756e0c95` |
| 58 | The page template overwrote the full name with the login name | Combined the checks so the full name wins | `756e0c95` |
| 59 | The page template used an external placeholder image | Replaced it with an inline SVG in theme colors | Per file change |
| 60 | The tag page used an external placeholder image | Replaced it with an inline SVG | Per file change |
| 61 | The blog page used an external placeholder image | Replaced it with an inline SVG | Per file change |
| 62 | The blog page had nested and duplicate containers | Removed the extra containers and closing tags | `756e0c95` |
| 63 | The page template had no check for a missing page | Added a not found check, later changed to inline markup so templates do not set HTTP status | `756e0c95` |

## August 2026, rendering, spacing, and listing fixes

| # | What was wrong | What changed | Commit |
|---|----------------|--------------|--------|
| 64 | A blank page appeared because the CSP blocked inline stylesheet handlers | Used plain stylesheet links and rebound the download copy button with `addEventListener` | `2db3dcb2` |
| 65 | An empty navigation block drew stray lines | The navigation only renders when there is a previous or next post | `e30607e0` |
| 66 | Text showed doubled entities such as `&amp;apos;` | Added decode and escape helpers and applied them to titles, excerpts, captions, and alt text | `df986918` |
| 67 | Date and comment items were cramped on single posts | Added spacing around the items and icons | `91ab89e8` |
| 68 | Blog and tag cards did not match the category cards | Used the same card layout, labels, empty state, and pagination, and removed repeated comment queries | `edf15953` |
| 69 | Blog and tag pages had no archive header | Added the archive header and post count to both pages | `c9b3f4a9` |

## Commit summary

| Commit | Date | Description |
|--------|------|-------------|
| `7357bf23` | July 2026 | Documented the footer quick links fix |
| `a1f86c33` | July 2026 | Removed hardcoded footer quick links |
| `a4c6d3bb` | July 2026 | Revamped footer quick links |
| `e7743e27` | June 2026 | Rewrote privacy styles with theme colors |
| `b4520a07` | June 2026 | Rebuilt the minified privacy stylesheet |
| `e20c5797` | June 2026 | Added the contentinfo role to the privacy footer |
| `753b717c` | June 2026 | Revamped the category page |
| `fa57863c` | June 2026 | Revamped the archives page |
| `019bf042` | June 2026 | Revamped the monthly archive page |
| `4e065379` | June 2026 | Added AJAX hero search and the search page |
| `1e9e3448` | June 2026 | Revamped the search widget |
| `5e9e137f` | June 2026 | Replaced missing icon fonts with Font Awesome |
| `9cf9d93a` | June 2026 | Redesigned the comment form |
| `a13b9a64` | June 2026 | Fixed the post page structure, labels, and accessibility |
| `ea1c73c2` | June 2026 | Completed the planned fixes |
| `9263e02f` | June 2026 | Resolved OWASP Top 10 findings |
| `756e0c95` | July 15, 2026 | Fixed search keys, author order, placeholders, blog layout, and page not found handling |
| `2db3dcb2` | August 2026 | Fixed stylesheet loading under CSP and the download copy button |
| `e30607e0` | August 2026 | Hid empty post navigation |
| `df986918` | August 2026 | Fixed doubled entities, footer spacing, and empty navigation |
| `91ab89e8` | August 2026 | Added spacing to single post metadata |
| `edf15953` | August 2026 | Matched blog and tag cards to the category design |
| `c9b3f4a9` | August 2026 | Added archive headers to blog and tag pages |
| `3c5e37c57` | November 30, 2026 | Unified partials, view models, and search behavior |
| `c4ffb7916` | November 30, 2026 | Completed PHPDoc and aligned navigation and media helpers |
| `fc855071e` | November 30, 2026 | Refreshed theme documentation and the fix plan |
| `09732d119` | November 30, 2026 | Corrected remaining stale documentation claims |
| `13505d3f1` | November 30, 2026 | Removed the duplicate sidebar search icon |

## September 2026, page lookup, links, and testing

| # | What was wrong | What changed | Severity |
|---|----------------|--------------|----------|
| 70 | A published page with no featured image could not be opened because the query required a media row | Changed the page queries to use left joins and moved media filters into the join clause | High |
| 71 | A page link printed an array instead of a URL | Used the page value returned by the permalink helper | High |
| 72 | A page placeholder check was always true, so an external placeholder loaded | Checked whether the image value was empty before rendering it | Medium |
| 73 | Search translations wrapped parameter names twice, so text was not replaced | Passed the parameter names without `%` wrappers | Medium |
| 74 | Query string page links missed the `=` character | Added the missing `=` to `?pg=` links | Low |
| 75 | The page description could read a missing value | Added a fallback to the page title | Low |

### Notes from this period

- The header has a skip link that appears when it receives keyboard focus. Older documentation incorrectly said it had been removed.
- Query string routes were confirmed by browser tests. `?pg={id}` opens a page, `?a={yyyymm}` opens a monthly archive, and `?download={uuid}` opens the download page.
- The archive index, the SEO download path, and `/search` without a keyword have known 404 behavior in query string mode.
- Translation parameters are passed without `%` wrappers. The translation file supplies the `%key%` markers.

## September 2026, navigation and translation parity

| # | What was wrong | What changed | Severity |
|---|----------------|--------------|----------|
| 76 | The theme had no local navigation helper, so isolated rendering could fail | A guarded helper was added first, then removed in later work when shared menu rows were converted to typed menu nodes | Low |
| 77 | The English fallback for translations never loaded for non English locales | The English file is now loaded whenever another locale is active | Medium |
| 78 | Six locale files were missing 13 keys that existed in English | Added the missing keys to all six files with matching placeholders | Medium |

## November 2026, shared partials and view models

Commit `3c5e37c57`.

| # | What was wrong | What changed | Severity |
|---|----------------|--------------|----------|
| 79 | Listing templates repeated card, metadata, and pagination HTML | Added shared partials and a prepared post card view model | Medium |
| 80 | The sidebar repeated URL and comment lookups while rendering | Added a prepared sidebar view model | Medium |
| 81 | The search form relied on JavaScript and pagination markup was inconsistent | Added a real GET form and printed the pagination supplied by the controller | Medium |
| 82 | Locale files had different key sets and weak fallback text | Matched the English source and filled gaps without replacing existing translations | Medium |
| 83 | Asset URLs and integrity attributes were inconsistent | Added versioned URLs and SHA-384 integrity attributes | Medium |
| 84 | The user created license file was not tracked | Kept the file as it was and committed it | Low |

## November 2026, PHPDoc, navigation, and media

Commit `c4ffb7916`.

| # | What was wrong | What changed | Severity |
|---|----------------|--------------|----------|
| 85 | Many functions did not have full parameter and return documentation | Added full PHPDoc and a test that checks the whole theme | Medium |
| 86 | The navigation helper module had a local raw SQL fallback | Removed the fallback and used typed menu nodes from shared menu rows | Medium |
| 87 | Media helpers did not match the blog theme | Used the registry first download lookup, added a thumbnail helper, and kept the slideshow behavior aligned | Medium |
| 88 | An image alt value was already escaped and became double encoded | Passed decoded plain text to the image helper | Medium |
| 89 | Topic links repeated database work | Reused the URL helper from prepared topic rows | Low |
| 90 | One card used a hardcoded English word | Used the shared author translation key | Low |
| 91 | A trim call relied on PHP version defaults | Passed the characters to trim explicitly | Low |

## November 2026, verification

These checks were run after the November 2026 theme work:

- Full PHPUnit run: 2,952 tests and 15,356 assertions, with no failures or errors
- TastyBites Chromium browser tests: 63 passed
- Browser test typecheck: passed
- PHPStan: no errors
- Psalm: no errors
- PHP 7.4 compatibility check on changed PHP files: clean
- PHP syntax check and diff check: clean
- Theme wide PHPDoc audit: no problems

The full compatibility command still reports older findings in unrelated files. The changed file check is the active gate for these commits.

## November 2026, search widget icon cleanup

Commit `13505d3f1`.

| # | What was wrong | What changed | Severity |
|---|----------------|--------------|----------|
| 92 | The sidebar search widget showed a search icon before the input and another icon inside the submit button | Removed the extra icon, kept the submit button icon, styled the clear button, and added a browser test for one search icon | Low |
