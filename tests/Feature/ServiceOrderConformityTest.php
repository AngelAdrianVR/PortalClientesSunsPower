<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderBreakdown;
use App\Models\ServiceOrderBreakdownItem;
use App\Models\ServiceOrderBreakdownSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ServiceOrderConformityTest extends TestCase
{
    use RefreshDatabase;

    private function makeScenario(string $breakdownStatus = ServiceOrderBreakdown::STATUS_CONFIRMED): array
    {
        config([
            'portal.erp_url' => 'https://erp.example.test',
            'portal.erp_storage_url' => 'https://erp.example.test/storage',
        ]);

        $client = Client::create(['name' => 'Cliente Conformidad', 'tax_id' => 'XAXX010101000']);
        $order = ServiceOrder::create([
            'client_id' => $client->id,
            'status' => 'Completado',
            'service_number' => 'S-CONF-001',
            'total_amount' => 20000,
        ]);

        $product = Product::create(['name' => 'Panel solar 550W', 'sku' => 'PANEL-550']);

        $breakdown = ServiceOrderBreakdown::create([
            'service_order_id' => $order->id,
            'status' => $breakdownStatus,
            'public_token' => 'token-publico-123',
            'confirmed_at' => $breakdownStatus === ServiceOrderBreakdown::STATUS_CONFIRMED ? now() : null,
        ]);

        ServiceOrderBreakdownItem::create([
            'service_order_breakdown_id' => $breakdown->id,
            'product_id' => $product->id,
            'quantity' => 6,
            'unit' => 'pieza',
        ]);

        return [$client, $order, $breakdown];
    }

    public function test_unsigned_conformity_format_is_shown_with_flashy_sign_action(): void
    {
        [$client, $order] = $this->makeScenario();

        $response = $this->actingAs($client, 'portal')->get(route('services.show', $order));

        $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Services/Show')
            ->where('conformity.is_confirmed', true)
            ->where('conformity.is_signed', false)
            ->where('conformity.needs_signature', true)
            ->where('conformity.status_label', 'Pendiente de firma')
            ->where('conformity.public_url', 'https://erp.example.test/formato-conformidad/'.$order->id.'/token-publico-123')
            ->where('conformity.pdf_url', 'https://erp.example.test/formato-conformidad/'.$order->id.'/token-publico-123/pdf')
            ->where('conformity.items.0.name', 'Panel solar 550W')
            ->where('conformity.items.0.quantity', 6)
            ->where('conformity.totals_by_unit.0.quantity', 6)
            ->where('conformity.client_signature', null)
        );
    }

    public function test_signed_conformity_format_shows_client_signature_and_stops_prompting(): void
    {
        [$client, $order, $breakdown] = $this->makeScenario();

        ServiceOrderBreakdownSignature::create([
            'service_order_breakdown_id' => $breakdown->id,
            'action' => ServiceOrderBreakdownSignature::ACTION_CLIENT,
            'signer_name' => 'Juan Pérez',
            'signature_path' => 'service-order-breakdowns/signatures/cliente-1.png',
            'signed_at' => now(),
            'meta' => ['no_observations' => true],
        ]);

        $response = $this->actingAs($client, 'portal')->get(route('services.show', $order));

        $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('conformity.needs_signature', false)
            ->where('conformity.is_signed', true)
            ->where('conformity.status_label', 'Firmado')
            ->where('conformity.client_signature.signer_name', 'Juan Pérez')
            ->where('conformity.client_signature.no_observations', true)
            ->where(
                'conformity.client_signature.signature_url',
                'https://erp.example.test/storage/service-order-breakdowns/signatures/cliente-1.png'
            )
        );
    }

    public function test_pending_breakdown_is_shown_but_not_signable_yet(): void
    {
        [$client, $order] = $this->makeScenario(ServiceOrderBreakdown::STATUS_PENDING_CONFIRMATION);

        $response = $this->actingAs($client, 'portal')->get(route('services.show', $order));

        $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('conformity.is_confirmed', false)
            ->where('conformity.needs_signature', false)
            ->where('conformity.public_url', null)
            ->where('conformity.status_label', 'En revisión')
        );
    }
}
