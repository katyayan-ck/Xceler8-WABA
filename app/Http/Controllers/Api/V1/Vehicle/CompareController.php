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
 *
 * @OA\Get(path="/vehicles/compare/variants", operationId="compareVariants", tags={"Vehicles"}, summary="Compare trims of one model by features",
 *     security={{"sanctum":{}}},
 *
 *     @OA\Parameter(name="model", in="query", required=true, @OA\Schema(type="string")),
 *     @OA\Parameter(name="variants[]", in="query", required=true, @OA\Schema(type="array", @OA\Items(type="string"))),
 *     @OA\Parameter(name="only_differences", in="query", @OA\Schema(type="boolean")),
 *
 *     @OA\Response(response=200, description="data = {kind, model, columns, groups}", @OA\JsonContent(ref="#/components/schemas/ApiEnvelope")),
 *     @OA\Response(response=422, description="VEHICLE_COMPARE_SELECTION", @OA\JsonContent(ref="#/components/schemas/ApiError"))
 * )
 *
 * @OA\Get(path="/vehicles/compare/models", operationId="compareModels", tags={"Vehicles"}, summary="Compare models of one segment by specifications",
 *     security={{"sanctum":{}}},
 *
 *     @OA\Parameter(name="models[]", in="query", required=true, @OA\Schema(type="array", @OA\Items(type="string"))),
 *     @OA\Parameter(name="only_differences", in="query", @OA\Schema(type="boolean")),
 *
 *     @OA\Response(response=200, description="data = {kind, segment, columns, groups}", @OA\JsonContent(ref="#/components/schemas/ApiEnvelope")),
 *     @OA\Response(response=422, description="VEHICLE_COMPARE_SEGMENT or VEHICLE_COMPARE_SELECTION", @OA\JsonContent(ref="#/components/schemas/ApiError"))
 * )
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
