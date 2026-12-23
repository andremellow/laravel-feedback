<?php

namespace Andremellow\Feedback\Mcp\Tools;

use Andremellow\Feedback\Data\SegmentDefinition;
use Andremellow\Feedback\Enums\ToolName;
use Andremellow\Feedback\Services\SegmentService;
use Andremellow\Feedback\Support\FeedbackReport;
use Carbon\CarbonImmutable;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Lists the groups the app declares: key, name, the rule in words, whether people in it are contacted by email or only counted, and how many people fit today by result and reason.')]
final class ListSegments extends FeedbackTool
{
    public function __construct(private readonly SegmentService $segments, private readonly FeedbackReport $report) {}

    protected function tool(): ToolName
    {
        return ToolName::ListSegments;
    }

    protected function answer(Request $request): array
    {
        $report = $this->report->read(CarbonImmutable::now());

        return [
            'segments' => array_values(array_map(fn (SegmentDefinition $segment): array => [
                'key' => $segment->key,
                'name' => $segment->label,
                'description' => $segment->description,
                'contact' => $segment->contact->value,
                'eligible' => $report['groups'][$segment->key]['eligible'] ?? 0,
                'report_only' => self::map($report['groups'][$segment->key]['report_only'] ?? []),
                'not_eligible' => self::map($report['groups'][$segment->key]['not_eligible'] ?? []),
            ], $this->segments->all())),
            'measured_at' => $report['measured_at'],
        ];
    }
}
