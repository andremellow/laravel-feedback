<?php

namespace Andremellow\Feedback\Http\Controllers;

use Andremellow\Feedback\Support\PanelStyles;
use Illuminate\Http\Response;

/** The default look of the panel. The host does not have to publish or build it. */
final readonly class PanelStylesheetController
{
    public function __construct(private PanelStyles $styles) {}

    public function __invoke(): Response
    {
        return response($this->styles->defaultCss(), 200, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
