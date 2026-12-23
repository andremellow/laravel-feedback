<?php

namespace Andremellow\Feedback\Mcp;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\ToolError;
use Andremellow\Feedback\Enums\ToolName;
use Andremellow\Feedback\Exceptions\ProposalRefused;
use Andremellow\Feedback\Services\AuditService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Exceptions\JsonRpcException;
use Laravel\Mcp\Response;
use Throwable;

/** Checks the permission, leaves a trace and never lets a message of the system out. */
final readonly class ToolCall
{
    public function __construct(private Gate $gate, private AuditService $audit) {}

    /** @param  Closure(): array<string, mixed>  $answer */
    public function answer(ToolName $tool, mixed $conversationCode, Closure $answer): Response
    {
        $code = is_string($conversationCode) && Str::isUlid($conversationCode) ? $conversationCode : null;

        try {
            $this->gate->authorize($tool->ability());
            $response = Response::json($answer());
            $this->audit->record(AuditAction::ToolCalled, $code, ['tool' => $tool->value, 'result' => 'ok']);

            return $response;
        } catch (Throwable $exception) {
            $error = $exception instanceof ProposalRefused ? $exception->error : ToolError::Unavailable;
            $this->trace($tool, $code, $error, $exception);

            return Response::error($error->value);
        }
    }

    public function refused(?ToolName $tool, Throwable $exception): void
    {
        $this->trace($tool, null, ToolError::Unavailable, $exception);
    }

    private function trace(?ToolName $tool, ?string $code, ToolError $error, Throwable $exception): void
    {
        $expected = [ProposalRefused::class, ValidationException::class, AuthorizationException::class, JsonRpcException::class];

        if (! in_array($exception::class, $expected, true)) {
            report($exception);
        }

        try {
            $this->audit->record(AuditAction::ToolCalled, $code, ['tool' => $tool->value ?? 'unknown', 'result' => $error->value]);
        } catch (Throwable $failure) {
            report($failure);
        }
    }
}
