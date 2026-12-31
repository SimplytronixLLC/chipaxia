<?php

namespace App\Policies;

use App\Models\SupportAttachment;
use App\Models\User;

class SupportAttachmentPolicy
{
    public function view(
        User $user,
        SupportAttachment $attachment
    ): bool {
        if (! $user->hasVerifiedEmail()) {
            return false;
        }

        $message = $attachment->message;
        $ticket = $message?->ticket;

        if (! $ticket) {
            return false;
        }

        if ((bool) $user->is_admin) {
            return true;
        }

        return ! $message->is_internal
            && (int) $ticket->user_id === (int) $user->id;
    }
}
