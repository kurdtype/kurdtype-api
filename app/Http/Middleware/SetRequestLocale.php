<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetRequestLocale
{
    /**
     * The languages the API speaks. The first one is the default.
     *
     * @var list<string>
     */
    private const array SUPPORTED_LOCALES = ['ckb', 'en'];

    /**
     * Answer in the language from Accept-Language, or Kurdish without one.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($request->getPreferredLanguage(self::SUPPORTED_LOCALES));

        return $next($request);
    }
}
