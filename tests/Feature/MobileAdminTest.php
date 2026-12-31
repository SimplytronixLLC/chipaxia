<?php

use App\Models\User;

it('requires authentication for mobile administration', function () {
    $this->get('/mobile-admin')->assertRedirect(route('login'));
});
it('denies non administrators', function () {
    $u = User::factory()->create();
    $this->actingAs($u)->get('/mobile-admin')->assertForbidden();
    $this->getJson('/mobile-admin/summary')->assertForbidden();
});
it('renders private mobile dashboard and live summary for administrators', function () {
    $u = User::factory()->create();
    $u->forceFill(['is_admin' => true])->save();
    $this->actingAs($u)->get('/mobile-admin')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertInertia(fn ($page) => $page->component('Admin/Mobile/Home'));
    $this->getJson('/mobile-admin/summary')->assertOk()->assertJsonStructure(['counts', 'quotations', 'orders', 'tickets', 'as_of']);
});

it('renders dedicated mobile modules for administrators', function () {
    $u = User::factory()->create();
    $u->forceFill(['is_admin' => true])->save();
    $this->actingAs($u);
    foreach (['rfqs', 'quotations', 'orders', 'buyers', 'vendors', 'finance', 'inventory', 'catalog', 'alternates', 'network', 'support', 'knowledge', 'erp', 'health', 'deliveries'] as $module) {
        $this->get('/mobile-admin/modules/'.$module)->assertOk()->assertInertia(fn ($page) => $page->component('Admin/Mobile/Module')->where('module', $module));
    } $this->get('/mobile-admin/modules/unknown')->assertNotFound();
});
it('protects mobile modules from non administrators', function () {
    $this->actingAs(User::factory()->create())->get('/mobile-admin/modules/rfqs')->assertForbidden();
});
