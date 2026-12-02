<?php

namespace App\Domain\Shared\Enums;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/** Coarse time of a catch/sighting. Anglers think in these, not exact clock times. */
enum TimeOfDay: string
{
    case Dawn = 'dawn';           // 05:00–06:59
    case Morning = 'morning';     // 07:00–11:59
    case Afternoon = 'afternoon'; // 12:00–15:59
    case Evening = 'evening';     // 16:00–19:59
    case Night = 'night';         // 20:00–04:59

    public static function fromTime(DateTimeInterface $at, string $timezone): self
    {
        $hour = (int) Carbon::instance($at)->setTimezone($timezone)->format('G');

        return match (true) {
            $hour >= 5 && $hour < 7 => self::Dawn,
            $hour >= 7 && $hour < 12 => self::Morning,
            $hour >= 12 && $hour < 16 => self::Afternoon,
            $hour >= 16 && $hour < 20 => self::Evening,
            default => self::Night,
        };
    }
}
