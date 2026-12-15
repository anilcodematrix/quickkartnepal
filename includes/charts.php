<?php
// Simple charts drawn as SVG in PHP, with no chart library.
// Hovering a day, bar or square shows its numbers (js/charts.js reads the data-tip text).
// Colours: green for the main series, blue (dashed) for the one it is compared with.

// A round top for the y axis: 0 to 1,000, 0 to 2,000, 0 to 5,000 ...
function niceMax($value)
{
    if ($value <= 0) {
        return 10;
    }
    $power = 10 ** floor(log10($value));
    foreach ([1, 2, 5, 10] as $step) {
        if ($value <= $step * $power) {
            return $step * $power;
        }
    }
    return 10 * $power;
}

// "1.5k" for 1500, "800" for 800, "2.5" for 2.5 (short numbers for the axis)
function shortNumber($value)
{
    if ($value >= 1000) {
        return rtrim(rtrim(number_format($value / 1000, 1), '0'), '.') . 'k';
    }
    if ($value < 10) {
        return rtrim(rtrim(number_format($value, 2), '0'), '.');
    }
    return (string) round($value);
}

// A line chart. $labels: one label per point (Sun, Mon ...).
// $series: up to 2 lines, each ['name' => 'This week', 'values' => [...]]. The 2nd one is dashed.
// A value can be null (a day that has not come yet): the line stops before it.
// $format: function that turns a value into text for the tooltip, like money().
// $w: drawing width. Use about 1000 for a chart across the whole page, so the text is not too big.
function lineChart($labels, $series, $format, $title, $w = 640)
{
    $h = 240; $left = 44; $right = 86; $top = 14; $bottom = 30;
    $count = count($labels);
    $max = 0;
    foreach ($series as $line) {
        $max = max($max, max(array_map('floatval', $line['values'])));
    }
    $max = niceMax($max);
    $plotW = $w - $left - $right;
    $plotH = $h - $top - $bottom;
    $x = fn($i) => $left + ($count > 1 ? $i * $plotW / ($count - 1) : $plotW / 2);
    $y = fn($v) => $top + $plotH * (1 - $v / $max);

    echo '<figure class="chart">';

    // Legend (only when there is more than one line)
    if (count($series) > 1) {
        echo '<div class="chart-legend">';
        foreach ($series as $n => $line) {
            echo '<span class="key key-' . ($n + 1) . '">' . htmlspecialchars($line['name']) . '</span>';
        }
        echo '</div>';
    }

    echo '<svg viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . htmlspecialchars($title) . '">';

    // Grid lines and y axis numbers
    for ($g = 0; $g <= 4; $g++) {
        $value = $max * $g / 4;
        $gy = round($y($value), 1);
        echo '<line x1="' . $left . '" x2="' . ($w - $right) . '" y1="' . $gy . '" y2="' . $gy . '" class="grid' . ($g === 0 ? ' base' : '') . '"/>';
        echo '<text x="' . ($left - 8) . '" y="' . ($gy + 4) . '" class="axis" text-anchor="end">' . shortNumber($value) . '</text>';
    }

    // x axis labels (with many points, only every few days, so they don't run into each other)
    $every = (int) ceil($count / 9);
    foreach ($labels as $i => $label) {
        if ($i % $every !== 0) {
            continue;
        }
        echo '<text x="' . round($x($i), 1) . '" y="' . ($h - 8) . '" class="axis" text-anchor="middle">' . htmlspecialchars($label) . '</text>';
    }

    // The lines and a dot on each point
    foreach ($series as $n => $line) {
        $values = array_filter($line['values'], fn($v) => $v !== null);
        if (!$values) {
            continue;
        }
        $points = [];
        foreach ($values as $i => $v) {
            $points[] = round($x($i), 1) . ',' . round($y($v), 1);
        }
        echo '<polyline points="' . implode(' ', $points) . '" class="line line-' . ($n + 1) . '"/>';
        foreach ($count <= 14 ? $values : [] as $i => $v) {
            echo '<circle cx="' . round($x($i), 1) . '" cy="' . round($y($v), 1) . '" r="4" class="dot dot-' . ($n + 1) . '"/>';
        }
        // The name at the right end, only for a line that reaches the end (the legend names the others)
        $lastI = array_key_last($values);
        if ($lastI === $count - 1) {
            echo '<text x="' . (round($x($lastI)) + 10) . '" y="' . (round($y($line['values'][$lastI])) + 4 + ($n ? 12 : 0)) . '" class="end-label">' . htmlspecialchars($line['name']) . '</text>';
        }
    }

    // One invisible column per point: hovering it shows a line and the numbers for that point
    $colW = $count > 1 ? $plotW / ($count - 1) : $plotW;
    foreach ($labels as $i => $label) {
        $tip = $label;
        foreach ($series as $line) {
            $tip .= ' · ' . $line['name'] . ': ' . ($line['values'][$i] === null ? '—' : $format($line['values'][$i]));
        }
        echo '<g class="hover-col" data-tip="' . htmlspecialchars($tip) . '">';
        echo '<rect x="' . round($x($i) - $colW / 2, 1) . '" y="' . $top . '" width="' . round($colW, 1) . '" height="' . $plotH . '" class="hit"/>';
        echo '<line x1="' . round($x($i), 1) . '" x2="' . round($x($i), 1) . '" y1="' . $top . '" y2="' . ($top + $plotH) . '" class="crosshair"/>';
        echo '</g>';
    }

    echo '</svg>';
    chartTable($labels, $series, $format);
    echo '</figure>';
}

// A bar chart with one bar per label (one colour, so no legend).
// $w: drawing width. A smaller one (like 360) keeps the text big enough on a phone.
// With many bars (a month, or a year of days) only about 8 labels are written, so they don't run into each other.
function barChart($labels, $values, $format, $title, $w = 640)
{
    $h = 240; $left = 44; $right = 10; $top = 14; $bottom = 30;
    $count = count($labels);
    $labelEvery = $count > 16 ? (int) ceil($count / 8) : 1;
    $max = niceMax(max($values ?: [0]));
    $plotW = $w - $left - $right;
    $plotH = $h - $top - $bottom;
    $slot = $plotW / max($count, 1);
    $barW = min(44, $slot * 0.6);

    echo '<figure class="chart">';
    echo '<svg viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . htmlspecialchars($title) . '">';

    for ($g = 0; $g <= 4; $g++) {
        $value = $max * $g / 4;
        $gy = round($top + $plotH * (1 - $value / $max), 1);
        echo '<line x1="' . $left . '" x2="' . ($w - $right) . '" y1="' . $gy . '" y2="' . $gy . '" class="grid' . ($g === 0 ? ' base' : '') . '"/>';
        echo '<text x="' . ($left - 8) . '" y="' . ($gy + 4) . '" class="axis" text-anchor="end">' . shortNumber($value) . '</text>';
    }

    foreach ($labels as $i => $label) {
        $cx = $left + $slot * ($i + 0.5);
        $barH = $plotH * $values[$i] / $max;
        $bx = round($cx - $barW / 2, 1);
        $by = round($top + $plotH - $barH, 1);
        echo '<g class="hover-bar" data-tip="' . htmlspecialchars($label . ': ' . $format($values[$i])) . '">';
        echo '<rect x="' . round($left + $slot * $i, 1) . '" y="' . $top . '" width="' . round($slot, 1) . '" height="' . $plotH . '" class="hit"/>';
        if ($values[$i] > 0) {
            // Rounded top, flat bottom on the base line
            $r = min(4, $barW / 2, $barH);
            echo '<path class="bar" d="M' . $bx . ',' . ($top + $plotH) . ' V' . round($by + $r, 1) . ' Q' . $bx . ',' . $by . ' ' . round($bx + $r, 1) . ',' . $by
                . ' H' . round($bx + $barW - $r, 1) . ' Q' . round($bx + $barW, 1) . ',' . $by . ' ' . round($bx + $barW, 1) . ',' . round($by + $r, 1)
                . ' V' . ($top + $plotH) . ' Z"/>';
        }
        echo '</g>';
        if ($i % $labelEvery === 0) {
            echo '<text x="' . round($cx, 1) . '" y="' . ($h - 8) . '" class="axis" text-anchor="middle">' . htmlspecialchars($label) . '</text>';
        }
    }

    echo '</svg>';
    chartTable($labels, [['name' => $title, 'values' => $values]], $format);
    echo '</figure>';
}

// The same numbers as a small table, for people who can't see the chart well
function chartTable($labels, $series, $format)
{
    echo '<details class="chart-table"><summary>Show as table</summary><table class="table"><tr><th></th>';
    foreach ($series as $line) {
        echo '<th>' . htmlspecialchars($line['name']) . '</th>';
    }
    echo '</tr>';
    foreach ($labels as $i => $label) {
        echo '<tr><td>' . htmlspecialchars($label) . '</td>';
        foreach ($series as $line) {
            echo '<td>' . ($line['values'][$i] === null ? '—' : $format($line['values'][$i])) . '</td>';
        }
        echo '</tr>';
    }
    echo '</table></details>';
}

// Busy hours: a grid of days x hours. Darker green = more orders.
// $counts[$day][$hour] where $day is 0 (Sun) to 6 (Sat).
function hoursHeatmap($counts, $fromHour, $toHour)
{
    $days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    $ramp = ['#F1F5F1', '#D3EBD9', '#A7D7B4', '#6DBA85', '#2F9457', '#12703A'];
    $max = 0;
    foreach ($counts as $row) {
        $max = max($max, max($row));
    }

    echo '<div class="heatmap-wrap"><table class="heatmap"><tr><th></th>';
    for ($hr = $fromHour; $hr <= $toHour; $hr++) {
        echo '<th>' . ($hr % 3 === 0 ? date('ga', mktime($hr, 0, 0)) : '') . '</th>';
    }
    echo '</tr>';
    foreach ($days as $d => $dayName) {
        echo '<tr><th>' . $dayName . '</th>';
        for ($hr = $fromHour; $hr <= $toHour; $hr++) {
            $n = $counts[$d][$hr] ?? 0;
            $step = $max ? (int) ceil($n / $max * 5) : 0;
            $tip = $dayName . ' ' . date('g a', mktime($hr, 0, 0)) . ': ' . $n . ' ' . ($n == 1 ? 'order' : 'orders');
            echo '<td style="background:' . $ramp[$step] . '" data-tip="' . $tip . '"></td>';
        }
        echo '</tr>';
    }
    echo '</table>';
    echo '<p class="heatmap-key">Fewer';
    foreach ($ramp as $colour) {
        echo '<span style="background:' . $colour . '"></span>';
    }
    echo 'More orders</p></div>';
}
