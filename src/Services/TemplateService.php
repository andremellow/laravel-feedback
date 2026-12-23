<?php

namespace Andremellow\Feedback\Services;

use Andremellow\Feedback\Enums\Channel;
use Andremellow\Feedback\Enums\TemplateVersionStatus;
use Andremellow\Feedback\Models\Template;
use Andremellow\Feedback\Models\TemplateVersion;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Collection;

final readonly class TemplateService
{
    private const int PER_PAGE = 20;

    public function __construct(private Config $config) {}

    public function open(string $key, string $locale, ?string $purpose): Template
    {
        $template = Template::query()->firstOrCreate(['key' => $key, 'locale' => self::normalize($locale)], ['channel' => Channel::Email, 'purpose' => $purpose]);

        return $this->lock($template->id);
    }

    public function lock(int $id): Template
    {
        return Template::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function draftOf(Template $template): ?TemplateVersion
    {
        return $template->versions()->draft()->latest('version')->first();
    }

    public function findVersion(int $id): TemplateVersion
    {
        return TemplateVersion::query()->with('template')->findOrFail($id);
    }

    /** @return Paginator<int, Template> With the text in use and the one being written. */
    public function listForPanel(): Paginator
    {
        return Template::query()->with(['publishedVersion', 'draftVersion'])->orderBy('key')->orderBy('locale')->orderBy('id')->simplePaginate(self::PER_PAGE);
    }

    public function find(int $id): Template
    {
        return Template::query()->with(['publishedVersion', 'draftVersion'])->findOrFail($id);
    }

    public function exists(string $key, string $locale): bool
    {
        return Template::query()->where('key', $key)->where('locale', self::normalize($locale))->exists();
    }

    public function writeDraft(Template $template, string $subject, string $body): TemplateVersion
    {
        $draft = $this->draftOf($template);

        if ($draft !== null) {
            $draft->update(['subject' => $subject, 'body' => $body]);

            return $draft;
        }

        return $template->versions()->create([
            'version' => (int) $template->versions()->max('version') + 1,
            'subject' => $subject,
            'body' => $body,
            'status' => TemplateVersionStatus::Draft,
        ]);
    }

    public function publish(TemplateVersion $version, string $publishedBy): void
    {
        TemplateVersion::query()
            ->where('template_id', $version->template_id)
            ->published()
            ->update(['status' => TemplateVersionStatus::Retired]);

        $version->update(['status' => TemplateVersionStatus::Published, 'published_by' => $publishedBy, 'published_at' => now()]);
    }

    /** The published text in the person's language, or in the default one when there is none. */
    public function publishedFor(string $key, ?string $locale): ?TemplateVersion
    {
        $versions = $this->published($key)->keyBy(fn (TemplateVersion $version): string => self::normalize($version->template->locale));

        foreach ([$locale, $this->config->get('feedback.default_locale')] as $candidate) {
            $candidate = self::normalize((string) $candidate);
            $match = $versions->get($candidate) ?? $versions->get(explode('-', $candidate)[0]);

            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    /** @return Collection<int, TemplateVersion> */
    public function published(?string $key = null): Collection
    {
        return TemplateVersion::query()
            ->with('template')
            ->published()
            ->when($key !== null, fn ($query) => $query->whereRelation('template', 'key', $key))
            ->orderBy('template_id')
            ->orderBy('id')
            ->get();
    }

    private static function normalize(string $locale): string
    {
        return strtolower(str_replace('_', '-', $locale));
    }
}
