<?php

declare(strict_types=1);

namespace App\Services\Org\UsersWorkbook;

/**
 * The users workbook layout (DEC-089, owner 30-09): the `Users` sheet's exact headers, in order, and the row key each
 * one maps to. The bulk screen (W11) uses the same keys (`HEADERS`), so both reach `UserRowService` with one shape.
 * DEC-187 (owner 19-10): the workbook (`workbookHeaders()`) adds the extra employee info and moves the add-on / vehicle
 * scope columns to the end as reference only — the import ignores them; they change on the user screen or bulk edit.
 */
final class UsersWorkbookColumns
{
    public const SHEET = 'Users';

    public const LISTS_SHEET = 'Lists';

    /** A multi-value cell: every active code the column allows. */
    public const ALL = 'ALL';

    /** A multi-value cell: none of this type (clears it). Not allowed for primaries or vertical. */
    public const NONE = 'NONE';

    /** @var array<string, string> row key => header (exact text, in sheet order) */
    public const HEADERS = [
        'emp_code' => 'Emp Code*',
        'name' => 'Employee Name*',
        'personal_email' => 'Personal Mail Id',
        'official_email' => 'Official Mail ID',
        'personal_mobile' => 'Personal Contact Number*',
        'official_mobile' => 'Official Contact Number',
        'mile_id' => 'OEM Mile ID',
        'aadhaar' => 'Aadhaar No',
        'primary_branch' => 'Primary Branch*',
        'addon_branch' => 'Addon Branch',
        'primary_location' => 'Primary Location*',
        'addon_location' => 'AddOn Location',
        'primary_department' => 'Primary Department*',
        'addon_department' => 'Addon Department',
        'primary_division' => 'Primary Division',
        'addon_division' => 'Add On Divisions',
        'designation' => 'Designation*',
        'vertical' => 'Vertical',
        'segment' => 'Segment',
        'sub_segment' => 'Sub Segment',
        'models' => 'Models',
        'reporting_manager' => 'Reporting Manager',
    ];

    /** @var list<string> DEC-187: exported at the end of the row for reference, never imported */
    public const REFERENCE_ONLY = ['addon_branch', 'addon_location', 'addon_department', 'addon_division', 'segment', 'sub_segment'];

    /** Appended to a reference-only column's header. */
    public const REFERENCE_SUFFIX = ' (reference only)';

    /** @var array<string, string> DEC-187: extra employee info in the workbook (row key => header) */
    public const EXTRA = ['doj' => 'Date of Joining', 'dob' => 'Date of Birth', 'blood_group' => 'Blood Group', 'biometric_id' => 'Biometric ID',
        // DEC-289 (owner 22-11): captured as given on the employee (key = the employee column)
        'mile_training_status' => 'Mile training status', 'mile_training_expiry' => 'Mile training expiry date',
        'actual_skill_status' => 'Actual skill status', 'expense_rule_approval' => 'Expense Rule Approval',
        'expense_authenticator' => 'Expense Authenticator', 'cug_sim_number' => 'CUG Sim Number',
        'hrms_employee_type' => 'Employee Type', 'hrms_employee_status' => 'Employee Status',
        'sub_department' => 'Sub Department', 'office_location' => 'Office Location'];

    /** @var list<string> DEC-289: the captured columns (EmployeeService fields of the same name, no rules yet) */
    public const CAPTURED = ['mile_training_status', 'mile_training_expiry', 'actual_skill_status', 'expense_rule_approval', 'expense_authenticator',
        'cug_sim_number', 'hrms_employee_type', 'hrms_employee_status', 'sub_department', 'office_location'];

    /** @var list<string> DEC-289: the user sheet's names besides `Users` (the owner's workbook calls it "User Data") */
    public const SHEET_NAMES = ['Users', 'User Data'];

    /** @var list<string> DEC-289: the HRMS sheets merged by Employee Code (the first one present is read) */
    public const HRMS_SHEETS = ['HRMS with Approver', 'HRMS Emp Data'];

    /** @var array<string, string> DEC-289: HRMS header => row key (Employee Code is the match) */
    public const HRMS_HEADERS = ['Employee Code' => 'emp_code', 'Official Mail ID' => 'official_email', 'CUG Sim Number' => 'cug_sim_number',
        'Employee Type' => 'hrms_employee_type', 'Employee Status' => 'hrms_employee_status', 'Sub Department' => 'sub_department',
        'Office Location' => 'office_location', 'Expense Rule Approval' => 'expense_rule_approval', 'Expense Authenticator' => 'expense_authenticator'];

    /** @var array<string, string> DEC-193: short headers of older templates ("DOB (not imported)") => row key */
    public const ALIASES = ['DOB' => 'dob', 'DOJ' => 'doj'];

    /** @var list<string> keys written as Excel dates (dd-mm-yyyy) */
    public const DATES = ['doj', 'dob', 'mile_training_expiry'];

    /** @var list<string> keys holding comma-separated codes (or ALL / NONE) */
    public const MULTI = ['addon_branch', 'addon_location', 'addon_department', 'addon_division', 'vertical', 'segment', 'sub_segment', 'models'];

    /**
     * The workbook's columns in sheet order (DEC-187): the editable columns, the extra employee info, then the
     * reference-only block (headers suffixed `(reference only)`).
     *
     * @return array<string, string> row key => header
     */
    public static function workbookHeaders(): array
    {
        $reference = [];
        foreach (self::REFERENCE_ONLY as $key) {
            $reference[$key] = self::HEADERS[$key].self::REFERENCE_SUFFIX;
        }

        return array_diff_key(self::HEADERS, $reference) + self::EXTRA + $reference;
    }

    /** True for a column the import ignores (DEC-187). */
    public static function isReferenceOnly(string $key): bool
    {
        return in_array($key, self::REFERENCE_ONLY, true);
    }

    /**
     * Header text → row key, matched loosely (case, spaces and `*` ignored) so a re-typed header still maps; files from
     * before DEC-187 (headers without the reference suffix) map too, and so do older templates' extra columns marked
     * "(not imported)" — "DOB (not imported)", "Blood Group (not imported)" (DEC-193).
     *
     * @param  list<mixed>  $headers
     * @return array<int, string> column index => row key
     */
    public static function map(array $headers): array
    {
        $byNorm = [];
        foreach (self::HEADERS as $key => $header) {
            $byNorm[self::norm($header)] = $key;
        }
        foreach (self::ALIASES as $header => $key) {
            $byNorm[self::norm($header)] = $key;
        }
        foreach (self::workbookHeaders() as $key => $header) {
            $byNorm[self::norm($header)] = $key;
        }

        $map = [];
        foreach ($headers as $i => $header) {
            $text = (string) preg_replace('/\(\s*not imported\s*\)?\s*$/i', '', (string) $header);
            $key = $byNorm[self::norm($text)] ?? null;
            if ($key !== null) {
                $map[(int) $i] = $key;
            }
        }

        return $map;
    }

    private static function norm(string $header): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', strtolower($header));
    }
}
