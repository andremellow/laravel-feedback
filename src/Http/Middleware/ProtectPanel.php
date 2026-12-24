<?php

namespace Andremellow\Feedback\Http\Middleware;

use Andremellow\Feedback\Support\PanelNavigation;
use Andremellow\Feedback\Support\PanelStyles;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The panel shows addresses and has buttons that send mail: never in a cache, never inside another site. */
final class ProtectPanel
{
    public function __construct(private PanelNavigation $navigation, private PanelStyles $styles) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'same-origin');

        if (! $response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'DENY');
        }

        if ($this->navigation->embedded()) {
            $this->injectStyles($response);
        }

        return $response;
    }

    private function injectStyles(Response $response): void
    {
        $html = $response->getContent();

        if (! is_string($html) || ! str_contains($html, '</head>') || str_contains($html, 'data-feedback-styles')) {
            return;
        }

        $links = view('feedback::panel.styles', ['sheets' => $this->styles->sheets()])->render();
        $response->setContent(str_replace('</head>', $links.'</head>', $html));
    }
}
