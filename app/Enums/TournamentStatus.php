<?php

namespace App\Enums;

enum TournamentStatus: string
{
    case Draft = 'DRAFT';
    case Ongoing = 'ONGOING';
    case Completed = 'COMPLETED';
    case Archived = 'ARCHIVED';
}
