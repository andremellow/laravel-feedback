<?php

namespace Andremellow\Feedback\Mcp\Tools;

use Andremellow\Feedback\Enums\ToolName;
use Andremellow\Feedback\Mcp\ToolCall;
use Andremellow\Feedback\Models\AccessToken;
use Illuminate\Contracts\Auth\Factory as Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

abstract class FeedbackTool extends Tool
{
    abstract protected function tool(): ToolName;

    /** @return array<string, mixed> Codes, counts and texts without personal data. */
    abstract protected function answer(Request $request): array;

    public function name(): string
    {
        return $this->tool()->value;
    }

    /** A token sees only the tools of its scope. The permission is checked again in the call. */
    public function shouldRegister(Auth $auth): bool
    {
        $token = $auth->guard()->user();

        return $token instanceof AccessToken && $token->scope === $this->tool()->ability()->tokenScope();
    }

    /** @param  array<string, mixed>  $values  An empty map must not turn into an empty list. */
    protected static function map(array $values): object
    {
        return (object) array_map(fn (mixed $value): mixed => is_array($value) ? self::map($value) : $value, $values);
    }

    final public function handle(Request $request, ToolCall $call): Response
    {
        return $call->answer($this->tool(), $request->get('conversation_code'), fn (): array => $this->answer($request));
    }
}
