<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('requires authentication for help', function () {
    $this->get('/help')->assertRedirect('/login');
});
it('renders help for verified users', function () {
    $u = User::factory()->create();
    $this->actingAs($u)->get('/help')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Support/Help/Index'));
});
it('does not expose admin articles to buyers', function () {
    $u = User::factory()->create(['is_admin' => false]);
    $id = DB::table('help_articles')->where('audience', 'admin')->value('id');
    $this->actingAs($u)->get('/help/articles/'.$id)->assertNotFound();
    $this->postJson('/help/assistant', ['question' => 'Administrator support workflow'])->assertOk()->assertJsonMissing(['id' => $id]);
});
it('does not expose unpublished articles', function () {
    $u = User::factory()->create();
    $id = DB::table('help_articles')->where('audience', 'all')->value('id');
    DB::table('help_articles')->where('id', $id)->update(['published' => false]);
    $this->actingAs($u)->get('/help/articles/'.$id)->assertNotFound();
});
it('returns matching approved help articles', function () {
    $u = User::factory()->create();
    $this->actingAs($u)->postJson('/help/assistant', ['question' => 'replacement parts'])->assertOk()->assertJsonFragment(['title' => 'Search for replacement parts']);
});
it('restricts knowledge management to administrators', function () {
    $u = User::factory()->create(['is_admin' => false]);
    $this->actingAs($u)->get('/admin/knowledge-base')->assertForbidden();
    $this->post('/admin/knowledge-base', [])->assertForbidden();
});
it('allows administrators to publish help', function () {
    $u = User::factory()->create(['is_admin' => true]);
    $this->actingAs($u)->post('/admin/knowledge-base', ['title' => 'Test guidance', 'category' => 'Support', 'audience' => 'all', 'body' => 'Approved instructions', 'destination' => '/help', 'published' => true])->assertSessionHasErrors('destination');
    $this->post('/admin/knowledge-base', ['title' => 'Test guidance', 'category' => 'Support', 'audience' => 'all', 'body' => 'Approved instructions', 'destination' => '/support/tickets', 'published' => true])->assertRedirect('/admin/knowledge-base');
    $this->assertDatabaseHas('help_articles', ['title' => 'Test guidance', 'published' => true]);
});
