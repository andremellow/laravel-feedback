<?php

namespace Andremellow\Feedback\Data;

/** One entry of the panel, for the menu of the app. */
final readonly class PanelItem
{
    public function __construct(
        public string $key,
        public string $label,
        public string $route,
        public string $url,
        public bool $active,
    ) {}
}
