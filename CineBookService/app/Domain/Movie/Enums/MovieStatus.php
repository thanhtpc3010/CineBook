<?php

namespace App\Domain\Movie\Enums;

enum MovieStatus: int
{
    case Stopped = 0;
    case Showing = 1;
    case Upcoming = 2;
}
