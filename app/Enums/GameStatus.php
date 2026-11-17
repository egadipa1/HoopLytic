<?php

namespace App\Enums;

enum GameStatus: string
{
    case Draft = 'DRAFT';
    case Ready = 'READY';
    case Live = 'LIVE';
    case Paused = 'PAUSED';
    case Finished = 'FINISHED';
    case Cancelled = 'CANCELLED';
}
