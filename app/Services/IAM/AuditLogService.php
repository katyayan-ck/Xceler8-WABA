<?php

declare(strict_types=1);

namespace App\Services\IAM;

use App\Models\User;
use App\Models\Utilities\Settings\SystemSettingAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use OwenIt\Auditing\Models\Audit;

/**
 * System → Audit log (to-do S14, DEC-108): who changed what, read-only. Two sources:
 *   records  — owen-it `audits` rows of every `Auditable` model (masters, users, docs, settings rows)
 *   settings — `SystemSettingAudit` (Settings changes by key, from SettingsService)
 *   $log->types();                                      // [class => label] for the record-type filter
 *   $log->records(['type' => Branch::class, 'id' => 12, 'user' => 3, 'event' => 'updated', 'from' => '2026-10-01', 'to' => …]);
 *   $log->settings(['key' => 'security.', 'user' => 3, 'from' => …, 'to' => …]);
 * Both return a LengthAwarePaginator of display rows:
 *   {id, when: Carbon, user: string, event: string, type: string, record: string, changes: list<{field, old, new}>, ip: ?string, url: ?string}
 */
class AuditLogService
{
    public const PER_PAGE = 50;

    /** Longest value shown in a change cell; the full value is in the cell's title. */
    public const VALUE_MAX = 200;

    /**
     * Write one audit row by hand, for an event no model save produces (e.g. "Login As" started / ended, DEC-117).
     * The only place app code writes `audits` (DEC-177; owen-it writes the rows of `Auditable` saves itself).
     *
     * @param  array<string, mixed>  $values  shown as the row's new values
     */
    public function record(string $event, Model $actor, Model $subject, array $values, ?string $tags = null): void
    {
        Audit::query()->create([
            'user_type' => $actor::class,
            'user_id' => $actor->getKey(),
            'event' => $event,
            'auditable_type' => $subject::class,
            'auditable_id' => $subject->getKey(),
            'old_values' => [],
            'new_values' => $values,
            'url' => request()->fullUrl(),
            'ip_address' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 1023),
            'tags' => $tags,
        ]);
    }

    /**
     * Record types that have audits or are audited now, labelled for the filter ("Vehicle model", "Rto rule"…).
     *
     * @return array<string, string>
     */
    public function types(): array
    {
        $types = Audit::query()->distinct()->orderBy('auditable_type')->pluck('auditable_type')
            ->merge(array_keys(config('audit.viewer_types', [])))
            ->unique()
            ->filter(fn ($class) => is_string($class) && $class !== '');

        return $types->mapWithKeys(fn (string $class) => [$class => $this->typeLabel($class)])->sort()->all();
    }

    /**
     * Audit rows of records, newest first.
     *
     * @param  array{type?: ?string, id?: int|string|null, user?: int|string|null, event?: ?string, from?: ?string, to?: ?string}  $filters
     * @return LengthAwarePaginator<int|string, array<string, mixed>>
     */
    public function records(array $filters): LengthAwarePaginator
    {
        $query = Audit::query()->latest('id');
        if (! empty($filters['type'])) {
            $query->where('auditable_type', $filters['type']);
        }
        if (isset($filters['id']) && $filters['id'] !== '') {
            $query->where('auditable_id', (string) $filters['id']);
        }
        if (! empty($filters['user'])) {
            $query->where('user_id', (int) $filters['user'])->where('user_type', User::class);
        }
        if (! empty($filters['event'])) {
            $query->where('event', $filters['event']);
        }
        $this->dates($query, $filters);

        $page = $query->paginate(self::PER_PAGE)->withQueryString();
        $users = $this->userNames($page->getCollection()->pluck('user_id')->filter()->all());

        $page->setCollection($page->getCollection()->map(function (Audit $a) use ($users): array {
            $old = (array) ($a->getAttribute('old_values') ?? []);
            $new = (array) ($a->getAttribute('new_values') ?? []);

            return [
                'id' => (int) $a->getKey(),
                'when' => Carbon::parse($a->getAttribute('created_at')),
                'user' => $users[(int) $a->getAttribute('user_id')] ?? ($a->getAttribute('user_id') ? '#'.$a->getAttribute('user_id') : 'System'),
                'event' => (string) $a->getAttribute('event'),
                'type' => $this->typeLabel((string) $a->getAttribute('auditable_type')),
                'record' => '#'.$a->getAttribute('auditable_id'),
                'changes' => $this->changes($old, $new),
                'ip' => $a->getAttribute('ip_address'),
                'url' => $a->getAttribute('url'),
            ];
        }));

        /** @var LengthAwarePaginator<int|string, array<string, mixed>> $rows display rows (see the class doc) */
        $rows = $page;

        return $rows;
    }

    /**
     * Settings changes (by setting key), newest first.
     *
     * @param  array{key?: ?string, user?: int|string|null, from?: ?string, to?: ?string}  $filters
     * @return LengthAwarePaginator<int|string, array<string, mixed>>
     */
    public function settings(array $filters): LengthAwarePaginator
    {
        $query = SystemSettingAudit::query()->with('setting:id,key,label')->latest('id');
        if (! empty($filters['key'])) {
            $key = (string) $filters['key'];
            $query->whereHas('setting', fn ($q) => $q->where('key', 'like', str_replace(['%', '_'], ['\%', '\_'], $key).'%'));
        }
        if (! empty($filters['user'])) {
            $query->where('user_id', (int) $filters['user']);
        }
        $this->dates($query, $filters);

        $page = $query->paginate(self::PER_PAGE)->withQueryString();
        $users = $this->userNames($page->getCollection()->pluck('user_id')->filter()->all());

        $page->setCollection($page->getCollection()->map(function (SystemSettingAudit $a) use ($users): array {
            $setting = $a->getRelation('setting');
            $key = $setting?->getAttribute('key') ?? '#'.$a->getAttribute('setting_id');

            return [
                'id' => (int) $a->getKey(),
                'when' => Carbon::parse($a->getAttribute('created_at')),
                'user' => $users[(int) $a->getAttribute('user_id')] ?? ($a->getAttribute('user_id') ? '#'.$a->getAttribute('user_id') : 'System'),
                'event' => (string) ($a->getAttribute('action') ?: 'updated'),
                'type' => 'Setting',
                'record' => (string) $key,
                'changes' => [['field' => (string) $key, 'old' => $this->show($a->getAttribute('old_value')), 'new' => $this->show($a->getAttribute('new_value'))]],
                'ip' => $a->getAttribute('ip_address'),
                'url' => null,
            ];
        }));

        /** @var LengthAwarePaginator<int|string, array<string, mixed>> $rows display rows (see the class doc) */
        $rows = $page;

        return $rows;
    }

    /**
     * Users who appear in the audits, for the user filter.
     *
     * @return array<int, string>
     */
    public function userOptions(): array
    {
        $ids = Audit::query()->where('user_type', User::class)->whereNotNull('user_id')->distinct()->pluck('user_id')
            ->merge(SystemSettingAudit::query()->whereNotNull('user_id')->distinct()->pluck('user_id'))
            ->map(fn ($id) => (int) $id)->unique()->all();

        return collect($this->userNames($ids))->sort()->all();
    }

    /** "Vehicle model" from App\Models\Vehicle\VehicleModel; a configured label wins. */
    public function typeLabel(string $class): string
    {
        $labels = config('audit.viewer_types', []);

        return $labels[$class] ?? Str::ucfirst(Str::lower(Str::headline(class_basename($class))));
    }

    /**
     * Field-by-field old → new; unchanged fields are left out.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return list<array{field: string, old: string, new: string}>
     */
    private function changes(array $old, array $new): array
    {
        $rows = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $field) {
            $before = $this->show($old[$field] ?? null);
            $after = $this->show($new[$field] ?? null);
            if ($before !== $after) {
                $rows[] = ['field' => (string) $field, 'old' => $before, 'new' => $after];
            }
        }

        return $rows;
    }

    /** One value as display text (arrays as JSON, null as an empty string). */
    private function show(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  list<int|string>|array<int, int|string>  $ids
     * @return array<int, string> user id → display name (username when there is no person)
     */
    private function userNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return User::query()->withTrashed()->whereIn('id', array_values(array_unique(array_map('intval', $ids))))
            ->get(['id', 'username'])
            ->mapWithKeys(fn (User $u) => [(int) $u->getKey() => (string) ($u->getAttribute('display_name') ?: $u->getAttribute('username'))])
            ->all();
    }

    /**
     * Narrows a query to the `from` / `to` filter days (inclusive).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $filters
     */
    private function dates(Builder $query, array $filters): void
    {
        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse((string) $filters['from'])->startOfDay());
        }
        if (! empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse((string) $filters['to'])->endOfDay());
        }
    }
}
