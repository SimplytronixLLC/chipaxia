<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\SupportAttachmentService;
use App\Services\SupportTicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SupportTicketController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->is_admin, 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', Rule::in(SupportTicket::STATUSES)],
            'priority' => ['nullable', Rule::in(SupportTicket::PRIORITIES)],
            'category' => ['nullable', Rule::in(SupportTicket::CATEGORIES)],
            'assigned_to' => ['nullable', 'integer'],
        ]);

        $query = SupportTicket::query()
            ->with([
                'user:id,name,email,account_type',
                'assignee:id,name',
            ]);

        if (! empty($filters['search'])) {
            $search = $filters['search'];

            $query->where(function ($query) use ($search) {
                $query->where('reference', 'like', '%'.$search.'%')
                    ->orWhere('subject', 'like', '%'.$search.'%')
                    ->orWhereHas('user', function ($user) use ($search) {
                        $user->where('name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%');
                    });
            });
        }

        foreach (['status', 'priority', 'category'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['assigned_to'])) {
            if ((int) $filters['assigned_to'] === 0) {
                $query->whereNull('assigned_to');
            } else {
                $query->where('assigned_to', $filters['assigned_to']);
            }
        }

        $tickets = $query
            ->orderByRaw("CASE WHEN status IN ('resolved', 'closed') THEN 1 ELSE 0 END")
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 WHEN 'normal' THEN 3 ELSE 4 END")
            ->orderByDesc('last_reply_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (SupportTicket $ticket) => [
                'id' => $ticket->id,
                'reference' => $ticket->reference,
                'subject' => $ticket->subject,
                'category' => $ticket->category,
                'priority' => $ticket->priority,
                'status' => $ticket->status,
                'user' => $ticket->user,
                'assignee' => $ticket->assignee,
                'created_at' => $ticket->created_at?->toIso8601String(),
                'last_reply_at' => $ticket->last_reply_at?->toIso8601String(),
                'unread' => $ticket->last_reply_at
                    && (! $ticket->admin_read_at
                        || $ticket->last_reply_at->gt($ticket->admin_read_at)),
            ]);

        $summary = SupportTicket::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return Inertia::render('Admin/Support/Index', [
            'tickets' => $tickets,
            'filters' => $filters,
            'summary' => $summary,
            'statuses' => SupportTicket::STATUSES,
            'priorities' => SupportTicket::PRIORITIES,
            'categories' => SupportTicket::CATEGORIES,
            'administrators' => $this->administrators(),
        ]);
    }

    public function show(Request $request, SupportTicket $ticket): Response
    {
        Gate::authorize('manage', $ticket);

        $ticket->admin_read_at = now();
        $ticket->save();

        $ticket->load([
            'user:id,name,email,account_type,account_status',
            'assignee:id,name',
        ]);

        $messages = $ticket->messages()
            ->with(['user:id,name,is_admin', 'attachments'])
            ->latest('id')
            ->paginate(30, ['*'], 'messages_page')
            ->withQueryString()
            ->through(fn ($message) => [
                'id' => $message->id,
                'message' => $message->message,
                'sender' => $message->user?->name,
                'is_support' => (bool) $message->user?->is_admin,
                'is_internal' => $message->is_internal,
                'created_at' => $message->created_at?->toIso8601String(),
                'attachments' => $message->attachments->map(
                    fn ($attachment) => [
                        'id' => $attachment->id,
                        'original_name' => $attachment->original_name,
                        'mime_type' => $attachment->mime_type,
                        'size_bytes' => $attachment->size_bytes,
                    ]
                ),
            ]);

        $events = $ticket->events()
            ->with('actor:id,name')
            ->latest('id')
            ->paginate(25, ['*'], 'events_page')
            ->withQueryString()
            ->through(fn ($event) => [
                'id' => $event->id,
                'event' => $event->event,
                'actor' => $event->actor?->name,
                'metadata' => $event->metadata,
                'created_at' => $event->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Support/Show', [
            'ticket' => [
                'id' => $ticket->id,
                'reference' => $ticket->reference,
                'subject' => $ticket->subject,
                'category' => $ticket->category,
                'priority' => $ticket->priority,
                'status' => $ticket->status,
                'user' => $ticket->user,
                'assignee' => $ticket->assignee,
                'assigned_to' => $ticket->assigned_to,
                'created_at' => $ticket->created_at?->toIso8601String(),
                'resolved_at' => $ticket->resolved_at?->toIso8601String(),
                'closed_at' => $ticket->closed_at?->toIso8601String(),
            ],
            'messages' => $messages,
            'events' => $events,
            'administrators' => $this->administrators(),
            'statuses' => SupportTicket::STATUSES,
            'priorities' => SupportTicket::PRIORITIES,
            'permissions' => [
                'reply' => Gate::allows('reply', $ticket),
                'internal_note' => Gate::allows('internalNote', $ticket),
            ],
        ]);
    }

    public function reply(
        Request $request,
        SupportTicket $ticket,
        SupportTicketService $service
    ): RedirectResponse {
        Gate::authorize('manage', $ticket);
        Gate::authorize('reply', $ticket);

        $data = $request->validate(array_merge(
            [
                'message' => [
                    'required',
                    'string',
                    'max:10000',
                ],
            ],
            SupportAttachmentService::rules()
        ));

        $service->reply(
            $ticket,
            $request->user(),
            $data['message'],
            false,
            $request->file('attachments') ?? []
        );

        return redirect()
            ->route('admin.support.show', $ticket)
            ->with('success', 'Reply sent successfully.');
    }

    public function note(
        Request $request,
        SupportTicket $ticket,
        SupportTicketService $service
    ): RedirectResponse {
        Gate::authorize('internalNote', $ticket);

        $data = $request->validate(array_merge(
            [
                'message' => [
                    'required',
                    'string',
                    'max:10000',
                ],
            ],
            SupportAttachmentService::rules()
        ));

        $service->reply(
            $ticket,
            $request->user(),
            $data['message'],
            true,
            $request->file('attachments') ?? []
        );

        return redirect()
            ->route('admin.support.show', $ticket)
            ->with('success', 'Internal note added.');
    }

    public function status(
        Request $request,
        SupportTicket $ticket,
        SupportTicketService $service
    ): RedirectResponse {
        Gate::authorize('manage', $ticket);

        $data = $request->validate([
            'status' => ['required', Rule::in(SupportTicket::STATUSES)],
        ]);

        $service->changeStatus(
            $ticket,
            $request->user(),
            $data['status']
        );

        return back()->with('success', 'Ticket status updated.');
    }

    public function priority(
        Request $request,
        SupportTicket $ticket,
        SupportTicketService $service
    ): RedirectResponse {
        Gate::authorize('manage', $ticket);

        $data = $request->validate([
            'priority' => ['required', Rule::in(SupportTicket::PRIORITIES)],
        ]);

        $service->changePriority(
            $ticket,
            $request->user(),
            $data['priority']
        );

        return back()->with('success', 'Ticket priority updated.');
    }

    public function assign(
        Request $request,
        SupportTicket $ticket,
        SupportTicketService $service
    ): RedirectResponse {
        Gate::authorize('manage', $ticket);

        $data = $request->validate([
            'assigned_to' => [
                'present',
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(
                    fn ($query) => $query
                        ->where('is_admin', true)
                        ->whereNotNull('email_verified_at')
                ),
            ],
        ]);

        $service->assign(
            $ticket,
            $request->user(),
            isset($data['assigned_to'])
                ? (int) $data['assigned_to']
                : null
        );

        return back()->with('success', 'Ticket assignment updated.');
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, User> */
    private function administrators(): \Illuminate\Database\Eloquent\Collection
    {
        return User::query()
            ->where('is_admin', true)
            ->whereNotNull('email_verified_at')
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
