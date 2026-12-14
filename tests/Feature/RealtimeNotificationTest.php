<?php

use App\Models\User;
use App\Notifications\SistemNotification;
use App\Services\RealtimeNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('realtime notification pulse detects new notifications and caches unchanged version', function () {
    $user = User::factory()->create([
        'level'     => 'Siswa',
        'is_active' => true,
        'status'    => 'aktif',
    ]);

    // Initial pulse
    $res1 = $this->actingAs($user)->getJson(route('notifikasi.lms.pulse'));
    $res1->assertOk()
        ->assertJsonPath('changed', true)
        ->assertJsonPath('unread_count', 0);

    $ver1 = $res1->json('ver');
    expect($ver1)->toBeGreaterThanOrEqual(1);

    // Subsequent pulse with same version returns changed=false (zero DB query fast path)
    $res2 = $this->actingAs($user)->getJson(route('notifikasi.lms.pulse', ['ver' => $ver1]));
    $res2->assertOk()
        ->assertJsonPath('changed', false)
        ->assertJsonPath('ver', $ver1);

    // Trigger a notification (e.g. materi baru / pembayaran / absensi)
    app(RealtimeNotificationService::class)->send(
        $user,
        new SistemNotification(
            type: 'materi_baru',
            title: 'Materi Baru: Aljabar Linear',
            message: 'Guru Budi mengunggah materi baru.',
            url: '/siswa/lms/1',
        )
    );

    // Pulse with old version immediately returns changed=true and the new notification
    $res3 = $this->actingAs($user)->getJson(route('notifikasi.lms.pulse', ['ver' => $ver1]));
    $res3->assertOk()
        ->assertJsonPath('changed', true)
        ->assertJsonPath('unread_count', 1)
        ->assertJsonPath('notifications.0.type', 'materi_baru')
        ->assertJsonPath('notifications.0.category', 'akademik')
        ->assertJsonPath('notifications.0.title', 'Materi Baru: Aljabar Linear');

    $ver2 = $res3->json('ver');
    expect($ver2)->toBeGreaterThan($ver1);

    // Mark all read resets unread_count and bumps version
    $markRes = $this->actingAs($user)->postJson(route('notifikasi.lms.tandai_semua'));
    $markRes->assertOk()->assertJsonPath('success', true);

    $res4 = $this->actingAs($user)->getJson(route('notifikasi.lms.pulse', ['ver' => $ver2]));
    $res4->assertOk()
        ->assertJsonPath('changed', true)
        ->assertJsonPath('unread_count', 0);
});
