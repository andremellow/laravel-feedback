<?php

namespace Andremellow\Feedback\Enums;

enum EvaluationOutcome: string
{
    case Eligible = 'eligible';
    case NotEligible = 'not_eligible';
    case ReportOnly = 'report_only';
}
