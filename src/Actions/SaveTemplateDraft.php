<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Models\TemplateVersion;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\TemplateService;
use Andremellow\Feedback\Support\TemplateText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** Writes the draft of a template. A published version stays as it is: editing it starts a new one. */
final readonly class SaveTemplateDraft
{
    public function __construct(private TemplateService $templates, private AuditService $audit) {}

    public function handle(string $key, string $locale, string $subject, string $body, ?string $purpose = null): TemplateVersion
    {
        Gate::authorize(FeedbackAbility::Publish);
        Validator::validate(compact('key', 'locale', 'subject', 'body', 'purpose'), TemplateText::rules());

        return DB::transaction(function () use ($key, $locale, $subject, $body, $purpose): TemplateVersion {
            $template = $this->templates->open($key, $locale, $purpose);
            $version = $this->templates->writeDraft($template, trim($subject), trim($body));
            $this->audit->record(AuditAction::TemplateDrafted, $key, ['locale' => $template->locale, 'version' => $version->version]);

            return $version;
        }, attempts: 3);
    }
}
