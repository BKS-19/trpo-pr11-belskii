<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Service\CartService;
use App\Service\CheckoutService;
use App\Validation\OrderValidator;
use Throwable;

final class CheckoutController
{
    public function __construct(
        private View $view,
        private Session $session,
        private CartService $cart,
        private CheckoutService $checkout,
        private OrderValidator $validator,
        private ErrorController $errors,
        private array $methods
    ) {
    }

    public function index(): void
    {
        $this->show($this->validator->values([]), [], $this->cart->summary($this->session->cart()));
    }

    public function submit(Request $request): void
    {
        if (!$this->session->validToken($request->form['_token'] ?? null)) {
            $this->errors->forbidden();
            return;
        }

        $summary = $this->cart->summary($this->session->cart());

        if ($summary['items'] === []) {
            header('Location: /cart', true, 303);
            return;
        }

        $values = $this->validator->values($request->form);
        $errors = $this->validator->errors($values, $this->methods);

        if ($errors !== []) {
            $this->show($values, $errors, $summary, 422);
            return;
        }

        try {
            $order = $this->checkout->place($values, $this->methods[$values['delivery']], $summary);
        } catch (Throwable $exception) {
            error_log($exception->getMessage());
            $this->show($values, ['form' => 'Не удалось сохранить заказ. Попробуйте ещё раз.'], $summary, 500);
            return;
        }

        $this->session->rememberOrder($order->id);
        $this->session->replaceCart([]);
        header('Location: /checkout/success?order=' . rawurlencode($order->id), true, 303);
    }

    public function success(Request $request): void
    {
        $id = $request->queryString('order');

        if (!is_string($id) || $id !== $this->session->lastOrder()) {
            $this->errors->notFound();
            return;
        }

        $order = $this->checkout->confirmation($id);

        if ($order === null) {
            $this->errors->notFound();
            return;
        }

        $this->view->render('checkout/success', ['title' => 'Заказ принят', 'order' => $order]);
    }

    private function show(array $values, array $errors, array $summary, int $status = 200): void
    {
        $this->view->render('checkout/index', [
            'title' => 'Оформление заказа',
            'values' => $values,
            'errors' => $errors,
            'summary' => $summary,
            'methods' => $this->methods,
            'pickupPoint' => OrderValidator::PICKUP_POINT,
        ], $status);
    }
}
