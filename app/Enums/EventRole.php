<?php

namespace App\Enums;

enum EventRole: string
{
    case Primary = 'PRIMARY';
    case Assist = 'ASSIST';
    case Rebound = 'REBOUND';
    case Steal = 'STEAL';
    case FoulDrawn = 'FOUL_DRAWN';
    case FreeThrow = 'FREE_THROW';
    case OtherDetail = 'OTHER_DETAIL';
}
