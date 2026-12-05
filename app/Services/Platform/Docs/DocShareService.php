<?php

declare(strict_types=1);

namespace App\Services\Platform\Docs;

use App\Models\User;
use App\Models\Utilities\Docs\DocFolder;
use App\Models\Utilities\Docs\DocGroup;
use App\Models\Utilities\Docs\DocShare;
use App\Models\Utilities\Docs\Document;
use App\Services\OrgService;
use App\Services\Platform\Notify\BusinessNotifier;
use App\Support\Result;
use Illuminate\Support\Facades\DB;

/**
 * My Docs sharing (DEC-225, FRS 23 Open plan phase 2): share a document, a folder (everything below it) or a pack with
 * users, a designation, a department or an org scope, at VIEW (preview only), DOWNLOAD, EDIT or MANAGE, optionally
 * until a date. The only writer of `xlr8_utils_docs_share`. Who may share: whoever holds MANAGE on the target — the
 * owner, `utl.docs.mg`, the folder's manager, a MANAGE share — and never above their own level. A share never reaches
 * a record-attached file: those follow their record (DEC-224 #7).
 */
final class DocShareService
{
    /** The org scope types a share may target (as in `xlr8_admin_user_scopes.scope_type`). */
    public const SCOPE_TYPES = ['branch', 'location', 'department', 'division', 'vertical'];

    /** Inject the docs, folder and grant services. */
    public function __construct(private readonly DocsService $docs, private readonly DocFolderService $folders, private readonly DocGrants $grants) {}

    /** The highest level the user may give on the target (MANAGE when they manage it), or null when they may not share it. */
    public function shareCap(int $userId, string $type, int $id): ?string
    {
        $user = User::query()->with('employee')->find($userId);
        if (! $user) {
            return null;
        }
        $level = match ($type) {
            'DOCUMENT' => $this->documentLevel($id, $userId),
            'FOLDER' => $this->folderLevel($user, $id),
            'GROUP' => $this->packLevel($user, $id),
            default => null,
        };

        return $level === 'MANAGE' ? 'MANAGE' : null;
    }

    /**
     * The shares of a target, for its share dialog → Result `{target, shares}`; FORBIDDEN unless the user may share it.
     */
    public function forTarget(int $userId, string $type, int $id): Result
    {
        if ($this->shareCap($userId, $type, $id) === null) {
            return Result::fail('FORBIDDEN', 'You may not share this.');
        }
        $shares = DocShare::query()->where('target_type', $type)->where('target_id', $id)->with(['user.person', 'user.employee.person', 'sharer.person', 'sharer.employee.person'])
            ->orderBy('grantee_type')->orderBy('id')->get();

        return Result::ok(['target' => ['type' => $type, 'id' => $id, 'name' => $this->targetName($type, $id)],
            'shares' => $shares->map(fn (DocShare $s) => $this->row($s))->values()->all()]);
    }

    /**
     * Share a target → Result `{added, updated}`. `$spec`: `grantee_type` (USER / DESIGNATION / DEPARTMENT / SCOPE),
     * `user_ids` (USER) or `code` (+ `scope_type` for SCOPE), `level`, `until` (Y-m-d, optional), `message`. An existing
     * share to the same grantee is updated. New user grantees get an in-app notice (BusinessNotifier Y6).
     *
     * @param  array{grantee_type: string, user_ids?: list<int>, code?: string|null, scope_type?: string|null, level: string, until?: string|null, message?: string|null}  $spec
     */
    public function share(int $userId, string $type, int $id, array $spec): Result
    {
        $cap = $this->shareCap($userId, $type, $id);
        if ($cap === null) {
            return Result::fail('FORBIDDEN', 'You may not share this.');
        }
        $level = strtoupper($spec['level']);
        if (! isset(DocShare::LEVELS[$level]) || ! DocShare::reaches($cap, $level)) {
            return Result::fail('INVALID', 'Choose a level you hold yourself.');
        }
        $until = ($spec['until'] ?? null) ?: null;
        if ($until !== null && $until < now()->toDateString()) {
            return Result::fail('INVALID', 'The end date is in the past.');
        }
        $grantees = $this->grantees($spec, $userId);
        if ($grantees === []) {
            return Result::fail('INVALID', 'Choose who to share with.');
        }

        $added = 0;
        $updated = 0;
        $newUsers = [];
        DB::transaction(function () use ($type, $id, $grantees, $level, $until, $spec, $userId, &$added, &$updated, &$newUsers) {
            foreach ($grantees as $grantee) {
                $share = DocShare::query()->where('target_type', $type)->where('target_id', $id)->where('grantee_type', $grantee['grantee_type'])
                    ->where('user_id', $grantee['user_id'])->where('grantee_code', $grantee['grantee_code'])->where('scope_type', $grantee['scope_type'])->first();
                $values = ['level' => $level, 'until' => $until, 'message' => isset($spec['message']) ? mb_substr(strip_tags((string) $spec['message']), 0, 500) : null, 'shared_by' => $userId];
                if ($share) {
                    $share->update($values);
                    $updated++;
                } else {
                    DocShare::create(['target_type' => $type, 'target_id' => $id] + $grantee + $values);
                    $added++;
                    if ($grantee['user_id'] !== null) {
                        $newUsers[] = $grantee['user_id'];
                    }
                }
            }
        });

        if ($newUsers !== []) {
            $by = (string) User::query()->find($userId)?->getAttribute('display_name');
            $refType = ['DOCUMENT' => 'DOC', 'FOLDER' => 'DOC_FOLDER', 'GROUP' => 'DOC_PACK'][$type];
            app(BusinessNotifier::class)->docsShared($newUsers, $refType, $id, $this->targetName($type, $id), strtolower(__('utils.docs.levels.'.$level)), $by, $type.':'.$id.':'.$level);
        }

        return Result::ok(['added' => $added, 'updated' => $updated]);
    }

    /** Stop a share → Result; by whoever made it or may share its target. */
    public function revoke(int $userId, int $shareId): Result
    {
        $share = DocShare::query()->find($shareId);
        if (! $share) {
            return Result::fail('NOT_FOUND', 'Share not found.');
        }
        if ((int) $share->shared_by !== $userId && $this->shareCap($userId, $share->target_type, (int) $share->target_id) === null) {
            return Result::fail('FORBIDDEN', 'You may not stop this share.');
        }
        $share->delete();

        return Result::ok();
    }

    /**
     * The shares the user made, newest first (Shared by me).
     *
     * @return list<array<string, mixed>>
     */
    public function sharedBy(int $userId): array
    {
        return DocShare::query()->where('shared_by', $userId)->with(['user.person', 'user.employee.person'])->latest('id')->limit(300)->get()
            ->map(fn (DocShare $s) => $this->row($s) + ['target' => ['type' => $s->target_type, 'id' => (int) $s->target_id, 'name' => $this->targetName($s->target_type, (int) $s->target_id)]])
            ->values()->all();
    }

    /**
     * Choices of the share dialog: designations, departments and org scope codes per type.
     *
     * @return array{designations: array<string, string>, departments: array<string, string>, scopes: array<string, array<string, string>>}
     */
    public function choices(): array
    {
        return [
            'designations' => OrgService::designations(),
            'departments' => OrgService::departments(),
            'scopes' => [
                'branch' => OrgService::branches(),
                'location' => OrgService::locations(),
                'division' => OrgService::divisions(),
                'vertical' => OrgService::verticals(),
            ],
        ];
    }

    /**
     * People for the share dialog's picker (Select2 AJAX): active staff whose name / branch / designation contains `$q`,
     * the sharer left out.
     *
     * @return list<array{id: int, text: string}>
     */
    public function people(string $q, int $sharerId, int $limit = 30): array
    {
        $q = mb_strtolower(trim($q));
        $out = [];
        foreach (OrgService::teamOptions() as $id => $text) {
            if ((int) $id === $sharerId || ($q !== '' && ! str_contains(mb_strtolower((string) $text), $q))) {
                continue;
            }
            $out[] = ['id' => (int) $id, 'text' => (string) $text];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /** The display name of a share target. */
    public function targetName(string $type, int $id): string
    {
        return (string) match ($type) {
            'DOCUMENT' => Document::query()->whereKey($id)->value('title'),
            'FOLDER' => DocFolder::query()->whereKey($id)->value('name'),
            'GROUP' => DocGroup::query()->whereKey($id)->value('name'),
            default => '',
        };
    }

    /**
     * The grantee rows of a share spec (USER: one per active user other than the sharer).
     *
     * @param  array<string, mixed>  $spec
     * @return list<array{grantee_type: string, user_id: int|null, grantee_code: string|null, scope_type: string|null}>
     */
    private function grantees(array $spec, int $sharerId): array
    {
        $type = strtoupper((string) ($spec['grantee_type'] ?? ''));
        $code = strtoupper(trim((string) ($spec['code'] ?? '')));

        return match ($type) {
            'USER' => User::query()->whereIn('id', array_map('intval', (array) ($spec['user_ids'] ?? [])))->where('is_active', true)->whereKeyNot($sharerId)->pluck('id')
                ->map(fn ($uid) => ['grantee_type' => 'USER', 'user_id' => (int) $uid, 'grantee_code' => null, 'scope_type' => null])->values()->all(),
            'DESIGNATION' => isset(OrgService::designations()[$code]) ? [['grantee_type' => 'DESIGNATION', 'user_id' => null, 'grantee_code' => $code, 'scope_type' => null]] : [],
            'DEPARTMENT' => isset(OrgService::departments()[$code]) ? [['grantee_type' => 'DEPARTMENT', 'user_id' => null, 'grantee_code' => $code, 'scope_type' => null]] : [],
            'SCOPE' => $this->scopeGrantee(strtolower((string) ($spec['scope_type'] ?? '')), $code),
            default => [],
        };
    }

    /** @return list<array{grantee_type: string, user_id: null, grantee_code: string, scope_type: string}> */
    private function scopeGrantee(string $scopeType, string $code): array
    {
        $codes = $scopeType === 'department' ? OrgService::departments() : ($this->choices()['scopes'][$scopeType] ?? null);
        if (! in_array($scopeType, self::SCOPE_TYPES, true) || $code === '' || ! is_array($codes) || ! array_key_exists($code, array_change_key_case($codes, CASE_UPPER))) {
            return [];
        }

        return [['grantee_type' => 'SCOPE', 'user_id' => null, 'grantee_code' => $code, 'scope_type' => $scopeType]];
    }

    /** @return array<string, mixed> one share for the dialog / Shared by me */
    private function row(DocShare $s): array
    {
        $label = match ($s->grantee_type) {
            'USER' => (string) $s->user?->getAttribute('display_name'),
            'DESIGNATION' => OrgService::designations()[$s->grantee_code] ?? (string) $s->grantee_code,
            'DEPARTMENT' => OrgService::departments()[$s->grantee_code] ?? (string) $s->grantee_code,
            default => ucfirst((string) $s->scope_type).': '.$s->grantee_code,
        };

        return [
            'id' => (int) $s->id,
            'grantee_type' => $s->grantee_type,
            'grantee' => $label,
            'level' => $s->level,
            'until' => $s->until?->toDateString(),
            'lapsed' => $s->until !== null && $s->until->lt(now()->startOfDay()),
            'message' => $s->message,
            'shared_by' => $s->shared_by,
        ];
    }

    private function documentLevel(int $id, int $userId): ?string
    {
        $doc = Document::query()->find($id);

        // record-attached files follow their record and are never shared here (DEC-224 #7)
        return $doc && $doc->documentable_type === null ? $this->docs->level($id, $userId) : null;
    }

    private function folderLevel(User $user, int $id): ?string
    {
        $folder = DocFolder::query()->find($id);
        if (! $folder) {
            return null;
        }
        if ($this->folders->canManage($folder, $user) || $user->isSuperAdmin() || $user->can('utl.docs.mg')) {
            return 'MANAGE';
        }
        $grants = $this->grants->for($user)['FOLDER'];
        $level = null;
        foreach ($folder->pathIds() as $folderId) {
            $level = DocShare::max($level, $grants[$folderId] ?? null);
        }

        return $level;
    }

    private function packLevel(User $user, int $id): ?string
    {
        $pack = DocGroup::query()->where('name', '!=', config('platform.docs.cart_group'))->find($id);
        if (! $pack) {
            return null;
        }

        return (int) $pack->user_id === (int) $user->id || $user->isSuperAdmin() ? 'MANAGE' : ($this->grants->for($user)['GROUP'][$id] ?? null);
    }
}
