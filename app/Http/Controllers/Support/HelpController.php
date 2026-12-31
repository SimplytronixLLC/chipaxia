<?php

namespace App\Http\Controllers\Support;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class HelpController extends Controller
{
    public const DESTINATIONS = ['/rfq', '/replacements', '/catalog', '/requests', '/support/tickets', '/support/tickets/create', '/my-stock', '/vendor', '/vendor/orders', '/vendor/finance', '/admin/support', '/admin/knowledge-base'];

    /** @return list<string> */
    private function audiences(Request $r): array
    {
        return array_merge(['all', 'buyer'], $r->user()->canUploadStock() ? ['vendor'] : [], $r->user()->is_admin ? ['admin'] : []);
    }

    private function articles(Request $r): \Illuminate\Database\Query\Builder
    {
        return DB::table('help_articles')->where('published', true)->whereIn('audience', $this->audiences($r));
    }

    private function safeArticle(\stdClass $a, Request $r): \stdClass
    {
        if (! in_array($a->destination, self::DESTINATIONS, true) || (str_starts_with($a->destination ?? '', '/admin/') && ! $r->user()->is_admin) || (in_array($a->destination, ['/my-stock', '/vendor', '/vendor/orders', '/vendor/finance'], true) && ! $r->user()->canUploadStock())) {
            $a->destination = null;
        }

        return $a;
    }

    public function index(Request $r): \Inertia\Response
    {
        $q = $r->validate(['q' => ['nullable', 'string', 'max:200'], 'category' => ['nullable', 'string', 'max:80']]);
        $query = $this->articles($r);
        if (! empty($q['q'])) {
            $term = $q['q'];
            $query->where(fn ($b) => $b->where('title', 'like', '%'.$term.'%')->orWhere('body', 'like', '%'.$term.'%'));
        }
        if (! empty($q['category'])) {
            $query->where('category', $q['category']);
        }

        return Inertia::render('Support/Help/Index', ['articles' => $query->orderBy('title')->paginate(20)->withQueryString()->through(fn ($a) => $this->safeArticle($a, $r)), 'filters' => $q, 'categories' => $this->articles($r)->distinct()->orderBy('category')->pluck('category')]);
    }

    public function show(Request $r, int $article): \Inertia\Response
    {
        $a = $this->articles($r)->where('id', $article)->first();
        abort_unless($a !== null, 404);

        return Inertia::render('Support/Help/Article', ['article' => $this->safeArticle($a, $r)]);
    }

    public function assistant(): \Inertia\Response
    {
        return Inertia::render('Support/Help/Assistant');
    }

    public function ask(Request $r): \Illuminate\Http\JsonResponse
    {
        $data = $r->validate(['question' => ['required', 'string', 'max:1000']]);
        $words = array_unique(preg_split('/[^\pL\pN]+/u', mb_strtolower($data['question']), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $words = array_values(array_filter($words, fn ($w) => mb_strlen($w) > 2 && ! in_array($w, ['the', 'how', 'can', 'what', 'where', 'with', 'for', 'and', 'you', 'my', 'are', 'please', 'want', 'need'])));
        $words = array_slice($words, 0, 20);
        $ranked = [];
        foreach ($this->articles($r)->orderBy('id')->limit(1000)->get() as $a) {
            $score = 0;
            foreach ($words as $w) {
                if (str_contains(mb_strtolower($a->title), $w)) {
                    $score += 4;
                } if (str_contains(mb_strtolower($a->category), $w)) {
                    $score += 2;
                } if (str_contains(mb_strtolower($a->body), $w)) {
                    $score++;
                }
            }
            if ($score > 0) {
                $ranked[] = ['score' => $score, 'article' => $this->safeArticle($a, $r)];
            }
        }
        usort($ranked, fn ($a, $b) => $b['score'] <=> $a['score']);

        return response()->json(['answer' => count($ranked) ? 'These help articles may answer your question.' : 'I could not find a matching help article. Please create a support ticket for assistance.', 'articles' => array_column(array_slice($ranked, 0, 3), 'article')])->header('Cache-Control', 'private, no-store');
    }

    public function admin(Request $r): \Inertia\Response
    {
        return Inertia::render('Admin/Support/Knowledge', ['articles' => DB::table('help_articles')->orderByDesc('id')->paginate(20), 'destinations' => self::DESTINATIONS]);
    }

    public function save(Request $r, ?int $article = null): \Illuminate\Http\RedirectResponse
    {
        $data = $r->validate(['title' => ['required', 'string', 'max:180'], 'category' => ['required', 'string', 'max:80'], 'audience' => ['required', Rule::in(['all', 'buyer', 'vendor', 'admin'])], 'body' => ['required', 'string', 'max:12000'], 'destination' => ['nullable', Rule::in(self::DESTINATIONS)], 'published' => ['required', 'boolean']]);
        $data['updated_at'] = now();
        if ($article === null) {
            DB::table('help_articles')->insert($data + ['created_at' => now()]);
        } else {
            abort_unless(DB::table('help_articles')->where('id', $article)->exists(), 404);
            DB::table('help_articles')->where('id', $article)->update($data);
        }

        return redirect('/admin/knowledge-base');
    }
}
