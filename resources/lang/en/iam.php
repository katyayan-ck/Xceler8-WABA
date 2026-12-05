<?php

/**
 * Iam module field labels - single source of truth for validation error
 * messages across all 4 Admin\Iam\* sub-modules, per
 * the project UI rules (site date format, labels). Mirrors resources/lang/en/booking.php.
 */
return [

    'fields' => [
        'code' => 'Code',
        'name' => 'Name',
        'description' => 'Description',
        'is_active' => 'Active Status',
        'guard_name' => 'Guard Name',
        'module_code' => 'Module',
        'process_code' => 'Process',
        'permissions' => 'Permissions',
    ],

    // Flash messages shown on admin screens (to-do W6): wording lives here, controllers call __('iam.flash.key').
    // DEC-179: the access-map screen
    'access_map' => [
        'title' => 'Access map',
    ],

    'flash' => [
        // DEC-179: IAM → RBAC → Access map
        'access_rule_saved' => 'Access rule saved for :route.',
        'access_rule_reset' => ':route is back to the check in the code.',
        // S9, DEC-107: My account → Security → Sessions & devices
        'session_not_found' => 'That session is no longer signed in.',
        'session_current' => 'This is the browser you are using — use Sign out instead.',
        'session_signed_out' => 'That browser is signed out.',
        'device_not_found' => 'That device is no longer signed in.',
        'device_signed_out' => 'That device is signed out. It needs a new sign-in.',
        'sessions_signed_out' => 'Signed out of :count other session(s).',
        'sessions_none_other' => 'No other sessions were signed in.',
        'session_ended_elsewhere' => 'This session was signed out from another browser. Please sign in again.',
        'personal_details_updated' => 'Your personal details were updated.',
        'profile_photo_removed' => 'Your profile photo was removed.',
        'profile_photo_updated' => 'Your profile photo was updated.',
        'display_name_updated' => 'Your display name was updated.',
        'module_created_successfully' => 'Module created successfully!',
        'module_updated_successfully' => 'Module updated successfully!',
        'password_changed_other_sessions_were_signed' => 'Your password was changed. Other sessions were signed out.',
        'password_expired' => 'Your password has expired. Please choose a new one to continue.',
        'password_reset_must_change' => 'Your password was set by an administrator. Please choose your own password to continue.',
        'permission_created_successfully' => 'Permission created successfully!',
        'permission_updated_successfully' => 'Permission updated successfully!',
        'permission_catalogue_imported' => 'Descriptions updated: :modules module(s), :processes process(es), :permissions permission(s); :skipped unknown code(s) skipped.',
        'process_created_successfully' => 'Process created successfully!',
        'process_updated_successfully' => 'Process updated successfully!',
    ],

    // "Login As" — a superadmin works as another user (DEC-117)
    'impersonation' => [
        'button' => 'Login as',
        'reason' => 'Reason (shown in the audit log and to the user)',
        'start' => 'Login as this user',
        'banner' => 'Viewing as :name — since :since — :reason',
        'return' => 'Return to my account',
        'help' => 'How Login As works',
        'menu' => 'Login as…',
        'pick_user' => 'User',
        'pick_placeholder' => 'Search by name or username (2+ letters)',
        'started' => 'You are now working as :name. Every change is recorded as made by you on their behalf.',
        'ended' => 'Back to your own account.',
        'expired' => 'The "Login as" session ended after :minutes minutes.',
        'ended_invalid' => 'The "Login as" session ended: the user is no longer active or available.',
        'ended_disabled' => 'The "Login as" session ended: the feature was switched off.',
        'not_superadmin' => 'Only a superadmin can log in as another user.',
        'disabled' => '"Login as" is switched off in Settings → Security.',
        'nested' => 'Return to your own account before logging in as someone else.',
        'self' => 'You cannot log in as yourself.',
        'target_superadmin' => 'You cannot log in as another superadmin.',
        'target_inactive' => 'This user is inactive or locked.',
        'reason_required' => 'Give a reason (at least 5 characters).',
        'blocked' => 'Not available while you are logged in as another user.',
        'notify_title' => ':by logged in as you',
        'notify_body' => ':by used "Login as" on your account at :at. Reason: :reason',
    ],

    // Password rules from Settings (N4, DEC-095 #28)
    'validation' => [
        'password_recently_used' => 'Choose a password you have not used for your last :count password changes.',
    ],

];
