<?php

namespace Andremellow\Feedback\Support;

use Illuminate\Support\Facades\Lang;

/**
 * Words for the codes the package stores. The app names its own codes in lang/vendor/feedback, and
 * one without words, such as a new one of the provider, is shown as it is.
 */
final class PanelLabel
{
    public static function code(?string $code): string
    {
        $key = 'feedback::panel.codes.'.$code;

        return $code !== null && Lang::has($key) ? __($key) : str_replace('_', ' ', $code ?? 'unknown');
    }
}
