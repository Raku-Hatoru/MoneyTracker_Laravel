<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $query = $request->user()->tags();

        if ($q !== '') {
            $query->where('name', 'like', '%'.mb_strtolower($q).'%');
        }

        return response()->json([
            'data' => $query->get(),
        ]);
    }
}
