<?php

namespace App\Http\Controllers;

use App\Models\Part;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class WatchlistController extends Controller
{
    public function toggle(Request $request, Part $part): RedirectResponse
    {
        $exists = $request->user()->savedParts()->where('part_id', $part->id)->exists();

        if ($exists) {
            $request->user()->savedParts()->detach($part->id);
            $message = "Removed {$part->part_number} from your watchlist.";
        } else {
            $request->user()->savedParts()->attach($part->id);
            $message = "Added {$part->part_number} to your watchlist.";
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
