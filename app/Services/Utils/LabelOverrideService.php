<?php

declare(strict_types=1);

namespace App\Services\Utils;

use App\Models\Utilities\LabelOverride;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Form-label overrides (DEC-212) — the only write path of `xlr8_utils_label_overrides` (DEC-177). The language files
 * (`resources/lang/{locale}/{group}.php`, `fields.*`) stay the default text; an override replaces one key's text at
 * runtime (`App\Support\Translation\OverridingLoader`), a blank value removes the override.
 *
 *   $labels = app(LabelOverrideService::class);
 *   $labels->editable();                                        // ['booking' => ['fields.branch_code' => 'Branch', …], …] (file text)
 *   $labels->saveGroup('booking', ['fields.branch_code' => 'Outlet', 'fields.dms_no' => '']);   // 1 set, 1 cleared
 *   __('booking.fields.branch_code');                           // 'Outlet'
 *
 * @extends EntityService<LabelOverride>
 */
final class LabelOverrideService extends EntityService
{
    private const CACHE_KEY = 'utils.label_overrides.v1';

    /** Only these keys of a language file are editable (form / field labels). */
    public const KEY_PREFIX = 'fields.';

    protected function model(): string
    {
        return LabelOverride::class;
    }

    protected function naturalKey(): array
    {
        return ['locale', 'group', 'key'];
    }

    /** Field definitions (DEC-050). */
    public function fields(): array
    {
        return [
            Field::text('locale', 10)->label('Language')->required()->immutable(),
            Field::text('group', 50)->label('Area')->required()->immutable(),
            Field::text('key', 191)->label('Field')->required()->immutable()->unique(['locale', 'group'], null, null, true),
            Field::text('label', 255)->label('Label')->required(),
        ];
    }

    /**
     * Every editable label of every language file that has `fields`, with the file's own text.
     *
     * @return array<string, array<string, string>> group => [dotted key => file text]
     */
    public function editable(string $locale = 'en'): array
    {
        $out = [];
        foreach (glob(lang_path($locale.'/*.php')) ?: [] as $file) {
            $lines = require $file;
            if (! is_array($lines) || ! isset($lines['fields']) || ! is_array($lines['fields'])) {
                continue;
            }
            $group = basename($file, '.php');
            foreach (Arr::dot($lines['fields']) as $key => $text) {
                if (is_string($text)) {
                    $out[$group][self::KEY_PREFIX.$key] = $text;
                }
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * The active overrides, cached until one changes. Never throws (the translator calls it on every first use of a
     * group — before migrations, in tests, on a broken connection it simply returns none).
     *
     * @return array<string, array<string, array<string, string>>> locale => group => [dotted key => label]
     */
    public function overrides(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, function (): array {
                if (! Schema::hasTable('xlr8_utils_label_overrides')) {
                    return [];
                }
                $out = [];
                foreach (LabelOverride::query()->get(['locale', 'group', 'key', 'label']) as $row) {
                    $out[$row->locale][$row->group][$row->key] = $row->label;
                }

                return $out;
            });
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Save the labels of one language file: a changed text is stored, a blank one (or the file's own text) removes the
     * override. Keys that are not editable are ignored.
     *
     * @param  array<string, string|null>  $labels  dotted key => text
     * @return int how many overrides were set or removed
     */
    public function saveGroup(string $group, array $labels, string $locale = 'en'): int
    {
        $file = $this->editable($locale)[$group] ?? null;
        if ($file === null) {
            $this->fail('group', 'Unknown label area.');
        }
        $current = LabelOverride::query()->where('locale', $locale)->where('group', $group)->get()->keyBy('key');
        $changed = 0;
        DB::transaction(function () use ($labels, $file, $current, $group, $locale, &$changed) {
            foreach ($labels as $key => $text) {
                if (! array_key_exists($key, $file)) {
                    continue;
                }
                $text = trim((string) $text);
                $row = $current->get($key);
                if ($text === '' || $text === $file[$key]) {
                    if ($row !== null) {
                        $this->forceDelete($row);   // the unique key would stay taken by a soft-deleted row (BUG-175)
                        $changed++;
                    }

                    continue;
                }
                if ($row === null) {
                    $this->create(['locale' => $locale, 'group' => $group, 'key' => $key, 'label' => $text]);
                    $changed++;
                } elseif ($row->label !== $text) {
                    $this->update($row, ['label' => $text]);
                    $changed++;
                }
            }
        });

        return $changed;
    }

    /** Drop the cached overrides (a label was saved or removed). */
    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @param  array<string, mixed>  $data */
    protected function beforeCreate(array &$data): void
    {
        if (! array_key_exists((string) ($data['key'] ?? ''), $this->editable((string) ($data['locale'] ?? 'en'))[(string) ($data['group'] ?? '')] ?? [])) {
            $this->fail('key', 'Not a label of that language file.');
        }
    }

    /** @param  LabelOverride  $model */
    protected function afterSave(Model $model, array $input, bool $created): void
    {
        $this->forget();
    }

    /** @param  LabelOverride  $model */
    protected function afterDelete(Model $model, bool $forced): void
    {
        $this->forget();
    }
}
