<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Espejo de solo lectura de las evidencias del checklist del ERP
 * (`service_order_evidences`). El portal solo consume la colección
 * `specific_evidences` (evidencias), no archivos adjuntos adicionales.
 */
class ServiceOrderEvidence extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $table = 'service_order_evidences';

    protected $fillable = [
        'service_order_id',
        'title',
        'description',
        'comment',
        'allows_multiple',
        'order',
    ];

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }
}
