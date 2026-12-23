<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\TemplateVersionFactory;
use Andremellow\Feedback\Enums\TemplateVersionStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[UseFactory(TemplateVersionFactory::class)]
class TemplateVersion extends Model
{
    /** @use HasFactory<TemplateVersionFactory> */
    use HasFactory;

    protected $table = 'feedback_template_versions';

    protected $fillable = [
        'template_id',
        'version',
        'subject',
        'body',
        'status',
        'published_by',
        'published_at',
    ];

    protected static function booted(): void
    {
        static::updating(function (TemplateVersion $version): void {
            if ($version->getRawOriginal('status') !== TemplateVersionStatus::Draft->value && $version->isDirty(['subject', 'body'])) {
                throw new LogicException('A published text never changes. Start a new version.');
            }
        });
    }

    /** @return BelongsTo<Template, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class, 'template_id');
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function draft(Builder $query): void
    {
        $query->where('status', TemplateVersionStatus::Draft);
    }

    /** @param  Builder<static>  $query */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', TemplateVersionStatus::Published);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => TemplateVersionStatus::class,
            'published_at' => 'immutable_datetime',
        ];
    }
}
