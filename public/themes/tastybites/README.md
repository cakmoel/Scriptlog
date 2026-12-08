# TastyBites Theme

TastyBites is a free blog theme for Scriptlog. The theme directory is `tastybites`. Theme metadata is in `theme.ini`.

## What is in this theme

- Templates for the home page, blog listing, single posts, pages, categories, tags, archives, search, privacy, downloads, and 404 pages.
- Shared partials for cards, metadata, pagination, and comments in `partials/`.
- Helper modules for translations, navigation, posts, media, and comments. `functions.php` loads these modules.
- Seven translation files in `lang/`: `en`, `ar`, `zh`, `fr`, `ru`, `es`, and `id`.
- Source and minified CSS and JavaScript files in `assets/`.
- A `LICENSE` file.

## Install

1. Open the admin panel.
2. Go to Appearance, then Themes.
3. Activate TastyBites.
4. Open the site home page and check that the layout loads.

## Change the theme

- Edit templates in this directory.
- Edit helper code in `functions-*.php`.
- Edit user facing text in `lang/*.json`. When you add a key, add it to all seven language files.
- Edit source files in `assets/css/` and `assets/js/`. After changing them, run `php tmp/minify.php tastybites` from the repository root. This rebuilds the `.min` files and updates the asset hashes used by the theme templates.

## Documentation

- [User and developer guide](TASTYBITES_DOCUMENTATION.md)
- [Fix log and change record](TASTYBITES_FIX_LOG.md)

## Checks

Run these from the repository root when you change theme files:

```bash
php -l public/themes/tastybites/sidebar.php
lib/vendor/bin/phpcs --standard=phpcs-compatibility.xml -s public/themes/tastybites/sidebar.php
npm run test:e2e:tb:chromium -- --reporter=line
npm run test:e2e:tb:typecheck
```

## License

See [LICENSE](LICENSE).
