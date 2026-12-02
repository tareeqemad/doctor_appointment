<?php

/*
 | Email providers a clinic's own mailbox may be at (Settings → Email), so connecting asks for the
 | password and little else (MailboxProviders):
 |
 |  - mx: the end of a mail server name in the domain's MX records, which tells the provider apart
 |  - domains: addresses at the provider's own domain (a free account: no BAA)
 |  - smtp: where its mail is sent from (host, port, security: 'ssl' on 465, 'tls' (STARTTLS) on 587);
 |    null: it takes no password sign-in, only "Sign in with …" (sign_in)
 |  - app_password: its page for an app password, which it asks for once 2-step sign-in is on
 |  - baa: whether it signs a BAA, and where ('signs': it does for business accounts; 'ask': ask it)
 |
 | Settings are a starting point: the clinic can change each one (Advanced), and nothing is kept
 | until the server accepts the sign-in.
 */

return [

    'providers' => [
        'google' => [
            'name' => 'Google Workspace',
            'mx' => ['google.com', 'googlemail.com'],
            'domains' => ['gmail.com', 'googlemail.com'],
            'free_name' => 'Gmail',
            'smtp' => ['host' => 'smtp.gmail.com', 'port' => 465, 'security' => 'ssl'],
            'sign_in' => 'google',
            'app_password' => 'https://myaccount.google.com/apppasswords',
            'baa' => 'signs',
            'baa_how' => 'https://support.google.com/a/answer/3407054',
        ],
        'microsoft' => [
            'name' => 'Microsoft 365',
            'mx' => ['outlook.com', 'office365.us'],
            'domains' => ['outlook.com', 'hotmail.com', 'live.com', 'msn.com'],
            'free_name' => 'Outlook.com',
            'smtp' => null,   // Microsoft ended password sign-in for sending (SMTP AUTH) in 2026
            'sign_in' => 'microsoft',
            'app_password' => null,
            'baa' => 'signs',
            'baa_how' => 'https://learn.microsoft.com/en-us/compliance/regulatory/offering-hipaa-hitech',
        ],
        'hushmail' => [
            'name' => 'Hushmail',
            'mx' => ['hushmail.com'],
            'smtp' => ['host' => 'smtp.hushmail.com', 'port' => 465, 'security' => 'ssl'],
            'baa' => 'signs',
        ],
        'zoho' => [
            'name' => 'Zoho Mail',
            'mx' => ['zoho.com', 'zoho.eu', 'zohomail.com'],
            'smtp' => ['host' => 'smtp.zoho.com', 'port' => 465, 'security' => 'ssl'],
            'app_password' => 'https://accounts.zoho.com/home#security/app_password',
            'baa' => 'ask',
        ],
        'godaddy' => [
            'name' => 'GoDaddy Workspace Email',
            'mx' => ['secureserver.net'],
            'smtp' => ['host' => 'smtpout.secureserver.net', 'port' => 465, 'security' => 'ssl'],
            'baa' => 'ask',
        ],
        'titan' => [
            'name' => 'Titan (Professional Email)',
            'mx' => ['titan.email'],
            'smtp' => ['host' => 'smtp.titan.email', 'port' => 465, 'security' => 'ssl'],
            'baa' => 'ask',
        ],
        'namecheap' => [
            'name' => 'Namecheap Private Email',
            'mx' => ['privateemail.com'],
            'smtp' => ['host' => 'mail.privateemail.com', 'port' => 465, 'security' => 'ssl'],
            'baa' => 'ask',
        ],
        'ionos' => [
            'name' => 'IONOS',
            'mx' => ['ionos.com', '1and1.com', 'perfora.net', 'kundenserver.de'],
            'smtp' => ['host' => 'smtp.ionos.com', 'port' => 587, 'security' => 'tls'],
            'baa' => 'ask',
        ],
        'hostinger' => [
            'name' => 'Hostinger',
            'mx' => ['hostinger.com'],
            'smtp' => ['host' => 'smtp.hostinger.com', 'port' => 465, 'security' => 'ssl'],
            'baa' => 'ask',
        ],
        'fastmail' => [
            'name' => 'Fastmail',
            'mx' => ['messagingengine.com'],
            'domains' => ['fastmail.com'],
            'free_name' => 'Fastmail',
            'smtp' => ['host' => 'smtp.fastmail.com', 'port' => 465, 'security' => 'ssl'],
            'app_password' => 'https://app.fastmail.com/settings/security/apps',
            'baa' => 'ask',
        ],
        'icloud' => [
            'name' => 'iCloud Mail',
            'mx' => ['mail.icloud.com'],
            'domains' => ['icloud.com', 'me.com', 'mac.com'],
            'free_name' => 'iCloud Mail',
            'smtp' => ['host' => 'smtp.mail.me.com', 'port' => 587, 'security' => 'tls'],
            'app_password' => 'https://account.apple.com/account/manage',
            'baa' => 'ask',
        ],
        'yahoo' => [
            'name' => 'Yahoo Mail',
            'mx' => ['yahoodns.net'],
            'domains' => ['yahoo.com', 'ymail.com', 'aol.com'],
            'free_name' => 'Yahoo Mail',
            'smtp' => ['host' => 'smtp.mail.yahoo.com', 'port' => 465, 'security' => 'ssl'],
            'app_password' => 'https://login.yahoo.com/account/security',
            'baa' => 'ask',
        ],
        'proton' => [
            'name' => 'Proton Mail',
            'mx' => ['protonmail.ch'],
            'domains' => ['proton.me', 'protonmail.com', 'pm.me'],
            'free_name' => 'Proton Mail',
            'smtp' => ['host' => 'smtp.protonmail.ch', 'port' => 587, 'security' => 'tls'],
            'baa' => 'ask',
        ],
    ],

    /** Seconds a mail server has to answer a sign-in or a message before it counts as out of reach. */
    'timeout' => 15,

];
