<?php

namespace App\Enums;

/**
 * Why a task cannot enter a workflow column yet.
 */
enum StatusTransitionBlocker
{
    case ReviewerRequired;
    case BlockedReasonRequired;
}
