<?php

namespace App\Http\Requests;

use App\Models\Admin\Division;
use App\Models\Admin\Location;
use App\Services\HR\EmployeeJourneyService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Backs the Person → User (→ Employee) onboarding screen. A user always
 * links to an existing Person (never creates one) — org/vehicle fields are
 * only required when the selected user type is Employee ('emp').
 */
class UserRequest extends FormRequest
{
    /** Any signed-in admin may submit the user form (the actions check the permission). */
    public function authorize()
    {
        return backpack_auth()->check();
    }

    /**
     * Only the onboarding workflow's own inputs and the screen's required placement. Every entity
     * field's format and existence rule (username, password, org/vehicle codes, joining date, add-on
     * scope codes) is enforced by EmployeeService / UserService / UserScopeService (DEC-050/054).
     */
    public function rules()
    {
        $isCreate = $this->isMethod('post');
        $isEmployee = strtolower((string) $this->input('user_type_code')) === 'emp';

        $rules = [
            'username' => ['required'],
            'password' => [$isCreate ? 'required' : 'nullable'],
            'user_type_code' => ['required', Rule::exists('xlr8_iam_user_type', 'code')],
            'added_permissions' => ['nullable', 'array'],
            'added_permissions.*' => ['string'],
            'removed_permissions' => ['nullable', 'array'],
            'removed_permissions.*' => ['string'],
        ];

        if ($isCreate) {
            $rules['person_code'] = ['required'];
        }

        // Screen policy: an employee is onboarded with a full org placement.
        if ($isEmployee) {
            foreach (['designation_code', 'primary_branch_code', 'primary_loc_code', 'primary_dept_code', 'primary_div_code'] as $field) {
                $rules[$field] = ['required'];
            }
            foreach (['addon_branch_codes', 'addon_loc_codes', 'addon_dept_codes', 'addon_div_codes', 'addon_segment_codes', 'addon_sub_segment_codes'] as $field) {
                $rules[$field] = ['nullable', 'array'];
            }
            // DEC-119 (screen policy): verticals are one multi-select; the Mile ID is optional; a new employee's code is required
            $rules['vertical_codes'] = ['required', 'array', 'min:1'];
            $rules['vertical_codes.*'] = ['string'];   // existence: EmployeeService / UserScopeService (DEC-050)
            $rules['mile_id'] = ['nullable', 'string', 'max:30'];
            if ($isCreate) {
                $rules['emp_code'] = ['required', 'string', 'max:20'];   // format + uniqueness: EmployeeService (DEC-050)
            }
        }

        if (! $isCreate) {
            $rules = array_merge($rules, [
                'change_reason' => [
                    'nullable',
                    Rule::in(EmployeeJourneyService::CHANGE_REASONS),
                ],
                'effective_date' => ['nullable', 'date'],
                'remarks' => ['nullable', 'string', 'max:1000'],
            ]);
        }

        return $rules;
    }

    /** primary_loc_code must be a child of primary_branch_code; primary_div_code must be a child of primary_dept_code. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (strtolower((string) $this->input('user_type_code')) !== 'emp') {
                return;
            }

            $branchCode = $this->input('primary_branch_code');
            $locCode = $this->input('primary_loc_code');
            if ($branchCode && $locCode && ! Location::where('code', $locCode)->where('branch_code', $branchCode)->exists()) {
                $validator->errors()->add('primary_loc_code', 'The primary location must belong to the primary branch.');
            }

            $deptCode = $this->input('primary_dept_code');
            $divCode = $this->input('primary_div_code');
            if ($deptCode && $divCode && ! Division::where('code', $divCode)->where('dept_code', $deptCode)->exists()) {
                $validator->errors()->add('primary_div_code', 'The primary division must belong to the primary department.');
            }
        });
    }

    /** Field names for validation messages (from the org lang file). */
    public function attributes()
    {
        return [
            'role_id' => __('org.fields.role_id'),
            'person_code' => __('org.fields.person_code'),
            'user_type_code' => __('org.fields.user_type_code'),
            'designation_code' => __('org.fields.designation_code'),
            'primary_branch_code' => __('org.fields.primary_branch_code'),
            'primary_loc_code' => __('org.fields.primary_loc_code'),
            'primary_dept_code' => __('org.fields.primary_dept_code'),
            'primary_div_code' => __('org.fields.primary_div_code'),
            'primary_segment_code' => __('org.fields.primary_segment_code'),
            'primary_sub_segment_code' => __('org.fields.primary_sub_segment_code'),
            'vertical_code' => __('org.fields.vertical_code'),
            'username' => __('org.fields.username'),
            'password' => __('org.fields.password'),
            'is_active' => __('org.fields.is_active'),
            'date_of_joining' => __('org.fields.date_of_joining'),
            'effective_date' => __('org.fields.effective_date'),
            'change_reason' => __('org.fields.change_reason'),
            'remarks' => __('org.fields.remarks'),
            'added_permissions' => __('org.fields.added_permissions'),
            'removed_permissions' => __('org.fields.removed_permissions'),
            'addon_branch_codes' => __('org.fields.addon_branch_codes'),
            'addon_dept_codes' => __('org.fields.addon_dept_codes'),
            'addon_div_codes' => __('org.fields.addon_div_codes'),
            'addon_loc_codes' => __('org.fields.addon_loc_codes'),
            'addon_segment_codes' => __('org.fields.addon_segment_codes'),
            'addon_sub_segment_codes' => __('org.fields.addon_sub_segment_codes'),
        ];
    }

    /** Custom validation messages of the user form. */
    public function messages()
    {
        return [
            'person_code.required' => 'Please search for and select a person.',
            'designation_code.required' => 'Please select a designation for this employee.',
        ];
    }
}
