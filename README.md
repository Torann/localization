# Laravel Localization - Simplified

[![Build Status](https://app.travis-ci.com/Torann/localization.svg?branch=2.x)](https://app.travis-ci.com/Torann/localization)
[![Latest Stable Version](https://poser.pugx.org/torann/localization/v/stable.png)](https://packagist.org/packages/torann/localization)
[![Total Downloads](https://poser.pugx.org/torann/localization/downloads.png)](https://packagist.org/packages/torann/localization)
[![Patreon donate button](https://img.shields.io/badge/patreon-donate-yellow.svg)](https://www.patreon.com/torann)
[![Donate to this project using Flattr](https://img.shields.io/badge/flattr-donate-yellow.svg)](https://flattr.com/profile/torann)
[![Donate to this project using Paypal](https://img.shields.io/badge/Donate-PayPal-green.svg)](https://www.paypal.com/cgi-bin/webscr?cmd=_s-xclick&hosted_button_id=4CJA2A97NPYVU)

Localization for Laravel from a query parameter, the session, an Accept-Language header, a subdomain, or a mapped host.

## Table of Contents

- [Installation](#installation)
  - [Composer](#composer)
  - [Middleware](#middleware)
  - [Configuration](#configuration)
- [Determining Locale](#determining-locale)
- [Localized URLs](#localized-urls)
- [Methods](#methods)
- [Helpers](#helpers)
- [Upgrading from version 2](#upgrading-from-version-2)
- [License](#license)

## Installation

### Composer

```bash
composer require torann/localization
```

The service provider is discovered automatically.

### Middleware

Register `Torann\Localization\Middleware\Localization` on the `web` group, after the session middleware. The middleware is safe to run during HTTP tests. It skips Artisan and queue workers.

### Configuration

```bash
php artisan vendor:publish --provider="Torann\Localization\LocalizationServiceProvider" --tag=config
```

`config/localization.php` controls:

- `supported_locales` — locales the application can switch to. The `app.locale` value has to be one of them.
- `locale_parameter` — query parameter that switches locale. Defaults to `lang`, as in `?lang=es`.
- `use_accept_language_header` — negotiate from `Accept-Language` when the request did not already choose a locale.
- `url_driver` — `subdomain` (default), `host`, or `query`.
- `hosts` — map a full host to a locale, for example `'www.example.es' => 'es'`.

## Determining Locale

The middleware picks the first match:

1. A supported `locale_parameter` value on the request (`?lang=es`).
2. A subdomain that matches a supported locale (`es.example.com`).
3. The current host in the `hosts` map.
4. The locale returned by `getUserLocale()` (the session value `locale`, unless an application overrides this).
5. The `Accept-Language` header, when `use_accept_language_header` is true and a supported locale matches.
6. The application locale.

An explicit `?lang=` choice is stored in the session. A locale that came from the account, or from anywhere else the application resolves in `getUserLocale()`, is stored when it differs from the header or the application default. A header match is not written to the session, so the browser preference stays in effect until the visitor chooses a locale. The visitor stays on the host they requested.

`setLocale()` also sets the Carbon locale.

Extend the middleware to apply an account locale before the session:

```php
protected function getUserLocale(Request $request): ?string
{
    $locale = $request->user()?->locale;

    if (is_string($locale) && $this->getLocaleManager()->isSupported($locale)) {
        return $locale;
    }

    return parent::getUserLocale($request);
}
```

## Localized URLs

`getLocalizedURL()` follows `url_driver`:

- `subdomain` builds `es.example.com`. An existing locale label or `www` is removed first, and the rest of the host is kept, so `www.example.co.uk` becomes `es.example.co.uk`. The default locale has no locale label.
- `host` uses the `hosts` entry for that locale. An unmapped locale keeps the current host.
- `query` keeps the host and sets the locale query parameter.

If `hosts` contains the locale, `subdomain` and `host` both use that configured host. The `$extra` argument is appended as path segments.

## Methods

- `getDefaultLocale(): string`
- `getCurrentLocale(): string`
- `detectLocale(): string`
- `setLocale(?string $locale = null): string`
- `getLocales(): array`
- `getLocale(string $key, mixed $default = null): mixed`
- `getLocaleDirection(string $locale = 'current'): string`
- `getLocaleKeys(): array`
- `getLocaleParameter(): string`
- `getLocalizedURL(?string $url = null, mixed $locale = false, array $extra = []): string`
- `isSupported(mixed $key): bool`
- `getConfig(string $key, mixed $default = null): mixed`

`getLocalizedURL()` uses the driver described above. `false` uses the default locale, and `null` uses the current locale. `$extra` is appended as path segments.

## Helpers

#### `localization(): LocaleManager`

Returns the locale manager.

#### `localize_url(?string $url = null, ?string $locale = null, array $extra = []): string`

Returns the given URL localized with the configured driver.

## Upgrading from version 2

Version 3 applies the locale on the host the visitor opened. It no longer redirects them to a localized domain. A French speaker who opens `example.com` instead of `example.fr` stays on `example.com` and still receives French when the `Accept-Language` header matches a supported locale. Mapping `example.fr` in `hosts` selects French for that domain. Sending the visitor from one domain to the other is left to the application.

Also new in this version:

- A query parameter (`locale_parameter`, default `lang`) and the session can select the locale.
- `url_driver` controls `getLocalizedURL()`: `subdomain` (default), `host`, or `query`.
- A locale listed in `hosts` is used when building that locale's URL. Multi-part domains such as `example.co.uk` are kept, including the port.
- `setLocale()` sets the Carbon locale. An unsupported value falls back to the header or the application locale, not the first URL segment.
- An `Accept-Language` value that matches nothing uses the application locale.

### Signature changes

Methods now declare parameter and return types. A subclass that overrides one of these must use a compatible signature, or PHP will refuse to load the class.

## License

Localization is open-sourced software licensed under the BSD 2-Clause License.
