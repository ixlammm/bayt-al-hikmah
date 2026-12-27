<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Library;
use App\Services\PointLedger;
use App\Support\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The signed-in seller's store: the `libraries` row owned by their Firebase account.
 */
class StoreController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $library = $this->ownedLibrary($request);

        return response()->json([
            'store' => $library ? $this->payload($library) : null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $uid = (string) $request->attributes->get('firebase_uid');

        if (Library::query()->where('firebase_uid', $uid)->exists()) {
            return response()->json([
                'message' => 'A store already exists for this account.',
            ], 409);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'owner_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:50'],
            'city' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'picture' => ['nullable', 'image', 'max:4096'],
        ]);

        $email = $request->attributes->get('firebase_email');
        $picture = $request->file('picture')?->store('libraries', 'public');

        $library = DB::transaction(function () use ($data, $email, $picture, $uid) {
            $library = Library::query()->create([
                'firebase_uid' => $uid,
                'name' => trim($data['name']),
                'owner_name' => trim($data['owner_name']),
                'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
                'slug' => $this->uniqueSlug($data['name'], is_string($email) ? $email : null, $uid),
                'picture' => $picture,
                'has_physical_location' => true,
                'physical_location' => trim($data['city']),
                'email' => is_string($email) && $email !== '' ? $email : null,
                'phone' => trim($data['phone']),
                'show_contact_details' => true,
                'is_verified' => false,
                'is_partner' => false,
            ]);

            app(PointLedger::class)->welcome($library);

            return $library;
        });

        $library->refresh();

        return response()->json([
            'store' => $this->payload($library),
        ], 201);
    }

    public function updatePicture(Request $request): JsonResponse
    {
        $library = $this->ownedLibrary($request);

        if (! $library) {
            return response()->json([
                'message' => 'No store is linked to this account.',
            ], 403);
        }

        $request->validate([
            'picture' => ['nullable', 'image', 'max:4096'],
            'remove_picture' => ['nullable', 'boolean'],
        ]);

        $oldPicture = $library->picture;

        if ($request->hasFile('picture')) {
            $picture = $request->file('picture')->store('libraries', 'public');
        } elseif ($request->boolean('remove_picture')) {
            $picture = null;
        } else {
            return response()->json([
                'message' => 'Choose a picture to upload.',
            ], 422);
        }

        $library->update(['picture' => $picture]);

        if ($oldPicture !== $picture) {
            Media::delete($oldPicture);
        }

        $library->refresh();

        return response()->json([
            'store' => $this->payload($library),
        ]);
    }

    private function ownedLibrary(Request $request): ?Library
    {
        $uid = $request->attributes->get('firebase_uid');

        if (! is_string($uid) || $uid === '') {
            return null;
        }

        return Library::query()->where('firebase_uid', $uid)->first();
    }

    /**
     * Arabic store names do not survive Str::slug(), so fall back to the email
     * local part, then to the Firebase uid, and always keep it unique.
     */
    private function uniqueSlug(string $name, ?string $email, string $uid): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = Str::slug((string) strstr($email ?? '', '@', true));
        }

        if ($base === '') {
            $base = 'store-'.substr($uid, 0, 8);
        }

        $slug = $base;
        $suffix = 2;

        while (Library::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    /** @return array<string, mixed> */
    private function payload(Library $library): array
    {
        return [
            'name' => $library->name,
            'slug' => $library->slug,
            'picture' => Media::url($library->picture),
            'owner_name' => $library->owner_name,
            'phone' => $library->phone,
            'city' => $library->physical_location,
            'description' => $library->description,
            'email' => $library->email,
            'is_trusted' => $library->is_trusted,
            'points_balance' => $library->points_balance,
            'telegram_book_cost' => (int) config('points.telegram_book', 25),
            'telegram_books_per_import' => (int) config('telegram.books_per_import', 30),
            'telegram_max_books_per_import' => (int) config('telegram.max_books_per_import', 50),
            'created_at' => $library->created_at?->toIso8601String(),
        ];
    }
}
