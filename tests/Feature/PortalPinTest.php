<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ServiceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PortalPinTest extends TestCase
{
    use RefreshDatabase;

    private function makeClient(array $attributes = []): Client
    {
        $client = Client::create(array_merge([
            'name' => 'Cliente Demo',
            'tax_id' => 'XAXX010101000',
        ], $attributes));

        $client->contacts()->create([
            'name' => 'Contacto Demo',
            'email' => 'demo@example.com',
            'phone' => '5512345678',
            'is_primary' => true,
        ]);

        return $client;
    }

    public function test_client_can_login_with_pin(): void
    {
        $client = $this->makeClient(['portal_pin' => '1234']);

        $response = $this->post(route('login.pin'), ['pin' => '1234']);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($client, 'portal');
    }

    public function test_unknown_pin_cannot_login(): void
    {
        $this->makeClient(['portal_pin' => '1234']);

        $response = $this->post(route('login.pin'), ['pin' => '9999']);

        $response->assertSessionHasErrors('pin');
        $this->assertGuest('portal');
    }

    public function test_client_can_create_pin_from_profile(): void
    {
        $client = $this->makeClient();

        $response = $this->actingAs($client, 'portal')
            ->post(route('portal.profile.pin'), ['pin' => '4321']);

        $response->assertSessionHasNoErrors();
        $this->assertSame('4321', $client->fresh()->portal_pin);
    }

    public function test_pin_already_taken_by_another_client_is_rejected(): void
    {
        $this->makeClient(['name' => 'Otro Cliente', 'portal_pin' => '1111']);
        $client = $this->makeClient(['name' => 'Cliente Dos']);

        $response = $this->actingAs($client, 'portal')
            ->post(route('portal.profile.pin'), ['pin' => '1111']);

        $response->assertSessionHasErrors('pin');
        $this->assertNull($client->fresh()->portal_pin);
    }

    public function test_client_can_change_own_pin(): void
    {
        $client = $this->makeClient(['portal_pin' => '1234']);

        $response = $this->actingAs($client, 'portal')
            ->post(route('portal.profile.pin'), ['pin' => '5678']);

        $response->assertSessionHasNoErrors();
        $this->assertSame('5678', $client->fresh()->portal_pin);
    }

    public function test_profile_shows_client_information_and_pin_status(): void
    {
        $client = $this->makeClient();

        $response = $this->actingAs($client, 'portal')->get(route('portal.profile.show'));

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Profile/Show')
            ->where('client.name', 'Cliente Demo')
            ->where('client.tax_id', 'XAXX010101000')
            ->where('client.phone', '5512345678')
            ->where('client.has_pin', false)
        );
    }

    public function test_client_can_upload_profile_photo(): void
    {
        Storage::fake('public');
        $client = $this->makeClient();

        $tmp = tempnam(sys_get_temp_dir(), 'avatar');
        file_put_contents($tmp, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $file = new UploadedFile($tmp, 'avatar.png', 'image/png', null, true);

        $response = $this->actingAs($client, 'portal')->post(route('portal.profile.photo'), [
            'photo' => $file,
        ]);

        $response->assertSessionHasNoErrors();

        $path = $client->fresh()->portal_photo_path;
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_service_details_include_all_monitoring_sites(): void
    {
        $client = $this->makeClient();

        $order = ServiceOrder::create([
            'client_id' => $client->id,
            'status' => 'Aceptado',
            'service_number' => 'S-100',
            'total_amount' => 1000,
            'monitoring_credentials' => [
                [
                    'page_name' => 'Growatt',
                    'username' => 'usuario-demo',
                    'password' => 'secreto123',
                    'url' => 'https://growatt.com',
                ],
                [
                    'page_name' => 'SolisCloud',
                    'username' => 'usuario-solis',
                    'password' => 'otro456',
                    'url' => null,
                ],
            ],
        ]);

        $response = $this->actingAs($client, 'portal')->get(route('services.show', $order));

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Services/Show')
            ->has('service.monitoring_credentials', 2)
            ->where('service.monitoring_credentials.0.page_name', 'Growatt')
            ->where('service.monitoring_credentials.0.username', 'usuario-demo')
            ->where('service.monitoring_credentials.0.password', 'secreto123')
            ->where('service.monitoring_credentials.0.url', 'https://growatt.com')
            ->where('service.monitoring_credentials.1.page_name', 'SolisCloud')
            ->where('service.monitoring_credentials.1.url', null)
        );
    }

    public function test_legacy_single_monitoring_site_is_still_shown(): void
    {
        $client = $this->makeClient();

        $order = ServiceOrder::create([
            'client_id' => $client->id,
            'status' => 'Aceptado',
            'service_number' => 'S-101',
            'total_amount' => 1000,
            'monitoring_credentials' => [
                'page_name' => 'Growatt',
                'username' => 'usuario-demo',
                'password' => 'secreto123',
                'url' => null,
            ],
        ]);

        $response = $this->actingAs($client, 'portal')->get(route('services.show', $order));

        $response->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Services/Show')
            ->has('service.monitoring_credentials', 1)
            ->where('service.monitoring_credentials.0.page_name', 'Growatt')
        );
    }
}
