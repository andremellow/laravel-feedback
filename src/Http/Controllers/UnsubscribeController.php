<?php

namespace Andremellow\Feedback\Http\Controllers;

use Andremellow\Feedback\Actions\Unsubscribe;
use Andremellow\Feedback\Http\Requests\UnsubscribeRequest;
use Andremellow\Feedback\Services\RecipientService;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Response;

/** Opening the link only asks: mail scanners open links by themselves. */
final readonly class UnsubscribeController
{
    public function __construct(private RecipientService $recipients, private Config $config) {}

    public function show(UnsubscribeRequest $request): Response
    {
        return $this->page($request, done: false);
    }

    public function store(UnsubscribeRequest $request, Unsubscribe $unsubscribe): Response
    {
        $unsubscribe->handle($request->recipientCode());

        return $this->page($request, done: true);
    }

    private function page(UnsubscribeRequest $request, bool $done): Response
    {
        $locale = $this->recipients->findByCode($request->recipientCode())?->locale ?? $this->config->get('feedback.default_locale');

        return response()
            ->view('feedback::unsubscribe', ['done' => $done, 'locale' => str_starts_with(strtolower((string) $locale), 'en') ? 'en' : 'pt_BR'])
            ->withHeaders(['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer']);
    }
}
