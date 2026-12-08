<?php

declare(strict_types=1);

use App\Core\Data;

require dirname(__DIR__) . '/src/bootstrap.php';

function request(string $method, string $path, array $fields = []): array
{
    static $cookie = '';

    $base = rtrim($_SERVER['argv'][1] ?? 'http://127.0.0.1:8000', '/');
    $headers = ['Content-Type: application/x-www-form-urlencoded'];

    if ($cookie !== '') {
        $headers[] = 'Cookie: ' . $cookie;
    }

    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => implode("\r\n", $headers),
        'content' => http_build_query($fields),
        'follow_location' => 0,
        'ignore_errors' => true,
        'timeout' => 5,
    ]]);
    $stream = fopen($base . $path, 'rb', false, $context);

    if ($stream === false) {
        throw new RuntimeException('Не удалось обратиться к ' . $base);
    }

    try {
        $responseHeaders = stream_get_meta_data($stream)['wrapper_data'];
        $body = stream_get_contents($stream);
    } finally {
        fclose($stream);
    }

    foreach ($responseHeaders as $header) {
        if (preg_match('/^Set-Cookie:\s*([^;]+)/i', $header, $match)) {
            $cookie = $match[1];
        }
    }

    return [(int) explode(' ', $responseHeaders[0])[1], $body];
}

function check(bool $passed, string $name): void
{
    if (!$passed) {
        throw new RuntimeException('Ошибка проверки: ' . $name);
    }

    echo $name . ' — OK' . PHP_EOL;
}

$dataset = dirname(__DIR__) . '/dataset';
[$status, $productPage] = request('GET', '/product/1');
check($status === 200 && preg_match('/name="_token" value="([a-f0-9]{64})"/', $productPage, $token) === 1,
    'Токен на карточке товара');

$form = ['_token' => $token[1], 'product_id' => 1];

foreach (Data::csv($dataset . '/route_tests.csv') as $case) {
    [$status] = request($case['method'], $case['path'], $case['method'] === 'POST' ? $form : []);
    check($status === (int) $case['expected_status'], $case['method'] . ' ' . $case['path']);
}

[$status, $cart] = request('GET', '/cart');
check($status === 200 && str_contains($cart, 'Товар добавлен в корзину.') && str_contains($cart, '900 ₽'),
    'Корзина после POST и перенаправления');
[, $cart] = request('GET', '/cart');
check(!str_contains($cart, 'Товар добавлен в корзину.'), 'Разовое сообщение');
[$status] = request('GET', '/cart/remove?product_id=1');
check($status === 405, 'Изменение корзины через GET');
[$status] = request('POST', '/cart/remove', ['product_id' => 1]);
check($status === 403, 'POST без токена');
[$status, $checkout] = request('POST', '/checkout', ['_token' => $token[1]]);
check($status === 422 && str_contains($checkout, 'Введите корректный email.'), 'Пустая форма заказа');

foreach (Data::json($dataset . '/security_cases.json') as $case) {
    switch ($case['expected']) {
        case 'escaped':
            [$status, $body] = request('POST', '/checkout', [
                '_token' => $token[1],
                'name' => $case['input'],
            ]);
            $escaped = htmlspecialchars($case['input'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            check($status === 422 && str_contains($body, $escaped) && !str_contains($body, $case['input']),
                'Экранирование пользовательской строки');
            break;
        case 'rejected':
            [$status] = request('POST', '/cart/add', $form + ['quantity' => $case['qty']]);
            check($status === 422, 'Отрицательное количество');
            break;
        case 'not_found':
            [$status] = request('POST', '/cart/add', ['_token' => $token[1], 'product_id' => $case['product_id']]);
            check($status === 404, 'Неизвестный товар');
            break;
        default:
            throw new RuntimeException('Неизвестный сценарий проверки.');
    }
}
