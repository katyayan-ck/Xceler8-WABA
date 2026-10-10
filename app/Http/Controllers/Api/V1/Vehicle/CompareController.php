<?php

namespace App\Http\Controllers\Api\V1\Vehicle;

use App\Enums\ErrorCodeEnum;
use App\Http\Controllers\BaseController;
use App\Services\Vehicle\Content\CompareService;
use App\Support\Result;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Vehicle compare for the app (DEC-092 Phase 4): trims of one model by features, models of one segment by
 * specifications — the same data as the admin screen (CompareService). Needs veh.cmpr.vw.
 */
class CompareController extends BaseController
{
    /** Inject the services this controller uses. */
    public function __construct(private readonly CompareService $compare) {}

    /** API: compare up to `CompareService::MAX` variants of one model (optionally only the differences). */
    public function variants(Request $request): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate(['model' => 'required|string|max:50', 'variants' => 'required|array|max:'.CompareService::MAX,
            'variants.*' => 'string|max:50', 'only_differences' => 'nullable|boolean']);

        return $this->respond($this->compare->variants($data['model'], $data['variants'], (bool) ($data['only_differences'] ?? false)));
    }

    /** API: compare up to `CompareService::MAX` models (optionally only the differences). */
    public function models(Request $request): JsonResponse
    {
        $this->allow($request);
        $data = $request->validate(['models' => 'required|array|max:'.CompareService::MAX, 'models.*' => 'string|max:50',
            'only_differences' => 'nullable|boolean']);

        return $this->respond($this->compare->models($data['models'], (bool) ($data['only_differences'] ?? false)));
    }

    private function allow(Request $request): void
    {
        if (! $request->user()?->can('veh.cmpr.vw')) {
            abort(403);
        }
    }

    private function respond(Result $result): JsonResponse
    {
        if ($result->ok) {
            return $this->successResponse($result->data, 'Comparison ready', 200);
        }
        $status = ErrorCodeEnum::tryFrom($result->code)?->statusCode() ?? 422;

        return $this->errorResponse($result->message, $result->code, $status, [], $result->data ?: null);
    }
}
