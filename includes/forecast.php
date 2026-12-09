<?php
// Demand forecast: simple ways to guess how much of a product will sell on the next days.
// Each way (method) is tested on the last 14 days: it guesses each day from the days before it,
// and we measure how far off it was (MAE = mean absolute error). The most accurate one is used.

const FORECAST_TEST_DAYS = 14;  // days used to test the methods
const FORECAST_MIN_DAYS = 21;   // history needed before we forecast (14 test days + 7 to learn from)

// The methods. Each one gets the past days (oldest first) and guesses the next day.
function forecastMethods()
{
    return [
        'naive'     => 'Same as yesterday',
        'average'   => 'Average of the last 7 days',
        'weekday'   => 'Same day last week',
        'smoothing' => 'Exponential smoothing',
        'trend'     => 'Trend line (linear regression)',
    ];
}

function guessNextDay($method, $past)
{
    $n = count($past);

    if ($method === 'naive') {
        return $past[$n - 1];
    }

    if ($method === 'average') {
        $last = array_slice($past, -7);
        return array_sum($last) / count($last);
    }

    if ($method === 'weekday') {
        // Shops sell more on some days (like Saturday), so look at the same day one week ago
        return $n >= 7 ? $past[$n - 7] : $past[$n - 1];
    }

    if ($method === 'smoothing') {
        // Each new day counts 30%, everything before it 70%
        $level = $past[0];
        foreach ($past as $value) {
            $level = 0.3 * $value + 0.7 * $level;
        }
        return $level;
    }

    // 'trend': a straight line through the last 28 days (least squares), continued one day
    $last = array_slice($past, -28);
    $count = count($last);
    if ($count < 2) {
        return $last[0];
    }
    $meanX = ($count - 1) / 2;
    $meanY = array_sum($last) / $count;
    $top = 0;
    $bottom = 0;
    foreach ($last as $x => $y) {
        $top += ($x - $meanX) * ($y - $meanY);
        $bottom += ($x - $meanX) ** 2;
    }
    $slope = $top / $bottom;
    return max(0, $meanY + $slope * ($count - $meanX));
}

// How far off each method was on the last 14 days. Returns [method => MAE].
function testMethods($history)
{
    $errors = [];
    $n = count($history);
    foreach (array_keys(forecastMethods()) as $method) {
        $total = 0;
        for ($day = $n - FORECAST_TEST_DAYS; $day < $n; $day++) {
            $guess = guessNextDay($method, array_slice($history, 0, $day));
            $total += abs($history[$day] - $guess);
        }
        $errors[$method] = $total / FORECAST_TEST_DAYS;
    }
    return $errors;
}

// Guesses for the next $days days: each guess is added to the history to make the next one
function forecastDays($method, $history, $days)
{
    $guesses = [];
    for ($i = 0; $i < $days; $i++) {
        $guess = max(0, guessNextDay($method, $history));
        $guesses[] = $guess;
        $history[] = $guess;
    }
    return $guesses;
}

// Standard deviation: how much the daily sales jump up and down
function standardDeviation($values)
{
    $count = count($values);
    if ($count < 2) {
        return 0;
    }
    $mean = array_sum($values) / $count;
    $sum = 0;
    foreach ($values as $value) {
        $sum += ($value - $mean) ** 2;
    }
    return sqrt($sum / ($count - 1));
}
