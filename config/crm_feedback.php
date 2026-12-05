<?php

/*
|--------------------------------------------------------------------------
| CRM feedback surveys (DEC-148)
|--------------------------------------------------------------------------
| The owner's question sets of 12-10-2026 (docs/inputs/crm-feedback-questions.txt (removed 21-10, DEC-208 — in git history)), word for word in English and
| Hindi, with their branching. The survey page shows them and CrmFeedbackService enforces the same branching on save.
| Every text is [English, Hindi]. Codes never change once answers are stored (they are saved on the feedback row);
| change wording freely, add new codes for new options, and raise `version`.
*/

return [
    'version' => 1,

    /* The outcome of the call; only CONNECTED records the survey answers. */
    'call_outcomes' => [
        'CONNECTED' => 'Connected — survey taken',
        'NOT_REACHABLE' => 'Not reachable',
        'CALL_BACK' => 'Asked to call back later',
        'DECLINED' => 'Declined the survey',
    ],

    'ratings' => [
        'EXCELLENT' => ['Excellent', 'अति उत्तम'],
        'GOOD' => ['Good', 'अच्छा'],
        'FAIR' => ['Fair', 'ठीक ठाक'],
        'POOR' => ['Poor', 'खराब'],
        'UNACCEPTABLE' => ['Unacceptable', 'अस्वीकार्य'],
    ],

    'satisfaction' => [
        'VERY_SATISFIED' => ['Very Satisfied', 'बहुत संतुष्ट'],
        'SATISFIED' => ['Satisfied', 'संतुष्ट'],
        'SOMEWHAT_SATISFIED' => ['Somewhat Satisfied', 'कुछ हद तक संतुष्ट'],
        'DISSATISFIED' => ['Dissatisfied', 'असंतुष्ट'],
        'VERY_DISSATISFIED' => ['Very Dissatisfied', 'बहुत असंतुष्ट'],
    ],

    /* NPS bands of the post-delivery recommendation score (0–10). */
    'nps' => ['DETRACTOR' => [0, 6], 'PASSIVE' => [7, 8], 'PROMOTER' => [9, 10]],

    'texts' => [
        'additional' => ['Would you like to share any additional feedback about your experience?', 'क्या आप अपने अनुभव के बारे में कोई अतिरिक्त फीडबैक देना चाहेंगे ?'],
        'sorry' => ["We're sorry to hear that your experience did not meet expectations. Please help us understand what went wrong.",
            'हमें खेद है कि हम आपके अनुभव को बेहतर नहीं बना पाए। कृपया बताइए क्या गलत हुआ ताकि हम सुधार कर सकें।'],
    ],

    /*
     * flow:
     *  - rating:   rating → EXCELLENT ends | GOOD / FAIR → additional remarks | POOR / UNACCEPTABLE → sorry + reasons + remarks;
     *              which answers open a concern is set per survey in `no_concern` (DEC-163).
     *  - reasons:  reasons → additional remarks.
     *  - delivery: NPS → satisfaction → (VERY_)SATISFIED: referral + remarks | SOMEWHAT: remarks |
     *              (VERY_)DISSATISFIED: sorry + reasons + delivery remarks.
     */
    // Concern closure outcomes (DEC-163); `CLOSED` is kept for concerns closed before the two outcomes existed.
    'concern_statuses' => [
        'OPEN' => 'Open',
        'CLOSED_SATISFIED' => 'Closed with Satisfaction',
        'CLOSED_DISSATISFIED' => 'Closed with Dissatisfaction',
        'CLOSED' => 'Closed',
    ],

    'surveys' => [
        'ENQUIRY' => [
            'title' => 'New Enquiry feedback',
            'subject' => 'ENQUIRY',
            'flow' => 'rating',
            'concern' => true,
            'no_concern' => ['EXCELLENT'],   // DEC-163 (owner 15-10): answers that need no concern; any other answer opens one
            'question' => ['Based on your recent Enquiry, please rate us on your overall experience at Bikaner Motors',
                'हाल ही में आपके द्वारा की गई इन्क्वायरी के आधार पर बीकानेर मोटर्स के साथ अपने अनुभव पर आप क्या रेटिंग देना चाहेंगे'],
            'reasons' => [
                'NO_RESPONSE' => ['No Response', 'आपको रिस्पॉन्स नहीं मिला'],
                'DEMO_UNSATISFACTORY' => ['Product demo was unsatisfactory', 'गाड़ी का डेमो संतोषजनक नहीं था'],
                'STAFF_BEHAVIOUR' => ['Staff behaviour was unsatisfactory', 'स्टाफ का व्यवहार संतोषजनक नहीं था'],
                'SC_KNOWLEDGE' => ['Sales consultant knowledge was unsatisfactory', 'सेल्स कंसल्टेंट की जानकारी संतोषजनक नहीं थी'],
                'NO_TEST_DRIVE' => ['Could not get a test drive', 'गाड़ी की टेस्ट ड्राइव नहीं मिल पाई'],
                'WAITING_TOO_LONG' => ['Waiting period quoted too long', 'गाड़ी का वेटिंग पीरियड बहुत ज्यादा था'],
                'OTHER' => ['Other', 'अन्य'],
            ],
        ],
        'TEST_DRIVE' => [
            'title' => 'New Test Drive feedback',
            'subject' => 'TEST_DRIVE',
            'flow' => 'rating',
            'concern' => true,
            'no_concern' => ['EXCELLENT'],   // DEC-163 (owner 15-10): answers that need no concern; any other answer opens one
            'question' => ['Based on your recent Test Drive, please rate us on your overall experience at Mahindra Bikaner Motors',
                'हाल ही में आपके द्वारा ली गई टेस्ट ड्राइव के आधार पर महिंद्रा बीकानेर मोटर्स के साथ अपने संपूर्ण अनुभव पर आप क्या रेटिंग देना चाहेंगे'],
            'reasons' => [
                'LONG_WAIT' => ['Long wait at dealership for test drive', 'आपको टेस्ट ड्राइव के लिए डीलरशिप पर काफी इंतजार करना पड़ा'],
                'FEATURES_NOT_EXPLAINED' => ['Sales consultant did not explain features', 'सेल्स कंसल्टेंट ने फीचर्स नहीं समझाये'],
                'SHOWROOM_AMENITIES' => ['Not happy with showroom amenities', 'शोरूम की सुविधाओं से आप नाखुश हैं'],
                'VEHICLE_NOT_ON_TIME' => ['Test Drive Vehicle not available as per promised time', 'टेस्ट ड्राइव के लिए गाड़ी प्रोमिस किये गये समय पर उपलब्ध नहीं थी'],
                'VEHICLE_CONDITION' => ['Poor condition of test drive vehicle', 'टेस्ट ड्राईव वाली गाड़ी की कंडीशन खराब थी'],
                'SHORT_DRIVE' => ['Not happy with test drive distance and duration', 'कम समय की और कम दूरी की टेस्ट ड्राइव से आप खुश नहीं हैं'],
                'SCHEDULING' => ['Difficulty in scheduling the test drive', 'टेस्ट ड्राइव शेड्यूल करने में तकलीफ हुई'],
                'OTHER' => ['Other', 'अन्य'],
            ],
        ],
        'BOOKING_CANCELLATION' => [
            'title' => 'Cancelled Booking feedback',
            'subject' => 'BOOKING',
            'flow' => 'reasons',
            'concern' => true,
            'no_concern' => ['NOT_INTERESTED', 'POSTPONED', 'OTHER_BRAND'],   // DEC-163 (owner 15-10): answers that need no concern; any other answer opens one
            'question' => ['Please share the primary reasons for your loss of interest!', 'क्या मैं जान सकती हूं कि बुकिंग कैंसिल करवाने का आपका मुख्य क्या कारण रहा!'],
            'reasons' => [
                'NOT_GOOD_DEAL' => ['Not a good deal (Price, Scheme, Discount, Resale Value)', 'डील अच्छी नहीं थी (प्राइस, स्कीम, डिस्काउंट, रिसेल वैल्यू)'],
                'EXCHANGE_VALUE' => ['Not able to get preferred exchange value', 'मनचाही एक्सचेंज वैल्यू नहीं मिली'],
                'FINANCE_DIFFICULTY' => ['Difficulty in getting finance', 'फाइनेंस करवाने में दिक्कत आ रही थी'],
                'NOT_INTERESTED' => ['No Longer Interested in Product', 'अब गाड़ी खरीदने का मन नहीं है'],
                'POSTPONED' => ['Postponed Purchase', 'गाड़ी खरीदने का प्लान आगे कर दिया'],
                'WAITING_TIME' => ['Waiting time for vehicle', 'गाड़ी उपलब्ध होने में वेटिंग टाइम ज्यादा था'],
                'DUPLICATE_BOOKING' => ['Duplicate booking', 'गाड़ी ले रहें हैं, डुप्लीकेट बुकिंग को कैंसिल करवाया है'],
                'SPECIFICATIONS' => ['Product Specifications', 'गाड़ी के स्पेसिफिकेशन्स अच्छे नहीं लगे'],
                'PERFORMANCE' => ['Product Performance', 'गाड़ी की परफॉर्मेंस अच्छी नहीं लगी'],
                'SC_EXPERIENCE' => ['Experience with sales consultant', 'सेल्स कंसल्टेंट के साथ अच्छा अनुभव नहीं रहा'],
                'TD_EXPERIENCE' => ['Test Drive Experience', 'टेस्ट ड्राइव का अनुभव अच्छा नहीं रहा'],
                'DEALERSHIP_EXPERIENCE' => ['Overall experience at dealership', 'डीलरशिप पर ओवरऑल अनुभव अच्छा नहीं रहा'],
                'OTHER_BRAND' => ['Interested in other brand vehicle', 'किसी दूसरे ब्रांड की गाड़ी पसंद आ रही है'],
                'DID_NOT_CANCEL' => ['I did not cancel my booking', 'मैने बुकिंग कैंसिल नहीं करवाई है'],
                'OTHER' => ['Other', 'अन्य'],
            ],
        ],
        'POST_DELIVERY' => [
            'title' => 'New Vehicle Delivery feedback',
            'subject' => 'BOOKING',
            'flow' => 'delivery',
            'concern' => true,
            'no_concern' => ['VERY_SATISFIED', 'SATISFIED'],   // DEC-163 (owner 15-10): answers that need no concern; any other answer opens one
            'nps_question' => ['How likely are you to recommend your Mahindra to others?', 'क्या आप अपनी महिंद्रा गाड़ी खरीदने के लिए दूसरों को भी रिकमेंड करना चाहेंगे ?'],
            'question' => ['How satisfied are you with your vehicle, including its technology and features?', 'आप अपनी गाड़ी की टेक्नोलॉजी और फीचर्स से कितने संतुष्ट है ।'],
            'referral' => ['You can now refer your family and friends and make them a part of the Mahindra family.',
                'आप अपने किसी दोस्त या रिश्तेदार को महिंद्रा परिवार का हिस्सा बनने के लिए रेफर करना चाहेंगे ?'],
            'delivery_additional' => ['Would you like to give any additional feedback on your delivery experience?', 'क्या आप अपने डिलीवरी अनुभव के बारे में कोई अतिरिक्त जानकारी देना चाहते हैं ?'],
            'reasons' => [
                'NO_DELIVERY_UPDATES' => ['No Updates given on vehicle delivery status', 'गाड़ी के डिलीवरी स्टेटस के बारे में कोई जानकारी नहीं मिल रही थी'],
                'DELIVERY_MISINFORMATION' => ['Misinformation about vehicle delivery status', 'गाड़ी के डिलीवरी स्टेटस के बारे में गलत जानकारी दी'],
                'DOCUMENTATION' => ['Issues with documentation / paper work', 'गाड़ी के कागजात संबंधित इश्यू'],
                'CEREMONY' => ['Unhappy with ceremonial delivery moment', 'सेरेमोनियल डिलीवरी मोमेंट से नाखुश'],
                'FEATURES_NOT_EXPLAINED' => ['Sales consultant did not explain vehicle features', 'सेल्स कंसल्टेंट ने गाड़ी के फीचर्स नहीं समझाये'],
                'AMENITIES' => ['Dealership Amenities Not Satisfactory', 'डीलरशिप की सुविधाएं संतोषजनक नहीं थी'],
                'VEHICLE_CONDITION' => ['Poor vehicle condition and cleanliness', 'डिलिवरी के समय गाड़ी की कंडीशन खराब थी / साफसफाई अच्छी नहीं थी'],
                'OTHER' => ['Other', 'अन्य'],
            ],
        ],
    ],
];
