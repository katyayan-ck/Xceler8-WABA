<?php

declare(strict_types=1);

namespace App\Services\Platform\Docs;

use App\Models\User;
use App\Models\Utilities\Docs\DocFolder;
use App\Models\Utilities\Docs\DocGroup;
use App\Models\Utilities\Docs\DocShare;
use App\Models\Utilities\Docs\Document;
use App\Services\Platform\Settings\SettingsService;
use App\Support\Result;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * My Docs folders (DEC-223 / DEC-224, FRS 23 *Open plan* phase 1): the folder tree, the home folder of each library
 * file, and the folder / file lists of the file-manager screen. The only writer of `xlr8_utils_docs_folder` and of a
 * document's `folder_id`; every other document write stays in `DocsService`.
 *
 * Rules: COMPANY folders are seen by everyone with `utl.docs.vw` and created, renamed, moved or deleted — and filled
 * — only by `utl.docs.fldr` holders (DEC-224 #3); PERSONAL folders belong to their owner alone. A file has one home
 * folder (DEC-224 #5) and only library files live here — record-attached files stay with their record (#7). Every
 * file in a list still passes `DocsService::canView()` (its level decides the buttons).
 *
 * Shares (DEC-225): a folder shared with the user shows in their tree with everything below it; EDIT or MANAGE on a
 * folder lets them file into it. Lists are pre-filtered in the database to the files the user could reach (own,
 * company, legacy library, shared, in a shared folder or pack) before the exact level check.
 */
final class DocFolderService
{
    /** Folder lists and searches return at most this many files per page. */
    public const PAGE_SIZE = 60;

    /** Inject the docs service (levels, DTO), the share reader and the settings (depth limit). */
    public function __construct(private readonly DocsService $docs, private readonly SettingsService $settings, private readonly DocGrants $grants) {}

    /**
     * The folders the user may browse, flat and ordered for a tree (parent before child): company folders, the user's
     * own folders and the branches shared with them (`shared` = someone else's personal folder; a shared branch whose
     * parent the user cannot see starts a top level).
     *
     * @return list<array{id: int, parent_id: int|null, name: string, kind: string, colour: string|null, depth: int, files: int, can_manage: bool, can_file: bool, shared: bool, level: string|null}>
     */
    public function tree(int $userId): array
    {
        $user = User::query()->with('employee')->find($userId);
        if (! $user) {
            return [];
        }
        $grants = $this->grants->for($user)['FOLDER'];
        $folders = $this->visibleFolders($user, $grants)->loadCount(['documents' => fn ($q) => $q->whereNull('documentable_type')]);
        $ids = $folders->pluck('id')->map(fn ($id) => (int) $id)->flip();

        return $folders->map(function (DocFolder $f) use ($user, $grants, $ids) {
            $level = $this->branchLevel($f, $grants);
            $manage = $this->canManage($f, $user);

            return [
                'id' => (int) $f->id,
                'parent_id' => $f->parent_id !== null && isset($ids[(int) $f->parent_id]) ? (int) $f->parent_id : null,
                'name' => $f->name,
                'kind' => $f->kind,
                'colour' => $f->colour,
                'depth' => $f->depth,
                'files' => (int) $f->getAttribute('documents_count'),
                'can_manage' => $manage,
                'can_file' => $manage || DocShare::reaches($level, 'EDIT'),
                'shared' => $f->kind === DocFolder::PERSONAL && (int) $f->owner_id !== (int) $user->id,
                'level' => $manage ? 'MANAGE' : $level,
            ];
        })->values()->all();
    }

    /**
     * Company folders, the user's own personal folders and every folder in a branch shared with them.
     *
     * @param  array<int, string>  $folderGrants  folder id => level
     * @return Collection<int, DocFolder>
     */
    private function visibleFolders(User $user, array $folderGrants): Collection
    {
        $roots = $folderGrants === [] ? collect() : DocFolder::query()->whereIn('id', array_keys($folderGrants))->get(['id', 'path']);

        return DocFolder::query()
            ->where(function (Builder $q) use ($user, $roots) {
                $q->where('kind', DocFolder::COMPANY)
                    ->orWhere(fn (Builder $p) => $p->where('kind', DocFolder::PERSONAL)->where('owner_id', $user->id));
                foreach ($roots as $root) {
                    $q->orWhere('path', 'like', $root->path.'%');
                }
            })
            ->orderBy('depth')->orderBy('sort_order')->orderBy('name')->get();
    }

    /** @return list<int> ids of the folders in branches shared with the user (the shared folders and all below them) */
    private function sharedFolderIds(array $folderGrants): array
    {
        if ($folderGrants === []) {
            return [];
        }
        $roots = DocFolder::query()->whereIn('id', array_keys($folderGrants))->get(['id', 'path']);
        if ($roots->isEmpty()) {
            return [];
        }

        return DocFolder::query()->where(function (Builder $q) use ($roots) {
            foreach ($roots as $root) {
                $q->orWhere('path', 'like', $root->path.'%');
            }
        })->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The highest share level on the folder or any folder above it.
     *
     * @param  array<int, string>  $folderGrants
     */
    private function branchLevel(DocFolder $folder, array $folderGrants): ?string
    {
        $level = null;
        foreach ($folder->pathIds() as $id) {
            $level = DocShare::max($level, $folderGrants[$id] ?? null);
        }

        return $level;
    }

    /** Whether the user may create in, rename, move, delete or file into the folder. */
    public function canManage(DocFolder $folder, User $user): bool
    {
        return $folder->kind === DocFolder::COMPANY
            ? $user->can('utl.docs.fldr')
            : (int) $folder->owner_id === (int) $user->id;
    }

    /**
     * Whether the user may file documents into the folder: its manager, or EDIT / MANAGE shared on it or above
     * (DEC-225). Null = Unfiled, always allowed.
     */
    public function canFileInto(?int $folderId, int $userId): bool
    {
        if ($folderId === null) {
            return true;
        }
        $folder = DocFolder::query()->find($folderId);
        $user = User::query()->with('employee')->find($userId);
        if ($folder === null || $user === null) {
            return false;
        }

        return $this->canManage($folder, $user) || DocShare::reaches($this->branchLevel($folder, $this->grants->for($user)['FOLDER']), 'EDIT');
    }

    /**
     * Create a folder → Result `{id}`. Inside a parent it takes the parent's kind (and owner); a top company folder
     * needs `utl.docs.fldr`. Refused: a name already used beside it (DUPLICATE), deeper than `docs.folder_max_depth`
     * (TOO_DEEP), a parent the user may not manage (FORBIDDEN).
     */
    public function create(int $userId, string $name, ?int $parentId = null, string $kind = DocFolder::PERSONAL, ?string $colour = null): Result
    {
        $user = User::query()->find($userId);
        $name = $this->cleanName($name);
        if (! $user || $name === '') {
            return Result::fail('INVALID', 'A folder needs a name.');
        }
        $parent = null;
        if ($parentId !== null) {
            $parent = DocFolder::query()->find($parentId);
            if (! $parent || ! $this->canManage($parent, $user)) {
                return Result::fail('FORBIDDEN', 'You may not add folders here.');
            }
            $kind = $parent->kind;
        }
        $kind = $kind === DocFolder::COMPANY ? DocFolder::COMPANY : DocFolder::PERSONAL;
        if ($kind === DocFolder::COMPANY && ! $user->can('utl.docs.fldr')) {
            return Result::fail('FORBIDDEN', 'Only selected users may create company folders.');
        }
        $depth = ($parent->depth ?? 0) + 1;
        if ($depth > $this->maxDepth()) {
            return Result::fail('TOO_DEEP', 'Folders may be at most '.$this->maxDepth().' levels deep.');
        }
        $ownerId = $kind === DocFolder::PERSONAL ? ($parent->owner_id ?? $userId) : null;
        if ($this->nameTaken($name, $parent?->id, $kind, $ownerId)) {
            return Result::fail('DUPLICATE', 'A folder with this name is already here.');
        }

        $folder = DB::transaction(function () use ($name, $parent, $kind, $ownerId, $depth, $colour) {
            $folder = DocFolder::create(['parent_id' => $parent?->id, 'name' => $name, 'kind' => $kind, 'owner_id' => $ownerId,
                'depth' => $depth, 'colour' => $this->cleanColour($colour), 'path' => '/']);
            $folder->update(['path' => ($parent->path ?? '/').$folder->id.'/']);

            return $folder;
        });

        return Result::ok(['id' => (int) $folder->id]);
    }

    /** Rename a folder and / or change its colour → Result (DUPLICATE when the name is already beside it). */
    public function rename(int $userId, int $folderId, string $name, ?string $colour = null): Result
    {
        [$folder, $error] = $this->manageable($userId, $folderId);
        if ($error) {
            return $error;
        }
        $name = $this->cleanName($name);
        if ($name === '') {
            return Result::fail('INVALID', 'A folder needs a name.');
        }
        if ($this->nameTaken($name, $folder->parent_id, $folder->kind, $folder->owner_id, $folder->id)) {
            return Result::fail('DUPLICATE', 'A folder with this name is already here.');
        }
        $folder->update(['name' => $name, 'colour' => $colour === null ? $folder->colour : $this->cleanColour($colour)]);

        return Result::ok(['id' => (int) $folder->id]);
    }

    /**
     * Move a folder (with everything below it) under another folder of the same kind, or to the top (null) → Result.
     * Refused: into itself or its own branch (INVALID), across company / personal (INVALID), beyond the depth limit
     * (TOO_DEEP), a name clash at the target (DUPLICATE).
     */
    public function move(int $userId, int $folderId, ?int $parentId): Result
    {
        [$folder, $error] = $this->manageable($userId, $folderId);
        if ($error) {
            return $error;
        }
        $parent = null;
        if ($parentId !== null) {
            [$parent, $error] = $this->manageable($userId, $parentId);
            if ($error) {
                return $error;
            }
            if (in_array((int) $folder->id, $parent->pathIds(), true)) {
                return Result::fail('INVALID', 'A folder cannot move into itself or a folder inside it.');
            }
            if ($parent->kind !== $folder->kind || ($folder->kind === DocFolder::PERSONAL && (int) $parent->owner_id !== (int) $folder->owner_id)) {
                return Result::fail('INVALID', 'Company and personal folders cannot be mixed.');
            }
        }
        if ((int) $folder->parent_id === (int) $parent?->id && ($folder->parent_id === null) === ($parent === null)) {
            return Result::ok(['id' => (int) $folder->id]);
        }

        $branch = DocFolder::query()->where('path', 'like', $folder->path.'%')->get();
        $delta = (($parent->depth ?? 0) + 1) - $folder->depth;
        if ((int) $branch->max('depth') + $delta > $this->maxDepth()) {
            return Result::fail('TOO_DEEP', 'Folders may be at most '.$this->maxDepth().' levels deep.');
        }
        if ($this->nameTaken($folder->name, $parent?->id, $folder->kind, $folder->owner_id, $folder->id)) {
            return Result::fail('DUPLICATE', 'A folder with this name is already there.');
        }

        $oldPrefix = $folder->path;
        $newPrefix = ($parent->path ?? '/').$folder->id.'/';
        DB::transaction(function () use ($branch, $folder, $parent, $oldPrefix, $newPrefix, $delta) {
            foreach ($branch as $node) {
                $node->path = $newPrefix.substr($node->path, strlen($oldPrefix));
                $node->depth += $delta;
                if ((int) $node->id === (int) $folder->id) {
                    $node->parent_id = $parent?->id;
                }
                $node->save();
            }
        });

        return Result::ok(['id' => (int) $folder->id]);
    }

    /** Delete an empty folder → Result (NOT_EMPTY while it holds folders or files — move or delete them first). */
    public function delete(int $userId, int $folderId): Result
    {
        [$folder, $error] = $this->manageable($userId, $folderId);
        if ($error) {
            return $error;
        }
        if ($folder->children()->exists() || $folder->documents()->exists()) {
            return Result::fail('NOT_EMPTY', 'Empty the folder first: move or delete what is inside it.');
        }
        $folder->delete();

        return Result::ok();
    }

    /**
     * Move library files into a folder (null = Unfiled) → Result `{moved, skipped}`. A file moves when the user holds
     * MANAGE on it (owner, `utl.docs.mg`, a MANAGE share) and may file into the target; record-attached files never move.
     *
     * @param  list<int>  $docIds
     */
    public function moveDocuments(int $userId, array $docIds, ?int $folderId): Result
    {
        if (! $this->canFileInto($folderId, $userId)) {
            return Result::fail('FORBIDDEN', 'You may not put files in this folder.');
        }
        $moved = 0;
        $skipped = 0;
        $docs = Document::query()->whereIn('id', array_map('intval', $docIds))->whereNull('documentable_type')->get();
        $managed = $this->docs->levels($docs, $userId, 'MANAGE');
        DB::transaction(function () use ($docs, $managed, $folderId, &$moved, &$skipped) {
            foreach ($docs as $doc) {
                if (! isset($managed[(int) $doc->id])) {
                    $skipped++;

                    continue;
                }
                $doc->folder_id = $folderId;
                $doc->save();
                $moved++;
            }
        });
        $skipped += count($docIds) - $docs->count();

        return $moved > 0 ? Result::ok(['moved' => $moved, 'skipped' => $skipped]) : Result::fail('FORBIDDEN', 'None of these files can be moved by you.');
    }

    /**
     * One page of the file manager: a folder or a smart view, filtered and sorted, only files the user may see.
     * Views: `folder` (needs `folder_id`), `pack` (needs `group_id`), `shared` (shared with me), `all`, `recent`, `mine`,
     * `unfiled`, `expiring`, `expired`.
     *
     * @param  array{view?: string, folder_id?: int|null, group_id?: int|null, q?: string|null, doc_type?: string|null, kind?: string|null, sort?: string|null, page?: int}  $filters
     * @return array{folder: array<string, mixed>|null, pack: array<string, mixed>|null, crumbs: list<array{id: int, name: string}>, folders: list<array<string, mixed>>, packs: list<array<string, mixed>>, items: list<array<string, mixed>>, page: int, has_more: bool}
     */
    public function contents(int $userId, array $filters): array
    {
        $view = (string) ($filters['view'] ?? 'all');
        $page = max(1, (int) ($filters['page'] ?? 1));
        $folder = null;
        $crumbs = [];
        $subfolders = [];
        $packs = [];
        $pack = null;
        $empty = ['folder' => null, 'pack' => null, 'crumbs' => [], 'folders' => [], 'packs' => [], 'items' => [], 'page' => 1, 'has_more' => false];
        $user = User::query()->with('employee')->find($userId);
        if (! $user) {
            return $empty;
        }
        $grants = $this->grants->for($user);
        $sharedFolders = $this->sharedFolderIds($grants['FOLDER']);

        $query = Document::query()->whereNull('documentable_type')->with(['media', 'owner.person', 'owner.employee.person', 'folder', 'groups', 'accesses']);
        if (! $user->isSuperAdmin() && ! $user->can('utl.docs.mg')) {
            $this->reachable($query, $user, $grants, $sharedFolders);
        }
        if ($view === 'folder') {
            $folder = DocFolder::query()->find((int) ($filters['folder_id'] ?? 0));
            if (! $folder || ! $this->visibleFolders($user, $grants['FOLDER'])->contains('id', $folder->id)) {
                return $empty;
            }
            $query->where('folder_id', $folder->id);
            $visibleIds = $this->visibleFolders($user, $grants['FOLDER'])->pluck('id')->map(fn ($id) => (int) $id)->all();
            $crumbs = DocFolder::query()->whereIn('id', array_intersect($folder->pathIds(), $visibleIds))->orderBy('depth')->get(['id', 'name'])
                ->map(fn (DocFolder $f) => ['id' => (int) $f->id, 'name' => $f->name])->all();
            if ($page === 1) {
                $subfolders = DocFolder::query()->where('parent_id', $folder->id)->withCount(['documents' => fn (Builder $q) => $q->whereNull('documentable_type')])
                    ->orderBy('sort_order')->orderBy('name')->get()
                    ->map(fn (DocFolder $f) => ['id' => (int) $f->id, 'name' => $f->name, 'colour' => $f->colour, 'files' => (int) $f->getAttribute('documents_count')])->all();
            }
        }
        if ($view === 'pack') {
            $group = $this->docs->packFor($userId, (int) ($filters['group_id'] ?? 0));
            if (! $group) {
                return $empty;
            }
            $pack = ['id' => (int) $group->id, 'name' => $group->name, 'own' => (int) $group->user_id === $userId, 'description' => $group->description];
            $crumbs = [['id' => 0, 'name' => $group->name]];
            $query->whereHas('groups', fn (Builder $g) => $g->whereKey($group->id));
        }
        if ($view === 'shared') {
            $this->sharedOnly($query, $userId, $grants, $sharedFolders);
            if ($page === 1) {
                $subfolders = DocFolder::query()->whereIn('id', array_keys($grants['FOLDER']))->orderBy('name')->get()
                    ->map(fn (DocFolder $f) => ['id' => (int) $f->id, 'name' => $f->name, 'colour' => $f->colour, 'files' => null])->all();
                $packs = DocGroup::query()->whereIn('id', array_keys($grants['GROUP']))->withCount('documents')->orderBy('name')->get()
                    ->map(fn (DocGroup $g) => ['id' => (int) $g->id, 'name' => $g->name, 'count' => (int) $g->getAttribute('documents_count')])->all();
            }
        }
        match ($view) {
            'mine' => $query->where(fn (Builder $q) => $q->where('owner_id', $userId)->orWhere('created_by', $userId)),
            'unfiled' => $query->whereNull('folder_id'),
            'recent' => $query->where('created_at', '>=', now()->subDays(30)),
            'expiring' => $query->whereNotNull('expiry_date')->whereBetween('expiry_date', [now()->toDateString(), now()->addDays($this->dueWindow())->toDateString()]),
            'expired' => $query->whereNotNull('expiry_date')->where('expiry_date', '<', now()->toDateString())->whereNull('renewed_at'),
            default => null,
        };
        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $query->where(fn (Builder $q) => $q->where('title', 'like', '%'.$search.'%')->orWhere('doc_type', 'like', '%'.$search.'%')
                ->orWhere('reference_no', 'like', '%'.$search.'%')->orWhere('description', 'like', '%'.$search.'%'));
        }
        if (($filters['doc_type'] ?? '') !== '' && $filters['doc_type'] !== null) {
            $query->where('doc_type', $filters['doc_type']);
        }
        if (($filters['kind'] ?? '') !== '' && in_array($filters['kind'], config('platform.docs.kinds', []), true)) {
            $query->where('kind', $filters['kind']);
        }
        match ((string) ($filters['sort'] ?? ($view === 'expiring' ? 'expiry' : 'newest'))) {
            'name' => $query->orderBy('title'),
            'oldest' => $query->orderBy('id'),
            'expiry' => $query->orderByRaw('expiry_date IS NULL')->orderBy('expiry_date'),
            default => $query->orderByDesc('id'),
        };

        // over-fetch one page, then drop what the user may not see (canView); a short page means the end
        $rows = $query->forPage($page, self::PAGE_SIZE + 1)->get();
        $hasMore = $rows->count() > self::PAGE_SIZE;
        $page1 = $rows->take(self::PAGE_SIZE);
        $levels = $this->docs->levels($page1, $userId);

        return [
            'folder' => $folder ? ['id' => (int) $folder->id, 'name' => $folder->name, 'kind' => $folder->kind, 'can_manage' => $this->canManage($folder, $user),
                'can_file' => $this->canFileInto((int) $folder->id, $userId)] : null,
            'pack' => $pack,
            'crumbs' => $crumbs,
            'folders' => $subfolders,
            'packs' => $packs,
            'items' => $page1->filter(fn (Document $d) => isset($levels[(int) $d->id]))->map(fn (Document $d) => $this->item($d, $levels[(int) $d->id]))->values()->all(),
            'page' => $page,
            'has_more' => $hasMore,
        ];
    }

    /**
     * One library file as the manager shows it, when the user may see it (deep links `#doc=`), else null.
     *
     * @return array<string, mixed>|null
     */
    public function itemFor(int $userId, int $docId): ?array
    {
        $doc = Document::query()->whereNull('documentable_type')->with(['media', 'owner.person', 'owner.employee.person', 'folder', 'groups', 'accesses'])->find($docId);
        if (! $doc) {
            return null;
        }
        $level = $this->docs->levels([$doc], $userId)[(int) $doc->id] ?? null;

        return $level === null ? null : $this->item($doc, $level);
    }

    /**
     * Narrow a document query to what the user could reach before the exact level check: own files, company folders,
     * legacy library files (no folder, a library path), files shared with them, in a shared folder or in a shared pack.
     *
     * @param  Builder<Document>  $query
     * @param  array{DOCUMENT: array<int, string>, FOLDER: array<int, string>, GROUP: array<int, string>}  $grants
     * @param  list<int>  $sharedFolders
     */
    private function reachable(Builder $query, User $user, array $grants, array $sharedFolders): void
    {
        $userId = (int) $user->id;
        $query->where(function (Builder $q) use ($userId, $grants, $sharedFolders) {
            $q->where('owner_id', $userId)->orWhere('created_by', $userId)
                ->orWhereIn('folder_id', DocFolder::query()->select('id')->where('kind', DocFolder::COMPANY))
                ->orWhereIn('folder_id', DocFolder::query()->select('id')->where('kind', DocFolder::PERSONAL)->where('owner_id', $userId))
                ->orWhere(fn (Builder $l) => $l->whereNull('folder_id')->whereNotNull('path_entity'));
            $this->sharedClause($q, $grants, $sharedFolders);
        });
    }

    /**
     * Only files that reach the user through a share (Shared with me) and are not their own.
     *
     * @param  Builder<Document>  $query
     * @param  array{DOCUMENT: array<int, string>, FOLDER: array<int, string>, GROUP: array<int, string>}  $grants
     * @param  list<int>  $sharedFolders
     */
    private function sharedOnly(Builder $query, int $userId, array $grants, array $sharedFolders): void
    {
        if ($grants['DOCUMENT'] === [] && $sharedFolders === [] && $grants['GROUP'] === []) {
            $query->whereRaw('1 = 0');

            return;
        }
        $query->where(fn (Builder $q) => $this->sharedClause($q->whereRaw('1 = 0'), $grants, $sharedFolders))
            ->where(fn (Builder $q) => $q->whereNull('owner_id')->orWhere('owner_id', '!=', $userId));
    }

    /**
     * OR-clauses for the shared routes: shared files, files in shared folders, files in shared packs.
     *
     * @param  Builder<Document>  $q
     * @param  array{DOCUMENT: array<int, string>, FOLDER: array<int, string>, GROUP: array<int, string>}  $grants
     * @param  list<int>  $sharedFolders
     */
    private function sharedClause(Builder $q, array $grants, array $sharedFolders): void
    {
        if ($grants['DOCUMENT'] !== []) {
            $q->orWhereIn('id', array_keys($grants['DOCUMENT']));
        }
        if ($sharedFolders !== []) {
            $q->orWhereIn('folder_id', $sharedFolders);
        }
        if ($grants['GROUP'] !== []) {
            $q->orWhereHas('groups', fn (Builder $g) => $g->whereIn('xlr8_utils_docs_group.id', array_keys($grants['GROUP'])));
        }
    }

    /**
     * Counts for the smart views of the side panel (files the user owns or created; the lists themselves show
     * everything visible).
     *
     * @return array{mine: int, unfiled: int, expiring: int, expired: int, shared: int}
     */
    public function counts(int $userId): array
    {
        $own = fn () => Document::query()->whereNull('documentable_type')->where(fn (Builder $q) => $q->where('owner_id', $userId)->orWhere('created_by', $userId));
        $user = User::query()->with('employee')->find($userId);
        $grants = $user ? $this->grants->for($user) : ['DOCUMENT' => [], 'FOLDER' => [], 'GROUP' => []];

        return [
            'shared' => count($grants['DOCUMENT']) + count($grants['FOLDER']) + count($grants['GROUP']),
            'mine' => $own()->count(),
            'unfiled' => $own()->whereNull('folder_id')->count(),
            'expiring' => $own()->whereNotNull('expiry_date')->whereBetween('expiry_date', [now()->toDateString(), now()->addDays($this->dueWindow())->toDateString()])->count(),
            'expired' => $own()->whereNotNull('expiry_date')->where('expiry_date', '<', now()->toDateString())->whereNull('renewed_at')->count(),
        ];
    }

    /**
     * DEC-224 #4: turn the library paths (Entity → Location → Category → Sub → Item → FY) of unfiled library files into
     * company folders, once; the path columns stay. Idempotent (existing folders of the same name are reused).
     *
     * @return array{folders: int, documents: int}
     */
    public function fromLibraryPaths(): array
    {
        $created = 0;
        $filed = 0;
        Document::query()->whereNull('documentable_type')->whereNull('folder_id')->whereNotNull('path_entity')->chunkById(200, function ($docs) use (&$created, &$filed) {
            foreach ($docs as $doc) {
                DB::transaction(function () use ($doc, &$created, &$filed) {
                    $parent = null;
                    foreach ($doc->libraryPath() as $level) {
                        $name = mb_substr($this->cleanName((string) $level), 0, 120);
                        if ($name === '' || ($parent->depth ?? 0) >= $this->maxDepth()) {
                            continue;
                        }
                        $folder = DocFolder::query()->where('kind', DocFolder::COMPANY)->where('parent_id', $parent?->id)->where('name', $name)->first();
                        if (! $folder) {
                            $folder = DocFolder::create(['parent_id' => $parent?->id, 'name' => $name, 'kind' => DocFolder::COMPANY,
                                'depth' => ($parent->depth ?? 0) + 1, 'path' => '/']);
                            $folder->update(['path' => ($parent->path ?? '/').$folder->id.'/']);
                            $created++;
                        }
                        $parent = $folder;
                    }
                    if ($parent) {
                        $doc->folder_id = (int) $parent->id;
                        $doc->save();
                        $filed++;
                    }
                });
            }
        });

        return ['folders' => $created, 'documents' => $filed];
    }

    /**
     * The file DTO of the manager: `DocsService::dto()` plus owner and folder names, the user's level and what it allows
     * (VIEW previews only — no download link, DEC-224 #1).
     *
     * @return array<string, mixed>
     */
    private function item(Document $doc, string $level): array
    {
        $dto = $this->docs->dto($doc);
        if (! DocShare::reaches($level, 'DOWNLOAD')) {
            $dto['download_url'] = null;
        }

        return $dto + [
            'owner_name' => $doc->owner?->getAttribute('display_name'),
            'folder_name' => $doc->folder?->getAttribute('name'),
            'level' => $level,
            'can_edit' => DocShare::reaches($level, 'EDIT'),
            'can_manage' => $level === 'MANAGE',
        ];
    }

    /**
     * The folder if the user may manage it, else a failed Result.
     *
     * @return array{0: DocFolder|null, 1: Result|null}
     */
    private function manageable(int $userId, int $folderId): array
    {
        $user = User::query()->find($userId);
        $folder = DocFolder::query()->find($folderId);
        if (! $user || ! $folder) {
            return [null, Result::fail('NOT_FOUND', 'Folder not found.')];
        }
        if (! $this->canManage($folder, $user)) {
            return [null, Result::fail('FORBIDDEN', 'You may not change this folder.')];
        }

        return [$folder, null];
    }

    private function nameTaken(string $name, ?int $parentId, string $kind, ?int $ownerId, ?int $exceptId = null): bool
    {
        return DocFolder::query()->where('parent_id', $parentId)->where('kind', $kind)
            ->when($kind === DocFolder::PERSONAL, fn (Builder $q) => $q->where('owner_id', $ownerId))
            ->when($exceptId, fn (Builder $q) => $q->whereKeyNot($exceptId))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists();
    }

    private function cleanName(string $name): string
    {
        return mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags(str_replace(['/', '\\'], '-', $name))) ?? ''), 0, 120);
    }

    private function cleanColour(?string $colour): ?string
    {
        $allowed = ['blue', 'azure', 'indigo', 'purple', 'pink', 'red', 'orange', 'yellow', 'lime', 'green', 'teal', 'cyan'];

        return in_array($colour, $allowed, true) ? $colour : null;
    }

    private function maxDepth(): int
    {
        return max(1, (int) $this->settings->get('docs.folder_max_depth', 8));
    }

    /** The widest warning window in days (`docs.expiry_alert_days`). */
    private function dueWindow(): int
    {
        $days = array_map('intval', array_filter(array_map('trim', explode(',', (string) $this->settings->get('docs.expiry_alert_days', '30,15,7,1,0'))), 'is_numeric'));

        return $days === [] ? 30 : max($days);
    }
}
