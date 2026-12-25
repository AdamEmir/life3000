<?php

namespace App\Modules\Weight\Enums;

/**
 * Where the user stands against their goal weight.
 */
enum GoalStatus: string
{
    case NoGoal = 'no_goal';
    case NotEnoughData = 'not_enough_data';
    case Reached = 'reached';
    case Steady = 'steady';
    case Away = 'away';
    case OnTrack = 'on_track';
    case Far = 'far';
}
