<?php
// includes/stats.php - helpers for dashboards (numbers and Chart.js charts)
// Every dashboard number comes from a SQL query on the real tables (COUNT / SUM / GROUP BY),
// so it always matches the underlying records.

require_once __DIR__ . '/helpers.php';   // for e()

function db_value(PDO $pdo, string $sql, array $params = []) {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchColumn();
}
function db_rows(PDO $pdo, string $sql, array $params = []): array {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

// 20.00 -> "20", 10.50 -> "10.5"
function num($n): string {
    $s = number_format((float)$n, 2, '.', '');
    return rtrim(rtrim($s, '0'), '.');
}

// icon for a stat card, chosen from words in its label (Bootstrap Icons names)
function stat_icon(string $label): string {
    $map = ['paid' => 'cash-coin', 'money' => 'cash-coin', 'revenue' => 'cash-coin', 'income' => 'cash-coin', 'sales' => 'cash-coin',
            'waste' => 'trash3', 'donat' => 'heart', 'rate' => 'graph-up-arrow', 'rescue' => 'recycle', 'expir' => 'hourglass-split',
            'user' => 'people', 'pending' => 'clock-history', 'block' => 'slash-circle', 'complaint' => 'chat-left-text',
            'complet' => 'check2-circle', 'listing' => 'basket', 'request' => 'inbox', 'product' => 'box-seam', 'batch' => 'boxes',
            'served' => 'person-hearts', 'helped' => 'person-hearts', 'people' => 'person-hearts', 'benefici' => 'person-hearts',
            'distribut' => 'box2-heart', 'deliver' => 'truck', 'task' => 'list-check', 'organization' => 'building', 'business' => 'shop',
            'received' => 'box-arrow-in-down', 'food' => 'basket2', 'availab' => 'check-circle'];
    foreach ($map as $word => $icon) {
        if (stripos($label, $word) !== false) { return $icon; }
    }
    return 'bar-chart';
}

// A statistic card with an icon. $border is kept from the old design: border-success / border-primary / border-warning / border-danger
function stat_card(string $label, $value, string $border = '', string $icon = ''): string {
    $tones = ['border-success' => 'tone-success', 'border-primary' => 'tone-primary', 'border-warning' => 'tone-warning', 'border-danger' => 'tone-danger'];
    $tone = $tones[$border] ?? 'tone-success';
    if ($icon === '') { $icon = stat_icon($label); }
    return '<div class="col-6 col-md-3"><div class="card stat-card ' . $tone . '"><div class="card-body d-flex align-items-center gap-3">'
         . '<div class="stat-icon"><i class="bi bi-' . e($icon) . '"></i></div>'
         . '<div><div class="stat-value">' . e($value) . '</div><div class="stat-label">' . e($label) . '</div></div></div></div></div>';
}

// A card with a Chart.js chart ($type: bar | line | doughnut). The page must set $useCharts = true before the header.
function chart_card(string $id, string $title, string $type, array $labels, array $values, string $label = 'Value'): string {
    $values = array_map('floatval', array_values($values));
    $html = '<div class="card shadow-sm h-100"><div class="card-body"><h6>' . e($title) . '</h6>';
    if (!$values || array_sum($values) <= 0) {
        return $html . '<p class="text-muted mb-0">No data yet.</p></div></div>';
    }
    $palette = ['#059669', '#0284c7', '#f59e0b', '#ef4444', '#8b5cf6', '#14b8a6', '#f97316', '#64748b'];
    $pie = in_array($type, ['doughnut', 'pie'], true);
    $colors = [];
    for ($i = 0; $i < count($values); $i++) { $colors[] = $palette[$i % count($palette)]; }
    $dataset = ['label' => $label, 'data' => $values, 'backgroundColor' => ($pie || $type === 'bar') ? $colors : 'rgba(5,150,105,0.15)'];
    if ($type === 'line') { $dataset['borderColor'] = '#059669'; $dataset['fill'] = true; $dataset['tension'] = 0.3; }
    $options = ['responsive' => true, 'maintainAspectRatio' => false, 'plugins' => ['legend' => ['display' => $pie]]];
    if (!$pie) { $options['scales'] = ['y' => ['beginAtZero' => true]]; }
    $cfg = ['type' => $type, 'data' => ['labels' => array_values($labels), 'datasets' => [$dataset]], 'options' => $options];
    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
    $html .= '<div style="position:relative;height:240px"><canvas id="' . e($id) . '"></canvas></div></div></div>';
    $html .= '<script>new Chart(document.getElementById(' . json_encode($id) . '), ' . json_encode($cfg, $flags) . ');</script>';
    return $html;
}
