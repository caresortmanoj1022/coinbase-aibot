<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Research results recorded from the paper engine (engine/tools/horizon_study.py), served read-only.
 */
class StudyController extends Controller
{
    public function holdingTime(): JsonResponse
    {
        $path = resource_path('demo/holding_time_study.json');
        abort_unless(is_file($path), 404, 'The holding-time study has not been published yet.');

        return response()->json(json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR));
    }

    /** Model v1 / v2 results (engine/tools/export_ai_summary.py). */
    public function aiModel(): JsonResponse
    {
        $path = resource_path('demo/ai_models.json');
        abort_unless(is_file($path), 404, 'The AI model results have not been published yet.');

        return response()->json(json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR));
    }
}
