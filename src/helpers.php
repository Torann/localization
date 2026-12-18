<?php

use Torann\Localization\LocaleManager;

if (! function_exists('localization')) {
    function localization(): LocaleManager
    {
        return app(LocaleManager::class);
    }
}

if (! function_exists('localize_url')) {
    /**
     * Returns a URL adapted to provided locale or current locale
     */
    function localize_url(
        ?string $url = null,
        ?string $locale = null,
        array $extra = [],
    ): string {
        return localization()->getLocalizedURL($url, $locale, $extra);
    }
}
