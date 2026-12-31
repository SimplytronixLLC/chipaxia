<?php

namespace App\Http\Middleware;

use App\Models\SupportTicket;
use App\Support\PageSeo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'seo' => Inertia::always(fn () => [
                ...PageSeo::current(),
                'structuredData' => PageSeo::structuredData(),
            ]),
            'contactEmail' => config('chipaxia.info_email'),
            'auth' => [
                'user' => $request->user(),
            ],
            'supportUnread' => fn () => $request->user()?->hasVerifiedEmail() ? SupportTicket::query()->where('user_id', $request->user()->id)->whereNotNull('last_reply_at')->where(fn ($q) => $q->whereNull('user_read_at')->orWhereColumn('last_reply_at', '>', 'user_read_at'))->count() : 0,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
