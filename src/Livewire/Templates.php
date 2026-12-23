<?php

namespace Andremellow\Feedback\Livewire;

use Andremellow\Feedback\Data\SegmentDefinition;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Services\SegmentService;
use Andremellow\Feedback\Services\TemplateService;
use Illuminate\Contracts\View\View;
use Livewire\WithPagination;

final class Templates extends PanelComponent
{
    use WithPagination;

    protected function ability(): FeedbackAbility
    {
        return FeedbackAbility::Publish;
    }

    public function render(TemplateService $templates, SegmentService $segments): View
    {
        $groups = array_filter($segments->all(), fn (SegmentDefinition $segment): bool => $segment->templateKey !== null);

        return $this->page('templates', __('feedback::panel.nav.templates'), [
            'templates' => $templates->listForPanel(),
            'groups' => $groups,
            // The same search the first contact makes, so a missing text shows up before it fails.
            'without' => array_filter($groups, fn (SegmentDefinition $segment): bool => $templates->publishedFor((string) $segment->templateKey, null) === null),
        ]);
    }
}
