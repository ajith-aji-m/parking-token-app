<?php

namespace App\Enums;

enum VisitStatus: string
{
    case Inside = 'inside';
    case Exited = 'exited';
    case ClosedNoExit = 'closed_no_exit';
    case Cancelled = 'cancelled';
}
