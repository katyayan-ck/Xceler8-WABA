<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\BaseController;
use App\Models\Utilities\CommHistory\CommThread;
use App\Services\Platform\Chat\ChatService;
use App\Services\Utils\EntityHistoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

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
