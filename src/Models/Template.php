<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\TemplateFactory;
use Andremellow\Feedback\Enums\Channel;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[UseFactory(TemplateFactory::class)]
class Template extends Model
{
    /** @use HasFactory<TemplateFactory> */
    use HasFactory;

    protected $table = 'feedback_templates';

    protected $fillable = [
        'key',
        'channel',
        'purpose',
        'locale',
    ];

    /** @return HasMany<TemplateVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(TemplateVersion::class, 'template_id');
    }

    /** @return HasOne<TemplateVersion, $this> */
    public function publishedVersion(): HasOne
    {
        return $this->hasOne(TemplateVersion::class, 'template_id')->ofMany(['version' => 'max'], fn ($query) => $query->published());
    }

    /** @return HasOne<TemplateVersion, $this> */
    public function draftVersion(): HasOne
    {
        return $this->hasOne(TemplateVersion::class, 'template_id')->ofMany(['version' => 'max'], fn ($query) => $query->draft());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
        ];
    }
}
