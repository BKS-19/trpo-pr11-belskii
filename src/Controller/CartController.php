<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Repository\ProductRepository;
use App\Service\CartService;
use InvalidArgumentException;

final class CartController
{
    public function __construct(
        private View $view,
        private Session $session,
        private ProductRepository $products,
        private CartService $cart,
        private ErrorController $errors
    ) {
    }

    public function index(): void
    {
        $this->show();
    }

    public function add(Request $request): void
    {
        $this->change('add', $request->form);
    }

    public function update(Request $request): void
    {
        $this->change('update', $request->form);
    }

    public function remove(Request $request): void
    {
        $this->change('remove', $request->form);
    }

    private function change(string $action, array $input): void
    {
        $id = filter_var($input['product_id'] ?? null, FILTER_VALIDATE_INT);
        $product = $id === false ? null : $this->products->find($id);

        if ($product === null) {
            $this->errors->notFound();
            return;
        }

        $cart = $this->session->cart();
        $messages = [
            'add' => 'Товар добавлен в корзину.',
            'update' => 'Количество обновлено.',
            'remove' => 'Товар удалён из корзины.',
        ];

        try {
            $cart = match ($action) {
                'add' => $this->cart->add(
                    $cart,
                    $product,
                    array_key_exists('quantity', $input)
                        ? (int) filter_var($input['quantity'], FILTER_VALIDATE_INT)
                        : 1
                ),
                'update' => $this->cart->set(
                    $cart,
                    $product,
                    (int) filter_var($input['quantity'] ?? null, FILTER_VALIDATE_INT)
                ),
                'remove' => $this->cart->remove($cart, $product),
            };
        } catch (InvalidArgumentException $exception) {
            $this->show($exception->getMessage(), 422);
            return;
        }

        $this->session->replaceCart($cart);
        $this->session->setFlash($messages[$action]);
        header('Location: /cart', true, 302);
    }

    private function show(?string $error = null, int $status = 200): void
    {
        $summary = $this->cart->summary($this->session->cart());
        $this->view->render('cart/index', [
            'title' => 'Корзина',
            'items' => $summary['items'],
            'total' => $summary['total'],
            'flash' => $this->session->pullFlash(),
            'error' => $error,
        ], $status);
    }
}
