<?php

namespace App\Http\Controllers;

use App\Mail\InquiryMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ContactController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Contact');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'company' => ['nullable', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:3000'],
        ]);

        try {
            Mail::to(config('chipaxia.info_email'))->send(new InquiryMail(
                "Website enquiry from {$data['name']}",
                "Name: {$data['name']}\nEmail: {$data['email']}\nCompany: ".($data['company'] ?? '-')."\n\n{$data['message']}",
                $data['email'],
            ));
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['message' => 'We could not send your message. Please email '.config('chipaxia.info_email').'.']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Message sent. We will reply by email.']);

        return back();
    }
}
