<?php

/**
 * BizTrack shared transaction category display.
 * This changes presentation only; stored category values remain unchanged.
 */

function category_badge(string $category): string
{
    $categories = [
        'sales' => ['icon' => '🛍️', 'class' => 'sales'],
        'services' => ['icon' => '🛠️', 'class' => 'services'],
        'stock' => ['icon' => '📦', 'class' => 'stock'],
        'transport' => ['icon' => '🚚', 'class' => 'transport'],
        'utilities' => ['icon' => '⚡', 'class' => 'utilities'],
        'rent' => ['icon' => '🏠', 'class' => 'rent'],
        'salaries' => ['icon' => '👥', 'class' => 'salaries'],
        'other' => ['icon' => '📁', 'class' => 'other'],
    ];

    $key = strtolower(trim($category));
    $item = $categories[$key] ?? [
        'icon' => '📁',
        'class' => 'other'
    ];

    return '<span class="category-badge category-' .
        $item['class'] . '">' .
        '<span class="category-icon">' . $item['icon'] . '</span>' .
        '<span class="category-label">' . e($category) . '</span>' .
        '</span>';
}