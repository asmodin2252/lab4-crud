<?php
declare(strict_types=1);

function fk(string $from, string $label, string $id = 'id'): array
{
    return ['from' => $from, 'id' => $id, 'label' => $label, 'order' => $label];
}

function entities(): array
{
    $statuses = [
        'new' => 'Нове', 'processing' => 'В обробці', 'shipped' => 'Відправлено',
        'completed' => 'Виконано', 'cancelled' => 'Скасовано',
    ];

    return [
        'manufacturers' => [
            'title'  => 'Виробники',
            'table'  => 'manufacturers',
            'pk'     => ['id'],
            'fields' => [
                'name'    => ['label' => 'Назва', 'type' => 'text', 'required' => true, 'max' => 100, 'unique' => true],
                'country' => ['label' => 'Країна', 'type' => 'text', 'max' => 100],
            ],
            'select'     => ['m.id AS id', 'm.name AS name', 'm.country AS country'],
            'from'       => 'manufacturers m',
            'columns'    => ['id' => 'ID', 'name' => 'Назва', 'country' => 'Країна'],
            'search'     => ['m.name', 'm.country'],
            'order'      => 'm.id',
            'blocked_by' => 'товарами цього виробника',
        ],
        'categories' => [
            'title'  => 'Категорії',
            'table'  => 'categories',
            'pk'     => ['id'],
            'fields' => [
                'name'        => ['label' => 'Назва', 'type' => 'text', 'required' => true, 'max' => 100, 'unique' => true],
                'parent_type' => ['label' => 'Тип', 'type' => 'enum', 'required' => true,
                                  'options' => ['component' => 'Комплектуюча', 'peripheral' => 'Периферія']],
            ],
            'select'     => ['c.id AS id', 'c.name AS name', 'c.parent_type AS parent_type'],
            'from'       => 'categories c',
            'columns'    => ['id' => 'ID', 'name' => 'Назва', 'parent_type' => 'Тип'],
            'search'     => ['c.name'],
            'order'      => 'c.id',
            'blocked_by' => 'товарами цієї категорії',
        ],
        'components' => [
            'title'  => 'Товари (комплектуючі та периферія)',
            'table'  => 'components',
            'pk'     => ['id'],
            'fields' => [
                'name'            => ['label' => 'Назва', 'type' => 'text', 'required' => true, 'max' => 150],
                'category_id'     => ['label' => 'Категорія', 'type' => 'fk', 'required' => true, 'ref' => fk('categories', 'name')],
                'manufacturer_id' => ['label' => 'Виробник', 'type' => 'fk', 'required' => true, 'ref' => fk('manufacturers', 'name')],
                'price'           => ['label' => 'Ціна, грн', 'type' => 'decimal', 'required' => true, 'min' => 0.01, 'max' => 99999999],
                'stock_qty'       => ['label' => 'Залишок, шт.', 'type' => 'int', 'required' => true, 'min' => 0, 'max' => 1000000],
            ],
            'select'  => ['c.id AS id', 'c.name AS name', 'cat.name AS category', 'm.name AS manufacturer', 'c.price AS price', 'c.stock_qty AS stock_qty'],
            'from'    => 'components c JOIN categories cat ON cat.id = c.category_id JOIN manufacturers m ON m.id = c.manufacturer_id',
            'columns' => ['id' => 'ID', 'name' => 'Назва', 'category' => 'Категорія', 'manufacturer' => 'Виробник', 'price' => 'Ціна, грн', 'stock_qty' => 'Залишок'],
            'search'  => ['c.name', 'cat.name', 'm.name'],
            'order'   => 'c.id',
            'blocked_by' => 'збірками або замовленнями',
        ],
        'specs' => [
            'title'  => 'Характеристики товарів',
            'table'  => 'component_specs',
            'pk'     => ['component_id', 'spec_name'],
            'fields' => [
                'component_id' => ['label' => 'Товар', 'type' => 'fk', 'required' => true, 'ref' => fk('components', 'name')],
                'spec_name'    => ['label' => 'Характеристика', 'type' => 'text', 'required' => true, 'max' => 50],
                'spec_value'   => ['label' => 'Значення', 'type' => 'text', 'required' => true, 'max' => 100],
            ],
            'select'  => ['s.component_id AS component_id', 's.spec_name AS spec_name', 'c.name AS component', 's.spec_value AS spec_value'],
            'from'    => 'component_specs s JOIN components c ON c.id = s.component_id',
            'columns' => ['component' => 'Товар', 'spec_name' => 'Характеристика', 'spec_value' => 'Значення'],
            'search'  => ['c.name', 's.spec_name', 's.spec_value'],
            'order'   => 's.component_id, s.spec_name',
            'validate' => function (array $d): array {
                $errors = [];
                if (($d['spec_name'] ?? '') === 'Тип підключення'
                    && !in_array($d['spec_value'] ?? '', ['USB', 'Бездротовий', 'Bluetooth'], true)) {
                    $errors['spec_value'] = 'Для «Тип підключення» допустимі значення: USB, Бездротовий, Bluetooth.';
                }
                return $errors;
            },
        ],
        'users' => [
            'title'  => 'Користувачі',
            'table'  => 'users',
            'pk'     => ['id'],
            'fields' => [
                'name'     => ['label' => "Ім'я", 'type' => 'text', 'required' => true, 'max' => 100],
                'email'    => ['label' => 'Email', 'type' => 'email', 'required' => true, 'max' => 150, 'unique' => true],
                'password' => ['label' => 'Пароль', 'type' => 'password', 'column' => 'password_hash', 'min' => 6, 'max' => 72],
                'role'     => ['label' => 'Роль', 'type' => 'enum', 'required' => true,
                               'options' => ['user' => 'Користувач', 'content_manager' => 'Контент-менеджер', 'admin' => 'Адміністратор']],
            ],
            'select'     => ['u.id AS id', 'u.name AS name', 'u.email AS email', 'u.role AS role', 'u.registered_at AS registered_at'],
            'from'       => 'users u',
            'columns'    => ['id' => 'ID', 'name' => "Ім'я", 'email' => 'Email', 'role' => 'Роль', 'registered_at' => 'Зареєстровано'],
            'search'     => ['u.name', 'u.email'],
            'order'      => 'u.id',
            'blocked_by' => 'замовленнями цього користувача',
        ],
        'builds' => [
            'title'  => 'Збірки ПК',
            'table'  => 'builds',
            'pk'     => ['id'],
            'fields' => [
                'user_id' => ['label' => 'Власник', 'type' => 'fk', 'required' => true, 'ref' => fk('users', 'name')],
                'name'    => ['label' => 'Назва збірки', 'type' => 'text', 'required' => true, 'max' => 100],
            ],
            'select'  => ['b.id AS id', 'b.name AS name', 'u.name AS owner', 'b.created_at AS created_at'],
            'from'    => 'builds b JOIN users u ON u.id = b.user_id',
            'columns' => ['id' => 'ID', 'name' => 'Назва', 'owner' => 'Власник', 'created_at' => 'Створено'],
            'search'  => ['b.name', 'u.name'],
            'order'   => 'b.id',
            'blocked_by' => 'залежними записами',
        ],
        'build_components' => [
            'title'  => 'Склад збірок',
            'table'  => 'build_components',
            'pk'     => ['build_id', 'component_id'],
            'fields' => [
                'build_id'     => ['label' => 'Збірка', 'type' => 'fk', 'required' => true,
                                   'ref' => ['from' => 'builds b JOIN users u ON u.id = b.user_id', 'id' => 'b.id',
                                             'label' => "CONCAT(b.name, ' (', u.name, ')')", 'order' => 'b.id']],
                'component_id' => ['label' => 'Товар', 'type' => 'fk', 'required' => true, 'ref' => fk('components', 'name')],
                'qty'          => ['label' => 'Кількість', 'type' => 'int', 'required' => true, 'min' => 1, 'max' => 100],
            ],
            'select'  => ['bc.build_id AS build_id', 'bc.component_id AS component_id', 'b.name AS build', 'c.name AS component', 'bc.qty AS qty'],
            'from'    => 'build_components bc JOIN builds b ON b.id = bc.build_id JOIN components c ON c.id = bc.component_id',
            'columns' => ['build' => 'Збірка', 'component' => 'Товар', 'qty' => 'К-сть'],
            'search'  => ['b.name', 'c.name'],
            'order'   => 'bc.build_id, bc.component_id',
        ],
        'orders' => [
            'title'  => 'Замовлення',
            'table'  => 'orders',
            'pk'     => ['id'],
            'fields' => [
                'user_id' => ['label' => 'Замовник', 'type' => 'fk', 'required' => true, 'ref' => fk('users', 'name')],
                'status'  => ['label' => 'Статус', 'type' => 'enum', 'required' => true, 'options' => $statuses],
            ],
            'select'  => ['o.id AS id', 'u.name AS customer', 'o.order_date AS order_date', 'o.status AS status',
                          'COALESCE((SELECT SUM(oi.qty * oi.price_at_order) FROM order_items oi WHERE oi.order_id = o.id), 0) AS total'],
            'from'    => 'orders o JOIN users u ON u.id = o.user_id',
            'columns' => ['id' => '№', 'customer' => 'Замовник', 'order_date' => 'Дата', 'status' => 'Статус', 'total' => 'Сума, грн'],
            'search'  => ['u.name', 'o.status'],
            'order'   => 'o.id',
        ],
        'order_items' => [
            'title'  => 'Позиції замовлень',
            'table'  => 'order_items',
            'pk'     => ['order_id', 'component_id'],
            'fields' => [
                'order_id'       => ['label' => 'Замовлення', 'type' => 'fk', 'required' => true,
                                     'ref' => ['from' => 'orders o JOIN users u ON u.id = o.user_id', 'id' => 'o.id',
                                               'label' => "CONCAT('№', o.id, ' — ', u.name)", 'order' => 'o.id']],
                'component_id'   => ['label' => 'Товар', 'type' => 'fk', 'required' => true, 'ref' => fk('components', 'name')],
                'qty'            => ['label' => 'Кількість', 'type' => 'int', 'required' => true, 'min' => 1, 'max' => 100],
                'price_at_order' => ['label' => 'Ціна на момент замовлення, грн', 'type' => 'decimal', 'required' => true, 'min' => 0.01, 'max' => 99999999],
            ],
            'select'  => ['oi.order_id AS order_id', 'oi.component_id AS component_id', 'c.name AS component', 'oi.qty AS qty', 'oi.price_at_order AS price_at_order'],
            'from'    => 'order_items oi JOIN components c ON c.id = oi.component_id',
            'columns' => ['order_id' => '№ замовлення', 'component' => 'Товар', 'qty' => 'К-сть', 'price_at_order' => 'Ціна, грн'],
            'search'  => ['c.name'],
            'order'   => 'oi.order_id, oi.component_id',
        ],
    ];
}

function entity(string $key): array
{
    $all = entities();
    if (!isset($all[$key])) {
        abort(404, 'Розділ не знайдено');
    }
    return $all[$key];
}
