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
     * Supports AI tagging if enabled in settings.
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
