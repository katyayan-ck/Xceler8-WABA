<?php

declare(strict_types=1);

namespace App\Support\Entity;

use App\Support\Privacy\EncryptedIdentifier;
use App\Support\Workbook\TextColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The only write path for an entity (DEC-050). Every create/edit — CRUD screen, import, API,
 * job, seeder — calls create(), update() or upsert(), which run the same steps:
 *
 *   normalise (field transforms) → validate (field rules; ValidationException) →
 *   business guards (beforeCreate/beforeUpdate) → persist through Eloquent, in a transaction
 *
 * Subclasses declare fields() once; nothing else may define rules for those fields.
 *
 * @template TModel of Model
 */
abstract class EntityService
{
    /** @return class-string<TModel> */
    abstract protected function model(): string;

    /** @return list<Field> */
    abstract public function fields(): array;

    /** Key fields used by upsert() when an import does not say otherwise. */
    protected function naturalKey(): array
    {
        return ['code'];
    }

    /**
     * Create a record.
     *
     * @param  array<string, mixed>  $input
     * @return TModel
     *
     * @throws ValidationException
     */
    public function create(array $input): Model
    {
        foreach ($this->fieldMap() as $name => $field) {
            if ($field->default !== null && ($input[$name] ?? null) === null) {
                $input[$name] = $field->default;
            }
        }
        $data = $this->validate($input);
        $this->beforeCreate($data);

        return DB::transaction(function () use ($data, $input) {
            // fields() is the whitelist (unknown keys never get here), so the model's $fillable does not filter again
            $model = new ($this->model());
            $model->forceFill($this->persistable($data))->save();
            $this->afterSave($model, $input, true);

            return $model;
        });
    }

    /**
     * Update a record. Immutable fields in the input are ignored; fields absent from the input
     * keep their stored value.
     *
     * @param  TModel  $model
     * @param  array<string, mixed>  $input
     * @return TModel
     *
     * @throws ValidationException
     */
    public function update(Model $model, array $input): Model
    {
        $data = $this->validate($input, $model);
        $this->beforeUpdate($model, $data);

        DB::transaction(function () use ($model, $data, $input) {
            $model->forceFill($this->persistable($data))->save();
            $this->afterSave($model, $input, false);
        });

        return $model->refresh();
    }

    /**
     * Save a model whose attributes the caller has set (`$booking->status = 3; $service->save($booking)`), through the
     * same steps as create() / update(): the changed attributes (all of them for a new row) are normalised and validated
     * by the fields — only changed values on an existing row (DEC-054) — then `beforeCreate` / `beforeUpdate`, the save
     * and `afterSave`, in one transaction. `$quietly` saves without model events (for the callers that used
     * `saveQuietly()`). Attributes that are not fields are saved as given.
     *
     * @param  TModel  $model
     * @return TModel
     *
     * @throws ValidationException
     */
    public function save(Model $model, bool $quietly = false): Model
    {
        $created = ! $model->exists;
        $input = $created ? $model->getAttributes() : $model->getDirty();
        if (! $created && $input === []) {
            return $model;
        }
        // attributes set as PHP booleans are stored as 1 / 0
        $input = array_map(fn ($v) => is_bool($v) ? (int) $v : $v, $input);
        // DEC-216 / D-10: an encrypted column is validated and transformed by its plain value
        $encrypted = $this->encryptedColumns($model);
        foreach ($encrypted as $column) {
            if (array_key_exists($column, $input)) {
                $input[$column] = EncryptedIdentifier::decrypt($input[$column]);
            }
        }

        if ($created) {
            foreach ($this->fieldMap() as $name => $field) {
                if ($field->default !== null && ($input[$name] ?? null) === null && array_key_exists($name, $input)) {
                    $input[$name] = $field->default;
                }
            }
            $data = $this->validate($input);
            $this->beforeCreate($data);
        } else {
            $stored = (clone $model)->setRawAttributes($model->getOriginal(), true);
            $data = $this->validate($input, $stored);
            $this->beforeUpdate($model, $data);
        }

        DB::transaction(function () use ($model, $data, $input, $created, $quietly, $encrypted) {
            // the values came from the raw attributes: put them back raw (forceFill would run the casts a second time,
            // e.g. JSON-encode a JSON string again); an array from a JSON field is encoded once
            // only a value the fields changed (trimmed, formatted) is written back; an equal one keeps the caller's own
            // PHP type in memory (int 7 stays 7, true stays true)
            $current = $model->getAttributes();
            $raw = [];
            $plain = [];
            foreach ($this->persistable($data) as $key => $value) {
                if (in_array($key, $encrypted, true)) {
                    // DEC-216 / D-10: a changed plain value goes back through the cast (encrypts + blind index)
                    if (! $this->sameValue($value, EncryptedIdentifier::decrypt($current[$key] ?? null))) {
                        $plain[$key] = $value;
                    }

                    continue;
                }
                $value = is_array($value) ? json_encode($value) : $value;
                if (! array_key_exists($key, $current) || ! $this->sameValue($value, $current[$key])) {
                    $raw[$key] = $value;
                }
            }
            $model->setRawAttributes(array_merge($current, $raw));
            foreach ($plain as $key => $value) {
                $model->setAttribute($key, $value);
            }
            $quietly ? $model->saveQuietly() : $model->save();
            $this->afterSave($model, $input, $created);
        });

        return $model;
    }

    /**
     * Create or update by natural key (imports).
     *
     * @param  array<string, mixed>  $input
     * @param  list<string>|null  $key
     * @return TModel
     *
     * @throws ValidationException
     */
    public function upsert(array $input, ?array $key = null): Model
    {
        $normalised = $this->normalise($input);
        $match = [];
        foreach ($key ?? $this->naturalKey() as $field) {
            $match[$field] = $normalised[$field] ?? null;
        }

        $existing = $this->model()::query()->where($match)->first();

        return $existing ? $this->update($existing, $input) : $this->create($input);
    }

    /**
     * The record matching $match (compared in its normalised form), or a new one created from
     * $match + $values through create() (seeders, idempotent set-ups). An existing record is left
     * as it is.
     *
     * @param  array<string, mixed>  $match
     * @param  array<string, mixed>  $values
     * @return TModel
     *
     * @throws ValidationException
     */
    public function firstOrCreate(array $match, array $values = []): Model
    {
        $normalised = array_intersect_key($this->normalise($match), $match);

        return $this->model()::query()->where($normalised)->first() ?? $this->create($match + $values);
    }

    /**
     * Delete a record through its service (DEC-177: one write path for create, update AND delete): `beforeDelete()`
     * holds the business guards (e.g. "still referenced"), then a soft delete when the model soft-deletes (the actor is
     * stamped by BaseModel), then `afterDelete()` side effects — in one transaction.
     *
     * @param  TModel  $model
     *
     * @throws ValidationException
     */
    public function delete(Model $model): void
    {
        $this->beforeDelete($model);
        DB::transaction(function () use ($model) {
            $model->delete();
            $this->afterDelete($model, false);
        });
    }

    /**
     * Remove a record for good (rows whose unique key would otherwise stay taken, BUG-175), with the same guards.
     *
     * @param  TModel  $model
     *
     * @throws ValidationException
     */
    public function forceDelete(Model $model): void
    {
        $this->beforeDelete($model);
        DB::transaction(function () use ($model) {
            in_array(SoftDeletes::class, class_uses_recursive($model), true) ? $model->forceDelete() : $model->delete();
            $this->afterDelete($model, true);
        });
    }

    /**
     * Bring back a soft-deleted record (validated like an update of what it holds; `beforeRestore()` may refuse).
     *
     * @param  TModel  $model
     * @return TModel
     *
     * @throws ValidationException
     */
    public function restore(Model $model): Model
    {
        $this->beforeRestore($model);
        DB::transaction(function () use ($model) {
            if (method_exists($model, 'restore')) {
                $model->restore();
            }
            $this->afterSave($model, [], false);
        });

        return $model->refresh();
    }

    /**
     * Business guards before a delete (throw via fail()).
     *
     * @param  TModel  $model
     */
    protected function beforeDelete(Model $model): void {}

    /**
     * Side effects after a delete, inside the transaction (caches, child rows).
     *
     * @param  TModel  $model
     */
    protected function afterDelete(Model $model, bool $forced): void {}

    /**
     * Business guards before a restore (throw via fail()).
     *
     * @param  TModel  $model
     */
    protected function beforeRestore(Model $model): void {}

    /**
     * Normalise then validate. Returns only defined fields, transformed.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $input, ?Model $current = null): array
    {
        $data = $this->normalise($input);

        // Immutable fields are set on create only; on update any value for them is ignored.
        if ($current) {
            foreach ($this->fieldMap() as $name => $field) {
                if ($field->immutable) {
                    unset($data[$name]);
                }
            }
        }

        $this->check($data, $current);

        return $data;
    }

    /**
     * Save a record from another system's import without refusing it (DEC-180, owner 18-10 "format, never reject"):
     * the fields are normalised exactly as on every save; a value that breaks a rule is still written and comes back
     * as a warning (`field: message`). The screen's business hooks (`beforeCreate` / `beforeUpdate`: numbering, workflow
     * guards) do not run — the import carries the source system's own numbers and states; `afterSave` does. On update
     * only changed values are checked, as in `update()`.
     *
     * @param  array<string, mixed>  $input
     * @param  TModel|null  $current  the row to update (null = a new row)
     * @return array{0: TModel, 1: list<string>}
     */
    public function importLeniently(array $input, ?Model $current = null): array
    {
        $data = $this->normalise($input);
        if ($current) {
            foreach ($this->fieldMap() as $name => $field) {
                if ($field->immutable) {
                    unset($data[$name]);
                }
            }
        } else {
            foreach ($this->fieldMap() as $name => $field) {
                if ($field->default !== null && ($data[$name] ?? null) === null) {
                    $data[$name] = $field->default;
                }
            }
        }

        $warnings = [];
        try {
            $this->check($data, $current);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $warnings[] = $field.': '.($messages[0] ?? 'invalid');
            }
        }

        $model = $current ?? new ($this->model());
        DB::transaction(function () use ($model, $data, $input, $current) {
            $model->forceFill($this->persistable($data))->save();
            $this->afterSave($model, $input, $current === null);
        });

        return [$model, $warnings];
    }

    /**
     * Validate normalised data (the rules step of validate()).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function check(array $data, ?Model $current): void
    {
        // On update, required fields not being changed are validated against the stored value.
        $stored = $current ? $this->currentValues($current) : [];
        $subject = $current ? array_merge($stored, $data) : $data;
        $rules = $this->rules($subject, $current);

        // On update only changed values are validated: a stored value that is left as it is (legacy
        // data) never blocks an edit of another field. Required fields must still be present.
        if ($current) {
            foreach ($this->fieldMap() as $name => $field) {
                if (! array_key_exists($name, $data) || $this->sameValue($data[$name], $stored[$name] ?? null)) {
                    $rules[$name] = $field->required ? ['required'] : [];
                    unset($rules["{$name}.*"]);
                }
            }
        }

        Validator::make($subject, $rules, [], $this->labels())->validate();
    }

    private function sameValue(mixed $new, mixed $stored): bool
    {
        if ($new === null || $stored === null) {
            return $new === $stored;
        }
        if (is_array($new) || is_array($stored)) {
            return $new == $stored;
        }

        return (string) (is_bool($new) ? (int) $new : $new) === (string) (is_bool($stored) ? (int) $stored : $stored);
    }

    /**
     * Apply each field's transformation. Unknown keys are dropped; blank strings become null.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function normalise(array $input): array
    {
        return $this->derive($this->normaliseFields($input), $input);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function normaliseFields(array $input): array
    {
        $transformer = new ValueTransformer;
        $out = [];

        foreach ($this->fieldMap() as $name => $field) {
            if (! array_key_exists($name, $input)) {
                continue;
            }
            $value = $input[$name];

            if ($field->boolean) {
                $out[$name] = $value === null || $value === '' ? $field->default : (bool) filter_var($value, FILTER_VALIDATE_BOOL);

                continue;
            }
            if ($field->json && is_string($value)) {
                $decoded = trim($value) === '' ? null : json_decode($value, true);
                // Invalid JSON stays text, so the field's `array` rule reports it.
                $out[$name] = trim($value) === '' ? null : (is_array($decoded) ? $decoded : $value);

                continue;
            }
            if ($field->raw) {
                $out[$name] = $value === '' ? null : $value;

                continue;
            }
            if (is_string($value) || is_numeric($value)) {
                // DEC-185: a cell Excel turned into a number keeps its digits ((string) would give 9.8765432101235E+15)
                $value = trim((string) TextColumns::cellText($value));
                if ($value !== '' && $field->transforms !== []) {
                    $value = $transformer->run($value, $field->transforms);
                }
            }
            // Blank (also after a transform, e.g. "ANY" → all) is null, or the field's default:
            // a NOT NULL column with a DB default is given that default, never a forced null.
            if ($value === '' && $field->keepBlank) {
                $out[$name] = '';

                continue;
            }
            $out[$name] = $value === null || $value === '' ? $field->default : $value;
        }

        return $out;
    }

    /**
     * Fields computed from other fields after normalisation (e.g. a code derived from an
     * identifier, a format that depends on a type field). Use normaliseField() for derived values.
     *
     * @param  array<string, mixed>  $data  normalised data
     * @param  array<string, mixed>  $input  raw input
     * @return array<string, mixed>
     */
    protected function derive(array $data, array $input): array
    {
        return $data;
    }

    /** Normalise one value through a field's transforms (for derive()). */
    protected function normaliseField(string $name, mixed $value): mixed
    {
        return $this->normaliseFields([$name => $value])[$name] ?? null;
    }

    /**
     * Validation rules for the given data.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, list<mixed>>
     */
    public function rules(array $data, ?Model $current = null): array
    {
        $instance = new ($this->model());
        $rules = [];

        foreach ($this->fieldMap() as $name => $field) {
            $fieldRules = [$field->required ? 'required' : 'nullable', ...$field->rules];

            if ($field->unique !== null && ($field->unique['value'] ?? null) instanceof \Closure) {
                // DEC-216 / D-10: compare a mapped value (the blind index of an encrypted column)
                $u = $field->unique;
                $table = $u['table'] ?? $instance->getTable();
                $soft = ! $u['trashed'] && in_array(SoftDeletes::class, class_uses_recursive($instance), true);
                $fieldRules[] = function (string $attribute, mixed $value, \Closure $fail) use ($u, $table, $soft, $current, $instance, $name): void {
                    $mapped = ($u['value'])($value);
                    if ($mapped === null || $mapped === '') {
                        return;
                    }
                    $query = $instance->newQueryWithoutScopes()->from($table)->where($u['column'] ?? $name, $mapped);
                    if ($soft) {
                        $query->whereNull('deleted_at');
                    }
                    if ($current) {
                        $query->where($instance->getKeyName(), '!=', $current->getKey());
                    }
                    if ($query->exists()) {
                        $fail(__('validation.unique', ['attribute' => str_replace('_', ' ', $attribute)]));
                    }
                };
            } elseif ($field->unique !== null) {
                $unique = Rule::unique($field->unique['table'] ?? $instance->getTable(), $field->unique['column'] ?? $name);
                if (! $field->unique['trashed'] && in_array(SoftDeletes::class, class_uses_recursive($instance), true)) {
                    $unique->whereNull('deleted_at');
                }
                foreach ($field->unique['scope'] as $scopeField) {
                    $scopeValue = $data[$scopeField] ?? null;
                    $scopeValue === null ? $unique->whereNull($scopeField) : $unique->where($scopeField, $scopeValue);
                }
                if ($current) {
                    $unique->ignore($current->getKey());
                }
                $fieldRules[] = $unique;
            }

            $rules[$name] = $fieldRules;
            if ($field->eachRules !== []) {
                $rules["{$name}.*"] = $field->eachRules;
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function labels(): array
    {
        return array_map(fn (Field $f) => $f->label, $this->fieldMap());
    }

    /**
     * Transformation pipelines per field — the model backstop (HasColumnTransformations) reads
     * these, so there is no second copy on the model.
     *
     * @return array<string, list<string>>
     */
    public function transformations(): array
    {
        return array_filter(array_map(fn (Field $f) => $f->virtual ? [] : $f->transforms, $this->fieldMap()));
    }

    /** Field reference for documentation (format, rules, flags). @return list<array<string, mixed>> */
    public function describe(): array
    {
        return array_values(array_map(fn (Field $f) => [
            'field' => $f->name,
            'label' => $f->label,
            'format' => $f->format,
            'required' => $f->required,
            'immutable' => $f->immutable,
            'unique' => $f->unique ? ($f->unique['scope'] ? 'per '.implode(', ', $f->unique['scope']) : 'yes') : 'no',
            'transforms' => implode(' → ', array_map(fn ($t) => $t instanceof \Closure ? 'custom' : $t, $f->transforms)),
        ], $this->fieldMap()));
    }

    /**
     * What a form needs to draw each field (DEC-213), read from the field definitions themselves — so a generated form
     * never re-declares a label, a choice list or a reference: `kind` = text | choice | date | flag | number |
     * reference | json, `options` (choice values), `reference` ([table, column]) for a referenced master.
     *
     * @return array<string, array{name: string, label: string, format: string, required: bool, immutable: bool, kind: string, options: list<string>, reference: array{0: string, 1: string}|null}>
     */
    public function formSchema(): array
    {
        $out = [];
        foreach ($this->fieldMap() as $name => $field) {
            if ($field->virtual) {
                continue;
            }
            $kind = 'text';
            $options = [];
            $reference = null;
            foreach ($field->rules as $rule) {
                $text = is_string($rule) ? $rule : (method_exists($rule, '__toString') ? (string) $rule : '');
                if (str_starts_with($text, 'in:')) {
                    $kind = 'choice';
                    $options = array_map(fn ($v) => trim((string) $v, '"'), str_getcsv(substr($text, 3), ',', '"', '\\'));
                } elseif (str_starts_with($text, 'exists:')) {
                    $kind = 'reference';
                    $parts = explode(',', substr($text, 7));
                    $reference = [$parts[0], $parts[1] ?? 'code'];
                } elseif (in_array($text, ['integer', 'numeric'], true) && $kind === 'text') {
                    $kind = 'number';
                }
            }
            if ($field->boolean) {
                $kind = 'flag';
            } elseif ($field->json) {
                $kind = 'json';
            } elseif (str_starts_with($field->format, 'Date')) {
                $kind = 'date';
            }
            $out[$name] = ['name' => $name, 'label' => $field->label, 'format' => $field->format, 'required' => $field->required,
                'immutable' => $field->immutable, 'kind' => $kind, 'options' => $options, 'reference' => $reference];
        }

        return $out;
    }

    /**
     * Business rules beyond single-field validation (throw via fail()).
     *
     * @param  array<string, mixed>  $data
     */
    protected function beforeCreate(array &$data): void {}

    /**
     * @param  TModel  $model
     * @param  array<string, mixed>  $data
     */
    protected function beforeUpdate(Model $model, array &$data): void {}

    /**
     * Side effects after the row is saved, inside the same transaction (media, child rows).
     * Receives the raw input, so uploads and other virtual fields are available.
     *
     * @param  TModel  $model
     * @param  array<string, mixed>  $input
     */
    protected function afterSave(Model $model, array $input, bool $created): void {}

    /**
     * Validated data minus virtual (non-column) fields.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function persistable(array $data): array
    {
        return array_diff_key($data, array_filter($this->fieldMap(), fn (Field $f) => $f->virtual));
    }

    /** @throws ValidationException */
    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /** @return array<string, Field> */
    protected function fieldMap(): array
    {
        $map = [];
        foreach ($this->fields() as $field) {
            $map[$field->name] = $field;
        }

        return $map;
    }

    /** @return array<string, mixed> */
    private function currentValues(Model $current): array
    {
        return array_intersect_key($current->getAttributes(), $this->fieldMap());
    }

    /**
     * Columns of the model stored encrypted (`EncryptedIdentifier` cast, DEC-216 / D-10).
     *
     * @return list<string>
     */
    private function encryptedColumns(Model $model): array
    {
        return array_keys(array_filter($model->getCasts(), fn (string $cast) => str_starts_with($cast, EncryptedIdentifier::class)));
    }
}
