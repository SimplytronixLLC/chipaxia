<?php

namespace App\Http\Controllers\Support;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Services\SupportAttachmentService;
use App\Services\SupportTicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TicketController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', SupportTicket::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'status' => [
                'nullable',
                Rule::in(SupportTicket::STATUSES),
            ],
            'category' => [
                'nullable',
                Rule::in(SupportTicket::CATEGORIES),
            ],
        ]);

        $query = SupportTicket::query()
            ->where('user_id', $request->user()->id);

        if (! empty($filters['search'])) {
            $search = $filters['search'];

            $query->where(function ($query) use ($search) {
                $query->where('reference', 'like', '%'.$search.'%')
                    ->orWhere('subject', 'like', '%'.$search.'%');
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        $tickets = $query
            ->orderByDesc('last_reply_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (SupportTicket $ticket) => [
                'id' => $ticket->id,
                'reference' => $ticket->reference,
                'subject' => $ticket->subject,
                'category' => $ticket->category,
                'priority' => $ticket->priority,
                'status' => $ticket->status,
                'created_at' => $ticket->created_at?->toIso8601String(),
                'last_reply_at' => $ticket->last_reply_at?->toIso8601String(),
                'unread' => $ticket->last_reply_at
                    && (
                        ! $ticket->user_read_at
                        || $ticket->last_reply_at->gt($ticket->user_read_at)
                    ),
            ]);

        $summary = SupportTicket::query()
            ->where('user_id', $request->user()->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return Inertia::render('Support/Tickets/Index', [
            'tickets' => $tickets,
            'filters' => $filters,
            'summary' => $summary,
            'statuses' => SupportTicket::STATUSES,
            'categories' => SupportTicket::CATEGORIES,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', SupportTicket::class);

        return Inertia::render('Support/Tickets/Create', [
            'categories' => SupportTicket::CATEGORIES,
            'priorities' => SupportTicket::PRIORITIES,
        ]);
    }

    public function store(
        Request $request,
        SupportTicketService $service
    ): RedirectResponse {
        Gate::authorize('create', SupportTicket::class);

        $request->validate(
            SupportAttachmentService::rules()
        );

        $ticket = $service->create(
            $request->user(),
            $request->only([
                'subject',
                'category',
                'priority',
                'message',
            ]),
            $request->file('attachments') ?? []
        );

        return redirect()
            ->route('support.tickets.show', $ticket)
            ->with('success', 'Support ticket created successfully.');
    }

    public function show(
        Request $request,
        SupportTicket $ticket
    ): Response {
        Gate::authorize('view', $ticket);

        abort_unless(
            (int) $ticket->user_id === (int) $request->user()->id,
            403
        );

        $ticket->user_read_at = now();
        $ticket->save();

        $messages = $ticket->publicMessages()
            ->with([
                'user:id,name,is_admin',
                'attachments',
            ])
            ->oldest('id')
            ->paginate(30)
            ->through(fn ($message) => [
                'id' => $message->id,
                'message' => $message->message,
                'sender' => $message->user?->is_admin
                    ? 'Chipaxia Support'
                    : $message->user?->name,
                'is_support' => (bool) $message->user?->is_admin,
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

        return Inertia::render('Support/Tickets/Show', [
            'ticket' => [
                'id' => $ticket->id,
                'reference' => $ticket->reference,
                'subject' => $ticket->subject,
                'category' => $ticket->category,
                'priority' => $ticket->priority,
                'status' => $ticket->status,
                'created_at' => $ticket->created_at?->toIso8601String(),
                'resolved_at' => $ticket->resolved_at?->toIso8601String(),
            ],
            'messages' => $messages,
            'permissions' => [
                'reply' => Gate::allows('reply', $ticket),
                'reopen' => Gate::allows('reopen', $ticket),
                'close' => Gate::allows('close', $ticket),
            ],
        ]);
    }

    public function reply(
        Request $request,
        SupportTicket $ticket,
        SupportTicketService $service
    ): RedirectResponse {
        abort_unless(
            (int) $ticket->user_id === (int) $request->user()->id,
            403
        );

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

        return back()->with('success', 'Reply submitted.');
    }

    public function reopen(
        Request $request,
        SupportTicket $ticket,
        SupportTicketService $service
    ): RedirectResponse {
        abort_unless(
            (int) $ticket->user_id === (int) $request->user()->id,
            403
        );

        Gate::authorize('reopen', $ticket);

        $service->changeStatus(
            $ticket,
            $request->user(),
            'reopened'
        );

        return back()->with('success', 'Ticket reopened.');
    }

    public function close(
        Request $request,
        SupportTicket $ticket,
        SupportTicketService $service
    ): RedirectResponse {
        abort_unless(
            (int) $ticket->user_id === (int) $request->user()->id,
            403
        );

        Gate::authorize('close', $ticket);

        $service->changeStatus(
            $ticket,
            $request->user(),
            'closed'
        );

        return back()->with('success', 'Ticket closed.');
    }
}
