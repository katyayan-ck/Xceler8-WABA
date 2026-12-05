<?php

namespace App\Http\Controllers\Admin\Utils\Platform;

use App\Http\Controllers\Controller;
use App\Models\Utilities\Docs\Document;
use App\Services\Platform\Chat\ChatService;
use App\Services\Platform\Docs\DocFolderService;
use App\Services\Platform\Docs\DocsService;
use App\Support\Result;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Prologue\Alerts\Facades\Alert;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * My Docs (DEC-224: the file-manager page; its JSON endpoints are in DocsManagerController), downloads, cart and packs
 * (FRS §4, DOC-05..09), plus uploads from the My Docs drop-zone and `<x-docs.uploader>`
 * on any record screen. Every read goes through `DocsService::canView()`.
 */
class DocsLibraryController extends Controller
{
    /** Inject the services this controller uses. */
    public function __construct(private readonly DocsService $docs, private readonly ChatService $chat, private readonly DocFolderService $folders) {}

    /** My Docs — the file manager (DEC-224; needs `utl.docs.vw`). The lists load by AJAX from DocsManagerController. */
    public function index(): View
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }

        return view('admin.utils.platform.docs.index', [
            'title' => __('utils.docs.title'),
            'docTypes' => $this->docs->docTypes(),
            'canCompany' => backpack_user()->can('utl.docs.fldr'),
            'canUpload' => backpack_user()->can('utl.docs.upload'),
        ]);
    }

    /** Upload a file or an information card, into the library (path fields) or onto a record (ref_type/ref_id). */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        if (! backpack_user()->can('utl.docs.upload')) {
            abort(403);
        }
        $data = $request->validate([
            'title' => 'nullable|string|max:250',
            'description' => 'nullable|string|max:2000',
            'info_body' => 'nullable|string|max:20000',
            'file' => 'nullable|file|required_without:info_body',
            'collection' => 'nullable|string|in:'.implode(',', config('platform.docs.collections')),
            'ref_type' => 'nullable|string|max:30',
            'ref_id' => 'nullable|integer|required_with:ref_type',
            'path_entity' => 'nullable|string|max:100',
            'path_location' => 'nullable|string|max:100',
            'path_category' => 'nullable|string|max:100',
            'path_sub' => 'nullable|string|max:100',
            'path_item' => 'nullable|string|max:100',
            'fy' => 'nullable|string|max:9',
            'expiry_date' => 'nullable|date',
            // DEC-224: My Docs — home folder and the details entered at upload
            'folder_id' => 'nullable|integer',
            'doc_type' => 'nullable|string|max:100',
            'reference_no' => 'nullable|string|max:100',
            'issuer' => 'nullable|string|max:150',
            'issue_date' => 'nullable|date',
        ]);
        if (! $this->folders->canFileInto(isset($data['folder_id']) ? (int) $data['folder_id'] : null, (int) backpack_user()->id)) {
            abort(403);
        }

        $model = null;
        if (! empty($data['ref_type'])) {
            $model = $this->chat->resolve($data['ref_type'], (int) $data['ref_id']);
            abort_if($model === null, 404);
            abort_unless($this->chat->canView($model, backpack_user()->id), 403);
        }
        $meta = array_filter(array_intersect_key($data, array_flip(['title', 'description', 'info_body', 'path_entity', 'path_location', 'path_category', 'path_sub', 'path_item', 'fy', 'expiry_date', 'folder_id', 'doc_type', 'reference_no', 'issuer', 'issue_date'])), fn ($v) => $v !== null && $v !== '');

        $result = $request->hasFile('file')
            ? $this->docs->attach($model, $request->file('file'), $data['collection'] ?? 'docs', $meta)
            : $this->docs->card($meta, $model);

        return $this->respond($request, $result, __('utils.flash.document_saved'));
    }

    /**
     * `?inline=1` shows the file in the browser (image / PDF previews, DEC-069) and needs VIEW; otherwise it downloads
     * and needs DOWNLOAD — a View share previews only (DEC-224 #1, DEC-225).
     */
    public function download(Request $request, int $id): BinaryFileResponse
    {
        $level = $this->docs->level($id, (int) backpack_user()->id);
        abort_unless($level !== null && ($request->boolean('inline') || $level !== 'VIEW'), 403);
        $media = Document::query()->findOrFail($id)->media()->firstOrFail();

        if ($request->boolean('inline')) {
            return response()->file($media->getPath(), [
                'Content-Type' => $media->mime_type ?: 'application/octet-stream',
                'Content-Disposition' => 'inline; filename="'.addslashes($media->file_name).'"',
            ]);
        }

        return response()->download($media->getPath(), $media->file_name);
    }

    /** Delete a document (owner only, DocsService). */
    public function destroy(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->respond($request, $this->docs->delete($id), __('utils.flash.document_deleted'));
    }

    /** Put a visible document in the user's download cart. */
    public function cartAdd(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->respond($request, $this->docs->cartAdd(backpack_user()->id, $id), __('utils.flash.added_to_cart'));
    }

    /** Take a document out of the user's cart. */
    public function cartRemove(Request $request, int $id): JsonResponse|RedirectResponse
    {
        return $this->respond($request, $this->docs->cartRemove(backpack_user()->id, $id), __('utils.flash.removed_from_cart'));
    }

    /** Save the cart as a named pack. */
    public function cartSave(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'purpose' => 'nullable|string|max:250']);

        return $this->respond($request, $this->docs->cartSaveAs(backpack_user()->id, $data['name'], $data['purpose'] ?? null), __('utils.flash.pack_saved'));
    }

    /** Rename one of the user's packs. */
    public function groupRename(Request $request, int $groupId): JsonResponse|RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:100']);

        return $this->respond($request, $this->docs->renameGroup(backpack_user()->id, $groupId, $data['name']), __('utils.flash.pack_renamed'));
    }

    /** Delete one of the user's packs (the documents stay). */
    public function groupDestroy(Request $request, int $groupId): JsonResponse|RedirectResponse
    {
        return $this->respond($request, $this->docs->deleteGroup(backpack_user()->id, $groupId), __('utils.flash.pack_deleted'));
    }

    /** Download one of the user's packs as a zip. */
    public function groupZip(int $groupId): BinaryFileResponse|RedirectResponse
    {
        $result = $this->docs->zip(backpack_user()->id, $groupId);
        if (! $result->ok) {
            Alert::error($result->message)->flash();

            return back();
        }

        return response()->download((string) $result->get('path'))->deleteFileAfterSend(true);
    }

    private function respond(Request $request, Result $result, string $success): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json($result->toArray(), $result->ok ? 200 : 422);
        }
        $result->ok ? Alert::success($success)->flash() : Alert::error($result->message)->flash();

        return back();
    }
}
