<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Espejo de solo lectura del catálogo de productos del ERP (`products`).
 * El portal solo usa nombre y SKU para mostrar el despiece.
 */
class Product extends Model
{
    protected $table = 'products';

    protected $fillable = [
        'name',
        'sku',
    ];
}
