<?php
require_once 'functions.php';

$status     = '';
$statusType = '';

$profile = file_exists($profileFile) ? json_decode(file_get_contents($profileFile), true) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_setup') {
        $height   = (float)($_POST['height'] ?? 0);
        $weight   = (float)($_POST['weight'] ?? 0);
        $tier     = $_POST['tier'] ?? 'regular';

        $freqProt = ($_POST['freq_protein'] ?? 'daily') === 'weekly' ? 'weekly' : 'daily';
        $freqWgt  = ($_POST['freq_weight'] ?? 'weekly') === 'daily' ? 'daily' : 'weekly';
        $freqStm  = ($_POST['freq_stomach'] ?? 'weekly') === 'daily' ? 'daily' : 'weekly';

        $dayProt  = in_array($_POST['day_protein'] ?? '', $daysOfWeek, true) ? $_POST['day_protein'] : 'Sunday';
        $dayWgt   = in_array($_POST['day_weight'] ?? '', $daysOfWeek, true)  ? $_POST['day_weight']  : 'Friday';
        $dayStm   = in_array($_POST['day_stomach'] ?? '', $daysOfWeek, true) ? $_POST['day_stomach'] : 'Friday';

        if ($height <= 0 || $weight <= 0 || !isset($tiers[$tier])) {
            $status = 'SETUP ERROR: Please enter valid height and weight.';
            $statusType = 'error';
        } else {
            $calc = calculateProteinTarget($height, $weight, $tier, $tiers);
            $profileData = [
                'height'       => number_format($height, 1, '.', ''),
                'weight'       => number_format($weight, 1, '.', ''),
                'tier'         => $tier,
                'protein_min'  => $calc['min'],
                'protein_max'  => $calc['max'],
                'freq_protein' => $freqProt,
                'day_protein'  => $dayProt,
                'freq_weight'  => $freqWgt,
                'day_weight'   => $dayWgt,
                'freq_stomach' => $freqStm,
                'day_stomach'  => $dayStm
            ];

            file_put_contents($profileFile, json_encode($profileData, JSON_PRETTY_PRINT), LOCK_EX);
            header('Location: page1.php?saved=1');
            exit;
        }
    }

    if ($action === 'save_stats' && is_array($profile)) {
        $entries    = loadDatabaseEntries($dbFile);
        $hasHistory = !empty($entries);

        $rawProtein = trim($_POST['protein'] ?? '');
        $rawWeight  = trim($_POST['weight'] ?? '');
        $rawStomach = trim($_POST['stomach'] ?? '');

        $todayStr = date('Y-m-d');
        $timeStr  = date('H:i:s');

        $recordsByDate = [];
        $blockedError  = '';

        if ($rawProtein !== '') {
            if (($profile['freq_protein'] ?? 'daily') === 'weekly') {
                $wState = getWeeklyState('protein', $profile['day_protein'] ?? 'Sunday', $entries, $hasHistory);
                if ($wState['is_logged']) {
                    $blockedError = "LOCKED: Weekly protein for {$wState['cycle_label']} was already logged.";
                } else {
                    $recordsByDate[$wState['cycle_date']]['protein'] = (string)intval($rawProtein);
                }
            } else {
                $recordsByDate[$todayStr]['protein'] = (string)intval($rawProtein);
            }
        }

        if ($rawWeight !== '' && $blockedError === '') {
            $formattedWgt = number_format((float)$rawWeight, 1, '.', '');
            if (($profile['freq_weight'] ?? 'weekly') === 'weekly') {
                $wState = getWeeklyState('weight', $profile['day_weight'] ?? 'Friday', $entries, $hasHistory);
                if ($wState['is_logged']) {
                    $blockedError = "LOCKED: Weekly weight for {$wState['cycle_label']} was already logged.";
                } else {
                    $recordsByDate[$wState['cycle_date']]['weight'] = $formattedWgt;
                }
            } else {
                $recordsByDate[$todayStr]['weight'] = $formattedWgt;
            }
        }

        if ($rawStomach !== '' && $blockedError === '') {
            $formattedStm = number_format((float)$rawStomach, 1, '.', '');
            if (($profile['freq_stomach'] ?? 'weekly') === 'weekly') {
                $wState = getWeeklyState('stomach', $profile['day_stomach'] ?? 'Friday', $entries, $hasHistory);
                if ($wState['is_logged']) {
                    $blockedError = "LOCKED: Weekly stomach for {$wState['cycle_label']} was already logged.";
                } else {
                    $recordsByDate[$wState['cycle_date']]['stomach'] = $formattedStm;
                }
            } else {
                $recordsByDate[$todayStr]['stomach'] = $formattedStm;
            }
        }

        if ($blockedError !== '') {
            $status = $blockedError;
            $statusType = 'error';
        } elseif (empty($recordsByDate)) {
            $status = 'EMPTY LOG: Enter at least one open stat to save.';
            $statusType = 'error';
        } else {
            $linesToWrite = '';
            foreach ($recordsByDate as $recDate => $vals) {
                $p = $vals['protein'] ?? '-';
                $w = $vals['weight']  ?? '-';
                $s = $vals['stomach'] ?? '-';
                $linesToWrite .= "{$recDate}|{$timeStr}|{$p}|{$w}|{$s}" . PHP_EOL;
            }

            if (file_put_contents($dbFile, $linesToWrite, FILE_APPEND | LOCK_EX) !== false) {
                if ($rawWeight !== '') {
                    $profile['weight'] = number_format((float)$rawWeight, 1, '.', '');
                    $recalc = calculateProteinTarget((float)$profile['height'], (float)$profile['weight'], $profile['tier'], $tiers);
                    $profile['protein_min'] = $recalc['min'];
                    $profile['protein_max'] = $recalc['max'];
                    file_put_contents($profileFile, json_encode($profile, JSON_PRETTY_PRINT), LOCK_EX);
                }
                $status = 'SAVED TO database.txt // +10 XP';
                $statusType = 'success';
            } else {
                $status = 'SYSTEM ERROR: Cannot write to database.txt.';
                $statusType = 'error';
            }
        }
    }
}

if (isset($_GET['saved'])) {
    $status = 'PROFILE CALIBRATED // HUD READY';
    $statusType = 'success';
}

$isSetupMode = (!$profile || isset($_GET['setup']));
$entries     = loadDatabaseEntries($dbFile);
$hasHistory  = !empty($entries);

$weeklyStates = [];
if ($profile && !$isSetupMode) {
    if (($profile['freq_protein'] ?? 'daily') === 'weekly') {
        $weeklyStates['protein'] = getWeeklyState('protein', $profile['day_protein'] ?? 'Sunday', $entries, $hasHistory);
    }
    if (($profile['freq_weight'] ?? 'weekly') === 'weekly') {
        $weeklyStates['weight'] = getWeeklyState('weight', $profile['day_weight'] ?? 'Friday', $entries, $hasHistory);
    }
    if (($profile['freq_stomach'] ?? 'weekly') === 'weekly') {
        $weeklyStates['stomach'] = getWeeklyState('stomach', $profile['day_stomach'] ?? 'Friday', $entries, $hasHistory);
    }
}

$initialDate = date('D, d M Y');
$initialTime = date('h:i:s A');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RECOMP HUD // <?php echo $isSetupMode ? 'Setup' : 'Tracker'; ?></title>
    <link rel="stylesheet" href="design.css">
</head>
<body>

    <div class="hud-container">
        <header class="hud-header">
            <div class="title-row">
                <div class="title-left">
                    <span class="badge">PLAYER 01</span>
                    <h1>RECOMP LOG</h1>
                </div>
                <?php if ($profile && !$isSetupMode): ?>
                    <a href="page1.php?setup=1" class="nav-btn">SETUP</a>
                <?php elseif ($profile && $isSetupMode): ?>
                    <a href="page1.php" class="nav-btn">BACK</a>
                <?php endif; ?>
            </div>
            <div class="datetime-bar">
                <div class="dt-box">
                    <span class="dt-label">DATE</span>
                    <span id="live-date" class="dt-value"><?php echo $initialDate; ?></span>
                </div>
                <div class="dt-box">
                    <span class="dt-label">TIME</span>
                    <span id="live-time" class="dt-value"><?php echo $initialTime; ?></span>
                </div>
            </div>
        </header>

        <?php if ($status !== ''): ?>
            <div class="alert <?php echo $statusType; ?>">
                <?php echo htmlspecialchars($status); ?>
            </div>
        <?php endif; ?>

        <?php if ($isSetupMode): ?>
            <form method="POST" action="page1.php" class="stat-form" id="setupForm">
                <input type="hidden" name="action" value="save_setup">

                <div class="stat-card">
                    <div class="stat-top">
                        <span class="step-title">STEP 01 // BODY METRICS</span>
                        <span class="stat-tag">REQUIRED</span>
                    </div>
                    <div class="two-col">
                        <div>
                            <label class="sub-label" for="setup_height">HEIGHT</label>
                            <div class="input-wrap">
                                <input type="number" id="setup_height" name="height" inputmode="decimal" step="0.1" min="50" max="260" required
                                       value="<?php echo htmlspecialchars($profile['height'] ?? ''); ?>" placeholder="176">
                                <span class="unit">cm</span>
                            </div>
                        </div>
                        <div>
                            <label class="sub-label" for="setup_weight">CURRENT WEIGHT</label>
                            <div class="input-wrap">
                                <input type="number" id="setup_weight" name="weight" inputmode="decimal" step="0.1" min="20" max="350" required
                                       value="<?php echo htmlspecialchars($profile['weight'] ?? ''); ?>" placeholder="96.0">
                                <span class="unit">kg</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-top">
                        <span class="step-title">STEP 02 // ACTIVITY LEVEL</span>
                        <span class="stat-tag">PROTEIN RATE</span>
                    </div>
                    <div class="tier-list">
                        <?php
                        $selectedTier = $profile['tier'] ?? 'regular';
                        foreach ($tiers as $key => $info):
                        ?>
                            <label class="tier-option">
                                <input type="radio" name="tier" value="<?php echo $key; ?>"
                                       data-min="<?php echo $info['min']; ?>"
                                       data-max="<?php echo $info['max']; ?>"
                                       <?php echo ($selectedTier === $key) ? 'checked' : ''; ?>>
                                <div class="tier-content">
                                    <div class="tier-name"><?php echo htmlspecialchars($info['label']); ?></div>
                                    <div class="tier-rate"><?php echo htmlspecialchars($info['desc']); ?></div>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="calc-box">
                        <span class="calc-label">CALCULATED DAILY PROTEIN TARGET</span>
                        <div class="calc-result" id="proteinPreview">-- g / day</div>
                        <span class="calc-note" id="calcMethodNote">Enter height & weight to calculate</span>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-top">
                        <span class="step-title">STEP 03 // TRACKING SCHEDULE</span>
                        <span class="stat-tag">FREQUENCY</span>
                    </div>

                    <div class="rec-note">
                        Recommended to put protein daily , stomach and weight weekly
                    </div>

                    <?php
                    $scheduleItems = [
                        ['key' => 'protein', 'label' => 'PROTEIN INTAKE', 'freq' => $profile['freq_protein'] ?? 'daily',  'day' => $profile['day_protein'] ?? 'Sunday'],
                        ['key' => 'weight',  'label' => 'BODY WEIGHT',    'freq' => $profile['freq_weight']  ?? 'weekly', 'day' => $profile['day_weight']  ?? 'Friday'],
                        ['key' => 'stomach', 'label' => 'STOMACH SIZE',   'freq' => $profile['freq_stomach'] ?? 'weekly', 'day' => $profile['day_stomach'] ?? 'Friday'],
                    ];

                    foreach ($scheduleItems as $item):
                        $k = $item['key'];
                    ?>
                        <div class="freq-block">
                            <div class="freq-row">
                                <span class="freq-name"><?php echo $item['label']; ?></span>
                                <div class="freq-toggle">
                                    <label class="freq-pill">
                                        <input type="radio" name="freq_<?php echo $k; ?>" value="daily"
                                               class="freq-radio" data-target="day-box-<?php echo $k; ?>"
                                               <?php echo ($item['freq'] === 'daily') ? 'checked' : ''; ?>>
                                        <span>Daily</span>
                                    </label>
                                    <label class="freq-pill">
                                        <input type="radio" name="freq_<?php echo $k; ?>" value="weekly"
                                               class="freq-radio" data-target="day-box-<?php echo $k; ?>"
                                               <?php echo ($item['freq'] === 'weekly') ? 'checked' : ''; ?>>
                                        <span>Once a week</span>
                                    </label>
                                </div>
                            </div>

                            <div class="day-picker-row <?php echo ($item['freq'] === 'weekly') ? '' : 'hidden'; ?>" id="day-box-<?php echo $k; ?>">
                                <label for="day_<?php echo $k; ?>">WEEKLY CHECK-IN DAY:</label>
                                <select name="day_<?php echo $k; ?>" id="day_<?php echo $k; ?>" class="day-select">
                                    <?php foreach ($daysOfWeek as $dayName): ?>
                                        <option value="<?php echo $dayName; ?>" <?php echo ($item['day'] === $dayName) ? 'selected' : ''; ?>>
                                            Every <?php echo $dayName; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <button type="submit" class="save-btn">SAVE PROFILE & START</button>
            </form>

        <?php else: ?>
            <div class="profile-strip">
                <div>
                    <span class="strip-label">HEIGHT / WEIGHT</span>
                    <span class="strip-val"><?php echo htmlspecialchars($profile['height']); ?> cm • <?php echo htmlspecialchars($profile['weight']); ?> kg</span>
                </div>
                <div class="strip-right">
                    <span class="strip-label">PROTEIN GOAL</span>
                    <span class="strip-highlight"><?php echo (int)$profile['protein_min']; ?>–<?php echo (int)$profile['protein_max']; ?> g/day</span>
                </div>
            </div>

            <form method="POST" action="page1.php" class="stat-form" id="statForm">
                <input type="hidden" name="action" value="save_stats">

                <?php
                $cards = [
                    [
                        'key'         => 'protein',
                        'label'       => 'PROTEIN INTAKE',
                        'unit'        => 'g',
                        'inputmode'   => 'numeric',
                        'step'        => '1',
                        'tag'         => 'GOAL: ' . (int)$profile['protein_min'] . '–' . (int)$profile['protein_max'] . 'g',
                        'placeholder' => 'Target: ' . (int)round(($profile['protein_min'] + $profile['protein_max']) / 2)
                    ],
                    [
                        'key'         => 'weight',
                        'label'       => 'BODY WEIGHT',
                        'unit'        => 'kg',
                        'inputmode'   => 'decimal',
                        'step'        => '0.1',
                        'tag'         => 'LAST: ' . htmlspecialchars($profile['weight']) . 'kg',
                        'placeholder' => 'e.g. ' . htmlspecialchars($profile['weight'])
                    ],
                    [
                        'key'         => 'stomach',
                        'label'       => 'STOMACH SIZE',
                        'unit'        => 'cm',
                        'inputmode'   => 'decimal',
                        'step'        => '0.1',
                        'tag'         => 'CORE',
                        'placeholder' => 'e.g. 92.0'
                    ]
                ];

                $openInputsCount = 0;

                foreach ($cards as $c):
                    $k      = $c['key'];
                    $isWkly = isset($weeklyStates[$k]);
                    $wState = $weeklyStates[$k] ?? null;
                    $locked = ($isWkly && $wState['is_logged']);
                    if (!$locked) $openInputsCount++;
                ?>
                    <div class="stat-card <?php echo $locked ? 'card-locked' : ''; ?>">
                        <div class="stat-top">
                            <label for="<?php echo $k; ?>"><?php echo $c['label']; ?></label>
                            <div class="tag-group">
                                <?php if ($isWkly): ?>
                                    <span class="freq-badge weekly">WEEKLY (<?php echo $wState['short_day']; ?>)</span>
                                <?php else: ?>
                                    <span class="freq-badge daily">DAILY</span>
                                <?php endif; ?>
                                <span class="stat-tag"><?php echo $c['tag']; ?></span>
                            </div>
                        </div>

                        <?php if ($isWkly): ?>
                            <?php if ($locked): ?>
                                <div class="wk-banner done">
                                    ✓ LOGGED FOR <?php echo $wState['cycle_label']; ?> (<?php echo htmlspecialchars($wState['logged_val']); ?> <?php echo $c['unit']; ?>) • Next opens <?php echo $wState['next_label']; ?>
                                </div>
                            <?php elseif ($wState['days_since'] === 0): ?>
                                <div class="wk-banner due">
                                    ★ DUE TODAY (<?php echo $wState['cycle_label']; ?>) • Locks in 7 days
                                </div>
                            <?php else: ?>
                                <div class="wk-banner late">
                                    ⚠ GRACE WINDOW: Logging for <?php echo $wState['cycle_label']; ?> (<?php echo $wState['days_since']; ?>d late • <?php echo $wState['days_left']; ?>d left before locked)
                                </div>
                            <?php endif; ?>

                            <?php if ($wState['prev_missed']): ?>
                                <div class="wk-missed-note">
                                    Last week (<?php echo $wState['prev_label']; ?>) missed — expired after 7 days.
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <div class="input-wrap <?php echo $locked ? 'input-disabled' : ''; ?>">
                            <input type="number"
                                   id="<?php echo $k; ?>"
                                   name="<?php echo $k; ?>"
                                   inputmode="<?php echo $c['inputmode']; ?>"
                                   step="<?php echo $c['step']; ?>"
                                   min="0"
                                   <?php echo $locked ? 'disabled placeholder="Completed for this week"' : 'placeholder="' . $c['placeholder'] . '"'; ?>>
                            <span class="unit"><?php echo $c['unit']; ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>

                <button type="submit" class="save-btn" <?php echo ($openInputsCount === 0) ? 'disabled' : ''; ?>>
                    <?php echo ($openInputsCount === 0) ? 'ALL WEEKLY STATS LOGGED' : 'SAVE STATS'; ?>
                </button>
            </form>
        <?php endif; ?>
    </div>

    <script src="app.js"></script>
</body>
</html>