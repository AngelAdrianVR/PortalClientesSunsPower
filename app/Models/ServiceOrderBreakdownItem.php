<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Espejo de solo lectura de los materiales del despiece del ERP
 * (`service_order_breakdown_items`).
 */
class ServiceOrderBreakdownItem extends Model
{
    protected $table = 'service_order_breakdown_items';

    protected $fillable = [
        'service_order_breakdown_id',
        'product_id',
        'quantity',
        'unit',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
        ];
    }

    public function breakdown(): BelongsTo
    {
        return $this->belongsTo(ServiceOrderBreakdown::class, 'service_order_breakdown_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
