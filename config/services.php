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

    'hotmart' => [
        // Token enviado pela Hotmart no header X-HOTMART-HOTTOK (painel da Hotmart > Ferramentas > Webhook).
        'hottok' => env('HOTMART_HOTTOK'),
    ],

    'greatpages' => [
        // Token enviado pela Greatpages no header Authorization (campo "Token" na configuração do webhook).
        'token' => env('GREATPAGES_TOKEN'),
    ],

    'whatsapp' => [
        // API oficial do WhatsApp (Cloud API), usada para listar os templates aprovados.
        // Token e ID da conta ficam no Meta for Developers > seu app > WhatsApp > Configuração da API.
        'token' => env('WHATSAPP_TOKEN'),
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'versao' => env('WHATSAPP_API_VERSION', 'v24.0'),
    ],

    'chatwoot' => [
        // Chatwoot: envia as mensagens de WhatsApp das automações (o Chatwoot repassa para a API oficial da Meta).
        // Token em: Chatwoot > Configurações do perfil > Token de acesso.
        // IDs da conta e da caixa de entrada (Inbox do WhatsApp) aparecem na URL do Chatwoot:
        // .../app/accounts/{CHATWOOT_ACCOUNT_ID}/settings/inboxes/{CHATWOOT_INBOX_ID}
        'url' => env('CHATWOOT_URL'),
        'token' => env('CHATWOOT_API_TOKEN'),
        'account_id' => env('CHATWOOT_ACCOUNT_ID'),
        'inbox_id' => env('CHATWOOT_INBOX_ID'),
    ],

    'sendgrid' => [
        // API do SendGrid (Twilio), usada para enviar os e-mails das automações.
        // Chave em: SendGrid > Settings > API Keys (permissão "Mail Send").
        // O remetente é o MAIL_FROM_ADDRESS, que precisa estar verificado no SendGrid (Sender Authentication).
        'api_key' => env('SENDGRID_API_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
