<?php

namespace App\Http\Controllers\Admin\Utils\Platform;

use App\Http\Controllers\Controller;
use App\Models\Utilities\Docs\DocFolder;
use App\Services\Platform\Docs\DocFolderService;
use App\Services\Platform\Docs\DocShareService;
use App\Services\Platform\Docs\DocsService;
use App\Support\Result;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Prologue\Alerts\Facades\Alert;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * My Docs file manager (DEC-223 / DEC-224, FRS 23 *Open plan* phase 1): the JSON endpoints behind the screen — folder
 * tree and contents, folder create / rename / move / delete, moving files, editing a file's details, packs and a zip
 * from a selection. Rights are decided by `DocFolderService` / `DocsService` (company folders: `utl.docs.fldr`).
 */
class DocsManagerController extends Controller
{
    /** Inject the folder, docs and share services. */
    public function __construct(private readonly DocFolderService $folders, private readonly DocsService $docs, private readonly DocShareService $shares) {}

    /** The folder tree and the side-panel counts. */
    public function tree(): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }
        $userId = (int) backpack_user()->id;

        return response()->json(['ok' => true, 'folders' => $this->folders->tree($userId), 'counts' => $this->folders->counts($userId),
            'packs' => $this->docs->groups($userId)]);
    }

    /** One page of a folder or smart view. */
    public function items(Request $request): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }
        $filters = $request->validate([
            'view' => 'nullable|string|in:folder,pack,shared,all,recent,mine,unfiled,expiring,expired',
            'folder_id' => 'nullable|integer|required_if:view,folder',
            'group_id' => 'nullable|integer|required_if:view,pack',
            'q' => 'nullable|string|max:100',
            'doc_type' => 'nullable|string|max:100',
            'kind' => 'nullable|string|max:20',
            'sort' => 'nullable|string|in:newest,oldest,name,expiry',
            'page' => 'nullable|integer|min:1',
        ]);

        return response()->json(['ok' => true] + $this->folders->contents((int) backpack_user()->id, $filters));
    }

    /** One file as the manager shows it (deep link `#doc=`), when the user may see it. */
    public function show(int $id): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }
        $item = $this->folders->itemFor((int) backpack_user()->id, $id);
        abort_if($item === null, 404);

        return response()->json(['ok' => true, 'item' => $item]);
    }

    /** The shares of a file / folder / pack and the dialog's choices (DEC-225). */
    public function shares(Request $request): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }
        $data = $request->validate(['type' => 'required|string|in:DOCUMENT,FOLDER,GROUP', 'id' => 'required|integer']);
        $result = $this->shares->forTarget((int) backpack_user()->id, $data['type'], (int) $data['id']);
        if ($result->ok) {
            $result = Result::ok($result->data + ['choices' => $this->shares->choices()]);
        }

        return $this->json($result);
    }

    /** Share a file / folder / pack with people, a designation, a department or an org scope. */
    public function shareStore(Request $request): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }
        $data = $request->validate([
            'type' => 'required|string|in:DOCUMENT,FOLDER,GROUP',
            'id' => 'required|integer',
            'grantee_type' => 'required|string|in:USER,DESIGNATION,DEPARTMENT,SCOPE',
            'user_ids' => 'required_if:grantee_type,USER|array|max:200',
            'user_ids.*' => 'integer',
            'code' => 'required_unless:grantee_type,USER|nullable|string|max:50',
            'scope_type' => 'required_if:grantee_type,SCOPE|nullable|string|in:'.implode(',', DocShareService::SCOPE_TYPES),
            'level' => 'required|string|in:VIEW,DOWNLOAD,EDIT,MANAGE',
            'until' => 'nullable|date',
            'message' => 'nullable|string|max:500',
        ]);

        return $this->json($this->shares->share((int) backpack_user()->id, $data['type'], (int) $data['id'], $data));
    }

    /** Stop a share. */
    public function shareDestroy(int $id): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }

        return $this->json($this->shares->revoke((int) backpack_user()->id, $id));
    }

    /** The shares the user made (Shared by me). */
    public function sharedBy(): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }

        return response()->json(['ok' => true, 'shares' => $this->shares->sharedBy((int) backpack_user()->id)]);
    }

    /** People for the share dialog's picker (Select2 AJAX `{results: [{id, text}]}`). */
    public function people(Request $request): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }

        return response()->json(['results' => $this->shares->people((string) $request->query('q', ''), (int) backpack_user()->id)]);
    }

    /** Create a folder (personal, or company for `utl.docs.fldr`). */
    public function folderStore(Request $request): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'parent_id' => 'nullable|integer',
            'kind' => 'nullable|string|in:'.DocFolder::COMPANY.','.DocFolder::PERSONAL,
            'colour' => 'nullable|string|max:20',
        ]);

        return $this->json($this->folders->create((int) backpack_user()->id, $data['name'], $data['parent_id'] ?? null, $data['kind'] ?? DocFolder::PERSONAL, $data['colour'] ?? null));
    }

    /** Rename a folder / change its colour. */
    public function folderUpdate(Request $request, int $id): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }
        $data = $request->validate(['name' => 'required|string|max:120', 'colour' => 'nullable|string|max:20']);

        return $this->json($this->folders->rename((int) backpack_user()->id, $id, $data['name'], $data['colour'] ?? null));
    }

    /** Move a folder under another one (or to the top). */
    public function folderMove(Request $request, int $id): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }
        $data = $request->validate(['parent_id' => 'nullable|integer']);

        return $this->json($this->folders->move((int) backpack_user()->id, $id, $data['parent_id'] ?? null));
    }

    /** Delete an empty folder. */
    public function folderDestroy(int $id): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }

        return $this->json($this->folders->delete((int) backpack_user()->id, $id));
    }

    /** Move selected files into a folder (or Unfiled). */
    public function move(Request $request): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }
        $data = $request->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer', 'folder_id' => 'nullable|integer']);

        return $this->json($this->folders->moveDocuments((int) backpack_user()->id, $data['ids'], $data['folder_id'] ?? null));
    }

    /** Change a file's details (owner / creator or `utl.docs.mg`). */
    public function update(Request $request, int $id): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }
        $data = $request->validate([
            'title' => 'sometimes|required|string|max:250',
            'description' => 'sometimes|nullable|string|max:2000',
            'doc_type' => 'sometimes|nullable|string|max:100',
            'reference_no' => 'sometimes|nullable|string|max:100',
            'issuer' => 'sometimes|nullable|string|max:150',
            'issue_date' => 'sometimes|nullable|date',
            'expiry_date' => 'sometimes|nullable|date',
        ]);

        return $this->json($this->docs->updateDetails($id, $data, (int) backpack_user()->id));
    }

    /** Put selected files in a new pack or an existing one. */
    public function pack(Request $request): JsonResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }
        $data = $request->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer', 'group_id' => 'nullable|integer',
            'name' => 'required_without:group_id|nullable|string|max:100']);

        return $this->json($this->docs->packFrom((int) backpack_user()->id, $data['ids'], $data['group_id'] ?? null, $data['name'] ?? null));
    }

    /** Download selected files as one zip (only what the user may see). */
    public function zip(Request $request): BinaryFileResponse|RedirectResponse
    {
        if (! backpack_user()->can('utl.docs.vw')) {
            abort(403);
        }
        $data = $request->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer']);
        $result = $this->docs->zipDocuments((int) backpack_user()->id, $data['ids'], 'my-docs');
        if (! $result->ok) {
            Alert::error($result->message)->flash();

            return back();
        }

        return response()->download((string) $result->get('path'), 'my-docs-'.now()->format('Ymd-His').'.zip')->deleteFileAfterSend(true);
    }

    private function json(Result $result): JsonResponse
    {
        return response()->json($result->toArray(), $result->ok ? 200 : 422);
    }
}
