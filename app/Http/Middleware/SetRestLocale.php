<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Traits\Localizable;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\Response;

final class SetRestLocale
{
    use Localizable;

    public function handle(Request $request, Closure $next): Response
    {
        $default = app()->getLocale();
        $locale = $this->preferredLocale($request, $default);
        $response = $locale === $default ? $next($request) : $this->withLocale($locale, fn () => $next($request));

        if ($response->isSuccessful()) {
            $response->headers->set('Content-Language', $locale);
        }

        return $response;
    }

    private function preferredLocale(Request $request, string $default): string
    {
        $supported = config('openbook.locales');
        $preferences = AcceptHeader::fromString($request->header('Accept-Language'));
        $languages = [];
        foreach ($preferences->all() as $item) {
            // Symfony sorts by quality and then by client order. Catalogues use base codes.
            $language = strtolower(explode('-', $item->getValue(), 2)[0]);
            if ($language === '*' || isset($supported[$language])) {
                $languages[$language] ??= $item->getQuality();
            }
        }

        // An implicit wildcard comes last, after all explicit preferences.
        $languages['*'] ??= 1;
        foreach ($languages as $language => $quality) {
            if ($quality <= 0) {
                continue;
            }
            if ($language !== '*') {
                return $language;
            }

            // Exclude explicitly ranked languages from the wildcard, even those with q=0.
            $remaining = array_diff_key($supported, $languages);
            if ($remaining === []) {
                continue;
            }

            $account = $request->user()->settings?->locale;
            if (isset($remaining[$account])) {
                return $account;
            }

            return isset($remaining[$default]) ? $default : array_key_first($remaining);
        }

        return $default;
    }
}
