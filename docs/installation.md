# Installation

## Requirements

- WordPress 6.0 or newer
- PHP 8.2 or newer
- PHP extensions: `mbstring`, `json`, `openssl` (required); `Imagick` or `GD`
  (optional, for image processing — the plugin degrades gracefully without them)
- MySQL 5.7+ / MariaDB 10.3+

On activation the plugin runs an environment health check. If a requirement is
missing, activation is halted with an explanatory message rather than leaving a
broken install.

## Install from source (development)

```bash
git clone <repo> cerneo-ai-publisher
cd cerneo-ai-publisher
composer install
```

Symlink or copy the directory into `wp-content/plugins/` and activate it from
**Plugins → Installed Plugins**. Without a `vendor/` directory the plugin falls
back to a built-in autoloader for its own classes, but Composer dependencies
(Action Scheduler) require `composer install`.

## Background processing (recommended)

WP-Cron only fires on site traffic and is unreliable for long, ordered, paid
work. For reliable generation and scheduled publishing, disable WP-Cron and run a
real system cron.

Add to `wp-config.php`:

```php
define( 'DISABLE_WP_CRON', true );
```

Add a server cron entry (every minute):

```cron
* * * * * cd /path/to/wordpress && php wp-cron.php >/dev/null 2>&1
```

## Providing the API key via a constant (production)

Keep the provider key out of the database by defining it in `wp-config.php`:

```php
define( 'CERNEO_OPENAI_API_KEY', 'sk-...' );
```

When defined, the constant takes precedence and the settings field is disabled.

Optionally pin the secret-encryption key (otherwise it is derived from the site
salts):

```php
define( 'CERNEO_ENCRYPTION_KEY', 'a-long-random-string' );
```

## First-run setup

After activation, open **Cerneo AI Publisher → Settings** and:

1. Enter and test the provider API key (skip if set via constant).
2. Pick the default text and image models (fetched live from the provider).
3. Set the monthly budget cap.
4. Choose the default publish behaviour (Draft is recommended).
5. Confirm the affiliate-disclosure text.

## Uninstall & data

Deleting the plugin keeps all data by default. To remove tables, options, and
per-post meta on delete, enable **Settings → Advanced → Remove all data on
uninstall** first.
