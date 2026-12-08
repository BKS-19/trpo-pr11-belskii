<?php

declare(strict_types=1);

use App\Controller\CartController;
use App\Controller\CatalogController;
use App\Controller\CheckoutController;
use App\Controller\ErrorController;
use App\Controller\HomeController;
use App\Core\Data;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Service\CartService;
use App\Service\CheckoutService;
use App\Validation\OrderValidator;

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }

    $path = __DIR__ . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';

    if (is_file($path)) {
        require $path;
    }
});

$root = dirname(__DIR__);
$dataset = $root . '/dataset';
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => ($_SERVER['HTTPS'] ?? '') === 'on',
    'use_only_cookies' => 1,
    'use_strict_mode' => 1,
]);
$session = new Session();
$products = new ProductRepository($dataset, Data::json($root . '/data/catalog-meta.json'));
$cart = new CartService($products);
$view = new View($root . '/views', Data::json($dataset . '/pages.json'), [
    'cartCount' => $cart->summary($session->cart())['count'],
    'csrf' => $session->token(),
]);
$home = new HomeController($view, $dataset . '/assets/shop-logo.svg');
$errors = new ErrorController($view);
$catalog = new CatalogController($view, $products, $errors);
$basket = new CartController($view, $session, $products, $cart, $errors);
$controllers = [
    'HomeController' => $home,
    'CatalogController' => new class($catalog, new Request($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/', $_GET, $_POST)) {
        public function __construct(private CatalogController $catalog, private Request $request)
        {
        }

        public function index(): void
        {
            $this->catalog->index($this->request);
        }
    },
    'ErrorController' => $errors,
];

$orders = new OrderRepository($root . '/data', $dataset . '/orders_seed.json');
$methods = [];

foreach (Data::json($dataset . '/delivery_methods.json') as $method) {
    $method['price'] = (int) round($method['price'] * 100);
    $methods[$method['id']] = $method;
}

$checkout = new CheckoutController(
    $view,
    $session,
    $cart,
    new CheckoutService($orders),
    new OrderValidator(),
    $errors,
    $methods
);

$router = new Router($errors->notFound(...));

foreach (Data::csv($dataset . '/routes.csv') as $route) {
    $router->add($route['method'], $route['path'], [$controllers[$route['controller']], $route['action']]);
}

$router->add('GET', '/product/{id}', $catalog->show(...));
$router->add('GET', '/shop-logo', $home->logo(...));

$router->add('GET', '/cart', $basket->index(...));
$router->add('POST', '/cart/add', static fn () => $basket->add(Request::fromGlobals()));
$router->add('POST', '/cart/update', static fn () => $basket->update(Request::fromGlobals()));
$router->add('POST', '/cart/remove', static fn () => $basket->remove(Request::fromGlobals()));

$router->add('GET', '/checkout', $checkout->index(...));
$router->add('POST', '/checkout', static fn () => $checkout->submit(Request::fromGlobals()));
$router->add('GET', '/checkout/success', static fn () => $checkout->success(Request::fromGlobals()));

return $router;
