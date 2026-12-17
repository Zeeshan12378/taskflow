<?php

namespace App\Enums;

/**
 * The outcome of trying to start a planned sprint.
 */
enum CycleStartResult
{
    case Started;
    case AlreadyEnded;
    case AnotherCycleActive;
}
