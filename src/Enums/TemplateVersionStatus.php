<?php

namespace Andremellow\Feedback\Enums;

enum TemplateVersionStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Retired = 'retired';
}
