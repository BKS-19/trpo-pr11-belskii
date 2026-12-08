<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\View;

final class ErrorController
{
    public function __construct(private View $view)
    {
    }

    public function notFound(): void
    {
        $this->show(404, 'Страница не найдена', 'Проверьте адрес или вернитесь к списку товаров.');
    }

    public function forbidden(): void
    {
        $this->show(403, 'Запрос отклонён', 'Откройте форму заново и повторите действие.');
    }

    public function methodNotAllowed(): void
    {
        $this->show(405, 'Метод не поддерживается', 'Перейдите к доступным действиям через каталог или корзину.');
    }

    public function serverError(): void
    {
        $this->show(500, 'Ошибка магазина', 'Обновите страницу через несколько секунд.');
    }

    private function show(int $status, string $title, string $message): void
    {
        $this->view->render('errors/status', ['title' => $title, 'message' => $message], $status);
    }
}
