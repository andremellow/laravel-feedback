<?php

namespace Andremellow\Feedback\Models;

use Andremellow\Feedback\Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[UseFactory(SettingFactory::class)]
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasFactory;

    protected $table = 'feedback_settings';

    public $incrementing = false;

    protected $fillable = [
        'id',
        'sending_enabled',
        'enabled_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sending_enabled' => 'boolean',
            'enabled_at' => 'immutable_datetime',
        ];
    }
}
