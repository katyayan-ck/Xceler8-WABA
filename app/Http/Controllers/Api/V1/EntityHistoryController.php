<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\BaseController;
use App\Models\Utilities\CommHistory\CommThread;
use App\Services\Platform\Chat\ChatService;
use App\Services\Utils\EntityHistoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * @OA\Tag(
 *     name="Entity History",
 *     description="Endpoints for managing entity history, status, and communications"
 * )
 */
class EntityHistoryController extends BaseController
{
    protected $historyService;

    /** Inject the services this controller uses. */
    public function __construct(EntityHistoryService $historyService)
    {
        $this->historyService = $historyService;
    }

    /**
     * Get entity history
     *
     * Retrieves full history including status and threaded communications for an entity.
     *
     * @OA\Get(
     *     path="/history/{entityType}/{entityId}",
     *     operationId="getEntityHistory",
     *     tags={"Entity History"},
     *     summary="Get entity history",
     *     description="Retrieve status and communication threads for an entity",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="entityType",
     *         in="path",
     *         required=true,
     *         description="Entity type (e.g., Booking, Quote)",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Parameter(
     *         name="entityId",
     *         in="path",
     *         required=true,
     *         description="Entity ID",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="History retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="history/{entityType}/{entityId}"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2203011, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.CHAT.VIEW.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="History retrieved"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="History not found"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function getHistory(string $entityType, int $entityId): JsonResponse
    {
        try {
            // DEC-095 #2 / BUG-182: registered entity types only, record access checked
            $entity = app(ChatService::class)->entityForApi($entityType, $entityId, (int) auth()->id());
            $master = $entity->getAttribute('commMaster');
            if (! $master) {
                return $this->notFoundResponse('History');
            }
            $threads = $master->rootThreads()->with('children', 'media', 'actor', 'action')->get();

            return $this->successResponse($threads, 'History retrieved');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get History', [
                'entity_type' => $entityType,
                'entity_id' => $entityId,
            ]);
        }
    }

    /**
     * Add thread/comment to entity history
     *
     * Adds a new communication thread or reply to an entity's history.
     *
     * @OA\Post(
     *     path="/history/{entityType}/{entityId}/thread",
     *     operationId="addEntityThread",
     *     tags={"Entity History"},
     *     summary="Add comment to entity history",
     *     description="Add a new thread or reply with optional attachments",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="entityType",
     *         in="path",
     *         required=true,
     *         description="Entity type (e.g., Booking, Quote)",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Parameter(
     *         name="entityId",
     *         in="path",
     *         required=true,
     *         description="Entity ID",
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"action_key"},
     *
     *             @OA\Property(property="action_key", type="string", example="remarked"),
     *             @OA\Property(property="title", type="string", nullable=true),
     *             @OA\Property(property="message", type="string", nullable=true),
     *             @OA\Property(property="parent_id", type="integer", nullable=true),
     *             @OA\Property(property="attachments", type="array", @OA\Items(type="string"), nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Comment added",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="history/{entityType}/{entityId}/thread"),
     *             @OA\Property(property="method", type="string", example="post"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=201),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2203022, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.CHAT.CREATE.CREATED"),
     *             @OA\Property(property="project_response_message", type="string", example="Comment added"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=400, description="Invalid input"),
     *     @OA\Response(response=404, description="Entity not found"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function addThread(Request $request, string $entityType, int $entityId): JsonResponse
    {
        try {
            $validated = $request->validate([
                'action_key' => 'required|string',
                'title' => 'string|nullable',
                'message' => 'string|nullable',
                'parent_id' => 'integer|nullable',
                'attachments' => 'array',
                'attachments.*' => 'file',
            ]);

            $entity = app(ChatService::class)->entityForApi($entityType, $entityId, (int) auth()->id());   // BUG-182
            $master = $entity->getAttribute('commMaster') ?? $this->historyService->createMaster($entity, $entity->getAttribute('title') ?? 'Entity History', null, 'active');

            $parent = ($validated['parent_id'] ?? null) ? CommThread::findOrFail($validated['parent_id']) : null;

            $attachments = [];
            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $attachments[] = ['path' => $file->store('attachments')];
                }
            }

            $thread = $this->historyService->addThread(
                $master,
                $validated['action_key'],
                $validated['title'] ?? null,
                $validated['message'] ?? null,
                $attachments,
                $parent
            );

            return $this->successResponse($thread, 'Comment added', 201);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Add Comment', [
                'entity_type' => $entityType,
                'entity_id' => $entityId,
            ]);
        }
    }
}
