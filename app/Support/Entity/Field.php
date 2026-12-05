<?php

declare(strict_types=1);

namespace App\Support\Entity;

use App\Rules\CodeFormat as CodeFormatRule;
use App\Services\IdentifierService;
use App\Services\Utils\SynonymService;
use App\Support\Formats\CodeFormat;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * One field of an entity: the single definition of its format, transformation, validation,
 * label and immutability (DEC-050). Entity services list their fields; forms, imports and APIs
 * never re-declare any of this.
 *
 *   Field::code('code', 30)->label('Model Code')->required()->unique()->immutable()
 */
final class Field
{
    /** @var list<string|Closure> transformation pipeline (HasColumnTransformations names or callables) */
    public array $transforms = [];

    /** @var list<string|ValidationRule|Exists|In> */
    public array $rules = [];

    public string $label;

    public string $format = '';

    public bool $required = false;

    public bool $immutable = false;

    public bool $boolean = false;

    /** Validated but not a column (uploads, remove flags): excluded from persisted data. */
    public bool $virtual = false;

    public bool $raw = false;

    public bool $json = false;

    /** A blank value is stored as '' (not null) — legacy tables whose code and queries compare with '' (DEC-177). */
    public bool $keepBlank = false;

    /** @var list<mixed> rules applied to each item of an array input ("name.*") */
    public array $eachRules = [];

    public mixed $default = null;

    /** @var array{table: ?string, column: ?string, scope: list<string>, trashed: bool, value?: ?Closure}|null */
    public ?array $unique = null;

    private function __construct(public readonly string $name)
    {
        $this->label = ucwords(str_replace('_', ' ', $name));
    }

    /** A plain field definition named $name (add format, transforms, rules…). */
    public static function make(string $name): self
    {
        return new self($name);
    }

    /** Business code: upper-case, spaces → hyphen (THAR-ROXX), A-Z 0-9 - _ only (DEC-049). */
    public static function code(string $name, int $max): self
    {
        return self::make($name)
            ->format("Code: A-Z 0-9 - _, spaces become hyphens, max {$max}")
            ->transform('trim', 'uppercase_alphanumeric_dash_underscore')
            ->rules('string', "max:{$max}", 'regex:/^[A-Z0-9][A-Z0-9_\-]*$/');
    }

    /** Human name: tags stripped, spaces collapsed, Title Case keeping business acronyms. */
    public static function name(string $name, int $max = 255): self
    {
        return self::make($name)
            ->format("Name: Title Case, max {$max}")
            ->transform('strip_tags', 'trim_spaces', 'title_case')
            ->rules('string', "max:{$max}");
    }

    /**
     * Human name kept in the case it was typed (DEC-252): tags stripped, spaces collapsed, no Title Case — for names an
     * owner writes on purpose (vehicle custom / OEM / display names).
     */
    public static function nameAsTyped(string $name, int $max = 255): self
    {
        return self::make($name)
            ->format("Name: kept as typed, max {$max}")
            ->transform('strip_tags', 'trim_spaces')
            ->rules('string', "max:{$max}");
    }

    /** Free text kept as typed (trimmed). */
    public static function text(string $name, int $max = 255): self
    {
        return self::make($name)->format("Text, max {$max}")->transform('trim')->rules('string', "max:{$max}");
    }

    /** Yes/No flag: accepts 1/0, true/false, yes/no, on/off. */
    public static function flag(string $name, bool $default = true): self
    {
        $field = self::make($name)->format('Yes/No')->rules('boolean')->default($default);
        $field->boolean = true;

        return $field;
    }

    /** A whole-number field (≥ $min). */
    public static function integer(string $name, int $min = 0): self
    {
        return self::make($name)->format("Whole number ≥ {$min}")->rules('integer', "min:{$min}");
    }

    /** Reference to another entity by its code (exists, not soft-deleted). */
    public static function reference(string $name, string $table, int $max, string $column = 'code'): self
    {
        return self::code($name, $max)->rules(Rule::exists($table, $column)->whereNull('deleted_at'));
    }

    /** Phone: +91 / leading 0 removed (IdentifierService::cleanMobile), 10 digits. */
    public static function phone(string $name = 'phone'): self
    {
        return self::make($name)
            ->format('10-digit phone; +91 or leading 0 is removed')
            ->transform(fn (string $v) => app(IdentifierService::class)->cleanMobile($v) ?? $v)
            ->rules('digits:10');
    }

    /** An e-mail field (trimmed, lower-cased, max 255). */
    public static function email(string $name = 'email'): self
    {
        return self::make($name)->format('E-mail, lower-case')->transform('trim', 'lowercase')->rules('email', 'max:255');
    }

    /** A 6-digit PIN code field. */
    public static function pincode(string $name = 'pincode'): self
    {
        return self::make($name)->format('6-digit PIN code')->transform('trim')->rules('digits:6');
    }

    /** A latitude / longitude field in decimal degrees within ±$limit. */
    public static function coordinate(string $name, int $limit): self
    {
        return self::make($name)->format("Decimal degrees, ±{$limit}")->rules('numeric', "between:-{$limit},{$limit}");
    }

    /**
     * One of a fixed list (DB enum): matched case-insensitively and stored in its canonical spelling.
     *
     * @param  list<string>  $allowed
     */
    public static function choice(string $name, array $allowed): self
    {
        return self::make($name)
            ->format('One of: '.implode(', ', $allowed))
            ->transform(function (string $value) use ($allowed): string {
                foreach ($allowed as $option) {
                    if (strcasecmp($option, $value) === 0) {
                        return $option;
                    }
                }

                return $value;
            })
            ->rules(Rule::in($allowed));
    }

    /** Calendar date stored as Y-m-d; accepts any parseable date or an Excel serial number. */
    public static function date(string $name): self
    {
        return self::make($name)
            ->format('Date (stored YYYY-MM-DD)')
            ->transform(function (string $value): string {
                try {
                    if (is_numeric($value) && (float) $value > 1000 && (float) $value < 100000) {
                        return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->format('Y-m-d');
                    }

                    return Carbon::parse($value)->format('Y-m-d');
                } catch (Throwable) {
                    return $value;
                }
            })
            ->rules('date');
    }

    /** Single image upload (not a column; the service stores it via media library). */
    public static function image(string $name): self
    {
        return self::make($name)->format('Image jpg/png/webp, max 2 MB')->rules('image', 'mimes:jpg,jpeg,png,webp', 'max:2048')->virtual();
    }

    /** Multiple document uploads (not a column). */
    public static function documents(string $name = 'documents'): self
    {
        return self::make($name)->format('Files, max 10 MB each')->rules('array')->each('file', 'max:10240')->virtual();
    }

    /**
     * Number from a form or a sheet cell: currency signs, thousands separators and units are
     * dropped ("₹1,234.50" → 1234.50). Unparseable text is kept, so `numeric` reports it.
     */
    public static function number(string $name, float $min = 0): self
    {
        return self::make($name)
            ->format('Number'.($min > -INF ? ' ≥ '.$min : '').'; ₹ , and units ignored')
            ->transform(fn (string $v) => self::isBlankMarker($v) ? '' : (self::parseNumber($v) ?? $v))
            ->rules('numeric', 'min:'.$min);
    }

    /** Percentage: "95% of Invoice" → 95, "12.5" → 12.5. */
    public static function percent(string $name): self
    {
        return self::make($name)
            ->format('Percent (e.g. 95 or "95% of Invoice")')
            ->transform(fn (string $v) => self::isBlankMarker($v) ? '' : (is_numeric($v) ? $v : (preg_match('/([\d.]+)\s*%/', $v, $m) ? $m[1] : (self::parseNumber($v) ?? $v))))
            ->rules('numeric', 'min:0');
    }

    /** Pricing-rule scope text (trimmed; synonyms first when a synonym type is given). */
    public static function scope(string $name, int $max, ?string $synonymType = null, bool $anyIsBlank = false): self
    {
        $field = self::make($name)->format('Scope value; ANY / blank = all')->transform('trim_spaces');
        if ($synonymType !== null) {
            $field->transform(fn (string $v) => (string) app(SynonymService::class)->resolve($synonymType, $v));
        }
        // Tables whose "all" is stored as blank (or the field default, e.g. model_code 'ANY').
        if ($anyIsBlank) {
            $field->transform(fn (string $v) => in_array(strtoupper(trim($v)), ['ANY', 'ALL'], true) ? '' : $v);
        }

        return $field->rules('string', "max:{$max}");
    }

    /** Sheet cells that mean "no value" in a number column. */
    public const BLANK_MARKERS = ['-', '--', '—', 'NA', 'N/A', 'NIL', 'NONE'];

    /** True for a sheet "no value" marker ("-", "NA", "Nil"…). */
    public static function isBlankMarker(string $value): bool
    {
        return in_array(strtoupper(trim($value)), self::BLANK_MARKERS, true);
    }

    /** The number inside a text, or null ("₹1,234.50" → "1234.50"). */
    public static function parseNumber(string $value): ?string
    {
        if (is_numeric($value)) {
            return $value;
        }
        $digits = (string) preg_replace('/[^\d.\-]/', '', $value);

        return is_numeric($digits) ? $digits : null;
    }

    /** JSON object/array: an array as is, or JSON text (a form textarea) decoded to one. */
    public static function json(string $name): self
    {
        $field = self::make($name)->format('JSON object or list')->rules('array');
        $field->json = true;

        return $field;
    }

    /** Keep a blank value as '' instead of null (legacy booking tables). */
    public function keepBlank(): self
    {
        $this->keepBlank = true;

        return $this;
    }

    /** Stored exactly as given — no trimming or transforms (passwords). */
    public function raw(): self
    {
        $this->raw = true;

        return $this;
    }

    /** Mark the field as not a table column (validated, then handled by the service's hooks). */
    public function virtual(): self
    {
        $this->virtual = true;

        return $this;
    }

    /** Rules for every item of an array field. */
    public function each(mixed ...$rules): self
    {
        $this->eachRules = array_values(array_merge($this->eachRules, $rules));

        return $this;
    }

    /** The field's label in messages and templates. */
    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /** The human description of the expected format (shown in templates and errors). */
    public function format(string $format): self
    {
        $this->format = $format;

        return $this;
    }

    /** Add transform steps (trim, uppercase, closures…) applied before validation. */
    public function transform(string|Closure ...$steps): self
    {
        $this->transforms = array_values(array_merge($this->transforms, $steps));

        return $this;
    }

    /**
     * Resolve the value through the synonym service first (DEC-197): a known spelling of this entity type ("SJN" → SUJ,
     * "3 XO" → XUV-3XO) becomes its code before the field's other transforms and its validation, on every entry point.
     */
    public function synonyms(string $entityType): self
    {
        array_unshift($this->transforms, fn (string $v) => (string) (app(SynonymService::class)->resolve($entityType, $v) ?? $v));

        return $this;
    }

    /**
     * The code family of the code-format registry (DEC-217 B-14, `App\Support\Formats\CodeFormat`): the value must fit
     * the family's pattern, and the format text says so. Use on `Field::code()` fields of masters.
     */
    public function family(string $family): self
    {
        $this->format = 'Code: '.CodeFormat::describe($family);

        return $this->rules(new CodeFormatRule($family));
    }

    /** Add validation rules. */
    public function rules(mixed ...$rules): self
    {
        $this->rules = array_values(array_merge($this->rules, $rules));

        return $this;
    }

    /** Make the field required on create. */
    public function required(): self
    {
        $this->required = true;

        return $this;
    }

    /** Set on create only; ignored on update (codes are keys other records reference). */
    public function immutable(): self
    {
        $this->immutable = true;

        return $this;
    }

    /** The value used when the field is missing on create. */
    public function default(mixed $value): self
    {
        $this->default = $value;

        return $this;
    }

    /**
     * Unique in the entity table (live rows), optionally within the values of other fields
     * (e.g. variant `code` unique per `color_code`).
     *
     * $includeTrashed: the table's unique index also covers soft-deleted rows, so they count too.
     * $value: maps the value before the comparison — for an encrypted column the blind index is compared instead
     * (`column: 'aadhaar_hash', value: fn ($v) => BlindIndex::of('aadhaar', $v)`, DEC-216 / D-10).
     *
     * @param  list<string>  $scope
     */
    public function unique(array $scope = [], ?string $table = null, ?string $column = null, bool $includeTrashed = false, ?Closure $value = null): self
    {
        $this->unique = ['table' => $table, 'column' => $column, 'scope' => $scope, 'trashed' => $includeTrashed, 'value' => $value];

        return $this;
    }
}
