<?php

namespace Andremellow\Feedback\Actions;

use Andremellow\Feedback\Enums\AuditAction;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Enums\TemplateVersionStatus;
use Andremellow\Feedback\Models\TemplateVersion;
use Andremellow\Feedback\Services\AuditService;
use Andremellow\Feedback\Services\TemplateService;
use Andremellow\Feedback\Support\TemplateText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class PublishTemplate
{
    public function __construct(private TemplateService $templates, private AuditService $audit) {}

    public function handle(int $versionId): TemplateVersion
    {
        Gate::authorize(FeedbackAbility::Publish);

        return DB::transaction(function () use ($versionId): TemplateVersion {
            $this->templates->lock($this->templates->findVersion($versionId)->template_id);
            $version = $this->templates->findVersion($versionId);

            if ($version->status !== TemplateVersionStatus::Draft) {
                throw ValidationException::withMessages(['body' => __('feedback::panel.templates.problems.not_a_draft')]);
            }

            $problems = TemplateText::problems($version->subject, $version->body);

            if ($problems !== []) {
                throw ValidationException::withMessages(array_map(fn (string $key): string => __($key), $problems));
            }

            $this->templates->publish($version, (string) $this->audit->actor()[1]);
            $this->audit->record(AuditAction::TemplatePublished, $version->template->key, ['locale' => $version->template->locale, 'version' => $version->version]);

            return $version;
        }, attempts: 3);
    }
}
