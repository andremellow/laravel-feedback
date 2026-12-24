<?php

namespace Andremellow\Feedback\Livewire;

use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Support\PanelNavigation;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/** Every screen of the panel. The permission is checked on each request, also on the ones Livewire sends later. */
abstract class PanelComponent extends Component
{
    private Config $config;

    private PanelNavigation $navigation;

    private ?string $notice = null;

    abstract protected function ability(): FeedbackAbility;

    public function boot(Config $config, PanelNavigation $navigation): void
    {
        Gate::authorize($this->ability());
        $this->config = $config;
        $this->navigation = $navigation;
    }

    /** Shown once, in the answer to the action that just ran. */
    protected function notice(string $text): void
    {
        $this->notice = $text;
    }

    /** @param  array<string, mixed>  $data */
    protected function page(string $view, string $title, array $data = []): View
    {
        return view("feedback::panel.{$view}", [
            ...$data,
            'title' => $title,
            'notice' => $this->notice ?? session('feedback.notice'),
            'timezone' => (string) $this->config->get('feedback.timezone'),
            'embedded' => $this->navigation->embedded(),
            'panelItems' => $this->navigation->items(),
        ])->layout((string) ($this->config->get('feedback.panel.layout') ?? 'feedback::layouts.panel'), ['title' => $title]);
    }
}
