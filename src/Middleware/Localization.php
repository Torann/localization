<?php

namespace Torann\Localization\Middleware;

use Closure;
use Illuminate\Http\Request;
use Torann\Localization\LocaleManager;

class Localization
{
    protected ?LocaleManager $localeManager = null;

    public function handle(Request $request, Closure $next): mixed
    {
        // Artisan and queue workers have no visitor to localize. Tests boot
        // the HTTP stack from the console and still need the middleware to run.
        if ($this->runningInConsole() && app()->environment('testing') === false) {
            return $next($request);
        }

        // Drop a locale applied for a previous request in this process.
        $this->getLocaleManager()->clear();

        $this->setUserLocale($this->determineLocale($request), $request);

        return $next($request);
    }

    protected function runningInConsole(): bool
    {
        return app()->runningInConsole();
    }

    protected function determineLocale(Request $request): string
    {
        return $this->explicitLocale($request) ?? $this->getLocaleManager()->detectLocale();
    }

    protected function explicitLocale(Request $request): ?string
    {
        return $this->requestedLocale($request)
            ?? $this->subdomainLocale($request)
            ?? $this->mappedHostLocale($request)
            ?? $this->getUserLocale($request);
    }

    protected function requestedLocale(Request $request): ?string
    {
        $locale = $request->input($this->getLocaleManager()->getLocaleParameter());

        return $this->getLocaleManager()->isSupported($locale) ? $locale : null;
    }

    protected function subdomainLocale(Request $request): ?string
    {
        $label = explode('.', $request->getHost())[0] ?? '';

        return $this->getLocaleManager()->isSupported($label) ? $label : null;
    }

    protected function mappedHostLocale(Request $request): ?string
    {
        return $this->getLocaleManager()->localeForHost($request->getHost());
    }

    protected function getUserLocale(Request $request): ?string
    {
        if ($request->hasSession() === false) {
            return null;
        }

        $locale = $request->session()->get('locale');

        return $this->getLocaleManager()->isSupported($locale) ? $locale : null;
    }

    protected function setUserLocale(string $locale, Request $request): void
    {
        if ($request->hasSession() && $this->shouldStoreLocale($locale, $request)) {
            $request->session()->put('locale', $locale);
        }

        $this->setLocale($locale);
    }

    protected function shouldStoreLocale(string $locale, Request $request): bool
    {
        if ($request->session()->get('locale') === $locale) {
            return false;
        }

        // An explicit ?lang= choice is remembered even when it matches the header.
        if ($this->requestedLocale($request) !== null) {
            return true;
        }

        // A session is written when the resolved locale differs from what the
        // header or application default would have chosen on its own.
        return $locale !== $this->getLocaleManager()->detectLocale();
    }

    protected function setLocale(string $locale): void
    {
        $this->getLocaleManager()->setLocale($locale);
    }

    protected function getLocaleManager(): LocaleManager
    {
        if ($this->localeManager === null) {
            $this->localeManager = app(LocaleManager::class);
        }

        return $this->localeManager;
    }
}
