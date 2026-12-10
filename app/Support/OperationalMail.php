<?php

namespace App\Support;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

class OperationalMail
{
    public static function queue(?string $recipient, Mailable $mail): void
    {
        if ($recipient) {
            // La cola usa la misma conexión de base de datos que la operación.
            Mail::to($recipient)->queue($mail->onConnection('database')->onQueue('ingeco-mail')->beforeCommit());
        }
    }
}
