<?php
date_default_timezone_set('Asia/Kuala_Lumpur');

$profileFile = 'profile.txt';$dbFile      = 'database.txt';

$daysOfWeek = [
    'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'
];

$tiers = [
    'baseline' => [
        'label' => 'Baseline / Sedentary maintenance',
        'desc'  => '~0.8–1.0 g/kg/day',
        'min'   => 0.8,
        'max'   => 1.0
    ],
    'regular' => [
        'label' => 'Regular exercise / Muscle maintenance / Weight loss',
        'desc'  => '~1.2–1.6 g/kg/day',
        'min'   => 1.2,
        'max'   => 1.6
    ],
    'heavy' => [
        'label' => 'Heavy strength or endurance training',
        'desc'  => 'up to 1.6–2.0 g/kg/day',
        'min'   => 1.6,
        'max'   => 2.0
    ]
];

function calculateProteinTarget(float $heightCm, float$weightKg, string $tierKey, array$tiers): array {
    $tier =$tiers[$tierKey] ?? $tiers['regular'];
    $heightM =$heightCm / 100.0;
    $bmi = ($heightM > 0) ? ($weightKg / ($heightM * $heightM)) : 0;

    if ($bmi > 25.0) {
        $idealWeight = 22.0 * ($heightM * $heightM);$effectiveWeight = $idealWeight + 0.4 * ($weightKg - $idealWeight);$method = 'Height-Adjusted Weight';
    } else {
        $effectiveWeight =$weightKg;
        $method = 'Standard Body Weight';
    }

    return [
        'min'    => (int)round($effectiveWeight * $tier['min']),
        'max'    => (int)round($effectiveWeight * $tier['max']),
        'bmi'    => round($bmi, 1), 'method' =>$method
    ];
}

function loadDatabaseEntries(string $dbFile): array {$entries = [];
    if (!file_exists($dbFile)) {
        return $entries;
    }

    $lines = file($dbFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as$line) {
        $parts = explode('\vert{}',$line);
        if (count($parts) >= 5) {
            $d = trim($parts[0]);
            if (!isset($entries[$d])) {
                $entries[$d] = ['protein' => '-', 'weight' => '-', 'stomach' => '-'];
            }
            if (trim($parts[2]) !== '-')$entries[$d]['protein'] = trim($parts[2]);
            if (trim($parts[3]) !== '-')$entries[$d]['weight']  = trim($parts[3]);
            if (trim($parts[4]) !== '-')$entries[$d]['stomach'] = trim($parts[4]);
        }
    }
    return $entries;
}

function getWeeklyState(string $metricKey, string$targetDayName, array $entries, bool$hasAnyHistory): array {
    $dayMap = [ 'Monday' => 1, 'Tuesday' => 2, 'Wednesday' => 3, 'Thursday' => 4, 'Friday' => 5, 'Saturday' => 6, 'Sunday' => 7 ];$targetN = $dayMap[$targetDayName] ?? 5;

    $today = new DateTimeImmutable('today');
    $todayN = (int)$today->format('N');

    $daysSince = ($todayN -$targetN + 7) % 7;
    $daysLeft  = 7 -$daysSince;

    $cycleStart   = $today->modify("-{$daysSince} days");
    $nextCycle    =$cycleStart->modify('+7 days');
    $prevCycle    =$cycleStart->modify('-7 days');

    $cycleDateStr =$cycleStart->format('Y-m-d');
    $prevDateStr  =$prevCycle->format('Y-m-d');

    $loggedVal =$entries[$cycleDateStr][$metricKey] ?? '-';
    $isLogged  = ($loggedVal !== '-');

    $prevLoggedVal = $entries[$prevDateStr][$metricKey] ?? '-';$prevMissed    = ($hasAnyHistory &&$prevLoggedVal === '-');

    return [
        'day_name'    => $targetDayName,
        'short_day'   => strtoupper(substr($targetDayName, 0, 3)), 'cycle_date'  =>$cycleDateStr,
        'cycle_label' => $cycleStart->format('D, d M'),
        'next_label'  => $nextCycle->format('D, d M'),
        'prev_label'  => $prevCycle->format('d M'),
        'days_since'  => $daysSince,
        'days_left'   => $daysLeft,
        'is_logged'   => $isLogged,
        'logged_val'  => $loggedVal,
        'prev_missed' => $prevMissed
    ];
}