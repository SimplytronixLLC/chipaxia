<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function index(Request $request, AdminNotificationService $service): \Illuminate\Http\JsonResponse
    {
        $id = $request->user()->id;
        $counts = $service->counts();

        return response()->json(['counts' => $counts, 'preferences' => $service->preferences($id), 'history' => DB::table('admin_notification_events')->where('user_id', $id)->latest('id')->limit(50)->get(), 'unread' => DB::table('admin_notification_events')->where('user_id', $id)->whereNull('read_at')->count(), 'deliveries' => DB::table('admin_notification_deliveries')->where('user_id', $id)->latest('id')->limit(10)->get()])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request): \Illuminate\Http\RedirectResponse
    {
        $rules = array_fill_keys(array_keys(AdminNotificationService::DEFAULTS), ['required', 'boolean']);
        $rules['support_email'] = ['sometimes', 'boolean'];
        $data = $request->validate($rules);
        DB::table('admin_notification_preferences')->upsert([array_merge($data, ['user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()])], ['user_id'], array_merge(array_keys($data), ['updated_at']));

        return back();
    }

    public function read(Request $request): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate(['through' => ['required', 'integer', 'min:1']]);
        DB::table('admin_notification_events')->where('user_id', $request->user()->id)->where('id', '<=', $data['through'])->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return back();
    }
}
