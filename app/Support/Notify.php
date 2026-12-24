<?php

namespace App\Support;

use App\Mail\InquiryMail;
use Illuminate\Support\Facades\Mail;

class Notify
{
    /** A mail outage must never undo something that is already saved. */
    public static function send(string $to, string $subject, string $body, ?string $replyTo = null): void
    {
        rescue(fn () => Mail::to($to)->send(
            new InquiryMail($subject, $body, $replyTo ?? config('chipaxia.info_email'))
        ));
    }
}
