<?php

declare(strict_types=1);

namespace App\Core;

use App\Controller\CartController;
use App\Controller\CatalogController;
use App\Controller\CheckoutController;
use App\Controller\ErrorController;
use App\Controller\HomeController;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Service\CartService;
use App\Service\CheckoutService;
use App\Validation\OrderValidator;
use Closure;
use RuntimeException;
use Throwable;

final class Application
{
    public function __construct(private string $root)
    {
    }

    public function run(Request $request): void
    {
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");

        try {
            $router = $this->buildRouter($request);
            $router->dispatch($request->method, $request->uri);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            $view = new View($this->root . '/views', ['store_name' => 'Учебный магазин'], ['cartCount' => 0]);
            (new ErrorController($view))->serverError();
        }
    }

    private function buildRouter(Request $request): Router
    {
        $dataset = $this->root . '/dataset';
        $data = $this->root . '/data';
        $session = $this->startSession();
        $products = new ProductRepository($dataset, Data::json($data . '/catalog-meta.json'));
        $cart = new CartService($products);
        $view = new View($this->root . '/views', Data::json($dataset . '/pages.json'), [
            'cartCount' => $cart->summary($session->cart())['count'],
            'csrf' => $session->token(),
        ]);
        $errors = new ErrorController($view);
        $home = new HomeController($view, $dataset . '/assets/shop-logo.svg');
        $catalog = new CatalogController($view, $products, $errors);
        $basket = new CartController($view, $session, $products, $cart, $errors);
        $checkout = new CheckoutController(
            $view,
            $session,
            $cart,
            new CheckoutService(new OrderRepository($data, $dataset . '/orders_seed.json')),
            new OrderValidator(),
            $errors,
            $this->deliveryMethods($dataset)
        );

        $actions = [
            'HomeController' => ['index' => $home->index(...), 'about' => $home->about(...)],
            'CatalogController' => ['index' => static fn () => $catalog->index($request)],
            'ErrorController' => ['notFound' => $errors->notFound(...)],
        ];
        $router = new Router($errors->notFound(...), $errors->methodNotAllowed(...));

        foreach (Data::csv($dataset . '/routes.csv') as $route) {
            $router->add($route['method'], $route['path'], $actions[$route['controller']][$route['action']]);
        }

        $protect = static function (Closure $action) use ($session, $errors, $request): Closure {
            return static function () use ($action, $session, $errors, $request): void {
                if (!$session->validToken($request->form['_token'] ?? null)) {
                    $errors->forbidden();
                    return;
                }

                $action($request);
            };
        };

        $router->add('GET', '/product/{id}', $catalog->show(...));
        $router->add('GET', '/shop-logo', $home->logo(...));
        $router->add('GET', '/cart', $basket->index(...));
        $router->add('POST', '/cart/add', $protect($basket->add(...)));
        $router->add('POST', '/cart/update', $protect($basket->update(...)));
        $router->add('POST', '/cart/remove', $protect($basket->remove(...)));
        $router->add('GET', '/checkout', $checkout->index(...));
        $router->add('POST', '/checkout', $protect($checkout->submit(...)));
        $router->add('GET', '/checkout/success', static fn () => $checkout->success($request));

        return $router;
    }

    private function startSession(): Session
    {
        if (!session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => ($_SERVER['HTTPS'] ?? '') === 'on',
            'use_only_cookies' => 1,
            'use_strict_mode' => 1,
        ])) {
            throw new RuntimeException('Не удалось начать сессию.');
        }

        return new Session();
    }

    private function deliveryMethods(string $dataset): array
    {
        $methods = [];

        foreach (Data::json($dataset . '/delivery_methods.json') as $method) {
            $method['price'] = (int) round($method['price'] * 100);
            $methods[$method['id']] = $method;
        }

        return $methods;
    }
}
