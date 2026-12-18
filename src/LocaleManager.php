<?php

namespace Torann\Localization;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Torann\Localization\Exceptions\SupportedLocalesNotDefined;
use Torann\Localization\Exceptions\UnsupportedLocaleException;

class LocaleManager
{
    protected array $config = [];

    protected string $defaultLocale;

    protected ?string $currentLocale = null;

    /**
     * @throws UnsupportedLocaleException
     * @throws SupportedLocalesNotDefined
     */
    public function __construct(array $config, string $defaultLocale)
    {
        $this->config = $config;
        $this->defaultLocale = $defaultLocale;

        $supportedLocales = $this->getLocales();

        if (empty($supportedLocales)) {
            throw new SupportedLocalesNotDefined;
        }

        if (isset($supportedLocales[$this->defaultLocale]) === false) {
            throw new UnsupportedLocaleException(
                'Laravel default locale is not in the supported_locales array.',
            );
        }
    }

    public function getDefaultLocale(): string
    {
        return $this->defaultLocale;
    }

    public function getCurrentLocale(): string
    {
        return $this->currentLocale ?? $this->detectLocale();
    }

    /**
     * Locale implied by the Accept-Language header, or the application default.
     * This ignores a locale already applied with setLocale().
     */
    public function detectLocale(): string
    {
        if ($this->getConfig('use_accept_language_header', true)) {
            return $this->negotiateFromHeader() ?? $this->defaultLocale;
        }

        return $this->defaultLocale;
    }

    public function clear(): void
    {
        $this->currentLocale = null;
    }

    public function setLocale(?string $locale = null): string
    {
        if ($this->isSupported($locale) === false) {
            $locale = $this->detectLocale();
        }

        $this->currentLocale = $locale;

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $locale;
    }

    public function getLocales(): array
    {
        return $this->getConfig('supported_locales', []);
    }

    public function getLocale(string $key, mixed $default = null): mixed
    {
        $key = preg_replace('/^current/i', $this->getCurrentLocale(), $key) ?? $key;

        return Arr::get($this->getLocales(), $key, $default);
    }

    public function getLocaleDirection(string $locale = 'current'): string
    {
        $dir = $this->getLocale("{$locale}.dir");

        if (empty($dir)) {
            $dir = match ($this->getLocale("{$locale}.script")) {
                'Arab', 'Hebr', 'Mong', 'Tfng', 'Thaa' => 'rtl',
                default => 'ltr',
            };
        }

        return $dir;
    }

    public function getLocaleKeys(): array
    {
        return array_keys($this->getLocales());
    }

    public function getLocaleParameter(): string
    {
        $parameter = $this->getConfig('locale_parameter', 'lang');

        return is_string($parameter) && $parameter !== '' ? $parameter : 'lang';
    }

    public function urlDriver(): string
    {
        $driver = $this->getConfig('url_driver', 'subdomain');

        return in_array($driver, ['subdomain', 'host', 'query'], true) ? $driver : 'subdomain';
    }

    public function localeForHost(string $host): ?string
    {
        $hosts = $this->hosts();
        $host = strtolower($host);

        foreach ($hosts as $mappedHost => $locale) {
            if (is_string($mappedHost) && strtolower($mappedHost) === $host && $this->isSupported($locale)) {
                return $locale;
            }
        }

        return null;
    }

    public function hostForLocale(string $locale): ?string
    {
        foreach ($this->hosts() as $mappedHost => $mappedLocale) {
            if ($mappedLocale === $locale && is_string($mappedHost) && $mappedHost !== '') {
                return $mappedHost;
            }
        }

        return null;
    }

    /**
     * @param mixed $locale false uses the default locale, null uses the current locale
     */
    public function getLocalizedURL(
        ?string $url = null,
        mixed $locale = false,
        array $extra = [],
    ): string {
        if ($locale === null) {
            $locale = $this->getCurrentLocale();
        }

        if ($this->isSupported($locale) === false) {
            $locale = $this->getDefaultLocale();
        }

        $parts = parse_url($url ?: $this->request()->getRequestUri());

        if ($parts === false) {
            $parts = [];
        }

        $query = [];

        if (isset($parts['query']) && is_string($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        $currentHost = (isset($parts['host']) && is_string($parts['host']))
            ? $parts['host']
            : $this->request()->getHost();

        $host = $this->hostForUrl($locale, $currentHost);

        if ($this->urlDriver() === 'query') {
            $query[$this->getLocaleParameter()] = $locale;
        }

        $path = (isset($parts['path']) && is_string($parts['path']) && $parts['path'] !== '')
            ? $parts['path']
            : '/';

        foreach ($extra as $value) {
            if (is_scalar($value) && (string) $value !== '') {
                $path = rtrim($path, '/') . '/' . rawurlencode((string) $value);
            }
        }

        $built = $path . ($query === [] ? '' : '?' . http_build_query($query));

        if (isset($parts['fragment']) && is_string($parts['fragment']) && $parts['fragment'] !== '') {
            $built .= '#' . $parts['fragment'];
        }

        $scheme = (isset($parts['scheme']) && is_string($parts['scheme']))
            ? $parts['scheme']
            : $this->request()->getScheme();

        $port = $this->portFor($parts);
        $portSuffix = $port === null ? '' : ':' . $port;

        return "{$scheme}://{$host}{$portSuffix}{$built}";
    }

    public function isSupported(mixed $key): bool
    {
        return is_string($key) && $key !== '' && array_key_exists($key, $this->getLocales());
    }

    public function getConfig(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->config, $key, $default);
    }

    protected function negotiateFromHeader(): ?string
    {
        $languages = $this->request()->getLanguages();

        if ($languages === []) {
            return null;
        }

        $supported = [];

        foreach ($this->getLocaleKeys() as $locale) {
            $supported[str_replace('-', '_', $locale)] = $locale;
        }

        foreach ($languages as $language) {
            if (isset($supported[$language])) {
                return $supported[$language];
            }

            $primary = explode('_', $language)[0];

            if (isset($supported[$primary])) {
                return $supported[$primary];
            }
        }

        return null;
    }

    protected function hostForUrl(string $locale, string $currentHost): string
    {
        if ($this->urlDriver() === 'query') {
            return $currentHost;
        }

        $mapped = $this->hostForLocale($locale);

        if (is_string($mapped)) {
            return $mapped;
        }

        if ($this->urlDriver() === 'host') {
            return $currentHost;
        }

        return $this->applySubdomain($locale, $currentHost);
    }

    protected function applySubdomain(string $locale, string $host): string
    {
        $labels = explode('.', $host);

        if (count($labels) > 1 && ($this->isSupported($labels[0]) || strcasecmp((string) $labels[0], 'www') === 0)) {
            array_shift($labels);
        }

        $base = implode('.', $labels);

        if ($base === '') {
            return $host;
        }

        if ($locale === $this->defaultLocale) {
            return $base;
        }

        return $locale . '.' . $base;
    }

    /**
     * @return array<string, mixed>
     */
    protected function hosts(): array
    {
        $hosts = $this->getConfig('hosts', []);

        return is_array($hosts) ? $hosts : [];
    }

    /**
     * @param array<string, mixed> $parts
     */
    protected function portFor(array $parts): ?int
    {
        if (isset($parts['port'])) {
            return (int) $parts['port'];
        }

        if (isset($parts['host'])) {
            return null;
        }

        $port = $this->request()->getPort();
        $scheme = $this->request()->getScheme();

        if (($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)) {
            return null;
        }

        return (int) $port;
    }

    protected function request(): Request
    {
        return app(Request::class);
    }
}
