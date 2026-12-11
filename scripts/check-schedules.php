<?php
require __DIR__ . '/../api/time-functions.php';
function expectSchedule($actual, $expected, $name) {
    if ($actual !== $expected) throw new RuntimeException($name . ': expected ' . $expected . ', got ' . $actual);
}
function epochMs($date) { return (new DateTimeImmutable($date))->getTimestamp()*1000; }
expectSchedule(nextAlarmMs(0,0,[4],'America/New_York',epochMs('2026-12-09T23:59:00-05:00')),epochMs('2026-12-10T00:00:00-05:00'),'Midnight');
expectSchedule(nextAlarmMs(12,0,[],'America/New_York',epochMs('2026-12-09T11:59:00-05:00'),true),epochMs('2026-12-09T12:00:00-05:00'),'Noon today');
expectSchedule(nextAlarmMs(12,0,[],'America/New_York',epochMs('2026-12-09T12:00:00-05:00'),true),epochMs('2026-12-10T12:00:00-05:00'),'Past one-time rolls to tomorrow');
expectSchedule(nextAlarmMs(9,0,[3],'America/New_York',epochMs('2026-12-09T10:00:00-05:00')),epochMs('2026-12-16T09:00:00-05:00'),'Weekly rollover');
expectSchedule(nextAlarmMs(9,0,[1,2,3,4,5],'America/New_York',epochMs('2026-12-11T10:00:00-05:00')),epochMs('2026-12-14T09:00:00-05:00'),'Weekend skip');
expectSchedule(nextAlarmMs(9,0,[0],'America/New_York',epochMs('2027-03-13T10:00:00-05:00')),epochMs('2027-03-14T09:00:00-04:00'),'Daylight saving wall time');
expectSchedule(nextAlarmMs(2,30,[0],'America/New_York',epochMs('2027-03-13T10:00:00-05:00')),epochMs('2027-03-14T03:30:00-04:00'),'Spring skipped hour');
echo "PASS: midnight, noon, past-time rejection, weekly rollover, weekend skip, and daylight saving scheduling.\n";
