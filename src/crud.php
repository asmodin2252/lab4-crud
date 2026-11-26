<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/entities.php';

function column_of(string $name, array $field): string
{
    return $field['column'] ?? $name;
}

function pk_from(array $entity, mixed $source): ?array
{
    if (!is_array($source)) {
        return null;
    }
    $values = [];
    foreach ($entity['pk'] as $col) {
        if (!isset($source[$col]) || !is_string($source[$col]) || $source[$col] === '') {
            return null;
        }
        $values[$col] = $source[$col];
    }
    return $values;
}

function pk_where(array $pkValues, array &$bind): string
{
    $parts = [];
    foreach ($pkValues as $col => $value) {
        $parts[] = "$col = :pk_$col";
        $bind[":pk_$col"] = $value;
    }
    return implode(' AND ', $parts);
}

function find_row(array $entity, array $pkValues): ?array
{
    $bind = [];
    $where = pk_where($pkValues, $bind);
    $st = db()->prepare('SELECT * FROM ' . $entity['table'] . ' WHERE ' . $where);
    $st->execute($bind);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

function fk_options(array $ref): array
{
    $sql = 'SELECT ' . $ref['id'] . ' AS v, ' . $ref['label'] . ' AS l FROM ' . $ref['from'] . ' ORDER BY ' . $ref['order'];
    return db()->query($sql)->fetchAll();
}

function fk_exists(array $ref, string $value): bool
{
    $st = db()->prepare('SELECT 1 FROM ' . $ref['from'] . ' WHERE ' . $ref['id'] . ' = :v LIMIT 1');
    $st->execute([':v' => $value]);
    return $st->fetchColumn() !== false;
}

function read_input(array $entity, bool $isEdit, ?array $row): array
{
    $data = [];
    foreach ($entity['fields'] as $name => $field) {
        $locked = $isEdit && in_array($name, $entity['pk'], true);
        if ($locked) {
            $data[$name] = (string) $row[column_of($name, $field)];
            continue;
        }
        $raw = $_POST[$name] ?? '';
        $data[$name] = is_string($raw) ? trim($raw) : '';
    }
    return $data;
}

function validate(array $entity, array $data, bool $isEdit): array
{
    $errors = [];
    foreach ($entity['fields'] as $name => $field) {
        if ($isEdit && in_array($name, $entity['pk'], true)) {
            continue;
        }
        $value = $data[$name];
        $type = $field['type'];
        $required = !empty($field['required']);
        if ($type === 'password' && !$isEdit) {
            $required = true;
        }
        if ($value === '') {
            if ($required) {
                $errors[$name] = 'Поле обов\'язкове.';
            }
            continue;
        }
        switch ($type) {
            case 'text':
            case 'email':
            case 'password':
                $len = char_len($value);
                if (isset($field['max']) && $len > $field['max']) {
                    $errors[$name] = 'Максимум ' . $field['max'] . ' символів.';
                } elseif (isset($field['min']) && $len < $field['min']) {
                    $errors[$name] = 'Мінімум ' . $field['min'] . ' символів.';
                } elseif ($type === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[$name] = 'Некоректна адреса електронної пошти.';
                }
                break;
            case 'int':
                if (!preg_match('/^\d{1,9}$/', $value)) {
                    $errors[$name] = 'Введіть ціле невід\'ємне число.';
                } elseif ((int) $value < ($field['min'] ?? 0) || (int) $value > ($field['max'] ?? PHP_INT_MAX)) {
                    $errors[$name] = 'Допустимо від ' . ($field['min'] ?? 0) . ' до ' . ($field['max'] ?? '∞') . '.';
                }
                break;
            case 'decimal':
                $norm = str_replace(',', '.', $value);
                if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $norm)) {
                    $errors[$name] = 'Введіть число з не більше ніж 2 знаками після коми.';
                } elseif ((float) $norm < ($field['min'] ?? 0)) {
                    $errors[$name] = 'Значення має бути не менше ' . $field['min'] . '.';
                }
                break;
            case 'enum':
                if (!array_key_exists($value, $field['options'])) {
                    $errors[$name] = 'Недопустиме значення.';
                }
                break;
            case 'fk':
                if (!ctype_digit($value) || !fk_exists($field['ref'], $value)) {
                    $errors[$name] = 'Обраного запису не існує.';
                }
                break;
        }
    }
    if (!$errors && isset($entity['validate'])) {
        $errors = ($entity['validate'])($data);
    }
    return $errors;
}

function db_errors(array $entity, PDOException $ex): array
{
    $code = (int) ($ex->errorInfo[1] ?? 0);
    if ($code === 1062) {
        foreach ($entity['fields'] as $name => $field) {
            if (!empty($field['unique'])) {
                return [$name => 'Таке значення вже існує.'];
            }
        }
        return ['_form' => 'Такий запис уже існує.'];
    }
    if ($code === 1452) {
        return ['_form' => 'Посилання на неіснуючий запис.'];
    }
    if ($code === 3819) {
        return ['_form' => 'Значення порушує обмеження цілісності бази даних.'];
    }
    error_log('DB error: ' . $ex->getMessage());
    return ['_form' => 'Помилка бази даних. Спробуйте пізніше.'];
}

function store(array $entity, array $data, bool $isEdit, array $pkValues): void
{
    $cols = [];
    $bind = [];
    foreach ($entity['fields'] as $name => $field) {
        if ($isEdit && in_array($name, $entity['pk'], true)) {
            continue;
        }
        $value = $data[$name];
        if ($field['type'] === 'password') {
            if ($value === '') {
                continue;
            }
            $value = password_hash($value, PASSWORD_DEFAULT);
        } elseif ($field['type'] === 'decimal') {
            $value = str_replace(',', '.', $value);
        } elseif ($value === '') {
            $value = null;
        }
        $cols[column_of($name, $field)] = $value;
    }
    $pdo = db();
    if ($isEdit) {
        $set = [];
        foreach ($cols as $col => $value) {
            $set[] = "$col = :v_$col";
            $bind[":v_$col"] = $value;
        }
        if (!$set) {
            return;
        }
        $where = pk_where($pkValues, $bind);
        $st = $pdo->prepare('UPDATE ' . $entity['table'] . ' SET ' . implode(', ', $set) . ' WHERE ' . $where);
        $st->execute($bind);
        return;
    }
    $names = array_keys($cols);
    $holders = array_map(fn($c) => ":v_$c", $names);
    foreach ($cols as $col => $value) {
        $bind[":v_$col"] = $value;
    }
    $st = $pdo->prepare('INSERT INTO ' . $entity['table'] . ' (' . implode(', ', $names) . ') VALUES (' . implode(', ', $holders) . ')');
    $st->execute($bind);
}

function crud_index(string $key): void
{
    $e = entity($key);
    $q = trim((string) ($_GET['q'] ?? ''));
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = 10;

    $where = '';
    $bind = [];
    if ($q !== '' && !empty($e['search'])) {
        $parts = [];
        foreach ($e['search'] as $i => $col) {
            $parts[] = "$col LIKE :q$i";
            $bind[":q$i"] = '%' . addcslashes($q, '%_\\') . '%';
        }
        $where = ' WHERE ' . implode(' OR ', $parts);
    }

    $pdo = db();
    $st = $pdo->prepare('SELECT COUNT(*) FROM ' . $e['from'] . $where);
    foreach ($bind as $name => $value) {
        $st->bindValue($name, $value);
    }
    $st->execute();
    $total = (int) $st->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);

    $sql = 'SELECT ' . implode(', ', $e['select']) . ' FROM ' . $e['from'] . $where
         . ' ORDER BY ' . $e['order'] . ' LIMIT :lim OFFSET :off';
    $st = $pdo->prepare($sql);
    foreach ($bind as $name => $value) {
        $st->bindValue($name, $value);
    }
    $st->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $st->bindValue(':off', ($page - 1) * $perPage, PDO::PARAM_INT);
    $st->execute();
    $rows = $st->fetchAll();

    page_header($e['title']);
    echo '<div class="toolbar">';
    if (!empty($e['search'])) {
        echo '<form method="get"><input type="text" name="q" value="' . h($q) . '" placeholder="Пошук…"> ';
        echo '<button type="submit">Знайти</button></form>';
    }
    echo '<a class="btn" href="form.php">+ Додати</a>';
    echo '<span>Знайдено записів: ' . $total . '</span></div>';

    echo '<table><tr>';
    foreach ($e['columns'] as $label) {
        echo '<th>' . h($label) . '</th>';
    }
    echo '<th>Дії</th></tr>';
    if (!$rows) {
        echo '<tr><td colspan="' . (count($e['columns']) + 1) . '">Записів немає.</td></tr>';
    }
    foreach ($rows as $row) {
        $pkValues = [];
        foreach ($e['pk'] as $col) {
            $pkValues[$col] = $row[$col];
        }
        echo '<tr>';
        foreach ($e['columns'] as $col => $label) {
            echo '<td>' . ($row[$col] === null ? '—' : h($row[$col])) . '</td>';
        }
        echo '<td><a class="btn light" href="form.php?' . h(http_build_query(['pk' => $pkValues])) . '">Редагувати</a> ';
        echo '<form class="inline" method="post" action="delete.php" onsubmit="return confirm(\'Видалити запис?\')">';
        echo csrf_field();
        foreach ($pkValues as $col => $value) {
            echo '<input type="hidden" name="pk[' . h($col) . ']" value="' . h($value) . '">';
        }
        echo '<button class="danger" type="submit">Видалити</button></form></td></tr>';
    }
    echo '</table>';

    if ($pages > 1) {
        echo '<div class="pager">';
        for ($p = 1; $p <= $pages; $p++) {
            if ($p === $page) {
                echo '<span class="cur">' . $p . '</span>';
            } else {
                echo '<a href="?' . h(http_build_query(['q' => $q, 'page' => $p])) . '">' . $p . '</a>';
            }
        }
        echo '</div>';
    }
    page_footer();
}

function crud_form(string $key): void
{
    $e = entity($key);
    $isEdit = isset($_GET['pk']);
    $row = null;
    $pkValues = [];
    if ($isEdit) {
        $pkValues = pk_from($e, $_GET['pk']);
        $row = $pkValues === null ? null : find_row($e, $pkValues);
        if ($row === null) {
            abort(404, 'Запис не знайдено');
        }
    }

    $errors = [];
    $data = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $data = read_input($e, $isEdit, $row);
        $errors = validate($e, $data, $isEdit);
        if (!$errors) {
            try {
                store($e, $data, $isEdit, $pkValues);
                flash('ok', $isEdit ? 'Зміни збережено.' : 'Запис додано.');
                redirect('index.php');
            } catch (PDOException $ex) {
                $errors = db_errors($e, $ex);
            }
        }
    } else {
        foreach ($e['fields'] as $name => $field) {
            $data[$name] = ($isEdit && $field['type'] !== 'password') ? (string) $row[column_of($name, $field)] : '';
        }
    }

    page_header(($isEdit ? 'Редагування: ' : 'Новий запис: ') . $e['title']);
    if (isset($errors['_form'])) {
        echo '<div class="alert err">' . h($errors['_form']) . '</div>';
    }
    $action = $isEdit ? 'form.php?' . http_build_query(['pk' => $pkValues]) : 'form.php';
    echo '<form method="post" action="' . h($action) . '" novalidate>';
    echo csrf_field();
    foreach ($e['fields'] as $name => $field) {
        $locked = $isEdit && in_array($name, $e['pk'], true);
        $value = $data[$name] ?? '';
        $disabled = $locked ? ' disabled' : '';
        echo '<div class="field"><label for="f_' . h($name) . '">' . h($field['label']) . '</label>';
        if ($field['type'] === 'fk') {
            echo '<select id="f_' . h($name) . '" name="' . h($name) . '"' . $disabled . '><option value="">— оберіть —</option>';
            foreach (fk_options($field['ref']) as $opt) {
                $sel = (string) $opt['v'] === (string) $value ? ' selected' : '';
                echo '<option value="' . h($opt['v']) . '"' . $sel . '>' . h($opt['l']) . '</option>';
            }
            echo '</select>';
        } elseif ($field['type'] === 'enum') {
            echo '<select id="f_' . h($name) . '" name="' . h($name) . '"' . $disabled . '><option value="">— оберіть —</option>';
            foreach ($field['options'] as $v => $label) {
                $sel = (string) $v === (string) $value ? ' selected' : '';
                echo '<option value="' . h($v) . '"' . $sel . '>' . h($label) . '</option>';
            }
            echo '</select>';
        } else {
            $type = $field['type'] === 'password' ? 'password' : ($field['type'] === 'email' ? 'email' : 'text');
            $hint = ($field['type'] === 'password' && $isEdit) ? ' placeholder="Залиште порожнім, щоб не змінювати"' : '';
            echo '<input id="f_' . h($name) . '" type="' . $type . '" name="' . h($name) . '" value="'
               . ($field['type'] === 'password' ? '' : h($value)) . '"' . $hint . $disabled . '>';
        }
        if (isset($errors[$name])) {
            echo '<div class="error">' . h($errors[$name]) . '</div>';
        }
        echo '</div>';
    }
    echo '<button type="submit">Зберегти</button> <a class="btn light" href="index.php">Скасувати</a></form>';
    page_footer();
}

function crud_delete(string $key): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit('405: видалення можливе лише методом POST.');
    }
    csrf_check();
    $e = entity($key);
    $pkValues = pk_from($e, $_POST['pk'] ?? null);
    if ($pkValues === null) {
        abort(400, 'Некоректний запит.');
    }
    $bind = [];
    $where = pk_where($pkValues, $bind);
    try {
        $st = db()->prepare('DELETE FROM ' . $e['table'] . ' WHERE ' . $where);
        $st->execute($bind);
        if ($st->rowCount() === 0) {
            flash('err', 'Запис не знайдено — можливо, його вже видалено.');
        } else {
            flash('ok', 'Запис видалено.');
        }
    } catch (PDOException $ex) {
        if ((int) ($ex->errorInfo[1] ?? 0) === 1451) {
            $who = $e['blocked_by'] ?? 'залежними записами';
            flash('err', 'Неможливо видалити: запис пов\'язаний із ' . $who . '. Спершу видаліть або змініть залежні записи.');
        } else {
            error_log('DB error: ' . $ex->getMessage());
            flash('err', 'Помилка бази даних. Спробуйте пізніше.');
        }
    }
    redirect('index.php');
}
