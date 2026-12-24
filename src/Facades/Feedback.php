<?php

namespace Andremellow\Feedback\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static void forget(int|string $subjectId)
 * @method static list<\Andremellow\Feedback\Data\PanelItem> panelItems()
 *
 * @see \Andremellow\Feedback\Feedback
 */
class Feedback extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Andremellow\Feedback\Feedback::class;
    }
}
