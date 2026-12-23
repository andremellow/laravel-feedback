<?php

namespace Andremellow\Feedback\Enums;

enum ContactPolicy: string
{
    case Email = 'email';
    case ReportOnly = 'report_only';
}
