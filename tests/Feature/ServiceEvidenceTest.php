<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderEvidence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ServiceEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private function insertMedia(ServiceOrderEvidence $evidence, string $collection, string $fileName, string $mime = 'image/jpeg'): int
    {
        return DB::table('media')->insertGetId([
            'model_type' => ServiceOrderEvidence::class,
            'model_id' => $evidence->id,
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'collection_name' => $collection,
            'name' => pathinfo($fileName, PATHINFO_FILENAME),
            'file_name' => $fileName,
            'mime_type' => $mime,
            'disk' => 'erp_media',
            'conversions_disk' => 'erp_media',
            'size' => 10,
            'manipulations' => '[]',
            'custom_properties' => '[]',
            'generated_conversions' => '[]',
            'responsive_images' => '[]',
            'order_column' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_service_details_include_only_checklist_evidences_and_serve_them_securely(): void
    {
        Storage::fake('erp_media');

        $client = Client::create(['name' => 'Cliente Evidencias', 'tax_id' => 'XAXX010101000']);
        $otherClient = Client::create(['name' => 'Otro Cliente', 'tax_id' => 'XAXX010101001']);
        $order = ServiceOrder::create([
            'client_id' => $client->id,
            'status' => 'Aceptado',
            'service_number' => 'S-EV-001',
            'total_amount' => 1000,
        ]);

        $evidence = ServiceOrderEvidence::create([
            'service_order_id' => $order->id,
            'title' => 'Techos y estructura',
            'description' => 'Fotos de la instalación terminada',
            'comment' => 'Toma desde el frente',
            'order' => 1,
        ]);

        $evidenceMediaId = $this->insertMedia($evidence, 'specific_evidences', 'techo.jpg');
        $attachmentMediaId = $this->insertMedia($evidence, 'evidences', 'adjunto.pdf', 'application/pdf');

        Storage::disk('erp_media')->put($evidenceMediaId.'/techo.jpg', 'fake-image-content');
        Storage::disk('erp_media')->put($attachmentMediaId.'/adjunto.pdf', 'fake-pdf-content');

        $response = $this->actingAs($client, 'portal')->get(route('services.show', $order));

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Services/Show')
            ->has('evidences', 1)
            ->where('evidences.0.title', 'Techos y estructura')
            ->where('evidences.0.comment', 'Toma desde el frente')
            ->has('evidences.0.media', 1)
            ->where('evidences.0.media.0.file_name', 'techo.jpg')
            ->where('evidences.0.media.0.is_image', true)
        );

        $this->actingAs($client, 'portal')
            ->get(route('media.download', $evidenceMediaId))
            ->assertOk();

        $this->actingAs($client, 'portal')
            ->get(route('media.download', $attachmentMediaId))
            ->assertNotFound();

        $this->actingAs($otherClient, 'portal')
            ->get(route('media.download', $evidenceMediaId))
            ->assertNotFound();
    }
}
