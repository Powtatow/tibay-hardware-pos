<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Support\Money;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    private const PESOS = 'regex:/^\d{1,3}(,?\d{3})*(\.\d{1,2})?$/';

    private const QTY = 'regex:/^\d{1,3}(,?\d{3})*(\.\d{1,3})?$/';

    public function index(Request $request): Response
    {
        $user = $request->user();
        $branches = $user->isOwner() ? Branch::orderBy('id')->get(['id', 'name']) : Branch::whereKey($user->branch_id)->get(['id', 'name']);
        $search = trim((string) $request->query('q', ''));

        $products = Product::query()
            ->with(['units', 'category:id,name', 'stocks'])
            ->when($search !== '', fn (Builder $q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")->orWhere('barcode', $search)))
            ->when($request->integer('category'), fn (Builder $q, int $c) => $q->where('category_id', $c))
            ->when($request->boolean('low'), fn (Builder $q) => $q->whereHas('stocks', fn ($s) => $s->whereColumn('stocks.quantity', '<=', 'products.low_stock_level')))
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'barcode' => $p->barcode,
                'category' => $p->category?->name,
                'base_unit' => $p->base_unit,
                'price' => (int) $p->price,
                'active' => $p->active,
                'units' => $p->units->map->only(['id', 'name', 'factor', 'price'])->values(),
                'stock' => $p->stocks->mapWithKeys(fn ($s) => [$s->branch_id => (int) $s->quantity]),
                'low_stock_level' => (int) $p->low_stock_level,
                'low' => $p->stocks->contains(fn ($s) => $s->quantity <= $p->low_stock_level),
            ]);

        return Inertia::render('products/index', [
            'products' => $products,
            'branches' => $branches,
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'filters' => ['q' => $search, 'category' => $request->integer('category') ?: null, 'low' => $request->boolean('low')],
            'canEdit' => $user->isOwner(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('products/form', ['product' => null, 'categories' => Category::orderBy('name')->get(['id', 'name'])]);
    }

    public function edit(Product $product): Response
    {
        $product->load('units');

        return Inertia::render('products/form', [
            'product' => [
                ...$product->only(['id', 'name', 'sku', 'barcode', 'category_id', 'base_unit', 'active']),
                'price' => number_format($product->price / 100, 2, '.', ''),
                'cost' => number_format($product->cost / 100, 2, '.', ''),
                'low_stock_level' => Qty::format((int) $product->low_stock_level),
                'units' => $product->units->map(fn ($u) => [
                    'name' => $u->name, 'factor' => Qty::format((int) $u->factor), 'price' => number_format($u->price / 100, 2, '.', ''),
                ]),
            ],
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->save(new Product, $this->validated($request));

        return to_route('products.index')->with('success', 'Product added.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $this->save($product, $this->validated($request, $product));

        return to_route('products.index')->with('success', 'Product saved.');
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sku' => ['required', 'string', 'max:40', Rule::unique('products', 'sku')->ignore($product)],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products', 'barcode')->ignore($product)],
            'category_id' => ['required', 'exists:categories,id'],
            'base_unit' => ['required', 'string', 'max:20'],
            'price' => ['required', self::PESOS],
            'cost' => ['nullable', self::PESOS],
            'low_stock_level' => ['nullable', self::QTY],
            'active' => ['boolean'],
            'units' => ['array', 'max:5'],
            'units.*.name' => ['required', 'string', 'max:30'],
            'units.*.factor' => ['required', self::QTY, function ($attr, $value, $fail) {
                if (Qty::fromInput($value) <= 0) {
                    $fail('A unit must hold more than 0 of the base unit.');
                }
            }],
            'units.*.price' => ['required', self::PESOS],
        ], [
            'price.regex' => 'Enter a price like 265 or 2,250.50.',
            'units.*.factor.regex' => 'Enter how many base units, like 25 or 0.5.',
        ]);
    }

    private function save(Product $product, array $data): void
    {
        DB::transaction(function () use ($product, $data) {
            $product->fill([
                'name' => $data['name'],
                'sku' => $data['sku'],
                'barcode' => ($data['barcode'] ?? '') === '' ? null : $data['barcode'],
                'category_id' => $data['category_id'],
                'base_unit' => $data['base_unit'],
                'price' => Money::fromInput($data['price']),
                'cost' => Money::fromInput($data['cost'] ?? '0'),
                'low_stock_level' => Qty::fromInput($data['low_stock_level'] ?? '0'),
                'active' => $data['active'] ?? true,
            ])->save();

            // shortcut: units are replaced on save; old sales keep their own copy of unit name/factor/price.
            $product->units()->delete();
            foreach ($data['units'] ?? [] as $u) {
                $product->units()->create(['name' => $u['name'], 'factor' => Qty::fromInput($u['factor']), 'price' => Money::fromInput($u['price'])]);
            }

            foreach (Branch::pluck('id') as $branchId) {
                $product->stocks()->withoutGlobalScopes()->firstOrCreate(['branch_id' => $branchId], ['quantity' => 0]);
            }
        });
    }
}
