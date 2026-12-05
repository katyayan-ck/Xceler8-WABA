<?php

// CRM feedback surveys (DEC-148): labels, messages and flash text. The question texts are in config/crm_feedback.php.
return [
    'titles' => [
        'concerns' => 'Pre-sales concerns',
        'take' => 'Take feedback',
        'concern' => 'Concern',
        'concerns_stage' => 'Internal concerns — :stage',
    ],

    'statuses' => [
        'PENDING' => 'Pending',
        'ATTEMPTED' => 'Called, not reached',
        'DONE' => 'Done',
        'ALL' => 'All',
    ],

    'fields' => [
        'survey' => 'Survey',
        'reference' => 'Reference',
        'customer' => 'Customer',
        'mobile' => 'Mobile',
        'call_outcome' => 'Call outcome',
        'rating' => 'Rating',
        'nps_score' => 'Recommendation score (0–10)',
        'nps_category' => 'NPS group',
        'satisfaction' => 'Satisfaction',
        'reasons' => 'Reasons',
        'referral_name' => 'Name of the person',
        'referral_mobile' => 'Mobile No.',
        'referral_email' => 'Email ID',
        'referral_model' => 'Model interested in',
        'remarks' => 'Remarks',
        'concern' => 'Concern',
        'concern_status' => 'Concern status',
        'concern_remarks' => 'Closing remark',
        'concern_outcome' => 'Close as',
        'consultant' => 'Sales consultant',
        'upline' => 'Upline',
        'age' => 'Open for',
        'answers' => 'Questions and answers',
    ],

    'messages' => [
        'call_outcome_required' => 'Choose the outcome of the call.',
        'rating_required' => 'Choose the customer\'s rating.',
        'reasons_required' => 'Choose at least one reason.',
        'other_needs_remarks' => 'You chose "Other": write the reason in Remarks.',
        'nps_required' => 'Enter the recommendation score from 0 to 10.',
        'satisfaction_required' => 'Choose how satisfied the customer is with the vehicle.',
        'referral_name_required' => 'Enter the name of the person referred.',
        'referral_mobile' => 'Enter a 10-digit mobile number for the person referred.',
        'concern_not_open' => 'This concern is not open.',
        'concern_remarks_required' => 'Write what was done before closing the concern.',
        'concern_outcome_required' => 'Choose Closed with Satisfaction or Closed with Dissatisfaction.',
        'remark_required' => 'Write a remark or attach a file.',
    ],

    'flash' => [
        'saved' => 'Feedback for :ref saved.',
        'attempt_saved' => 'Call to :ref logged: :outcome.',
        'concern_closed' => 'Concern of :ref closed.',
        'remark_added' => 'Remark added to the concern of :ref.',
    ],

    // Timeline events of a concern (DEC-163)
    'events' => [
        'concern_opened' => 'Concern opened from the feedback call on :ref',
        'concern_closed' => 'Concern :status',
    ],

    // Concerns → Internal stages (DEC-163): URL slug => title
    'stages' => [
        'enquiry' => 'Enquiry',
        'test-drive' => 'Test Drive',
        'cancelled-booking' => 'Cancelled Bookings',
        'vehicle-delivery' => 'Delivered Vehicles',
    ],
];
