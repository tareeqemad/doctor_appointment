<?php

namespace App\Enums;

/** How Vistora signs in to a clinic's own mailbox to send from it (Settings → Email). */
enum MailboxSignIn: string
{
    /** Its mail server (SMTP), with the mailbox's password or an app password. */
    case Password = 'password';

    case Google = 'google';

    case Microsoft = 'microsoft';
}
