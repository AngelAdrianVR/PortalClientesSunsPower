<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Espejo de solo lectura del despiece de materiales del ERP
 * (`service_order_breakdowns`).
 */
class ServiceOrderBreakdown extends Model
{
    protected $table = 'service_order_breakdowns';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING_CONFIRMATION = 'pending_confirmation';
    public const STATUS_CONFIRMED = 'confirmed';

    protected $fillable = [
        'service_order_id',
        'status',
        'created_by',
        'confirmed_by',
        'confirmed_at',
        'public_token',
    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
        ];
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ServiceOrderBreakdownItem::class)->orderBy('id');
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(ServiceOrderBreakdownSignature::class)->orderBy('id');
    }

    public function isConfirmed(): bool
    {
        return $this->status === self::STATUS_CONFIRMED;
    }

    public function signature(string $action): ?ServiceOrderBreakdownSignature
    {
        return $this->signatures->firstWhere('action', $action);
    }
}
