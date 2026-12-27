# Creates a minimal synthetic Scriptlog-like Git repository for tests.
make_fixture_repo() {
    local repo="$1" f
    mkdir -p "$repo"
    (
        cd "$repo" || exit 1
        set -e
        local files=(
            index.php .htaccess robots.txt rss.php atom.php sitemap.php readme.html
            LICENSE.md README.md CHANGELOG.md config.sample.php env.sample.md
            comments-post.php fetch-comments.php terms-of-use.html openapi.json
            install/index.php admin/index.php admin/plugins/index.php
            admin/plugins/hello-world/plugin.php api/index.php
            bin/.htaccess bin/scriptlog bin/preload.php
            lib/main.php patches/intervention-image-php84.patch
            public/index.php public/cache/.htaccess public/cache/index.php
            public/cache/rate_limit/.htaccess public/log/.htaccess public/log/index.php
            public/log/unlock_attempts/.htaccess public/files/index.php
            public/themes/blog/index.php public/themes/valdur/index.php
            public/themes/valgus/index.php public/themes/tastybites/index.php
            public/themes/restoblog/index.php
            tests/SomeTest.php docs/readme.md
            AGENTS.md package.json deepshit.sh socrates-blade/README.md
            config.php .env
        )
        for f in "${files[@]}"; do
            mkdir -p "$(dirname "$f")"
            printf 'fixture %s\n' "$f" > "$f"
        done
        chmod 755 bin/scriptlog
        chmod 755 install/index.php
        cat > composer-runtime.json <<'JSON'
{ "name": "fixture/runtime", "description": "fixture", "license": "MIT",
  "require": {}, "config": { "vendor-dir": "lib/vendor" } }
JSON
        cp composer-runtime.json composer.json
        COMPOSER=composer-runtime.json composer update --no-interaction --no-install -q
        cp composer-runtime.lock composer.lock
        git init -q .
        git config user.email test@example.invalid
        git config user.name test
        git add -A
        git commit -qm fixture
    )
}
