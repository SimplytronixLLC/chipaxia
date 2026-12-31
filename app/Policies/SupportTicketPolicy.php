<?php

namespace App\Policies;

use App\Models\SupportTicket;
use App\Models\User;

class SupportTicketPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasVerifiedEmail();
    }

    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail();
    }

    public function view(User $user, SupportTicket $ticket): bool
    {
        return $user->hasVerifiedEmail()
            && (
                (bool) $user->is_admin
                || (int) $ticket->user_id === (int) $user->id
            );
    }

    public function reply(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket)
            && ! in_array(
                $ticket->status,
                ['resolved', 'closed'],
                true
            );
    }

    public function manage(User $user, SupportTicket $ticket): bool
    {
        return $user->hasVerifiedEmail()
            && (bool) $user->is_admin;
    }

    public function internalNote(
        User $user,
        SupportTicket $ticket
    ): bool {
        return $this->manage($user, $ticket);
    }

    public function reopen(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket)
            && in_array(
                $ticket->status,
                ['resolved', 'closed'],
                true
            );
    }

    public function close(User $user, SupportTicket $ticket): bool
    {
        return $this->view($user, $ticket)
            && $ticket->status === 'resolved';
    }

    public function delete(User $user, SupportTicket $ticket): bool
    {
        return false;
    }
}
