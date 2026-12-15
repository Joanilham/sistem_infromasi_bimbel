<?php

use App\Http\Middleware\CheckPermission;
use App\Models\MasterData\Kantor;
use App\Models\MasterData\Periode;
use App\Models\User;
use Illuminate\Http\Request;

test('admin without manage_rekapitulasi permission is forbidden from /admin/rekapitulasi', function () {
    $kantor = Kantor::create(['nama_kantor' => 'Kantor Uji', 'alamat' => 'Alamat']);
    $periode = Periode::create(['tahun_periode' => '2026/2027', 'is_active' => true]);

    $admin = User::factory()->create([
        'level' => 'Admin',
        'kantor_id' => $kantor->id,
        'periode_id' => $periode->id,
        'permissions' => ['view_dashboard'],
    ]);

    $response = $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->get(route('admin.rekapitulasi.index'));

    $response->assertRedirect(route('dashboard'));
    $response->assertSessionHasErrors('error');
});

test('admin with manage_rekapitulasi permission can access /admin/rekapitulasi', function () {
    $kantor = Kantor::create(['nama_kantor' => 'Kantor Uji', 'alamat' => 'Alamat']);
    $periode = Periode::create(['tahun_periode' => '2026/2027', 'is_active' => true]);

    $admin = User::factory()->create([
        'level' => 'Admin',
        'kantor_id' => $kantor->id,
        'periode_id' => $periode->id,
        'permissions' => ['manage_rekapitulasi'],
    ]);

    $response = $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->get(route('admin.rekapitulasi.index'));

    $response->assertStatus(200);
});

test('CheckPermission blocks view-only admin on non-store POST mutation routes', function () {
    $admin = User::factory()->create([
        'level' => 'Admin',
        'permissions' => ['view_pendaftaran'],
    ]);

    $this->actingAs($admin);

    $middleware = new CheckPermission();
    $request = Request::create('/admin/pendaftaran/1/verifikasi', 'POST');
    $request->headers->set('Accept', 'application/json');
    $route = new \Illuminate\Routing\Route('POST', '/admin/pendaftaran/{id}/verifikasi', ['as' => 'admin.pendaftaran.verifikasi']);
    $request->setRouteResolver(fn () => $route);

    $response = $middleware->handle($request, fn () => response('ok'), 'manage_pendaftaran');
    expect($response->getStatusCode())->toBe(403);
});

test('CheckPermission allows update-capable admin on non-store POST mutation routes', function () {
    $admin = User::factory()->create([
        'level' => 'Admin',
        'permissions' => ['update_pendaftaran'],
    ]);

    $this->actingAs($admin);

    $middleware = new CheckPermission();
    $request = Request::create('/admin/pendaftaran/1/verifikasi', 'POST');
    $route = new \Illuminate\Routing\Route('POST', '/admin/pendaftaran/{id}/verifikasi', ['as' => 'admin.pendaftaran.verifikasi']);
    $request->setRouteResolver(fn () => $route);

    $response = $middleware->handle($request, fn () => response('ok'), 'manage_pendaftaran');
    expect($response->getStatusCode())->toBe(200);
});
