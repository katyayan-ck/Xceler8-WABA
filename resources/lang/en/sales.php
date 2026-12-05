<?php

/**
 * Sales module field labels - single source of truth for validation error
 * messages across Lead, LeadSource, and Campaign (Booking has its own
 * larger resources/lang/en/booking.php; Enquiry/Quotation not yet
 * migrated - see docs/changelog.md for follow-up scope), per
 * the project UI rules (site date format, labels).
 */
return [

    'fields' => [
        'sort_order' => 'Sort Order',
        'lead_no' => 'Lead No.',
        'capture_date' => 'Capture Date',
        // Shared
        'name' => 'Name',
        'code' => 'Code',
        'description' => 'Description',
        'is_active' => 'Active Status',
        'mobile' => 'Mobile Number',
        'email' => 'Email',
        'segment_code' => 'Segment',
        'model_code' => 'Model',
        'branch_code' => 'Branch',
        'location_code' => 'Location',

        // Lead
        'first_name' => 'First Name',
        'last_name' => 'Last Name',
        'occupation' => 'Occupation',
        'source_code' => 'Lead Source',
        'variant_code' => 'Variant',
        'color_code' => 'Color',
        'expected_delivery_date' => 'Expected Delivery Date',
        'priority' => 'Priority',
        'status' => 'Status',
        'notes' => 'Notes',
        'referral_details' => 'Referral Details',

        // Campaign
        'activity_code' => 'Activity',
        'start_date' => 'Start Date',
        'end_date' => 'End Date',

        // Enquiry → Finance (BUG-257, EnquiryFinanceService)
        'fin_mode' => 'Finance Mode',
        'case_status' => 'Case Status',
        'loan_status' => 'Loan Status',
        'financier' => 'Financier',
        'instrument_type' => 'Instrument Type',
        'instrument_ref_no' => 'Reference No.',
        'instrument_proof' => 'Instrument Proof',
        'loan_amount' => 'Loan Amount',
        'margin_money' => 'Margin Money',
        'file_charge' => 'File Charge',
        'remarks' => 'Remarks',
    ],

    // DEC-125 / DEC-128 (ported from lite, DEC-135): WhatsappEnquiryService validation messages
    'enquiry_service' => [
        'no_active_employee' => 'No active employee has the code ":code".',
        'unknown_stage' => '":stage" is not an enquiry stage.',
        'unknown_role' => '":role" is not a role; use FSC, CRE or CRM.',
        'not_whatsapp' => ':ref is not a WhatsApp campaign enquiry; this service changes WhatsApp campaign enquiries only.',
    ],

    // Flash messages shown on admin screens (to-do W6): wording lives here, controllers call __('sales.flash.key').
    // DEC-298: Sales → Concern (Pre Sales, Post Sales, ITC) — titles and the columns of the owner's header lists
    'concerns' => [
        'titles' => ['pre' => 'Pre Sales Concerns', 'post' => 'Post Sales Concerns', 'itc' => 'ITC Concerns'],
        'menu' => 'Concern',
        'imported' => 'From the OEM file (locked)',
        'to_fill' => 'To fill',
        'auto' => 'Filled automatically',
        'search' => 'Reference, customer, mobile or registration',
        'empty' => 'No concerns yet — import the Concern Data workbook (Imports → Sales).',
        'tree_mismatch' => 'This value does not belong under the one chosen above it — pick it again.',
        'choose_above' => 'Pick the level above first',
        'details' => 'Concern details',   // DEC-328: the one card of the edit page
        'enter' => 'Enter :field',        // DEC-330: placeholders of the columns to fill
        'select' => 'Select :field',
        'status_not_here' => 'This status is not offered on this screen.',   // DEC-325
        'lost_dealer_required' => 'Needed when the status is Lost to Another Dealer.',
        // DEC-302: the follow-up log of the concern forms (Sales and Service)
        'followups' => [
            'title' => 'Follow-ups', 'add' => 'Add', 'add_title' => 'Add follow-up', 'serial' => 'S.No.', 'date' => 'Date & Time',
            'done_by' => 'Done by', 'remarks' => 'Remarks', 'next' => 'Next follow-up date and time', 'files' => 'Media',
            'empty' => 'No follow-up yet.', 'save' => 'Save follow-up', 'save_short' => 'Save', 'cancel' => 'Cancel',
        ],
        'fields' => [
            'location_imported' => 'Location', 'cccf_number' => 'CCCF No.', 'cccf_date' => 'CCCF Date', 'cccf_time' => 'CCCF Time',
            'reopen_date' => 'Re Open Date', 'reopen_time' => 'Re Open Time', 'reopen_remarks' => 'Re Open Remarks',
            'model_group' => 'Model Group', 'customer_name' => 'Customer Name', 'customer_mobile' => 'Mobile No.',
            'l1lc_date' => 'L1LC Date', 'l1lc_time' => 'L1LC Time', 'l1lc_tat' => 'L1LC TAT (hours)', 'ccrm_remarks' => 'CCRM Remarks',
            'concern_description' => 'Concrn Desc.', 'concern_type' => 'Concern Type', 'category' => 'Category (1st Level)',
            'sub_category' => 'Sub-Cat (2nd Level)', 'concern_detail' => 'Conc Desc (3rd Level)', 'root_cause' => 'Root Cause',
            'action_taken' => 'Action Taken', 'dealer_status' => 'Dealer Status',
            'lost_dealer_name' => 'Lost to Dealer Name', 'lost_dealer_location' => 'Lost to Dealer Location',   // DEC-325
            'dealer_branch' => 'Branch', 'dealer_location' => 'Location',
            'sc_name' => 'SC name', 'sc_mile_id' => 'SC Mile Id', 'sm_name' => 'SM Name', 'sm_mobile' => 'Mobile No. (SM)',
            'concern_status' => 'Concern Status', 'closed_on' => 'Closed On', 'category_ao' => 'Category (1st Level) - AO',
            'sub_category_ao' => 'Sub-Cat (2nd Level) - AO', 'concern_detail_ao' => 'Conc Desc (3rd Level) - AO',
            'cause_ao' => 'Cause (4th Level) - AO', 'binning_attribute_ao' => 'Binning Attribute - AO',
            'action_recommended_ao' => 'Action Recommended - AO',
            'branch_imported' => 'Branch', 'location_name' => 'Location Name', 'cccf_source' => 'CCCF Source', 'reopened' => 'CCCF Reopen Y/N',
            'mobile' => 'Mobile No.', 'registration_number' => 'Reg. No.', 'chassis_number' => 'Chassis No.',
            'model_variant' => 'Model Variant Desc.', 'voice_of_customer' => 'Concern Details / VOC',
            'followup_at' => 'Follow-Up Date & Time (L1LC)', 'followup_mode' => 'Follow-Up Mode (L1LC)', 'doc_status' => 'Doc Status',
            'ccrm_closing_remarks' => 'CCRM Remarks While Closing CCCF', 'concern_closed_on' => 'Concern Closed On',
            'binning_category_ao' => 'Binning Category - AO', 'binning_attributes_ao' => 'Binning Attributes - AO',
            'secondary_root_cause_ao' => 'Secondary Root Cause - AO', 'sa_sc_name' => 'SA / SC Name',
            'interaction_id' => 'Interaction ID', 'log_date' => 'Log Date', 'interaction_status' => 'Interaction Status',
            'interaction_purpose' => 'Interaction Purpose', 'contact_number' => 'Contact Number', 'remarks' => 'Remarks',
        ],
    ],

    'flash' => [
        // DEC-298: Sales → Concern
        'concern_saved' => 'Concern :ref saved.',
        'concern_followup_saved' => 'Follow-up saved.',   // DEC-302
        // DEC-234: the enquiry workbook upload
        'workbook_not_received' => 'The workbook was not received: :reason (upload_max_filesize :upload, post_max_size :post).',
        'workbook_not_saved' => 'The workbook was received but could not be saved: :reason',
        // DEC-265: the OEM report workbooks
        'oem_workbook_invalid' => 'Choose the workbook as an Excel .xlsx file.',
        'oem_workbook_queued' => 'The :workbook workbook was uploaded and queued (run number :id) — its result shows under History.',
        'test_drive_scheduled' => 'Test Drive Scheduled successfully.',   // DEC-131
        'test_drive_updated' => 'Test Drive Updated successfully.',   // DEC-131
        // DEC-123: Enquiry Filter page
        'enquiry_filter_empty' => 'Choose at least one filter before saving.',
        'enquiry_filter_saved' => 'Filter ":name" saved.',
        'enquiry_filter_deleted' => 'Saved filter deleted.',
        'campaign_deleted' => 'Campaign deleted successfully.',
        'error_saving_quotation' => 'Error saving quotation: :message',
        'error_updating_quotation' => 'Error updating quotation: :message',
        'campaign_created_successfully' => 'Campaign created successfully.',
        'campaign_updated_successfully' => 'Campaign updated successfully.',
        'choose_vehicle_its_colour_prices_come' => 'Choose the vehicle and its colour — prices come from the published price list.',
        'enquiry_created_successfully' => 'Enquiry created successfully.',
        'enquiry_updated_successfully' => 'Enquiry updated successfully.',
        'exchange_details_updated_successfully' => 'Exchange Details Updated successfully.',
        'file_uploaded_queued_processing_import' => 'File uploaded and queued for processing (Import #:import_log_id).',
        'finance_details_updated_successfully' => 'Finance Details Updated successfully.',
        'invalid_or_missing_file_only_excel' => 'Invalid or missing file! Only Excel files (.xlsx, .xls) allowed',
        'lead_created_successfully' => 'Lead created successfully!',
        'lead_source_created_successfully' => 'Lead Source created successfully!',
        'lead_source_updated_successfully' => 'Lead Source updated successfully!',
        'lead_updated_successfully' => 'Lead updated successfully!',
        'quotation_created_successfully' => 'Quotation created successfully.',
        'quotation_enquiry_closed' => 'Enquiry :enquiry is closed — a quotation cannot be raised for it.',
        'quotation_enquiry_has_quotation' => 'Enquiry :enquiry already has quotation #:quotation — edit that quotation instead.',
        'quotation_enquiry_not_found' => 'Choose a valid enquiry — it was not found or is outside your access.',
        'quotation_updated_successfully' => 'Quotation updated successfully.',
        'reference_enquiry_created_successfully' => 'Reference Enquiry created successfully.',
        'test_drive_scheduled_successfully' => 'Test Drive Scheduled successfully.',
        'test_drive_updated_successfully' => 'Test Drive Updated successfully.',
    ],

    // DEC-217 (L-3): shown when a saved quotation / booking is opened and a published price changed since it was priced
    'price_change' => [
        'title' => 'Prices have changed since this quotation was priced.',
        'body' => 'Changed: :areas. The amounts shown here are the ones saved with the quotation.',
        'wef' => 'Priced on the price list of :saved; the current price list applies from :current.',
        'held' => 'The price list of this vehicle is on hold right now.',
    ],

    // DEC-277: the Accessories Pack rule on the quotation and OTF forms
    'quotation' => [
        'accessory_threshold' => '(Accessories worth ₹:amount or more earn this discount)',
    ],

];
