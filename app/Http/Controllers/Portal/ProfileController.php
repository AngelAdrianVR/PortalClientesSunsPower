<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Client;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Configuraciones del perfil del cliente dentro del portal:
 * datos personales visibles, foto de perfil y PIN de acceso de 4 dígitos.
 */
class ProfileController extends Controller
{
    /** Disco y carpeta donde se guardan las fotos de perfil. */
    private const PHOTO_DISK = 'public';

    private const PHOTO_FOLDER = 'portal-photos';

    public function show(Request $request): Response
    {
        /** @var Client $client */
        $client = $request->user('portal');
        $client->load('contacts');

        $mainContact = $client->contacts->firstWhere('is_primary', true) ?? $client->contacts->first();

        return Inertia::render('Profile/Show', [
            'client' => [
                'id' => $client->id,
                'name' => $client->name,
                'contact_person' => $client->contact_person,
                'tax_id' => $client->tax_id,
                'phone' => $mainContact->phone ?? null,
                'email' => $mainContact->email ?? null,
                'photo_url' => $client->portal_photo_url,
                'has_pin' => (bool) $client->portal_pin,
            ],
        ]);
    }

    /**
     * Crea o cambia el PIN de acceso. Siempre se valida que sea único entre clientes.
     */
    public function updatePin(Request $request): RedirectResponse
    {
        /** @var Client $client */
        $client = $request->user('portal');

        $validated = $request->validate([
            'pin' => ['required', 'digits:4'],
        ], [
            'pin.required' => 'Ingresa un PIN de 4 dígitos.',
            'pin.digits' => 'El PIN debe tener exactamente 4 dígitos.',
        ]);

        $pin = $validated['pin'];

        $taken = Client::query()
            ->where('portal_pin', $pin)
            ->where('id', '!=', $client->id)
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'pin' => 'Otro usuario ya tiene ese PIN. Ingresa uno diferente.',
            ]);
        }

        try {
            $client->forceFill(['portal_pin' => $pin])->save();
        } catch (QueryException $exception) {
            // Salvaguarda ante dos clientes eligiendo el mismo PIN a la vez.
            throw ValidationException::withMessages([
                'pin' => 'Otro usuario ya tiene ese PIN. Ingresa uno diferente.',
            ]);
        }

        return back()->with('success', 'PIN guardado correctamente. Ya puedes iniciar sesión con él.');
    }

    /**
     * Actualiza la foto de perfil del cliente.
     */
    public function updatePhoto(Request $request): RedirectResponse
    {
        /** @var Client $client */
        $client = $request->user('portal');

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'photo.required' => 'Selecciona una imagen para tu foto de perfil.',
            'photo.image' => 'El archivo debe ser una imagen.',
            'photo.mimes' => 'Formato no válido. Usa JPG, PNG o WEBP.',
            'photo.max' => 'La imagen no debe superar 4 MB.',
        ]);

        $file = $request->file('photo');
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        $path = $file->storeAs(self::PHOTO_FOLDER, Str::uuid()->toString().'.'.$extension, self::PHOTO_DISK);

        $oldPath = $client->portal_photo_path;
        $client->forceFill(['portal_photo_path' => $path])->save();

        if ($oldPath && $oldPath !== $path) {
            Storage::disk(self::PHOTO_DISK)->delete($oldPath);
        }

        return back()->with('success', 'Foto de perfil actualizada correctamente.');
    }
}
