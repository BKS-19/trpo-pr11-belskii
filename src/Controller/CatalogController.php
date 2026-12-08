<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\View;
use App\Repository\ProductRepository;

final class CatalogController
{
    public function __construct(
        private View $view,
        private ProductRepository $products,
        private ErrorController $errors
    ) {
    }

    public function index(Request $request): void
    {
        $category = trim($request->queryString('category') ?? '');
        $sort = $request->queryString('sort') === 'price' ? 'price' : 'name';

        $this->view->render('catalog/index', [
            'title' => 'Каталог',
            'products' => $this->products->search($category, $sort),
            'categories' => $this->products->categories(),
            'category' => $category,
            'sort' => $sort,
        ]);
    }

    public function show(string $id): void
    {
        $product = $this->products->find((int) $id);

        if ($product === null) {
            $this->errors->notFound();
            return;
        }

        $this->view->render('catalog/show', [
            'title' => $product->name,
            'product' => $product,
        ]);
    }
}
