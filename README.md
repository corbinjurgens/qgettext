# QGetText

A Laravel gettext maintainer with PHP, JavaScript and Blade scanners and an
interactive merge workflow that detects renamed source strings.

Most Laravel gettext packages either skip rename detection or stop at PHP
files. QGetText scans `.php`, `.blade.php`, `.js` and `.ts`, then on `sync`
walks you through any new strings and offers to remap them onto an existing
translation when they look like a renamed version.

## Installation

```bash
composer require corbinjurgens/qgettext
```

The service provider and `QGetText` facade are auto-registered via Laravel
package discovery.

Publish the config:

```bash
php artisan vendor:publish --tag=qgettext-config
```

You do not need any middleware to set the locale. The package binds on first
use and listens for `LocaleUpdated` events afterwards.

## Configuration

The published `config/qgettext.php` covers:

- `mode` — `EMULATED_MODE` (default, PHP-only) or `NATIVE_MODE` (uses the
  PHP `gettext` extension; requires the locale installed on the server)
- `path` — absolute path to the locale directory; layout below
- `source_locale` / `locales` / `domains`
- `scan.in` — directories to scan
- `scan.mapping` — function names in your code mapped to the gettext functions
  they imitate (defaults to `t`, `n`, `p`, `d`, `dn`, `dp`, `np`, `dnp`, `noop`)

Locale directory layout:

```
<path>/base/<domain>.po              Master po files (the merge source)
<path>/<locale>/LC_MESSAGES/         Per-locale po and mo files
```

If you need to translate Laravel's app locale (e.g. `en`) to a gettext locale
(e.g. `en_US`), set a custom getter in a service provider:

```php
\Corbinjurgens\QGetText\QGetTextContainer::$localeGetter = function ($locale) {
    return \LaravelLocalization::getSupportedLocales()[$locale]['regional'];
};
```

## Usage in code

Use the helper functions installed by this package, or call the facade:

```php
echo t('Hello');                                 // gettext
echo n('%d apple', '%d apples', $count, $count); // ngettext + sprintf
echo p('button', 'Save');                        // pgettext
echo d('emails', 'Welcome');                     // dgettext

QGetText::gettext('Hello');
```

Helpers only run `sprintf` when extra arguments are passed, so literal `%`
characters in untranslated strings are safe.

## Maintaining translations

```bash
php artisan gettext scan      # scan source, write/update master po files
php artisan gettext sync      # interactive merge, detect renamed strings
php artisan gettext dump      # compile per-locale po files to mo
```

Typical workflow:

1. Migrate any existing translations to gettext calls, e.g. `__('Hello')` ->
   `t('Hello')`.
2. Run `php artisan gettext sync`. New strings are added; if any new strings
   look like renames, you'll be prompted to map them onto an existing
   translation, preserving the previous translated text.
3. Translate the per-locale `.po` files as usual (Poedit, etc).
4. Run `php artisan gettext dump` to compile `.mo` files for runtime use.

## Tests

```bash
composer install
composer test
```

## Roadmap

A web editor / shared-storage upload flow is on the roadmap. The runtime
loader is built around it (the `path` layout maps cleanly onto an upload
target), but the editor itself is not part of this release.

## License

MIT
