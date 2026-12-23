<?php

namespace Andremellow\Feedback\Mcp\Tools;

use Andremellow\Feedback\Actions\RunFirstContact as RunFirstContactAction;
use Andremellow\Feedback\Enums\ToolName;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[IsIdempotent]
#[Description('Queues the one automatic message of each person who fits a contacted group, within the limit of the day. While sending is off it only counts (mode "simulation"). Repeating it never writes to the same person twice.')]
final class RunFirstContact extends FeedbackTool
{
    public function __construct(private readonly RunFirstContactAction $run) {}

    public function schema(JsonSchema $schema): array
    {
        return ['segment_key' => $schema->string()->description('Key of one group from list_segments. Leave it out for all of them.')];
    }

    protected function tool(): ToolName
    {
        return ToolName::RunFirstContact;
    }

    protected function answer(Request $request): array
    {
        $segment = $request->validate(['segment_key' => ['nullable', 'string', 'max:64']])['segment_key'] ?? null;
        $result = $this->run->handle($segment);

        return [
            'mode' => $result->simulation ? 'simulation' : 'live',
            'queued' => $result->simulation ? 0 : $result->count,
            'would_queue' => $result->simulation ? $result->count : null,
            'skipped' => self::map($result->skipped),
            'groups_without_template' => $result->withoutTemplate,
            'stopped_by' => $result->stoppedBy,
        ];
    }
}
