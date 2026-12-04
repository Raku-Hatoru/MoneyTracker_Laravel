<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = $request->user()
            ->categories()
            ->orderByRaw('CASE WHEN parent_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('id');

        if ($request->filled('type') && in_array($request->query('type'), ['income', 'expense'], true)) {
            $query->where('type', $request->query('type'));
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateCategory($request);

        $category = $request->user()->categories()->create($validated);

        return response()->json([
            'message' => 'Kategori berhasil dibuat.',
            'data' => $category,
        ], 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        abort_if($category->user_id !== $request->user()->id, 403);

        $validated = $this->validateCategory($request, $category);
        $category->update($validated);

        return response()->json([
            'message' => 'Kategori berhasil diperbarui.',
            'data' => $category->fresh(),
        ]);
    }

    public function destroy(Request $request, Category $category): JsonResponse
    {
        abort_if($category->user_id !== $request->user()->id, 403);

        DB::transaction(function () use ($category): void {
            $category->children()->delete();
            $category->delete();
        });

        return response()->json([
            'message' => 'Kategori berhasil dihapus.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCategory(Request $request, ?Category $existing = null): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'type' => ['required', 'in:income,expense'],
            'parent_id' => ['nullable', 'integer'],
            'icon' => ['required', 'string', 'max:64'],
            'color_hex' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $validated['color_hex'] = strtoupper($validated['color_hex']);

        if (! empty($validated['parent_id'])) {
            if ($existing && (int) $validated['parent_id'] === $existing->id) {
                throw ValidationException::withMessages([
                    'parent_id' => ['Kategori tidak bisa menjadi induk bagi dirinya sendiri.'],
                ]);
            }

            $parent = Category::where('id', $validated['parent_id'])
                ->where('user_id', $request->user()->id)
                ->whereNull('parent_id')
                ->first();

            if (! $parent || $parent->type !== $validated['type']) {
                throw ValidationException::withMessages([
                    'parent_id' => ['Kategori induk tidak valid atau berbeda tipe.'],
                ]);
            }
        } else {
            $validated['parent_id'] = null;
        }

        return $validated;
    }
}
