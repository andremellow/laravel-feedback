<?php

namespace Andremellow\Feedback\Mcp\Tools;

use Andremellow\Feedback\Enums\ToolName;
use Andremellow\Feedback\Models\TemplateVersion;
use Andremellow\Feedback\Services\TemplateService;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Lists the published texts of the automatic messages, with their markers. Only an administrator can write or publish one.')]
final class ListPublishedTemplates extends FeedbackTool
{
    public function __construct(private readonly TemplateService $templates) {}

    protected function tool(): ToolName
    {
        return ToolName::ListPublishedTemplates;
    }

    protected function answer(Request $request): array
    {
        return ['templates' => $this->templates->published()->map(fn (TemplateVersion $version): array => [
            'key' => $version->template->key,
            'locale' => $version->template->locale,
            'channel' => $version->template->channel->value,
            'version' => $version->version,
            'subject' => $version->subject,
            'body' => $version->body,
        ])->all()];
    }
}
