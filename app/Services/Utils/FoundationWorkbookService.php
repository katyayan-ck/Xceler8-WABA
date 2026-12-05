<?php

declare(strict_types=1);

namespace App\Services\Utils;

use App\Models\Admin\Branch;
use App\Models\Admin\Department;
use App\Models\Admin\Designation;
use App\Models\Admin\Division;
use App\Models\Admin\Location;
use App\Models\Admin\Vertical;
use App\Models\User;
use App\Models\Utilities\KeyValue\Keyvalue;
use App\Models\Utilities\KeyValue\KeywordMaster;
use App\Models\Vehicle\Segment;
use App\Models\Vehicle\SubSegment;
use App\Models\Vehicle\VehicleModel;
use App\Services\Org\BranchService;
use App\Services\Org\DepartmentService;
use App\Services\Org\DesignationService;
use App\Services\Org\DivisionService;
use App\Services\Org\LocationService;
use App\Services\Org\VerticalService;
use App\Services\Vehicle\SegmentService;
use App\Services\Vehicle\SubSegmentService;
use App\Services\Vehicle\VehicleModelService;
use App\Support\Entity\EntityService;
use App\Support\Entity\Field;
use App\Support\ErrorRef;
use App\Support\Workbook\SheetAliases;
use App\Support\Workbook\TextColumns;
use App\Support\Workbook\WorkbookLists;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

/**
 * Foundation workbooks (to-do 1.50): the org, vehicle and keyword masters as one workbook per area, exported and
 * imported through each master's entity service (DEC-050 — `fields()` decides the columns, labels, formats and what is
 * immutable). Parent codes and fixed choices are locked dropdowns showing `CODE : Name` (DEC-160 `WorkbookLists`);
 * codes and other immutable columns are protected on the exported rows (spare rows stay open for new records).
 *
 * Import: sheets in parent → child order; each row is created or updated by its natural key through the service's
 * `upsert()`; a row whose values equal the stored ones is not written; a blank cell keeps the stored value. Rights per
 * sheet follow the master's own screen (`vw` to export, `cr` to add, `ed` to change).
 *
 *   app(FoundationWorkbookService::class)->export('organisation', $path, $user);   // ['Branches' => 3, …]
 *   app(FoundationWorkbookService::class)->import('organisation', $path, $user);   // ['sheets' => [...], 'issues' => [...]]
 */
class FoundationWorkbookService
{
    /** Rows reported per import. */
    public const MAX_ISSUES = 500;

    /**
     * area => [label, sheets (parents first)]; a sheet = title, model, service, name column, permissions [vw, cr, ed],
     * fields left out of the workbook.
     *
     * @var array<string, array{label: string, sheets: list<array{title: string, model: class-string<Model>, service: class-string<EntityService>, name: string, can: array{0: string, 1: string, 2: string}, skip: list<string>}>}>
     */
    public const AREAS = [
        'organisation' => ['label' => 'Organisation', 'sheets' => [
            ['title' => 'Branches', 'model' => Branch::class, 'service' => BranchService::class, 'name' => 'name', 'can' => ['org.brch.vw', 'org.brch.cr', 'org.brch.ed'], 'skip' => []],
            ['title' => 'Locations', 'model' => Location::class, 'service' => LocationService::class, 'name' => 'name', 'can' => ['org.locn.vw', 'org.locn.cr', 'org.locn.ed'], 'skip' => []],
            ['title' => 'Departments', 'model' => Department::class, 'service' => DepartmentService::class, 'name' => 'name', 'can' => ['org.dept.vw', 'org.dept.cr', 'org.dept.ed'], 'skip' => []],
            ['title' => 'Divisions', 'model' => Division::class, 'service' => DivisionService::class, 'name' => 'name', 'can' => ['org.divn.vw', 'org.divn.cr', 'org.divn.ed'], 'skip' => []],
            ['title' => 'Verticals', 'model' => Vertical::class, 'service' => VerticalService::class, 'name' => 'name', 'can' => ['org.vert.vw', 'org.vert.cr', 'org.vert.ed'], 'skip' => []],
            ['title' => 'Designations', 'model' => Designation::class, 'service' => DesignationService::class, 'name' => 'name', 'can' => ['org.desg.vw', 'org.desg.cr', 'org.desg.ed'], 'skip' => []],
        ]],
        'vehicle' => ['label' => 'Vehicle masters', 'sheets' => [
            ['title' => 'Segments', 'model' => Segment::class, 'service' => SegmentService::class, 'name' => 'name', 'can' => ['veh.seg.vw', 'veh.seg.cr', 'veh.seg.ed'], 'skip' => []],
            ['title' => 'Sub-segments', 'model' => SubSegment::class, 'service' => SubSegmentService::class, 'name' => 'name', 'can' => ['veh.seg.vw', 'veh.seg.cr', 'veh.seg.ed'], 'skip' => []],
            ['title' => 'Models', 'model' => VehicleModel::class, 'service' => VehicleModelService::class, 'name' => 'name', 'can' => ['veh.mdl.vw', 'veh.mdl.cr', 'veh.mdl.ed'], 'skip' => []],
        ]],
        'keywords' => ['label' => 'Keyword lists', 'sheets' => [
            ['title' => 'Keyword lists', 'model' => KeywordMaster::class, 'service' => KeywordMasterService::class, 'name' => 'keyword', 'can' => ['utl.settings.vw', 'utl.settings.mg', 'utl.settings.mg'], 'skip' => []],
            ['title' => 'Keyword values', 'model' => Keyvalue::class, 'service' => KeyvalueService::class, 'name' => 'value', 'can' => ['utl.settings.vw', 'utl.settings.mg', 'utl.settings.mg'], 'skip' => ['parent_id', 'level', 'path']],
        ]],
    ];

    /** Areas the user may export at least one sheet of. @return array<string, string> area => label */
    public function areas(User $user): array
    {
        $out = [];
        foreach (self::AREAS as $area => $def) {
            if (array_filter($def['sheets'], fn (array $s) => $user->can($s['can'][0])) !== []) {
                $out[$area] = $def['label'];
            }
        }

        return $out;
    }

    /**
     * Write the area's workbook (the sheets the user may view).
     *
     * @return array<string, int> sheet title => rows
     */
    public function export(string $area, string $path, User $user): array
    {
        $this->listFormulas = [];   // lists and names belong to one workbook
        $this->parentNames = [];
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        $lists = new WorkbookLists($book, 'Lists');
        $counts = [];
        foreach ($this->sheets($area) as $def) {
            if (! $user->can($def['can'][0])) {
                continue;
            }
            $fields = $this->fields($def);
            $sheet = $book->createSheet()->setTitle($def['title']);
            $sheet->fromArray(array_map(fn (Field $f) => $f->label, array_values($fields)), null, 'A1', true);
            $sheet->getStyle('A1:'.Coordinate::stringFromColumnIndex(count($fields)).'1')->getFont()->setBold(true);
            $sheet->freezePane('A2');

            $row = 2;
            foreach ($def['model']::query()->orderBy($this->keyOf($def)[0])->get() as $record) {
                $col = 1;
                foreach ($fields as $name => $field) {
                    $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($col++).$row, $this->exportValue($area, $field, $record->getAttribute($name)), DataType::TYPE_STRING);
                }
                $row++;
            }
            $counts[$def['title']] = $row - 2;
            $this->dropdowns($area, $lists, $sheet, $fields, $row - 1);
        }
        $lists->hide();
        TextColumns::applyBook($book);   // DEC-185: identifier columns stay text (no exponent, typed values too)
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return $counts;
    }

    /**
     * Import the area's workbook through the entity services.
     *
     * @return array{sheets: array<string, array{rows: int, created: int, updated: int, unchanged: int, rejected: int}>, issues: list<array{sheet: string, row: int, reason: string}>}
     */
    public function import(string $area, string $path, User $user): array
    {
        $book = IOFactory::load($path);
        $result = ['sheets' => [], 'issues' => []];
        foreach ($this->sheets($area) as $def) {
            $sheet = $book->getSheetByName($def['title']);
            if (! $sheet) {
                continue;
            }
            $stats = ['rows' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'rejected' => 0];
            $fields = $this->fields($def);
            $byLabel = [];
            foreach ($fields as $name => $field) {
                $byLabel[mb_strtolower(trim($field->label))] = $name;
            }
            $rows = $sheet->toArray(null, true, false, false);
            $columns = array_map(fn (Field $field): string => (string) $field->label, $fields);
            $map = [];
            // DEC-215: a title the owner registered as an alias is read as the column's own title
            foreach (SheetAliases::apply(self::registryCode($def['title']), (array) array_shift($rows), $columns) as $i => $label) {
                if (isset($byLabel[mb_strtolower(trim((string) $label))])) {
                    $map[$i] = $byLabel[mb_strtolower(trim((string) $label))];
                }
            }
            /** @var EntityService<Model> $service */
            $service = app($def['service']);
            $key = $this->keyOf($def);
            foreach ($rows as $n => $cells) {
                $input = [];
                foreach ($map as $i => $name) {
                    $value = $this->importValue($fields[$name], $cells[$i] ?? null);
                    if ($value !== null) {
                        $input[$name] = $value;   // a blank cell keeps the stored value
                    }
                }
                if ($input === []) {
                    continue;
                }
                $stats['rows']++;
                $rowNo = $n + 2;
                try {
                    // the record as exported first (legacy codes such as "NON XUV" do not survive normalisation), then normalised
                    $raw = array_intersect_key($input, array_flip($key));
                    $existing = count($raw) === count($key)
                        ? ($def['model']::query()->where($raw)->first()
                            ?? $def['model']::query()->where(array_intersect_key($service->normalise($input), array_flip($key)))->first()
                            ?? $this->findIgnoringCarriageReturns($def['model'], $raw))
                        : null;
                    if ($existing && $this->same($service, $existing, $input)) {
                        $stats['unchanged']++;   // nothing to write, so no right needed

                        continue;
                    }
                    if (! $user->can($def['can'][$existing ? 2 : 1])) {
                        throw new \RuntimeException('You may not '.($existing ? 'change' : 'add').' '.strtolower($def['title']).'.');
                    }
                    $existing ? $service->update($existing, $input) : $service->create($input);
                    $stats[$existing ? 'updated' : 'created']++;
                } catch (ValidationException $e) {
                    $stats['rejected']++;
                    $this->issue($result, $def['title'], $rowNo, implode(' ', array_map(fn ($m) => implode(' ', (array) $m), $e->errors())));
                } catch (Throwable $e) {
                    $stats['rejected']++;
                    $this->issue($result, $def['title'], $rowNo, $e instanceof \RuntimeException ? $e->getMessage() : ErrorRef::userMessage($e));
                }
            }
            $result['sheets'][$def['title']] = $stats;
        }
        $book->disconnectWorksheets();

        return $result;
    }

    /**
     * A record whose key matches once carriage returns are ignored: a cell keeps a line break as "\n", while a few legacy
     * codes store "\r\n" (e.g. a POLICY_HEAD value); without this the row would be created again.
     *
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $key
     */
    private function findIgnoringCarriageReturns(string $model, array $key): ?Model
    {
        $query = $model::query();
        foreach ($key as $column => $value) {
            $query->whereRaw('REPLACE(`'.$column.'`, CHAR(13), \'\') = ?', [str_replace("\r", '', (string) $value)]);
        }

        return $query->first();
    }

    /** @return list<array{title: string, model: class-string<Model>, service: class-string<EntityService>, name: string, can: array{0: string, 1: string, 2: string}, skip: list<string>}> */
    private function sheets(string $area): array
    {
        return self::AREAS[$area]['sheets'] ?? throw new \InvalidArgumentException("Unknown foundation area '{$area}'.");
    }

    /**
     * The workbook columns of a sheet: the service's fields without JSON, virtual or skipped ones.
     *
     * @param  array{service: class-string<EntityService>, skip: list<string>}  $def
     * @return array<string, Field>
     */
    private function fields(array $def): array
    {
        $out = [];
        foreach (app($def['service'])->fields() as $field) {
            if (! $field->json && ! $field->virtual && ! in_array($field->name, $def['skip'], true)) {
                $out[$field->name] = $field;
            }
        }

        return $out;
    }

    /**
     * Every foundation sheet's columns as the workbook titles them (DEC-215: registered in the header registry so the
     * owner can add other accepted titles).
     *
     * @return array<string, array<string, string>> registry sheet code (`FOUNDATION_{TITLE}`) => field name => title
     */
    public function sheetColumns(): array
    {
        $out = [];
        foreach (self::AREAS as $area) {
            foreach ($area['sheets'] as $def) {
                $out[self::registryCode($def['title'])] = array_map(fn (Field $field): string => (string) $field->label, $this->fields($def));
            }
        }

        return $out;
    }

    /** "Sub-segments" → "FOUNDATION_SUB_SEGMENTS": the header-registry code of a foundation sheet (DEC-215). */
    public static function registryCode(string $title): string
    {
        return 'FOUNDATION_'.trim((string) preg_replace('/[^A-Z0-9]+/', '_', strtoupper($title)), '_');
    }

    /** @param array{model: class-string<Model>} $def @return list<string> the natural key */
    private function keyOf(array $def): array
    {
        return $def['model'] === Keyvalue::class ? ['keyword_code', 'code'] : ['code'];
    }

    /** The parent table a reference field points at (from its `exists` rule), or null. */
    private function parentTable(Field $field): ?string
    {
        foreach ($field->rules as $rule) {
            if ($rule instanceof \Stringable && preg_match('/^exists:([^,]+),/', (string) $rule, $m)) {
                return $m[1];
            }
        }

        return null;
    }

    /** @return list<string>|null the allowed values of a choice field (its `in` rule) */
    private function choices(Field $field): ?array
    {
        foreach ($field->rules as $rule) {
            if ($rule instanceof \Stringable && str_starts_with((string) $rule, 'in:')) {
                return array_map(fn ($v) => trim($v, '"'), str_getcsv(substr((string) $rule, 3)));
            }
        }

        return null;
    }

    /** @return array{title: string, model: class-string<Model>, name: string}|null the area sheet stored in a table */
    private function sheetOfTable(string $area, string $table): ?array
    {
        foreach ($this->sheets($area) as $def) {
            if ((new $def['model'])->getTable() === $table) {
                return $def;
            }
        }

        return null;
    }

    private function exportValue(string $area, Field $field, mixed $value): string
    {
        if ($field->boolean) {
            return $value === null ? '' : ((bool) $value ? 'Yes' : 'No');
        }
        if ($value === null || $value === '') {
            return '';
        }
        if (($table = $this->parentTable($field)) && ($parent = $this->sheetOfTable($area, $table))) {
            $this->parentNames[$table] ??= $parent['model']::query()->pluck($parent['name'], 'code')->map(fn ($n) => (string) $n)->all();

            return WorkbookLists::label((string) $value, $this->parentNames[$table][(string) $value] ?? null);
        }

        return is_scalar($value) ? (string) $value : (string) json_encode($value);
    }

    /** @var array<string, array<string, string>> table => code => name (one export) */
    private array $parentNames = [];

    private function importValue(Field $field, mixed $cell): mixed
    {
        if ($cell === null || trim((string) $cell) === '') {
            return null;
        }
        $cell = trim((string) $cell);
        if ($field->boolean) {
            return in_array(strtolower($cell), ['yes', 'y', '1', 'true', 'active'], true);
        }

        return $this->parentTable($field) ? WorkbookLists::code($cell) : $cell;
    }

    /**
     * Stored values equal the row's (after the service's normalisation)?
     *
     * @param  EntityService<Model>  $service
     * @param  array<string, mixed>  $input
     */
    private function same(EntityService $service, Model $existing, array $input): bool
    {
        // both sides through the same normalisation: a legacy value that only differs in format is not a change
        $stored = [];
        foreach (array_keys($input) as $name) {
            $value = $existing->getAttribute($name);
            if ($value !== null && $value !== '') {
                $stored[$name] = is_bool($value) ? $value : (is_scalar($value) ? (string) $value : $value);
            }
        }
        $storedNormal = $service->normalise($stored);
        foreach ($service->normalise($input) as $name => $value) {
            $stored = $storedNormal[$name] ?? $existing->getAttribute($name);
            if (is_bool($value) || is_bool($stored)) {
                if ((bool) $value !== (bool) $stored) {
                    return false;
                }
            } elseif (str_replace("\r", '', (string) $value) !== str_replace("\r", '', (string) $stored)   // a cell keeps "\n" for "\r\n"
                && ! (is_numeric($value) && is_numeric($stored) && (float) $value === (float) $stored)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Dropdowns: parent references (`CODE : Name`, the parent sheet's records), Yes / No flags and fixed choices;
     * codes and immutable columns locked on the exported rows.
     *
     * @param  array<string, Field>  $fields
     */
    private function dropdowns(string $area, WorkbookLists $lists, Worksheet $sheet, array $fields, int $lastRow): void
    {
        $bottom = $lastRow + 500;
        $locked = [];
        $col = 0;
        foreach ($fields as $name => $field) {
            $letter = Coordinate::stringFromColumnIndex(++$col);
            $range = "{$letter}2:{$letter}{$bottom}";
            if ($field->immutable || $name === 'code') {
                $locked[] = $letter;
            }
            if ($field->boolean) {
                $this->listFormulas['YES_NO'] ??= $lists->add('LST_YES_NO', 'Yes / No', ['Yes' => null, 'No' => null]);
                $lists->validate($sheet, $range, $this->listFormulas['YES_NO'], $field->label);
            } elseif (($table = $this->parentTable($field)) && ($parent = $this->sheetOfTable($area, $table))) {
                $listName = 'LST_'.strtoupper(preg_replace('/\W/', '_', $parent['title']) ?? 'P');
                $this->listFormulas[$listName] ??= $lists->add($listName, $parent['title'],
                    $parent['model']::query()->orderBy('code')->pluck($parent['name'], 'code')->map(fn ($n) => (string) $n)->all());
                $lists->validate($sheet, $range, $this->listFormulas[$listName], $field->label);
            } elseif ($choices = $this->choices($field)) {
                $listName = 'LST_'.strtoupper($name).'_'.count($this->listFormulas);
                $this->listFormulas[$listName] ??= $lists->add($listName, $field->label, array_fill_keys($choices, null));
                $lists->validate($sheet, $range, $this->listFormulas[$listName], $field->label);
            }
        }
        WorkbookLists::lock($sheet, $locked, $lastRow);
    }

    /** @var array<string, string> list => validation formula (one export) */
    private array $listFormulas = [];

    /** @param array{sheets: array<string, mixed>, issues: list<array{sheet: string, row: int, reason: string}>} $result */
    private function issue(array &$result, string $sheet, int $row, string $reason): void
    {
        if (count($result['issues']) < self::MAX_ISSUES) {
            $result['issues'][] = ['sheet' => $sheet, 'row' => $row, 'reason' => $reason];
        }
    }
}
