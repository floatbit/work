<?php
function nextAlarmMs($hour, $minute, $days, $timezone, $afterMs, $todayOnly = false) {
    $zone = new DateTimeZone($timezone);
    $after = (new DateTimeImmutable('@' . (int)floor($afterMs / 1000)))->setTimezone($zone);
    for ($offset = 0; $offset <= ($todayOnly ? 1 : 7); $offset++) {
        $day = $after->setTime(12, 0)->modify('+' . $offset . ' days');
        if (!$todayOnly && !in_array((int)$day->format('w'), $days, true)) continue;
        $candidate = $day->setTime($hour, $minute, 0);
        $ms = (int)$candidate->format('U') * 1000;
        if ($ms > $afterMs) return $ms;
    }
    return null;
}
