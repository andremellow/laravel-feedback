<?php

namespace Andremellow\Feedback\Livewire;

use Andremellow\Feedback\Actions\PublishTemplate;
use Andremellow\Feedback\Actions\SaveTemplateDraft;
use Andremellow\Feedback\Actions\SendTemplateTest;
use Andremellow\Feedback\Enums\FeedbackAbility;
use Andremellow\Feedback\Enums\SendOutcome;
use Andremellow\Feedback\Livewire\Concerns\WaitsForOdkey;
use Andremellow\Feedback\Livewire\Forms\TemplateForm;
use Andremellow\Feedback\Models\TemplateVersion;
use Andremellow\Feedback\Services\OdkeyService;
use Andremellow\Feedback\Services\TemplateService;
use Andremellow\Feedback\Support\PanelLabel;
use Andremellow\Feedback\Support\TemplateText;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

final class TemplateEditor extends PanelComponent
{
    use WaitsForOdkey;

    #[Locked]
    public ?int $templateId = null;

    public TemplateForm $form;

    protected function ability(): FeedbackAbility
    {
        return FeedbackAbility::Publish;
    }

    public function mount(TemplateService $templates, Request $request, Config $config, ?int $template = null): void
    {
        $this->templateId = $template;

        if ($template !== null) {
            $this->form->load($templates->find($template));

            return;
        }

        $key = $request->query('key');
        $this->form->key = is_string($key) ? $key : '';
        $this->form->locale = (string) $config->get('feedback.default_locale');
        $this->form->body = "\n\n".TemplateText::UNSUBSCRIBE;
    }

    public function save(TemplateService $templates, SaveTemplateDraft $save): void
    {
        $this->finish($this->stored($templates, $save), __('feedback::panel.templates.saved'));
    }

    /** What is on the screen is what gets tested, so it is saved first. */
    public function test(TemplateService $templates, SaveTemplateDraft $save, SendTemplateTest $test): void
    {
        $version = $this->stored($templates, $save);
        $result = $test->handle($version->id);

        $this->finish($version, $result->outcome === SendOutcome::Accepted
            ? __('feedback::panel.templates.tested')
            : __('feedback::panel.templates.test_failed', ['reason' => PanelLabel::code($result->code)]));
    }

    /** People get this text from now on, so the administrator's iPhone approves exactly this one. */
    public function publish(TemplateService $templates, SaveTemplateDraft $save, PublishTemplate $publish, OdkeyService $odkey): void
    {
        $this->form->validate();
        $template = $this->templateId === null ? null : $templates->find($this->templateId);
        $key = $template->key ?? $this->form->key;
        $locale = $template->locale ?? $this->form->locale;

        $payload = [
            'key' => $key,
            'locale' => $locale,
            'subject' => trim($this->form->subject),
            'body' => hash('sha256', trim($this->form->body)),
        ];
        if (! $this->approved($odkey, 'template.publish', $payload, __('feedback::panel.odkey.publish', ['key' => $key, 'locale' => $locale]), 'publish')) {
            return;
        }

        $this->finish($publish->handle($this->stored($templates, $save)->id), __('feedback::panel.templates.published_now'));
    }

    public function render(TemplateService $templates): View
    {
        return $this->page('template-editor', __($this->templateId === null ? 'feedback::panel.templates.new' : 'feedback::panel.templates.edit'), [
            'template' => $this->templateId === null ? null : $templates->find($this->templateId),
            'preview' => TemplateText::render($this->form->body, __('feedback::panel.templates.preview_link')),
            'marker' => TemplateText::UNSUBSCRIBE,
        ]);
    }

    /** The version with the text on the screen: the one that already has it, or a draft written now. */
    private function stored(TemplateService $templates, SaveTemplateDraft $save): TemplateVersion
    {
        $this->form->validate();
        $template = $this->templateId === null ? null : $templates->find($this->templateId);
        $version = $template?->draftVersion ?? $template?->publishedVersion;

        if ($version !== null && $version->subject === trim($this->form->subject) && $version->body === trim($this->form->body)) {
            return $version;
        }

        if ($template === null && $templates->exists($this->form->key, $this->form->locale)) {
            throw ValidationException::withMessages(['form.key' => __('feedback::panel.templates.problems.taken')]);
        }

        // Key and language say which template this is, so they never come back from the browser.
        return $save->handle($template->key ?? $this->form->key, $template->locale ?? $this->form->locale, $this->form->subject, $this->form->body, $this->form->purpose ?: null);
    }

    private function finish(TemplateVersion $version, string $notice): void
    {
        if ($this->templateId !== null) {
            $this->notice($notice);

            return;
        }

        session()->flash('feedback.notice', $notice);
        $this->redirectRoute('feedback.panel.template', ['template' => $version->template_id]);
    }
}
