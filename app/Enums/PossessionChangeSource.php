<?php

namespace App\Enums;

enum PossessionChangeSource: string
{
    case Automatic = 'AUTOMATIC';
    case Manual = 'MANUAL';
    case Initial = 'INITIAL';
    case PeriodRule = 'PERIOD_RULE';
}
