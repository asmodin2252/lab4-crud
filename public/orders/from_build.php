<?php
require __DIR__ . '/../../src/crud.php';
require __DIR__ . '/../../src/order_service.php';

$options = fk_options([
    'from'  => 'builds b JOIN users u ON u.id = b.user_id',
    'id'    => 'b.id',
    'label' => "CONCAT(b.name, ' — ', u.name)",
    'order' => 'b.id',
]);

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $buildId = $_POST['build_id'] ?? '';
    if (!is_string($buildId) || !ctype_digit($buildId)) {
        $error = 'Оберіть збірку.';
    } else {
        try {
            $orderId = create_order_from_build(db(), (int) $buildId);
            flash('ok', 'Замовлення №' . $orderId . ' створено, залишки на складі оновлено.');
            redirect('index.php');
        } catch (RuntimeException $e) {
            flash('err', 'Замовлення не створено, зміни скасовано: ' . $e->getMessage());
            redirect('from_build.php');
        } catch (PDOException $e) {
            error_log('DB error: ' . $e->getMessage());
            flash('err', 'Помилка бази даних, зміни скасовано.');
            redirect('from_build.php');
        }
    }
}

page_header('Замовлення зі збірки');
if ($error) {
    echo '<div class="alert err">' . h($error) . '</div>';
}
echo '<p>Створює замовлення власника збірки, переносить склад збірки в позиції замовлення та списує товар зі складу — усе однією транзакцією.</p>';
echo '<form method="post">' . csrf_field();
echo '<div class="field"><label for="build_id">Збірка</label><select id="build_id" name="build_id"><option value="">— оберіть —</option>';
foreach ($options as $o) {
    echo '<option value="' . h($o['v']) . '">' . h($o['l']) . '</option>';
}
echo '</select></div><button type="submit">Створити замовлення</button></form>';
page_footer();
