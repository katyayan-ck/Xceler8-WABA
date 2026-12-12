<?php

/**
 * Service module (SRV) labels and messages (DEC-300). Field labels are read through __() so Utilities → Form labels can
 * rename them (DEC-212).
 */
return [
    // DEC-300: Service → Concern — the columns of the Sarathi "Concern Screen" sheet (row 2)
    'concerns' => [
        'title' => 'Service Concerns',
        'menu' => 'Concern',
        'fields' => [
            'opened_at' => 'Concern Date & Time', 'case_type' => 'Case Type', 'dms_case_no' => 'DMS Case No.',
            'dealer_location' => 'Dealer Location', 'dealer_location_code' => 'Dealer Location Code', 'concern_source' => 'Concern Source',
            'rules' => 'Rules', 'customer_name' => 'Customer Name', 'mobile' => 'Mobile No.', 'registration_number' => 'Registration No.',
            'segment' => 'Segment', 'model' => 'Model', 'ro_number' => 'RO Number', 'service_category' => 'Service Category',
            'service_type' => 'Service Type', 'bill_no' => 'Bill No.', 'bill_date' => 'Bill Date', 'service_advisor' => 'Service Advisor',
            'cxm' => 'CXM', 'sm' => 'SM', 'dgm' => 'DGM', 'gm' => 'GM', 'cre' => 'CRE', 'cxh' => 'CXH',
            'assigned_at' => 'Assigned Date', 'l1lc_at' => 'L1LC Date', 'closed_at' => 'Date/Time Closed',
            'assignment_tat' => 'Assignment TAT', 'l1lc_tat' => 'L1LC TAT', 'closure_tat' => 'Closure TAT',
            'concern_description_sarathi' => 'Concern Description (Sarathi)', 'category_by_cxh' => 'Category by CXH',
            'sub_category_by_cxh' => 'Sub-category by CXH', 'concern_description_by_cxh' => 'Concern Description by CXH',
            'cause' => 'Cause', 'action_taken' => 'Action Taken', 'learnings' => 'Learnings', 'dealer_status' => 'Concern Status (Dealer)',
            'sarathi_status' => 'Concern Status (Sarathi)', 'satisfaction_status' => 'Satisfaction Status',
            'opening_no_response' => 'After RO Opening-No Response', 'closing_no_response' => 'After RO Closing-No Response',
            'psf_remarks' => 'PSF Remarks', 'ndc_remarks' => 'NDC Remarks', 'additional_remarks' => 'Additional Remarks',
            'repair_order_owner' => 'Repair Order Owner',   // DEC-323
            'lost_dealer_name' => 'Lost to Dealer Name', 'lost_dealer_location' => 'Lost to Dealer Location',   // DEC-325
        ],
    ],

    'flash' => [
        'concern_saved' => 'Concern :ref saved.',
        'concern_followup_saved' => 'Follow-up saved.',   // DEC-302
    ],
    // DEC-350: Service → RO Wise Detail — the labels of the owner's "RO Wise Detail Screen" sheet (row 2, else row 4)
    'ro_detail' => [
        'title' => 'RO Wise Detail',
        'from' => 'RO Date from',
        'to' => 'to',
        'fields' => [
            'dealer_location' => 'Dealer Location', 'dealer_code' => 'Dealer Code', 'ro_number' => 'Repair Order Number',
            'ro_date' => 'RO Open Date', 'ro_closed_date' => 'RO Closed Date', 'bill_date' => 'Bill Date', 'status' => 'RO Status',
            'vehicle_hold_reason' => 'Vehicle Hold Reason', 'carryover_reason' => 'Carryover Reason',
            'carryover_remarks' => 'Carryover Remarks', 'revisit' => 'Revisit', 'repeat_ro_indicator' => 'Repeat RO Indicator',
            'repeat_reason' => 'Repeat Reason', 'service_category' => 'Service Category', 'service_type' => 'Service Type',
            'model' => 'Model', 'registration_number' => 'Registration Number', 'chassis_number' => 'Chassis Number',
            'odometer' => 'Odometer Reading', 'ro_source' => 'RO Source', 'bill_no' => 'Bill No.', 'bill_status' => 'Bill Status',
            'bill_type' => 'Bill Type', 'customer_type' => 'Customer Type', 'customer_owner' => 'Customer Name (Registered Owner)',
            'customer_invoice' => 'Customer Name (Invoice)', 'service_advisor' => 'RO Service Advisor',
            'mfg_parts' => 'Mfg Parts', 'local_parts' => 'Local Parts', 'oil_consumables' => 'Oil & Consumables',
            'maxi_care' => 'Maxi Care', 'mfg_accessories' => 'Mfg Accessories', 'local_accessories' => 'Local Accessories',
            'maximile' => 'Maximile', 'warranty_part' => 'Warranty Part', 'goodwill_part' => 'Goodwill Part',
            'labour_cp' => 'LABOUR CP', 'labour_fs' => 'LABOUR FS', 'labour_wty' => 'LABOUR WTY', 'labour_gw' => 'LABOUR GW',
            'labour_ins' => 'LABOUR INS', 'labour_pre_s' => 'LABOUR PRE-S', 'labour_amc' => 'LABOUR AMC', 'labour_foc' => 'LABOUR FOC',
            'discount' => 'Discount Amt', 'bill_amount' => 'Bill Amount', 'bill_created_by' => 'Bill Created By',
            'bill_cancelled_by' => 'Bill Cancelled By', 'cancelled_date' => 'Cancelled Date',
            'credit_note_number' => 'Credit Note Number', 'credit_note_date' => 'Credit Note Date',
            'wao_happy' => 'After RO Opening-Happy', 'wao_unhappy' => 'After RO Opening-Unhappy',
            'wao_no_response' => 'After RO Opening-No Response', 'wao_assistance' => 'Assistance to Unhappy Customer-Yes',
            'wac_satisfied' => 'After RO Closing-Satisfied', 'wac_dissatisfied' => 'After RO Closing-Dissatisfied',
            'wac_no_response' => 'After RO Closing-No Response', 'wac_assistance' => 'Assistance to Dissatisfied Customers-Yes',
            'dealer_cccf_no' => 'DEALER CCCF NO', 'dealer_cccf_date' => 'DEALER CCCF DATE',
            'intello_cccf_no' => 'INTELLO CCCF NO', 'intello_cccf_date' => 'INTELLO CCCF DATE',
            'escalated_cccf_no' => 'ESCALATED CCCF NO', 'escalated_cccf_date' => 'ESCALATED CCCF DATE',
            'warranty_start_date' => 'Warranty Start Date', 'wap_indicator' => 'WAP Indicator',
            'total_return_quantity' => 'Total Return Quantity', 'rsa_expiry_date' => 'RSA Expiry date',
            'shield_expiry_date' => 'Shield Expiry date', 'compensation_amount' => 'COMPENSATION AMOUNT',
            'compensation_remarks' => 'COMPENSATION REMARKS',
            // DEC-365: Service Claim Data
            'warranty_claim_amount' => 'Warranty Claim Amount', 'warranty_credited' => 'Warranty Credited',
            'fsc_claim_amount' => 'FSC Claim Amount', 'fsc_claim_status' => 'FSC Claim Status', 'fsc_credited' => 'FSC Credited',
            'claim_status' => 'Claim Status', 'unclaimed_amount' => 'Unclaimed Amount',
        ],
    ],
    // DEC-352: Service → Labour Wise / Bill Wise Detail — the labels of the owner's screen sheets (row 3)
    'labour_detail' => [
        'title' => 'Labour Wise Detail',
        'from' => 'Bill Date from',
        'fields' => [
            'ro_number' => 'Repair Order Number', 'ro_date' => 'RO Date', 'ro_status' => 'RO Status', 'bill_date' => 'Bill Date',
            'chassis_number' => 'Chassis Number', 'registration_number' => 'Registration Number',
            'model_group' => 'Model Group Description', 'service_type' => 'Service Type', 'service_category' => 'ServiceCategory',
            'service_advisor' => 'RO Service Advisor', 'fqc_name' => 'FQC Name', 'verbatim_name' => 'Verbatim Name',
            'labour_group' => 'Labour Group', 'labour_code' => 'Labour Code', 'labour_group_description' => 'Labour Group Description',
            'labour_description' => 'Labour Description', 'billable_type' => 'Billable Type', 'standard_hours' => 'Standard Hours',
            'first_technician' => 'First Technician', 'last_technician' => 'Last Techician',
            'amount_without_tax' => 'Amount without Tax', 'discount_amount' => 'Discount Amt', 'total_amount' => 'Total Amount',
        ],
    ],
    'bill_detail' => [
        'title' => 'Bill Wise Detail',
        'from' => 'Bill Date from',
        'fields' => [
            'ro_number' => 'Repair Order Number', 'bill_no' => 'Bill No', 'bill_date' => 'Bill Date', 'bill_type' => 'Bill Type',
            'dealer_location_code' => 'Dealer Location Code', 'dealer_location' => 'Dealer Location', 'status' => 'Status',
            'invoice_type' => 'Invoice Type', 'credit_note_number' => 'Credit Note number', 'credit_note_date' => 'Credit Note Date',
            'registration_number' => 'Registration Number', 'chassis_number' => 'Chassis Number',
            'service_category' => 'Service Category', 'service_type' => 'Service Type', 'odometer' => 'Odometer Reading',
            'service_advisor' => 'RO Service Advisor', 'customer_name' => 'Customer Name', 'product_name' => 'Product Name',
            'mfg_parts_total' => 'Mfg Parts Total', 'local_parts_total' => 'Local Parts Total Amount',
            'oil_consumables_total' => 'Oil and Consumable Total Amount', 'maxi_care_total' => 'Maxicare Total Amount',
            'mfg_accessories_total' => 'Mfg Accessories Total Amount', 'local_accessories_total' => 'Local Accessories Total Amount',
            'maximile_total' => 'Maximile Total Amount', 'labour_total' => 'Labour Total Amount',
            'total_tax_amount' => 'Total Tax Amount', 'total_amount' => 'Total Amount (Without Tax)',
            'round_off_amount' => 'Round Off Amount', 'bill_amount' => 'Bill Amount',
        ],
    ],
    // DEC-365: the claim lists (column titles = the Sarathi sheet titles of the catalogue) and Claimed vs Unclaimed
    'claims' => [
        'claimed_unclaimed' => ['title' => 'Claimed Unclaimed Lines', 'from' => 'RO Date from'],
        'warranty' => ['title' => 'Warranty Claim Detail', 'from' => 'Claim Date from'],
        'fsc' => ['title' => 'FSC Claim Status', 'from' => 'Claim Date from'],
        'status' => ['title' => 'Claim Status', 'from' => 'Claim Date from'],
        'derived' => [
            'claim_type' => 'Claim Type (worked out)', 'claimable' => 'Claimable (Index)',
            'worked_amount' => 'Worked-out Amount', 'claim_state' => 'Claim State',
        ],
        'state' => [
            'claimed' => 'Claimed', 'unclaimed' => 'Unclaimed', 'not_claimable' => 'Not claimable', 'not_checked' => 'Not checked (no Billable Type)',
        ],
        'summary' => [
            'title' => 'Claimed vs Unclaimed',
            'fields' => [
                'ro_number' => 'Repair Order Number', 'ro_date' => 'RO Date', 'dealer_location' => 'Dealer Location',
                'service_category' => 'Service Category', 'service_type' => 'Service Type', 'chassis_number' => 'Chassis Number',
                'registration_number' => 'Registration Number', 'lines' => 'Lines', 'claimable_lines' => 'Claimable Lines',
                'claimable_amount' => 'Claimable Amount', 'claimed_lines' => 'Claimed Lines', 'claimed_amount' => 'Claimed Amount',
                'unclaimed_lines' => 'Unclaimed Lines', 'unclaimed_amount' => 'Unclaimed Amount', 'credited_amount' => 'Credited Amount',
            ],
        ],
    ],
    // a "By Formula" column without its look-up rule yet (BUG-345)
    'pending_lookup' => 'Look-up rule pending (BUG-345) — blank for now',
];
