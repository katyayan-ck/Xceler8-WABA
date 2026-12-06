<?php

/**
 * WhatsApp (WABA) module wording — DEC-291: page titles and the admin flash messages of the accounts, templates,
 * campaigns and inbox screens (FlashMessagesLangTest checks every key and placeholder).
 */
return [

    'titles' => [
        'accounts' => 'WhatsApp Accounts',
        'account_add' => 'Add WhatsApp account',
        'account_edit' => 'Edit WhatsApp account',
        'templates' => 'WhatsApp Templates',
        'template_new' => 'New WhatsApp template',
        'template_edit' => 'Edit WhatsApp template',
        'campaigns' => 'WhatsApp Campaigns',
        'campaign_new' => 'New WhatsApp campaign',
        'inbox' => 'WhatsApp Inbox',
        'dashboard' => 'WhatsApp Dashboard',
    ],

    'flash' => [
        // accounts
        'account_added' => 'WhatsApp account ":name" added. Use Check to test the connection.',
        'account_saved' => 'WhatsApp account ":name" saved.',
        'account_connected' => 'Connected: :name · :phone · quality :quality.',
        'account_connect_failed' => 'Connection failed: :error',
        'account_deleted' => 'WhatsApp account ":name" deleted.',
        // templates
        'template_need_account' => 'Add a WhatsApp account first.',
        'template_not_editable' => 'Only draft or rejected templates can be edited. Edit approved templates in Meta WhatsApp Manager, then sync.',
        'template_no_account_to_sync' => 'No active WhatsApp account to sync.',
        'template_synced' => ':account: :created template(s) imported, :updated updated.',
        'template_sync_failed' => ':account: sync failed — :error',
        'template_deleted' => 'Template ":name" deleted.',
        'template_delete_refused' => 'The provider refused the delete: :error',
        'template_saved' => 'Template ":name" saved as draft.',
        'template_submitted' => 'Template ":name" sent for approval: :status. Approval usually takes minutes; sync or wait for the webhook.',
        'template_refused' => 'The provider refused the template: :error',
        // campaigns
        'campaign_created' => 'Campaign created: :note. Check the variables, send a test, then launch.',
        'campaign_requeued' => ':count unconfirmed contact(s) queued again.',
        'campaign_requeue_wait' => 'No unconfirmed contact is old enough to re-send yet (wait :minutes minutes for the delivery report).',
        'campaign_setup_saved' => 'Campaign setup saved.',
        'campaign_media_failed' => 'Media upload to WhatsApp failed: :error',
        'campaign_test_sent' => 'Test message accepted by WhatsApp (ID :id). It arrives only if the number is on WhatsApp.',
        'campaign_test_failed' => 'Test failed: :error',
        'campaign_scheduled' => 'Campaign scheduled for :at.',
        'campaign_started' => 'Campaign started: messages are being sent by the queue worker.',
        'campaign_cancelled' => 'Campaign cancelled. Messages already sent are not recalled.',
        'campaign_deleted' => 'Campaign ":name" deleted.',
        // inbox
        'inbox_message_refused' => 'WhatsApp refused the message: :error',
        'inbox_template_sent' => 'Template sent.',
        'inbox_template_refused' => 'WhatsApp refused the template: :error',
        'inbox_file_refused' => 'WhatsApp refused the file: :error',
        // DEC-359: the quick enquiry of the WhatsApp Replies screen
        'inbox_enquiry_opened' => 'Enquiry :ref opened and linked to this chat.',
        'inbox_enquiry_existing' => 'The number already had enquiry :ref: the chat is linked to it.',
    ],
];
