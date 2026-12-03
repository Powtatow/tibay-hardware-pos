<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('sales/index', [
            'sales' => Sale::query()->latest('sold_at')->paginate(30),
        ]);
    }

    public function show(Sale $sale): Response
    {
        return Inertia::render('sales/show', ['sale' => $sale->load('items')]);
    }
}
