<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\PortalPayment;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderBreakdownSignature;
use App\Services\PortfolioService;
use App\Services\ReceiptService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ServiceController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var Client $client */
        $client = $request->user('portal');

        $services = $client->serviceOrders()
            ->whereIn('status', ServiceOrder::PORTAL_STATUSES)
            ->addSelect([
                'paid_principal' => PortfolioService::paidPrincipalSubquery(),
            ])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ServiceOrder $o) => [
                'id' => $o->id,
                'service_number' => $o->service_number ?: 'Orden #'.$o->id,
                'system_type' => $o->system_type,
                'status' => $o->status,
                'start_date' => $o->start_date?->format('Y-m-d'),
                'installation_address' => $o->installation_address,
                'payment_method' => $o->payment_method,
                'total_amount' => round((float) $o->total_amount, 2),
                'balance' => round(max(0.0, (float) $o->total_amount - (float) ($o->paid_principal ?? 0)), 2),
            ]);

        return Inertia::render('Services/Index', [
            'services' => $services,
            'clientBalance' => PortfolioService::balanceFor($client),
        ]);
    }

    public function show(Request $request, ServiceOrder $serviceOrder): Response
    {
        abort_unless($serviceOrder->client_id === (int) $request->user('portal')?->id, 404);

        $serviceOrder->load([
            'client.contacts',
            'payments.media',
            'paymentInstallments',
            'contract',
            'evidences.media',
            'breakdown.items.product',
            'breakdown.signatures.user',
        ]);

        $client = $serviceOrder->client;
        $mainContact = $client->contacts->firstWhere('is_primary', true) ?? $client->contacts->first();

        $installments = $serviceOrder->paymentInstallments
            ->sortBy(fn ($i) => $i->installment_number)
            ->values()
            ->map(fn ($i) => [
                'id' => $i->id,
                'installment_number' => $i->installment_number,
                'label' => $i->label,
                'projected_date' => $i->projected_date?->format('Y-m-d'),
                'amount' => round((float) $i->amount, 2),
                'status' => $i->current_status,
                'days_late' => $i->days_late,
                'months_of_interest' => $i->months_of_interest,
                'interest' => $i->calculateInterest(),
                'total_with_interest' => $i->total_with_interest,
                'paid_amount' => round((float) $i->paid_amount, 2),
                'paid_date' => $i->paid_date?->format('Y-m-d'),
            ]);

        $payments = $serviceOrder->payments
            ->sortByDesc(fn ($p) => $p->payment_date?->timestamp ?? 0)
            ->values()
            ->map(fn ($p) => [
                'id' => $p->id,
                'payment_date' => $p->payment_date?->format('Y-m-d'),
                'amount' => round((float) $p->amount, 2),
                'interest_amount' => round((float) $p->interest_amount, 2),
                'method' => $p->method,
                'reference' => $p->reference,
                'notes' => $p->notes,
                'receipt_url' => ReceiptService::url($p->getFirstMedia('receipts')),
            ]);

        $abonos = PortalPayment::query()
            ->where('client_id', $client->id)
            ->where('service_order_id', $serviceOrder->id)
            ->with('media')
            ->latest()
            ->get()
            ->map(fn (PortalPayment $p) => [
                'id' => $p->id,
                'created_at' => $p->created_at?->format('Y-m-d H:i'),
                'payment_date' => $p->payment_date?->format('Y-m-d'),
                'amount' => round((float) $p->amount, 2),
                'method' => $p->method,
                'reference' => $p->reference,
                'status' => $p->status,
                'rejection_reason' => $p->rejection_reason,
                'receipt_url' => ReceiptService::url($p->getFirstMedia('receipts')),
            ]);

        $evidences = $serviceOrder->evidences
            ->sortBy(fn ($evidence) => [(int) ($evidence->order ?? 999), $evidence->id])
            ->map(function ($evidence) {
                $media = $evidence->media
                    ->where('collection_name', 'specific_evidences')
                    ->map(fn ($item) => [
                        'id' => $item->id,
                        'file_name' => $item->file_name,
                        'mime_type' => $item->mime_type,
                        'is_image' => str_starts_with((string) $item->mime_type, 'image/'),
                        'url' => ReceiptService::url($item),
                    ])
                    ->values()
                    ->all();

                return [
                    'id' => $evidence->id,
                    'title' => $evidence->title ?: 'Evidencia',
                    'description' => $evidence->description,
                    'comment' => $evidence->comment,
                    'media' => $media,
                ];
            })
            ->filter(fn (array $evidence) => count($evidence['media']) > 0)
            ->values()
            ->all();

        return Inertia::render('Services/Show', [
            'service' => [
                'id' => $serviceOrder->id,
                'service_number' => $serviceOrder->service_number ?: 'Orden #'.$serviceOrder->id,
                'system_type' => $serviceOrder->system_type,
                'rate_type' => $serviceOrder->rate_type,
                'status' => $serviceOrder->status,
                'start_date' => $serviceOrder->start_date?->format('Y-m-d'),
                'completion_date' => $serviceOrder->completion_date?->format('Y-m-d'),
                'payment_method' => $serviceOrder->payment_method,
                'down_payment' => round((float) $serviceOrder->down_payment, 2),
                'total_amount' => round((float) $serviceOrder->total_amount, 2),
                'voltage' => $serviceOrder->voltage,
                'number_of_units' => $serviceOrder->number_of_units,
                'unit_capacity' => $serviceOrder->unit_capacity,
                'total_capacity' => $serviceOrder->total_capacity,
                'meter_number' => $serviceOrder->meter_number,
                'installation_address' => $serviceOrder->installation_address,
                'monitoring_credentials' => $this->monitoringCredentials($serviceOrder),
                'contract' => $serviceOrder->contract ? [
                    'status' => $serviceOrder->contract->status,
                    'signed_url' => $serviceOrder->contract->signed_url,
                    'generated_at' => $serviceOrder->contract->generated_at?->format('Y-m-d'),
                ] : null,
            ],
            'client' => [
                'id' => $client->id,
                'name' => $client->name,
                'tax_id' => $client->tax_id,
                'full_address' => $client->full_address,
                'contact_email' => $mainContact->email ?? null,
                'contact_phone' => $mainContact->phone ?? null,
            ],
            'installments' => $installments,
            'payments' => $payments,
            'abonos' => $abonos,
            'evidences' => $evidences,
            'conformity' => $this->conformityPayload($serviceOrder),
            'balance' => PortfolioService::balanceForOrder($serviceOrder),
            'methods' => PortalPayment::METHODS,
        ]);
    }

    /**
     * Formato de conformidad del cliente (despiece de materiales y firmas).
     * El cliente firma desde el enlace público del ERP que incluye el token.
     */
    private function conformityPayload(ServiceOrder $serviceOrder): ?array
    {
        $breakdown = $serviceOrder->breakdown;

        if (! $breakdown) {
            return null;
        }

        $breakdown->loadMissing(['items.product', 'signatures.user']);

        $items = $breakdown->items
            ->sortBy('id')
            ->map(fn ($item) => [
                'id' => $item->id,
                'name' => $item->product?->name ?? 'Producto eliminado',
                'sku' => $item->product?->sku,
                'quantity' => round((float) $item->quantity, 2),
                'unit' => $item->unit,
                'unit_label' => $item->unit === 'metro' ? 'metros' : 'piezas',
            ])
            ->values()
            ->all();

        $clientSignature = $breakdown->signature(ServiceOrderBreakdownSignature::ACTION_CLIENT);
        $internalSignature = $breakdown->signature(ServiceOrderBreakdownSignature::ACTION_INTERNAL);
        $isConfirmed = $breakdown->isConfirmed();
        $hasClientSignature = $clientSignature !== null;

        // Sin materiales ni estado confirmado/firmado el formato aún no existe para el cliente.
        if (count($items) === 0 && ! $isConfirmed && ! $hasClientSignature) {
            return null;
        }

        $totalsByUnit = collect($items)
            ->groupBy('unit')
            ->map(fn ($group, $unit) => [
                'unit' => $unit,
                'label' => $unit === 'metro' ? 'metros' : 'piezas',
                'quantity' => round((float) $group->sum('quantity'), 2),
            ])
            ->values()
            ->all();

        $token = $breakdown->public_token;
        $baseUrl = $this->erpBaseUrl();
        $publicUrl = null;
        $pdfUrl = null;

        if ($isConfirmed && $token && $baseUrl !== '') {
            $path = '/formato-conformidad/'.$serviceOrder->id.'/'.$token;
            $publicUrl = $baseUrl.$path;
            $pdfUrl = $baseUrl.$path.'/pdf';
        }

        $signatureUrl = fn (?string $path) => $path ? $this->erpStorageFileUrl($path) : null;

        $statusLabel = ! $isConfirmed
            ? 'En revisión'
            : ($hasClientSignature ? 'Firmado' : 'Pendiente de firma');

        return [
            'id' => $breakdown->id,
            'status' => $breakdown->status,
            'status_label' => $statusLabel,
            'is_confirmed' => $isConfirmed,
            'is_signed' => $hasClientSignature,
            'needs_signature' => $isConfirmed && ! $hasClientSignature,
            'confirmed_at' => $breakdown->confirmed_at?->format('d/m/Y H:i'),
            'public_url' => $publicUrl,
            'pdf_url' => $pdfUrl,
            'items' => $items,
            'totals_by_unit' => $totalsByUnit,
            'client_signature' => $clientSignature ? [
                'signer_name' => $clientSignature->signer_name,
                'signed_at' => $clientSignature->signed_at?->format('d/m/Y H:i'),
                'notes' => $clientSignature->notes,
                'no_observations' => (bool) (($clientSignature->meta['no_observations'] ?? false)),
                'signature_url' => $signatureUrl($clientSignature->signature_path),
            ] : null,
            'spmx_signature' => $internalSignature ? [
                'name' => $internalSignature->signer_name ?: $internalSignature->user?->name,
                'position' => $internalSignature->position,
                'signed_at' => $internalSignature->signed_at?->format('d/m/Y H:i'),
                'signature_url' => $signatureUrl($internalSignature->signature_path),
            ] : null,
        ];
    }

    /**
     * Base pública del ERP; si no está configurada, se deduce de ERP_STORAGE_URL.
     */
    private function erpBaseUrl(): string
    {
        $base = rtrim((string) config('portal.erp_url'), '/');
        if ($base !== '') {
            return $base;
        }

        $storage = rtrim((string) config('portal.erp_storage_url'), '/');
        if ($storage !== '') {
            return (string) preg_replace('#/storage$#', '', $storage);
        }

        return rtrim((string) config('app.url'), '/');
    }

    private function erpStorageFileUrl(string $path): ?string
    {
        $storage = rtrim((string) config('portal.erp_storage_url'), '/');

        if ($storage === '') {
            return null;
        }

        return $storage.'/'.ltrim($path, '/');
    }

    /**
     * Sitios de monitoreo capturados en el ERP (lista normalizada).
     * Admite el formato anterior de un solo objeto.
     */
    private function monitoringCredentials(ServiceOrder $serviceOrder): array
    {
        $stored = $serviceOrder->monitoring_credentials;

        if (! is_array($stored) || $stored === []) {
            return [];
        }

        $items = array_is_list($stored) ? $stored : [$stored];
        $result = [];

        foreach ($items as $item) {
            if (! is_array($item) || empty($item['page_name'])) {
                continue;
            }

            $result[] = [
                'page_name' => $item['page_name'] ?? null,
                'username' => $item['username'] ?? null,
                'password' => $item['password'] ?? null,
                'url' => $item['url'] ?? null,
            ];
        }

        return $result;
    }
}
