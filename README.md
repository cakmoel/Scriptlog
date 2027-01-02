# Scriptlog

**Empowering Your Personal Weblog**

[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE.md)
[![PHP Version](https://img.shields.io/badge/PHP-7.4%2B-777BB4.svg)](https://www.php.net/)
[![MySQL Version](https://img.shields.io/badge/MySQL-5.7%2B-4479A1.svg)](https://www.mysql.com/)
[![MariaDB Version](https://img.shields.io/badge/MariaDB-10.3%2B-003545.svg)](https://mariadb.org/)
[![Tests](https://github.com/cakmoel/Scriptlog/actions/workflows/tests.yml/badge.svg)](https://github.com/cakmoel/Scriptlog/actions/workflows/tests.yml)
![Scriptlog logo](assets/scriptlog-horizontal-banner.jpeg)

---

Scriptlog is a free and open-source PHP blog software designed to be simple, private, and secure. It powers personal weblogs without the overhead of a full-scale Content Management System - a fast, minimal, and modular foundation for sharing your stories and thoughts.

## Project Overview

Scriptlog is not designed to replace full-scale CMS frameworks. Instead, it is meticulously engineered to:
- Power personal weblogs that do not require a heavy CMS.
- Provide a secure foundation for blogging with modern security practices.
- Run fast with minimal overhead.

### Core Technologies
- **Backend:** PHP
- **Database:** MySQL 5.7+ / MariaDB 10.3+
- **Architecture:** Multi-layered MVC-like (`Request` -> `Bootstrap` -> `Dispatcher` -> `Controller` -> `Service` -> `DAO` -> `Database`)
- **Security:** Laminas (Escaper, Crypt), Defuse PHP Encryption, voku Anti-XSS, HTMLPurifier.

## Requirements

Ensure your hosting environment meets the following requirements:
- **PHP:** >=7.4 (8.3+ recommended runtime; with extensions: `pdo`, `pdo_mysql`, `mbstring`, `iconv`, `fileinfo`, `gd`, `curl`, `openssl`, `json`)
- **Web Server:** Apache (with `mod_rewrite` enabled) or Nginx
- **Database:** MySQL 5.7+ or MariaDB 10.3+
- **Composer:** Latest (required only for the developer installation option below)

## Installation

Scriptlog can be installed in two ways. Choose the option that matches your situation.

The application is served from the project root: `index.php` is the public front controller and `admin/index.php` is the admin entry point.

### Option A: Install from a ZIP file (for non-technical users)

This option does not require Git or Composer. You need a web hosting account or a server that meets the requirements above.

1. **Download Scriptlog**
   - Download the latest release ZIP from the official website: [https://scriptlog.my.id](https://scriptlog.my.id)
   - Or download the latest release from GitHub: [https://github.com/cakmoel/Scriptlog/releases/latest](https://github.com/cakmoel/Scriptlog/releases/latest) (open the latest release and download the `.zip` file from the Assets section)

2. **Upload and extract the ZIP on your server**
   - Upload the ZIP file itself to your web server document root (for example, `public_html`, `htdocs`, or the folder your domain points to) using your hosting File Manager or an FTP/SFTP client.
   - Extract the ZIP **on the server** with File Manager (or your control panel's archive extractor). Extracting on the server preserves the directory modes stored in the ZIP.
   - Uploading the ZIP file itself and extracting it on the server is preferred. If you must extract on your desktop and upload the extracted files over FTP, directory modes and file ownership may be lost. Use FTP only as a last resort, then repair the permissions on the server (see "Fix directory permissions after an FTP upload" below).
   - Make sure `index.php`, the `admin/` folder, the `lib/` folder, and the other project files end up directly in that document root.
   - The ZIP ships canonical writable directories with mode `775` and every other directory with `755` (never `777`).

### Fix directory permissions after an FTP upload

If you extracted the ZIP on your desktop and uploaded the files over FTP, the web server user may not own the files, and directory modes may have been lost. The web server user must be able to write to the runtime directories so Scriptlog can create `config.php`, `.env`, cache files, and uploads.

Run these commands from your project path. Replace `/path/to/your-project` with your actual path.

**Debian / Ubuntu** (web server user: `www-data`)
```bash
cd /path/to/your-project
sudo chown -R www-data:www-data .
find . -type d -exec chmod 755 {} +
find . -type f -exec chmod 644 {} +
```

**RHEL / CentOS / AlmaLinux / Rocky Linux / Fedora** (web server user: `apache`)
```bash
cd /path/to/your-project
sudo chown -R apache:apache .
find . -type d -exec chmod 755 {} +
find . -type f -exec chmod 644 {} +
```

**Arch Linux** (web server user: `http`)
```bash
cd /path/to/your-project
sudo chown -R http:http .
find . -type d -exec chmod 755 {} +
find . -type f -exec chmod 644 {} +
```

**openSUSE** (web server user: `wwwrun`)
```bash
cd /path/to/your-project
sudo chown -R wwwrun:www .
find . -type d -exec chmod 755 {} +
find . -type f -exec chmod 644 {} +
```

**Is this the complete solution?**
These commands make the web server user the owner of all files, set every directory to `755`, and set every file to `644`. That lets the web server read and write the files it owns.

Additional steps match Scriptlog's permission contract:

1. Make the canonical writable directories group-writable (`775`), not `755`, so the web server can write to them:
```bash
find . -type d \( -path './public/cache*' -o -path './public/log*' -o -path './public/files*' -o -path './public/themes*' -o -path './admin/plugins*' \) -exec chmod 775 {} +
```

After installation, restrict the generated configuration files (`chmod 640 config.php .env`, see step 6 "Secure the installation").

Never use `777` on any directory or file.

The installer also attempts automatic repair when you open `/install/`, but it cannot change ownership if the PHP process does not own the files. If the installer reports that repair failed, ask your host to set ownership to the web server user and directory mode `775` (never `777`).

3. **Create a database**
   - In your hosting control panel (for example, cPanel, Plesk, or phpMyAdmin), create a new empty MySQL or MariaDB database.
   - Create a database user and grant it full access to that database.
   - Note the database name, database username, database password, host (usually `localhost`), and port (usually `3306`). You will enter these values in the installer.

4. **Folder permissions (automatic repair)**
   The installer automatically creates any missing runtime directories and repairs permissions to `755`/`775` (it never sets `777`). Writable runtime directories include:
   - `public/cache`, `public/cache/rate_limit`
   - `public/log`, `public/log/unlock_attempts`
   - `public/files`, `public/files/pictures/{large,medium,small}`, `public/files/audio`, `public/files/video`, `public/files/docs`
   - `public/files/cache`, `public/files/cache/{dotenv,htmlpurifier,sanitize,scheduled,sessions,translations}`
   - `public/themes`
   - `admin/plugins`

   The application root and `install/` also need to be writable by the web server during installation so `config.php`/`.env` can be written and the installer can lock itself after setup. If the installer reports that automatic repair failed, the web server user likely does not own the extracted files (for example, you extracted as one user but PHP runs as another). Extract the ZIP on the server through File Manager, or ask your host to set ownership to the web server user and directory mode `775` (never `777`).

5. **Run the installer**
   - Open your website in a browser and go to `/install/` (for example, `https://your-domain.com/install/`).
   - If `config.php` does not exist yet, Scriptlog will also redirect you to the installer automatically.
   - Follow the wizard steps:
     - **Step 1: Requirements**: confirms your server meets the requirements.
     - **Step 2: Preferences**: set basic site preferences.
     - **Step 3: Database**: enter your database connection details.
     - **Step 4: Account**: create your administrator account.
   - After you complete the wizard, Scriptlog writes `config.php` and `.env`, creates the database tables, and redirects you to the finish page.

6. **Secure the installation (important)**
   - Delete the `install/` directory from your server after installation is complete.
   - The installer writes `config.php` and `.env` with mode `640` when the host allows it. If your server allows it, verify or restrict them manually:
     ```bash
     chmod 640 config.php .env
     ```

7. **Log in**
   - Admin panel: `https://your-domain.com/admin/`
   - Sign in with the administrator account you created in the installer.

### Option B: Install from source (for developers)

This option is for developers who want to work with the source code, run tests, or contribute changes. It requires Git and Composer. All commands below run from the project root.

1. **Clone the repository**
   ```bash
   git clone https://github.com/cakmoel/Scriptlog.git
   cd Scriptlog
   ```

2. **Install dependencies**
   ```bash
   composer install
   ```
   > **Note:** Composer's `platform.php` config locks dependency resolution to PHP 7.4, keeping every package installable and runnable on PHP 7.4 through the current 8.x releases. The codebase itself stays PHP 7.4 backwards compatible, so nothing breaks on older PHP versions.

3. **Set permissions**
   ```bash
   # Writable runtime directories (directories 775, never 777)
   chmod -R 775 public/cache public/log public/files public/themes admin/plugins
   ```
   > **Note:** Adjust ownership if needed. The web server user (for example, `www-data`) must be able to write to those runtime directories and, during installation, to the application root and `install/`. The installer creates missing runtime subdirectories and repairs permissions to `775` automatically when it can.

4. **Create a database**
   Create a new empty MySQL or MariaDB database (use `utf8mb4_general_ci` collation).

5. **Run the installer**
   Navigate to `/install/` in your web browser and follow the wizard:
   - **Step 1: Requirements**: confirms your server meets the requirements.
   - **Step 2: Preferences**: set basic site preferences.
   - **Step 3: Database**: enter your database connection details.
   - **Step 4: Account**: create your administrator account.

   After you complete the wizard, Scriptlog writes `config.php` and `.env`, creates the database tables, and redirects you to the finish page.

6. **Cleanup (important)**
   For security purposes, delete the `install/` directory immediately after installation is complete.

   If your server allows it, restrict access to the generated configuration files (`chmod 640 config.php .env`).

### Configuration Files

After installation, the following configuration files are generated:

| File | Purpose |
|------|---------|
| `config.php` | Main configuration with `$_ENV` fallbacks |
| `.env` | Environment variables (auto-generated) |
| `../storage/keys/[random_filename].php` | Defuse encryption key for authentication cookies (kept outside the web root) |

## Configuration

Scriptlog supports both `.env` and `config.php` files for configuration. During installation, both files are automatically generated in the project root and kept in sync.

### config.php Structure

```php
<?php
return [
    'db' => [
        'host' => $_ENV['DB_HOST'] ?? 'localhost',
        'user' => $_ENV['DB_USER'] ?? '',
        'pass' => $_ENV['DB_PASS'] ?? '',
        'name' => $_ENV['DB_NAME'] ?? '',
        'port' => $_ENV['DB_PORT'] ?? '3306',
        'prefix' => $_ENV['DB_PREFIX'] ?? ''
    ],
    'app' => [
        'url'   => $_ENV['APP_URL'] ?? 'https://your-domain.com',
        'email' => $_ENV['APP_EMAIL'] ?? '',
        'key'   => $_ENV['APP_KEY'] ?? '',
        'defuse_key' => $_ENV['DEFUSE_KEY_PATH'] ?? '/var/www/your-project/storage/keys/[random_filename].php'
    ],
    'mail' => [
        'smtp' => [
            'host' => $_ENV['SMTP_HOST'] ?? '',
            'port' => $_ENV['SMTP_PORT'] ?? 587,
            'encryption' => $_ENV['SMTP_ENCRYPTION'] ?? 'tls',
            'username' => $_ENV['SMTP_USER'] ?? '',
            'password' => $_ENV['SMTP_PASS'] ?? '',
        ],
        'from' => [
            'email' => $_ENV['MAIL_FROM_ADDRESS'] ?? '',
            'name' => $_ENV['MAIL_FROM_NAME'] ?? 'Blogware'
        ]
    ],
    'os' => [
        'system_software' => $_ENV['SYSTEM_OS'] ?? 'Linux',
        'distrib_name'    => $_ENV['DISTRIB_NAME'] ?? 'Linux'
    ],
    'api' => [
        'allowed_origins' => $_ENV['CORS_ALLOWED_ORIGINS'] ?? 'https://your-domain.com'
    ],
];
```

## Running the Application

The project root is the web root (`index.php` is the front controller):

| Environment | URL |
|-------------|-----|
| **Public Site** | `http://your-domain/` |
| **Admin Panel** | `http://your-domain/admin/` |
| **API Endpoint** | `http://your-domain/api/v1/` |

## Directory Structure

```
Scriptlog/
|-- index.php                    # Public front controller
|-- config.php                   # Application configuration (generated by installer)
|-- .env                         # Environment variables (generated by installer)
|-- .htaccess                    # Apache rewrite and security rules
|-- robots.txt                   # Search engine directives
|-- rss.php / atom.php           # RSS and Atom feeds
|-- sitemap.php                  # XML sitemap
|-- readme.html                  # In-app readme (installation reference)
|-- assets/                      # Repository assets (mascot, graphics)
|
|-- admin/                       # Administration panel (admin/index.php)
|   |-- dashboard.php            # Dashboard
|   |-- posts.php                # Post management
|   |-- pages.php                # Page management
|   |-- users.php                # User management
|   |-- option-*.php             # Settings pages (general, mail, permalink, ...)
|   |-- plugins/                 # Installed plugins (each in its own folder)
|   |-- assets/                  # Admin assets
|   +-- ...                      # Other admin pages, UI assets, WYSIWYG editor
|
|-- api/                         # RESTful API entry point (/api/v1/)
|   +-- index.php
|
|-- install/                     # Installer wizard (DELETE after installation)
|   +-- include/                 # Installer helpers (dbtable.php, check-engine.php, ...)
|
|-- lib/                         # Core library
|   |-- main.php                 # Application bootstrap loader
|   |-- common.php               # Constants and shared functions
|   |-- controller/              # Request controllers (20 files)
|   |-- core/                    # Core classes (Bootstrap, Dispatcher, DbFactory, ...) (102 files)
|   |-- dao/                     # Data Access Objects (19 files)
|   |-- dto/                     # Data transfer objects
|   |-- handler/                 # Request and action handlers (13 files + admin commands)
|   |-- model/                   # Data models (9 files)
|   |-- service/                 # Business logic layer (24 files)
|   |-- utility/                 # Helper functions (224 files)
|   |-- validator/               # Input validation (5 files)
|   +-- vendor/                  # Composer dependencies
|
|-- public/                      # Public assets and generated files
|   |-- themes/                  # Theme templates (blog = default theme)
|   |-- files/                   # User uploads (pictures, audio, video, docs)
|   |-- cache/                   # Runtime cache
|   +-- log/                     # Log files
|
|-- docs/                        # Developer and user documentation
|   |-- dev-docs/                # Developer guides and API reference
|   +-- user-docs/               # End-user documentation
|
|-- tests/                       # PHPUnit test suite
|   |-- unit/                    # Unit tests
|   |-- core/                    # Core class tests
|   |-- service/                 # Service tests
|   |-- integration/             # Integration tests
|   |-- api/                     # API tests
|   |-- smoke/                   # Smoke tests
|   +-- fixtures/                # Test fixtures
|
+-- composer.json                # Dependencies and scripts
+-- phpunit.xml                  # PHPUnit configuration
+-- phpstan.neon                 # PHPStan static analysis configuration
+-- phpcs.xml                    # PHP_CodeSniffer configuration
+-- psalm.xml                    # Psalm static analysis configuration
```

> **SECURITY:** The Defuse encryption key is written to `../storage/keys/` - a sibling of the application root, outside the web root (see `generate_defuse_key()` in `install/include/setup.php`).

For detailed architecture and component documentation, see [DEVELOPER_GUIDE.md](docs/dev-docs/DEVELOPER_GUIDE.md).

## Development

Scriptlog adheres to **PSR-12** coding standards and uses **Conventional Commits**.

### Architecture

Scriptlog uses a **multi-layer architecture** designed for maintainability and scalability:

```
Request -> Front Controller -> Bootstrap -> Dispatcher -> Controller -> Service -> DAO -> Database
```

| Step | Component | Location |
|------|-----------|----------|
| 1 | **Front Controller** | `index.php` |
| 2 | **Bootstrap** | `lib/core/Bootstrap.php` |
| 3 | **Dispatcher** | `lib/core/Dispatcher.php` |
| 4 | **Controller** | `lib/controller/*` |
| 5 | **Service** | `lib/service/*` |
| 6 | **DAO** | `lib/dao/*` |
| 7 | **View** | `lib/core/View.php` |

### Adding New Features

When adding features, follow the layered implementation pattern:
1. **Database Table:** Add to `install/include/dbtable.php`
2. **DAO:** Create in `lib/dao/` (Database interactions)
3. **Service:** Create in `lib/service/` (Business logic)
4. **Controller:** Create in `lib/controller/` (Request handling)
5. **Routes:** Add to `lib/core/Bootstrap.php`

> **WARNING:** Never bypass the DAO layer when accessing the database. Always use prepared statements to prevent SQL injection.

### Key Commands

Run the following from the project root:
- **Run Tests:** `lib/vendor/bin/phpunit`
- **Static Analysis:** `lib/vendor/bin/phpstan analyse` (see [TESTING_GUIDE.md](docs/dev-docs/TESTING_GUIDE.md))

## Security Features

- **Authentication:** Custom secure session handler (`SessionMaker`) with remember-me tokens and session fingerprinting.
- **CSRF:** Protected via `csrf_defender` and form security utilities.
- **XSS:** Multi-layered prevention using `Anti-XSS` (voku) and `HTMLPurifier`.
- **Encryption:** Sensitive data encrypted using `defuse/php-encryption` with auto-generated keys.
- **Password Hashing:** Uses PHP's built-in `password_hash()` with bcrypt.
- **Access Control:** Role-based user levels with granular permissions.

### User Levels

| Level | Permissions |
|-------|-------------|
| **administrator** | USERS, IMPORT, PRIVACY, PLUGINS, THEMES, CONFIGURATION, PAGES, NAVIGATION, TOPICS, COMMENTS, MEDIALIB, REPLY, POSTS, DASHBOARD |
| **manager** | PLUGINS, THEMES, CONFIGURATION, PAGES, NAVIGATION, TOPICS, COMMENTS, MEDIALIB, REPLY, POSTS, DASHBOARD |
| **editor** | TOPICS, POSTS, DASHBOARD |
| **author** | COMMENTS, MEDIALIB, REPLY, POSTS, DASHBOARD |
| **contributor** | POSTS, DASHBOARD |
| **subscriber** | DASHBOARD only |

## Contributing

Contributions are welcome! Please read our [Contributing Guidelines](CONTRIBUTING.md) before submitting pull requests.

## Code of Conduct

Please read our [Code of Conduct](CODE_OF_CONDUCT.md) to keep our community approachable and respectable.

## Security

For security vulnerabilities, please read our [Security Policy](SECURITY.md) for responsible disclosure guidelines.

## License

Scriptlog is Open Source and Free PHP Blog Software licensed under the [MIT License](LICENSE.md).

---

*Thank you for creating with Scriptlog.*
