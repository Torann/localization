<?php

namespace Torann\Localization\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;
use Torann\Localization\LocaleManager;
use Torann\Localization\Middleware\Localization;

class LocalizationTest extends TestCase
{
    public function test_query_parameter_sets_the_locale_and_stores_it(): void
    {
        $request = $this->request('/?lang=es');

        $response = $this->handle($request);

        $this->assertSame('es', $response->getContent());
        $this->assertSame('es', Carbon::getLocale());
        $this->assertSame('es', $request->session()->get('locale'));
    }

    public function test_post_input_sets_the_locale(): void
    {
        $request = $this->request('/', method: 'POST', parameters: ['lang' => 'es']);

        $response = $this->handle($request);

        $this->assertSame('es', $response->getContent());
        $this->assertSame('es', $request->session()->get('locale'));
    }

    public function test_unsupported_query_parameter_is_ignored(): void
    {
        $request = $this->request('/?lang=fr');

        $response = $this->handle($request);

        $this->assertSame('en', $response->getContent());
        $this->assertNull($request->session()->get('locale'));
    }

    public function test_session_locale_is_used_when_the_request_does_not_ask(): void
    {
        $request = $this->request('/', session: ['locale' => 'es']);
        $request->headers->set('Accept-Language', 'en');

        $response = $this->handle($request);

        $this->assertSame('es', $response->getContent());
    }

    public function test_unsupported_session_locale_is_ignored(): void
    {
        $request = $this->request('/', session: ['locale' => 'fr']);

        $response = $this->handle($request);

        $this->assertSame('en', $response->getContent());
    }

    public function test_accept_language_selects_a_supported_locale(): void
    {
        $request = $this->request('/');
        $request->headers->set('Accept-Language', 'es-MX,es;q=0.9,en;q=0.8');

        $response = $this->handle($request);

        $this->assertSame('es', $response->getContent());
        $this->assertNull($request->session()->get('locale'));
    }

    public function test_unmatched_accept_language_uses_the_application_locale(): void
    {
        config(['app.locale' => 'es']);
        $this->app->forgetInstance(LocaleManager::class);

        $request = $this->request('/');
        $request->headers->set('Accept-Language', 'fr-FR,fr;q=0.9');

        $response = $this->handle($request);

        $this->assertSame('es', $response->getContent());
        $this->assertNull($request->session()->get('locale'));
    }

    public function test_accept_language_can_be_disabled(): void
    {
        config(['localization.use_accept_language_header' => false]);
        $this->app->forgetInstance(LocaleManager::class);

        $request = $this->request('/');
        $request->headers->set('Accept-Language', 'es-MX,es;q=0.9');

        $response = $this->handle($request);

        $this->assertSame('en', $response->getContent());
        $this->assertNull($request->session()->get('locale'));
    }

    public function test_query_parameter_overrides_the_session_and_header(): void
    {
        $request = $this->request('/?lang=en', session: ['locale' => 'es']);
        $request->headers->set('Accept-Language', 'es');

        $response = $this->handle($request);

        $this->assertSame('en', $response->getContent());
        $this->assertSame('en', $request->session()->get('locale'));
    }

    public function test_localized_url_sets_the_query_parameter_on_the_current_host(): void
    {
        $this->request('https://account.example.com/billing?tab=1');

        $url = localization()->getLocalizedURL(null, 'es', ['nav']);

        $this->assertSame(
            'https://account.example.com/billing/nav?tab=1&lang=es',
            $url,
        );
    }

    public function test_localized_url_keeps_the_host_and_fragment_of_an_absolute_url(): void
    {
        $this->assertSame(
            'https://account.example.com/billing?tab=1&lang=es#invoices',
            localize_url('https://account.example.com/billing?tab=1#invoices', 'es'),
        );
    }

    public function test_localized_url_replaces_an_existing_locale_parameter(): void
    {
        $request = $this->request('http://localhost/billing?lang=en&tab=1');
        $this->app->instance('request', $request);
        $this->app->instance(Request::class, $request);

        $this->assertSame(
            'http://localhost/billing?lang=es&tab=1',
            localize_url('http://localhost/billing?lang=en&tab=1', 'es'),
        );
    }

    public function test_subdomain_sets_the_locale(): void
    {
        $request = $this->request('https://es.example.com/');

        $response = $this->handle($request);

        $this->assertSame('es', $response->getContent());
    }

    public function test_mapped_host_sets_the_locale(): void
    {
        $this->useLocalizationConfig([
            'hosts' => [
                'www.example.es' => 'es',
                'www.example.com' => 'en',
            ],
        ]);

        $request = $this->request('https://www.example.es/');
        $request->headers->set('Accept-Language', 'en');

        $response = $this->handle($request);

        $this->assertSame('es', $response->getContent());
    }

    public function test_query_parameter_overrides_a_mapped_host(): void
    {
        $this->useLocalizationConfig([
            'hosts' => [
                'www.example.com' => 'en',
            ],
        ]);

        $request = $this->request('https://www.example.com/?lang=es');

        $response = $this->handle($request);

        $this->assertSame('es', $response->getContent());
    }

    public function test_localized_url_uses_a_mapped_host(): void
    {
        $this->useLocalizationConfig([
            'url_driver' => 'subdomain',
            'hosts' => [
                'www.example.es' => 'es',
                'www.example.com' => 'en',
            ],
        ]);
        $this->request('https://www.example.com/billing?tab=1');

        $this->assertSame(
            'https://www.example.es/billing?tab=1',
            localization()->getLocalizedURL(null, 'es'),
        );
    }

    public function test_localized_url_keeps_multipart_domains_and_the_port(): void
    {
        $this->useLocalizationConfig([
            'url_driver' => 'subdomain',
            'hosts' => [],
        ]);
        $this->request('https://www.example.co.uk:8443/billing?tab=1');

        $this->assertSame(
            'https://es.example.co.uk:8443/billing?tab=1',
            localization()->getLocalizedURL(null, 'es'),
        );
        $this->assertSame(
            'https://example.co.uk:8443/billing?tab=1',
            localization()->getLocalizedURL(null, false),
        );
    }

    public function test_query_driver_keeps_the_host_when_a_host_map_exists(): void
    {
        $this->useLocalizationConfig([
            'url_driver' => 'query',
            'hosts' => [
                'www.example.es' => 'es',
            ],
        ]);
        $this->request('https://www.example.com/billing');

        $this->assertSame(
            'https://www.example.com/billing?lang=es',
            localization()->getLocalizedURL(null, 'es'),
        );
    }

    public function test_accept_language_is_applied_on_the_current_host(): void
    {
        $this->useLocalizationConfig([
            'url_driver' => 'host',
            'hosts' => [
                'www.example.es' => 'es',
            ],
        ]);

        $request = $this->request('https://example.com/');
        $request->headers->set('Accept-Language', 'es-MX,es;q=0.9');

        $response = $this->handle($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('es', $response->getContent());
    }

    /**
     * @param array<string, mixed> $overrides
     */
    protected function useLocalizationConfig(array $overrides): void
    {
        config([
            'localization' => array_merge(config('localization'), $overrides),
        ]);

        $this->app->forgetInstance(LocaleManager::class);
    }

    protected function handle(Request $request): Response
    {
        $response = app(Localization::class)->handle(
            $request,
            fn () => response(app()->getLocale()),
        );

        $this->assertInstanceOf(Response::class, $response);

        return $response;
    }

    /**
     * @param array<string, mixed> $session
     * @param array<string, mixed> $parameters
     */
    protected function request(
        string $uri,
        array $session = [],
        string $method = 'GET',
        array $parameters = [],
    ): Request {
        $request = Request::create($uri, $method, $parameters);
        $store = $this->app['session']->driver();

        if ($store->isStarted() === false) {
            $store->start();
        }

        foreach ($session as $key => $value) {
            $store->put($key, $value);
        }

        $request->setLaravelSession($store);
        $this->app->instance('request', $request);
        $this->app->instance(Request::class, $request);

        return $request;
    }
}
