<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Espejo de solo lectura de las firmas del despiece del ERP
 * (`service_order_breakdown_signatures`).
 */
class ServiceOrderBreakdownSignature extends Model
{
    protected $table = 'service_order_breakdown_signatures';

    public const ACTION_ELABORATION = 'elaboracion';
    public const ACTION_CONFIRMATION = 'confirmacion';
    public const ACTION_CORRECTION = 'correccion';
    public const ACTION_CLIENT = 'cliente';
    public const ACTION_INTERNAL = 'interno';

    protected $fillable = [
        'service_order_breakdown_id',
        'user_id',
        'action',
        'signer_name',
        'position',
        'signature_path',
        'signed_at',
        'notes',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function breakdown(): BelongsTo
    {
        return $this->belongsTo(ServiceOrderBreakdown::class, 'service_order_breakdown_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
