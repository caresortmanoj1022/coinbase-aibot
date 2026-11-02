<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EngineRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TradeController extends Controller
{
    public function __construct(private readonly EngineRepository $engine) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'include_test' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json(
            $this->engine->trades($data['include_test'] ?? true, $data['per_page'] ?? 25)
        );
    }

    public function show(int $id): JsonResponse
    {
        $trade = $this->engine->trade($id);
        abort_if($trade === null, 404);

        return response()->json($trade);
    }

    public function performance(Request $request): JsonResponse
    {
        $data = $request->validate(['include_test' => ['sometimes', 'boolean']]);

        return response()->json($this->engine->performance($data['include_test'] ?? false));
    }
}
