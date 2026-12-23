<?php

namespace Andremellow\Feedback\Mcp\Tools;

use Andremellow\Feedback\Enums\ToolName;
use Andremellow\Feedback\Models\Conversation;
use Andremellow\Feedback\Services\ConversationService;
use Andremellow\Feedback\Services\SegmentService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly]
#[Description('Lists the conversations waiting for a reply, the longest wait first, 20 per page. The draft tells if a proposal already waits for approval.')]
final class ListConversations extends FeedbackTool
{
    public function __construct(private readonly ConversationService $conversations, private readonly SegmentService $segments) {}

    public function schema(JsonSchema $schema): array
    {
        return ['page' => $schema->integer()->min(1)->description('Page, starting at 1.')];
    }

    protected function tool(): ToolName
    {
        return ToolName::ListConversations;
    }

    protected function answer(Request $request): array
    {
        $page = (int) ($request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:1000']])['page'] ?? 1);
        $segments = $this->segments->all();
        $conversations = $this->conversations->awaitingReply($page);

        return [
            'conversations' => $conversations->getCollection()->map(fn (Conversation $conversation): array => [
                'conversation_code' => $conversation->public_code,
                'group' => $conversation->segment_key,
                'group_name' => ($segments[$conversation->segment_key] ?? null)?->label,
                'started_at' => $conversation->created_at?->toIso8601ZuluString(),
                'last_message_at' => $conversation->lastInbound?->received_at->toIso8601ZuluString(),
                'messages' => $conversation->readable_count,
                'draft' => $conversation->openDraft?->status->value,
            ])->all(),
            'page' => $page,
            'has_more' => $conversations->hasMorePages(),
        ];
    }
}
