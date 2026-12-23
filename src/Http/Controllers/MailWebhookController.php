<?php

namespace Andremellow\Feedback\Http\Controllers;

use Andremellow\Feedback\Actions\ReceiveMailNotice;
use Andremellow\Feedback\Http\Requests\MailWebhookRequest;
use Illuminate\Http\Response;

final readonly class MailWebhookController
{
    public function __invoke(MailWebhookRequest $request, ReceiveMailNotice $receive): Response
    {
        $notice = $request->notice();

        if ($notice !== null) {
            $receive->handle($request->eventId(), $notice);
        }

        return response()->noContent(200);
    }
}
