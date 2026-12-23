<?php

namespace Andremellow\Feedback\Livewire;

use Andremellow\Feedback\Actions\SetSending;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Services\AccessTokenService;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\SegmentService;
use Andremellow\Feedback\Support\FeedbackOverview;
use Andremellow\Feedback\Support\FeedbackReport;
use Andremellow\Feedback\Support\SendingConfiguration;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\WithPagination;

final class Overview extends PanelComponent
{
    use WithPagination;

    protected function ability(): FeedbackAbility
    {
        return FeedbackAbility::Sending;
    }

    public function turnOn(SetSending $sending): void
    {
        $sending->handle(true);
        $this->notice(__('feedback::panel.sending.turned_on'));
    }

    public function turnOff(SetSending $sending): void
    {
        $sending->handle(false);
        $this->notice(__('feedback::panel.sending.turned_off'));
    }

    public function render(
        FeedbackOverview $overview,
        FeedbackReport $report,
        SegmentService $segments,
        AccessTokenService $tokens,
        AuditService $audit,
        SendingConfiguration $configuration,
    ): View {
        $now = CarbonImmutable::now();

        return $this->page('overview', __('feedback::panel.nav.overview'), [
            'now' => $now,
            'overview' => $overview->read($now),
            'report' => $report->read($now),
            'segments' => $segments->all(),
            'tokens' => $tokens->forPanel($now),
            'lastRun' => $audit->lastFirstContact(),
            'missing' => $configuration->missing(),
            'receives' => $configuration->canReceive(),
        ]);
    }
}
