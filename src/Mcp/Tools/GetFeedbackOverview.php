<?php

namespace Andremellow\Feedback\Mcp\Tools;

use Andremellow\Feedback\Enums\ToolName;
use Andremellow\Feedback\Models\AccessToken;
use Andremellow\Feedback\Support\FeedbackOverview;
use Andremellow\Feedback\Support\FeedbackReport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Factory as Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Shows if sending is on, the numbers of each group and of its cuts, what waits for a person, how many automatic messages still fit today, the use of the mail quota, whether the quota needs attention, and in how many days this token expires. Group numbers may be a few minutes old.')]
final class GetFeedbackOverview extends FeedbackTool
{
    public function __construct(private readonly FeedbackOverview $overview, private readonly FeedbackReport $report, private readonly Auth $auth) {}

    protected function tool(): ToolName
    {
        return ToolName::GetFeedbackOverview;
    }

    protected function answer(Request $request): array
    {
        $now = CarbonImmutable::now();
        $token = $this->auth->guard()->user();
        $report = $this->report->read($now);

        return [
            ...$this->overview->read($now),
            'groups' => self::map($report['groups']),
            'groups_measured_at' => $report['measured_at'],
            'token_expires_in_days' => $token instanceof AccessToken ? (int) $now->diffInDays($token->expires_at) : null,
        ];
    }
}
