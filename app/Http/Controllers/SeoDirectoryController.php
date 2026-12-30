<?php

namespace App\Http\Controllers;

use App\Support\SeoEligibility;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SeoDirectoryController extends Controller
{
    public function index(string $type): Response
    {
        $field = $this->field($type);
        $groups = SeoEligibility::query()->whereNotNull($field)
            ->where($field, '<>', '')->select($field)
            ->selectRaw('COUNT(*) as total')->groupBy($field)
            ->orderBy($field)->paginate(100);
        $groups->through(fn ($group) => [
            'name' => $group->{$field},
            'total' => (int) $group->total,
            'url' => str_contains($group->{$field}, '/') ? route('catalog.index', ['q' => $group->{$field}], false) : route('seo.directory.show', ['type' => $type, 'name' => $group->{$field}], false),
        ]);
        return Inertia::render('Directory/Index', ['type' => $type, 'name' => null, 'groups' => $groups, 'parts' => null]);
    }

    public function show(Request $request, string $type, string $name): Response
    {
        $field = $this->field($type);
        $parts = SeoEligibility::query()->where($field, $name)
            ->orderBy('id')->paginate(50, ['id', 'part_number', 'manufacturer', 'category', 'description']);
        abort_if($parts->isEmpty(), 404);
        return Inertia::render('Directory/Index', ['type' => $type, 'name' => $name, 'parts' => $parts, 'groups' => null]);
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
