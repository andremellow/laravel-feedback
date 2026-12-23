<?php

namespace Andremellow\Feedback\Tests\Fixtures;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A middleware of the app that Livewire does not know, set by its short name as an app would. */
final class OfficeOnly
{
    public static bool $away = false;

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next, string $place): Response
    {
        abort_if(self::$away && $place === 'panel', 418);

        return $next($request);
    }
}
