<?php

namespace App\Enums;

enum PeriodStatus: string
{
    case Pending = 'PENDING';
    case Live = 'LIVE';
    case Ended = 'ENDED';
}
