<?php
declare(strict_types=1);

function nav_items(): array
{
    return [
        '/index.php'                  => 'Головна',
        '/manufacturers/index.php'    => 'Виробники',
        '/categories/index.php'       => 'Категорії',
        '/components/index.php'       => 'Товари',
        '/specs/index.php'            => 'Характеристики',
        '/users/index.php'            => 'Користувачі',
        '/builds/index.php'           => 'Збірки',
        '/build_components/index.php' => 'Склад збірок',
        '/orders/index.php'           => 'Замовлення',
        '/order_items/index.php'      => 'Позиції замовлень',
        '/orders/from_build.php'      => 'Замовлення зі збірки',
    ];
}

function page_header(string $title): void
{
    $current = $_SERVER['SCRIPT_NAME'] ?? '';
    echo '<!doctype html><html lang="uk"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($title) . ' — Архітектура ПК</title>';
    echo '<link rel="stylesheet" href="/assets/style.css"></head><body>';
    echo '<nav>';
    foreach (nav_items() as $url => $label) {
        $class = $url === $current ? ' class="active"' : '';
        echo '<a href="' . h($url) . '"' . $class . '>' . h($label) . '</a>';
    }
    echo '</nav><main><h1>' . h($title) . '</h1>';
    foreach (flash_pull() as [$type, $message]) {
        echo '<div class="alert ' . h($type) . '">' . h($message) . '</div>';
    }
}

function page_footer(): void
{
    echo '</main><footer>Лабораторна робота №4 · Організація баз даних · КІ-251</footer></body></html>';
}
