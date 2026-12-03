<?php

namespace App\Exceptions;

use App\Models\Product;
use App\Support\Qty;
use RuntimeException;

class InsufficientStock extends RuntimeException
{
    public static function for(Product $product, int $haveMilli): self
    {
        return new self("Not enough stock: {$product->name} has ".Qty::format($haveMilli)." {$product->base_unit} left.");
    }
}
