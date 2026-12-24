<?php

namespace Andremellow\Feedback\Support;

use Andremellow\Feedback\Data\PanelItem;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;

/** The screens of the panel, with the address and whether each one is open. */
final readonly class PanelNavigation
{
    public function __construct(private Config $config, private Router $router) {}

    /** @return list<PanelItem> */
    public function items(): array
    {
        if (! $this->config->get('feedback.panel.enabled')) {
            return [];
        }

        return [
            $this->item('overview', 'feedback.panel.overview', 'feedback.panel.overview'),
            $this->item('conversations', 'feedback.panel.conversations', 'feedback.panel.conversation*'),
            $this->item('approvals', 'feedback.panel.approvals', 'feedback.panel.approvals'),
            $this->item('templates', 'feedback.panel.templates', 'feedback.panel.template*'),
        ];
    }

    public function embedded(): bool
    {
        $layout = $this->config->get('feedback.panel.layout');

        return is_string($layout) && $layout !== '';
    }

    private function item(string $key, string $route, string $active): PanelItem
    {
        return new PanelItem(
            key: $key,
            label: __('feedback::panel.nav.'.$key),
            route: $route,
            url: $this->router->has($route) ? route($route) : '',
            active: Route::currentRouteNamed($active),
        );
    }
}
