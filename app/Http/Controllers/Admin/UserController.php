<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Notify;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $type = (string) $request->string('type');

        return Inertia::render('Admin/Users/Index', [
            'users' => User::query()
                ->when(in_array($type, User::ACCOUNT_TYPES, true), fn ($q) => $q->where('account_type', $type))
                ->latest('id')
                ->paginate(20, ['id', 'name', 'email', 'company', 'phone', 'account_type', 'account_status', 'email_verified_at', 'created_at'])
                ->withQueryString(),
            'types' => User::ACCOUNT_TYPES,
            'statuses' => User::ACCOUNT_STATUSES,
            'filters' => ['type' => $type],
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'account_type' => ['sometimes', Rule::in(User::ACCOUNT_TYPES)],
            'account_status' => ['sometimes', Rule::in(User::ACCOUNT_STATUSES)],
        ]);

        $user->forceFill($data)->save();

        if ($user->wasChanged('account_status') && $user->account_status !== 'pending') {
            Notify::send(
                $user->email,
                "Your Chipaxia account was {$user->account_status}",
                $user->account_status === 'approved'
                    ? "Hello {$user->name},\n\nYour account has been approved. Sign in at ".url('/dashboard')
                    : "Hello {$user->name},\n\nWe could not approve your account. Reply to this email if you think this is a mistake.",
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} updated."]);

        return back();
    }
}
