<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'whatsapp' => [
        'enabled' => filter_var(env('WHATSAPP_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'api_url' => env('WHATSAPP_API_URL', 'https://graph.facebook.com'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'default_language' => env('WHATSAPP_DEFAULT_LANGUAGE', 'en'),
        'default_country_code' => env('WHATSAPP_DEFAULT_COUNTRY_CODE', '+91'),
        'templates' => [
            'session.published' => env('WHATSAPP_TEMPLATE_SESSION_PUBLISHED'),
            'session.cancelled' => env('WHATSAPP_TEMPLATE_SESSION_CANCELLED'),
            'reschedule.approved' => env('WHATSAPP_TEMPLATE_RESCHEDULE_APPROVED'),
            'reschedule.rejected' => env('WHATSAPP_TEMPLATE_RESCHEDULE_REJECTED'),
            'attendance.recorded' => env('WHATSAPP_TEMPLATE_ATTENDANCE_RECORDED'),
            'payment.recorded' => env('WHATSAPP_TEMPLATE_PAYMENT_RECORDED'),
            'receipt.issued' => env('WHATSAPP_TEMPLATE_RECEIPT_ISSUED'),
            'document.issued' => env('WHATSAPP_TEMPLATE_DOCUMENT_ISSUED'),
            'certificate.issued' => env('WHATSAPP_TEMPLATE_CERTIFICATE_ISSUED'),
            'learning.lesson_recommended' => env('WHATSAPP_TEMPLATE_LESSON_RECOMMENDED'),
            'instructor.reschedule_requested' => env('WHATSAPP_TEMPLATE_INSTRUCTOR_RESCHEDULE'),
            'instructor.session_published' => env('WHATSAPP_TEMPLATE_SESSION_PUBLISHED'),
            'instructor.session_cancelled' => env('WHATSAPP_TEMPLATE_SESSION_CANCELLED'),
            'admin.reschedule_requested' => env('WHATSAPP_TEMPLATE_ADMIN_ALERT'),
            'admin.certificate_issued' => env('WHATSAPP_TEMPLATE_ADMIN_ALERT'),
            'system.test' => env('WHATSAPP_TEMPLATE_SYSTEM_TEST'),
        ],
    ],

];
