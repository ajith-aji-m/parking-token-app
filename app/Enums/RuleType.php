<?php

namespace App\Enums;

enum RuleType: string
{
    case Hourly = 'hourly';
    case PerDay = 'per_day';
}
