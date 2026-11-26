<?php
require __DIR__ . '/../src/crud.php';

$counts = [];
foreach (entities() as $key => $e) {
    $counts[$key] = [$e['title'], (int) db()->query('SELECT COUNT(*) FROM ' . $e['table'])->fetchColumn()];
}

page_header('Каталог та конфігуратор ПК');
echo '<p>CRUD-система над базою даних «Архітектура ПК»: комплектуючі, периферія, збірки, замовлення.</p><div class="cards">';
foreach ($counts as $key => [$title, $n]) {
    echo '<a class="card" href="/' . h($key) . '/index.php"><b>' . $n . '</b>' . h($title) . '</a>';
}
echo '</div>';
page_footer();
