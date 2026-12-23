<?php

namespace Andremellow\Feedback\Mcp\Tools;

use Andremellow\Feedback\Actions\ProposeReply as ProposeReplyAction;
use Andremellow\Feedback\Enums\ToolError;
use Andremellow\Feedback\Enums\ToolName;
use Andremellow\Feedback\Exceptions\ProposalRefused;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Proposes the text of a reply. Nothing is sent: an administrator reads the exact text and approves it or not. Plain text up to 2,000 characters, without links, sites, email addresses, long numbers or HTML. Write dates in words and put a space after every period: "22/12/2026" and "e.g." are refused. A new proposal replaces the previous one; at most 3 until the person writes again.')]
final class ProposeReply extends FeedbackTool
{
    public function __construct(private readonly ProposeReplyAction $propose) {}

    public function schema(JsonSchema $schema): array
    {
        return [
            'conversation_code' => $schema->string()->required()->description('Code from list_conversations.'),
            'body' => $schema->string()->required()->description('The whole text of the reply, in the language of the person.'),
        ];
    }

    protected function tool(): ToolName
    {
        return ToolName::ProposeReply;
    }

    protected function answer(Request $request): array
    {
        $code = $request->validate(['conversation_code' => ['required', 'string', 'ulid']])['conversation_code'];
        $body = $request->get('body');
        $draft = $this->propose->handle($code, is_string($body) ? $body : throw new ProposalRefused(ToolError::InvalidText));

        return ['draft_code' => $draft->public_code, 'status' => $draft->status->value];
    }
}
