<?php
/**
 * Sport registry. To add a sport later, add an entry here and set 'enabled' => true.
 * 'fields' are sport-specific player attributes, stored as JSON in players.extra.
 */
function sports(): array {
    return [
        'cricket' => [
            'name' => 'Cricket', 'icon' => '🏏', 'enabled' => true,
            'roles' => ['Batsman', 'Bowler', 'All-Rounder', 'Wicket-Keeper'],
            'fields' => [
                'batting_style' => ['label' => 'Batting Style', 'options' => ['Right-hand bat', 'Left-hand bat']],
                'bowling_style' => ['label' => 'Bowling Style', 'options' => ['None', 'Right-arm fast', 'Right-arm medium', 'Right-arm off-spin', 'Right-arm leg-spin', 'Left-arm fast', 'Left-arm medium', 'Left-arm orthodox', 'Left-arm chinaman']],
            ],
        ],
        'football' => [
            'name' => 'Football', 'icon' => '⚽', 'enabled' => false,
            'roles' => ['Goalkeeper', 'Defender', 'Midfielder', 'Forward'],
            'fields' => ['preferred_foot' => ['label' => 'Preferred Foot', 'options' => ['Right', 'Left', 'Both']]],
        ],
        'kabaddi' => [
            'name' => 'Kabaddi', 'icon' => '🤼', 'enabled' => false,
            'roles' => ['Raider', 'Defender', 'All-Rounder'],
            'fields' => [],
        ],
    ];
}

function sport(string $key): array {
    $all = sports();
    return $all[$key] ?? $all['cricket'];
}
