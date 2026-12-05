<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\BaseController;
use App\Models\Utilities\Docs\DocGroup;
use App\Models\Utilities\Docs\Document;
use App\Services\DocService;
use App\Services\Platform\Chat\ChatService;
use App\Services\Platform\Docs\DocsService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * @OA\Tag(
 *     name="Documents",
 *     description="Endpoints for managing documents"
 * )
 */
class DocController extends BaseController
{
    protected $docService;

    /** Inject the services this controller uses. */
    public function __construct(DocService $docService)
    {
        $this->docService = $docService;
    }

    /**
     * Upload document
     *
     * Uploads a new document, either standalone or bound to an entity.
     * Supports automatic tagging if enabled in settings.
     *
     * @OA\Post(
     *     path="/docs/upload",
     *     operationId="uploadDocument",
     *     tags={"Documents"},
     *     summary="Upload document",
     *     description="Upload standalone or entity-bound document",
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *
     *             @OA\Schema(
     *                 required={"title","file"},
     *
     *                 @OA\Property(property="title", type="string", example="Contract Document"),
     *                 @OA\Property(property="description", type="string", nullable=true, example="Annual contract"),
     *                 @OA\Property(property="category_key", type="string", example="contracts"),
     *                 @OA\Property(property="expiry_date", type="string", format="date", nullable=true, example="2026-12-31"),
     *                 @OA\Property(property="file", type="file", description="Document file"),
     *                 @OA\Property(property="entity_type", type="string", nullable=true, example="Branch"),
     *                 @OA\Property(property="entity_id", type="integer", nullable=true, example=1),
     *                 @OA\Property(property="requires_approval", type="boolean", default=false)
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Document uploaded",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="docs/upload"),
     *             @OA\Property(property="method", type="string", example="post"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=201),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2204272, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.DOCS.UPLOAD.CREATED"),
     *             @OA\Property(property="project_response_message", type="string", example="Document uploaded"),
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
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function upload(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'title' => 'required|string',
                'description' => 'string|nullable',
                'category_key' => 'required|string',
                'expiry_date' => 'date|nullable',
                'file' => 'required|file',
                'entity_type' => 'string|nullable',
                'entity_id' => 'integer|nullable',
                'requires_approval' => 'boolean',
            ]);

            $entity = ($validated['entity_type'] ?? null) && ($validated['entity_id'] ?? null)
                ? app(ChatService::class)->entityForApi($validated['entity_type'], (int) $validated['entity_id'], (int) auth()->id())   // BUG-182
                : null;

            $doc = $this->docService->upload($validated, $entity);

            return $this->successResponse($doc, 'Document uploaded', 201);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Upload Document');
        }
    }

    /**
     * Get my documents
     *
     * Retrieves list of user's own and accessible documents.
     *
     * @OA\Get(
     *     path="/docs/my",
     *     operationId="getMyDocuments",
     *     tags={"Documents"},
     *     summary="Get my documents",
     *     description="List own and accessible documents",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Documents retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="docs/my"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2204411, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.DOCS.LIST.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Documents retrieved"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function getMyDocs(Request $request): JsonResponse
    {
        try {
            $docs = $this->docService->getMyDocuments(Auth::user());

            return $this->successResponse($docs, 'Documents retrieved');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get My Documents');
        }
    }

    /**
     * Create temp group
     *
     * Creates a new temporary document group for quick access/sharing.
     *
     * @OA\Post(
     *     path="/docs/groups",
     *     operationId="createDocGroup",
     *     tags={"Documents"},
     *     summary="Create document group",
     *     description="Create temp group for documents",
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name"},
     *
     *             @OA\Property(property="name", type="string", example="Project Files"),
     *             @OA\Property(property="description", type="string", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Group created",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="docs/groups"),
     *             @OA\Property(property="method", type="string", example="post"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=201),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2204022, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.DOCS.CREATE.CREATED"),
     *             @OA\Property(property="project_response_message", type="string", example="Group created"),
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
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function createGroup(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'name' => 'required|string',
                'description' => 'string|nullable',
            ]);

            $group = $this->docService->createGroup($validated);

            return $this->successResponse($group, 'Group created', 201);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Create Group');
        }
    }

    /**
     * Add document to group
     *
     * Adds a document to a temporary group.
     *
     * @OA\Post(
     *     path="/docs/groups/{groupId}/add",
     *     operationId="addToDocGroup",
     *     tags={"Documents"},
     *     summary="Add to group",
     *     description="Add document to temp group",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="groupId",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"doc_id"},
     *
     *             @OA\Property(property="doc_id", type="integer", example=1)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Added to group",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="docs/groups/{groupId}/add"),
     *             @OA\Property(property="method", type="string", example="post"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2204031, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.DOCS.EDIT.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Added to group"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function addToGroup(Request $request, int $groupId): JsonResponse
    {
        try {
            $validated = $request->validate(['doc_id' => 'required|integer|exists:xlr8_utils_docs_document,id']);

            $group = $this->ownGroup($groupId);   // DEC-095 #2 / BUG-182: only the caller's group and a document they may see
            $doc = $this->visibleDoc((int) $validated['doc_id']);

            $this->docService->addToGroup($group, $doc);

            return $this->successResponse(null, 'Added to group');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Add to Group');
        }
    }

    /**
     * Remove document from group
     *
     * Removes a document from a temporary group.
     *
     * @OA\Delete(
     *     path="/docs/groups/{groupId}/remove/{docId}",
     *     operationId="removeFromDocGroup",
     *     tags={"Documents"},
     *     summary="Remove from group",
     *     description="Remove document from temp group",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="groupId",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Parameter(
     *         name="docId",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Removed from group",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="docs/groups/{groupId}/remove/{docId}"),
     *             @OA\Property(property="method", type="string", example="delete"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2204031, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.DOCS.EDIT.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Removed from group"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Not found"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function removeFromGroup(int $groupId, int $docId): JsonResponse
    {
        try {
            $group = $this->ownGroup($groupId);   // BUG-182
            $doc = $this->visibleDoc($docId);

            $this->docService->removeFromGroup($group, $doc);

            return $this->successResponse(null, 'Removed from group');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Remove from Group');
        }
    }

    /**
     * Download group as ZIP
     *
     * Downloads all documents in a group as a ZIP file.
     *
     * @OA\Get(
     *     path="/docs/groups/{groupId}/zip",
     *     operationId="downloadGroupZip",
     *     tags={"Documents"},
     *     summary="Download group ZIP",
     *     description="Download temp group as ZIP",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="groupId",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="ZIP downloaded",
     *
     *         @OA\MediaType(
     *             mediaType="application/zip",
     *
     *             @OA\Schema(type="string", format="binary")
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Group not found"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function downloadGroupZip(int $groupId): Response
    {
        try {
            $group = $this->ownGroup($groupId);   // BUG-182
            $zipPath = $this->docService->downloadGroupZip($group);

            return response()->download($zipPath)->deleteFileAfterSend(true);
        } catch (Throwable $e) {
            return $this->handleException($e, 'Download Group ZIP');
        }
    }

    /**
     * Search documents
     *
     * Searches accessible documents by query.
     *
     * @OA\Get(
     *     path="/docs/search",
     *     operationId="searchDocuments",
     *     tags={"Documents"},
     *     summary="Search documents",
     *     description="Full-text search on accessible documents",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="query",
     *         in="query",
     *         required=true,
     *
     *         @OA\Schema(type="string", example="contract")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Search results",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="docs/search"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2204421, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.DOCS.SEARCH.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Search results"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *             @OA\Property(property="data", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *
     *     @OA\Response(response=400, description="Invalid input"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function search(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate(['query' => 'required|string']);
            $results = $this->docService->search($validated['query'], Auth::user());

            return $this->successResponse($results, 'Search results');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Search Documents');
        }
    }

    /**
     * Get document analytics
     *
     * Retrieves analytics like views/downloads for user's documents.
     *
     * @OA\Get(
     *     path="/docs/analytics",
     *     operationId="getDocAnalytics",
     *     tags={"Documents"},
     *     summary="Get analytics",
     *     description="Document views/downloads stats",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Analytics retrieved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="docs/analytics"),
     *             @OA\Property(property="method", type="string", example="get"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2204091, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.DOCS.REPORT.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Analytics retrieved"),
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
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function getAnalytics(Request $request): JsonResponse
    {
        try {
            $analytics = $this->docService->getAnalytics(Auth::user());

            return $this->successResponse($analytics, 'Analytics retrieved');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Get Analytics');
        }
    }

    /**
     * Approve document
     *
     * Approves a document if workflow required.
     *
     * @OA\Post(
     *     path="/docs/{docId}/approve",
     *     operationId="approveDocument",
     *     tags={"Documents"},
     *     summary="Approve document",
     *     description="Approve pending document",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="docId",
     *         in="path",
     *         required=true,
     *
     *         @OA\Schema(type="integer")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Document approved",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="api", type="string", example="docs/{docId}/approve"),
     *             @OA\Property(property="method", type="string", example="post"),
     *             @OA\Property(property="api_version", type="string", example="v1"),
     *             @OA\Property(property="http_response_code", type="integer", example=200),
     *             @OA\Property(property="status", type="string", enum={"Success", "Failed", "Timeout"}, example="Success"),
     *             @OA\Property(property="project_response_code", type="integer", example=2204061, description="MMPPAAR project response code"),
     *             @OA\Property(property="project_response_key", type="string", example="UTL.DOCS.MANAGE.SUCCESS"),
     *             @OA\Property(property="project_response_message", type="string", example="Document approved"),
     *             @OA\Property(property="errors", type="array", @OA\Items(type="object", @OA\Property(property="field", type="string"), @OA\Property(property="code", type="string"), @OA\Property(property="message", type="string"))),
     *             @OA\Property(property="warnings", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", type="object"),
     *             @OA\Property(property="request_id", type="string", example="K7Q2M9XA"),
     *             @OA\Property(property="timestamp", type="string", format="date-time"),
     *             @OA\Property(property="time_taken", type="integer", example=42),
     *             @OA\Property(property="sync_timestamp", type="string", nullable=true, example=null),
     *         )
     *     ),
     *
     *     @OA\Response(response=404, description="Document not found"),
     *     @OA\Response(response=403, description="Forbidden"),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=500, description="Internal server error")
     * )
     */
    public function approve(int $docId): JsonResponse
    {
        try {
            if (! Auth::user()?->can('utl.docs.mg')) {   // BUG-182: approving is a document manager's action
                throw new AuthorizationException;
            }
            $doc = $this->visibleDoc($docId);
            $this->docService->approve($doc, Auth::user());

            return $this->successResponse(null, 'Document approved');
        } catch (Throwable $e) {
            return $this->handleException($e, 'Approve Document');
        }
    }

    /**
     * A document group the caller may use: their own, or any group for a document manager (DEC-095 #2, BUG-182).
     *
     * @throws AuthorizationException
     */
    private function ownGroup(int $groupId): DocGroup
    {
        $group = DocGroup::findOrFail($groupId);
        if ((int) $group->getAttribute('user_id') !== (int) Auth::id() && ! Auth::user()?->can('utl.docs.mg')) {
            throw new AuthorizationException;
        }

        return $group;
    }

    /**
     * A document the caller may see (`DocsService::canView()`, the only visibility rule).
     *
     * @throws AuthorizationException
     */
    private function visibleDoc(int $docId): Document
    {
        $doc = Document::findOrFail($docId);
        if (! app(DocsService::class)->canView($docId, (int) Auth::id())) {
            throw new AuthorizationException;
        }

        return $doc;
    }
}
