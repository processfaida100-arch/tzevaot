<?php
declare(strict_types=1);

const TZ_DONUT_PALETTE = ['#124563', '#E49A25', '#32836B', '#81609F', '#CD6946'];

function categoryDonutColor(array $category): string {
    $saved = strtoupper((string) ($category['donut_color'] ?? ''));
    if (in_array($saved, TZ_DONUT_PALETTE, true)) {
        return $saved;
    }
    return TZ_DONUT_PALETTE[max(0, (int)$category['id'] - 1) % count(TZ_DONUT_PALETTE)];
}

function newCategoryDonutColor(mysqli $conn, string $name): string {
    $preferred = match (strtolower(trim($name))) {
        'classical music' => '#124563',
        'hymns', 'hymn', 'tenzi' => '#E49A25',
        'choir music', 'nyimbo za kwaya' => '#32836B',
        'piano pieces', 'piano' => '#81609F',
        'violin pieces', 'violin' => '#CD6946',
        default => null,
    };
    if ($preferred !== null) {
        return $preferred;
    }
    $usage = array_fill_keys(TZ_DONUT_PALETTE, 0);
    $result = $conn->query('SELECT donut_color, COUNT(*) AS n FROM music_categories GROUP BY donut_color');
    while ($row = $result->fetch_assoc()) {
        $color = strtoupper((string) $row['donut_color']);
        if (isset($usage[$color])) {
            $usage[$color] += (int)$row['n'];
        }
    }
    return array_search(min($usage), $usage, true);
}
