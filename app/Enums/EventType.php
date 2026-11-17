<?php

namespace App\Enums;

enum EventType: string
{
    case Made = 'MADE';
    case Missed = 'MISSED';
    case Foul = 'FOUL';
    case Turnover = 'TURNOVER';
}
