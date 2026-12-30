<?php

namespace App\Http\Controllers;

use App\Support\SeoEligibility;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SeoDirectoryController extends Controller
{
    public function index(string $type): View
    {
        $field = $this->field($type);
        $groups = SeoEligibility::query()->whereNotNull($field)
            ->where($field, '<>', '')->select($field)
            ->selectRaw('COUNT(*) as total')->groupBy($field)
            ->orderBy($field)->paginate(100);
        return view('seo.directory', compact('type', 'field', 'groups'));
    }

    public function show(Request $request, string $type, string $name): View
    {
        $field = $this->field($type);
        $parts = SeoEligibility::query()->where($field, $name)
            ->orderBy('id')->paginate(50);
        abort_if($parts->isEmpty(), 404);
        return view('seo.directory', compact('type', 'field', 'name', 'parts'));
    }

    private function field(string $type): string
    {
        return match ($type) {
            'manufacturers' => 'manufacturer',
            'categories' => 'category',
            default => abort(404),
        };
    }
}
