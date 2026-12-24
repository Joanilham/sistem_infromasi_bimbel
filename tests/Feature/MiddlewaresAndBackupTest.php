<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Artisan;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\CameraPermissionHeaders;
use App\Models\User;
use App\Models\AuditLog;

beforeEach(function () {
    Storage::fake('local');

    $this->app['router']->get('/_test/role-middleware', function () {
        return 'ok';
    })->middleware(['web', RoleMiddleware::class . ':Siswa,Guru']);

    $this->app['router']->get('/_test/security-headers', function () {
        return 'ok';
    })->middleware(['web', SecurityHeaders::class]);

    $this->app['router']->get('/_test/camera-headers', function () {
        return 'ok';
    })->middleware(['web', CameraPermissionHeaders::class]);
});

// ── RoleMiddleware Tests ──

test('role middleware redirects guests to login', function () {
    $response = $this->get('/_test/role-middleware');
    $response->assertRedirect('login');
});

test('role middleware allows correct roles', function () {
    $user = User::factory()->create(['level' => 'Siswa']);
    
    $response = $this->actingAs($user)->get('/_test/role-middleware');
    $response->assertStatus(200);
    $response->assertSee('ok');
});

test('role middleware blocks incorrect roles and redirects to dashboard', function () {
    $user = User::factory()->create(['level' => 'Admin']);
    
    $response = $this->actingAs($user)->get('/_test/role-middleware');
    $response->assertRedirect(route('dashboard'));
    $response->assertSessionHasErrors(['error']);
});

// ── SecurityHeaders Tests ──

test('security headers are added and power headers removed', function () {
    $response = $this->get('/_test/security-headers');
    
    $response->assertStatus(200);
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    $response->assertHeader('X-XSS-Protection', '1; mode=block');
    $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    $response->assertHeader('Permissions-Policy', 'camera=(self), microphone=(self), geolocation=()');
    $response->assertHeader('Content-Security-Policy-Report-Only');
    
    // Ensure standard info headers are removed
    expect($response->headers->has('X-Powered-By'))->toBeFalse();
    expect($response->headers->has('Content-Security-Policy-Report-Only'))->toBeTrue();
});

test('security headers set hsts on https requests', function () {
    $response = $this->get('https://localhost/_test/security-headers');

    $response->assertStatus(200);
    $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

test('telegram webhook rejects invalid or missing secret token', function () {
    config()->set('services.telegram.webhook_secret', 'test-secret-token-123');

    $forbiddenResponse = $this->postJson('/api/telegram/webhook', [
        'message' => ['text' => '/ping', 'chat' => ['id' => 12345]],
    ]);
    $forbiddenResponse->assertStatus(403);

    $allowedResponse = $this->withHeaders([
        'X-Telegram-Bot-Api-Secret-Token' => 'test-secret-token-123',
    ])->postJson('/api/telegram/webhook', []);
    $allowedResponse->assertStatus(200);

    // Fail-closed in production when webhook_secret is blank (isolated from platform license middleware)
    config()->set('services.telegram.webhook_secret', '');
    $originalEnv = app()['env'];
    app()['env'] = 'production';
    try {
        $prodUnconfigured = $this->withoutMiddleware(\App\Http\Middleware\EnsurePlatformIntegrity::class)
            ->postJson('/api/telegram/webhook', []);
        $prodUnconfigured->assertStatus(403);
    } finally {
        app()['env'] = $originalEnv;
    }
});

test('platform integrity middleware returns 423 in production without active license', function () {
    // Paksa status "tidak berlisensi" di memori, agar hasil tes tidak bergantung pada
    // lisensi komputer yang menjalankan, tanpa menyentuh berkas lisensi atau server lisensi.
    $class = new ReflectionClass(\App\Support\Security\PlatformIntegrity::class);
    $verification = $class->getProperty('cachedVerification');
    $checkedAt = $class->getProperty('lastCheckedAt');
    $original = [$verification->getValue(), $checkedAt->getValue()];

    $verification->setValue(null, [
        'valid' => false,
        'reason' => 'Tidak berlisensi (tes)',
        'installation_id' => 'TEST-ID',
        'data' => null,
    ]);
    $checkedAt->setValue(null, time());

    $originalEnv = app()['env'];
    app()['env'] = 'production';
    try {
        $this->postJson('/api/telegram/webhook', [])
            ->assertStatus(423)
            ->assertJsonFragment([
                'status' => 'locked',
                'error'  => 'Platform License Inactive',
            ]);
    } finally {
        app()['env'] = $originalEnv;
        $verification->setValue(null, $original[0]);
        $checkedAt->setValue(null, $original[1]);
    }
});

test('restrict api access blocks postman in production without client key and enforces strict mode', function () {
    $middleware = new \App\Http\Middleware\RestrictApiAccess();
    config()->set('services.api_client.key', 'valid-client-key-999');
    config()->set('services.api_client.strict', false);

    $originalEnv = app()['env'];
    app()['env'] = 'production';

    try {
        $blockedRequest = \Illuminate\Http\Request::create('/api', 'GET', [], [], [], [
            'HTTP_USER_AGENT' => 'PostmanRuntime/7.39.0',
        ]);

        expect(fn () => $middleware->handle($blockedRequest, fn () => response('ok')))
            ->toThrow(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);

        $validRequest = \Illuminate\Http\Request::create('/api', 'GET', [], [], [], [
            'HTTP_USER_AGENT' => 'PostmanRuntime/7.39.0',
            'HTTP_X_CLIENT_KEY' => 'valid-client-key-999',
        ]);

        $response = $middleware->handle($validRequest, fn () => response('ok'));
        expect($response->getStatusCode())->toBe(200);

        // Strict mode blocks X-App-Access without valid X-Client-Key
        config()->set('services.api_client.strict', true);
        $strictBlocked = \Illuminate\Http\Request::create('/api', 'GET', [], [], [], [
            'HTTP_X_APP_ACCESS' => 'true',
        ]);

        expect(fn () => $middleware->handle($strictBlocked, fn () => response('ok')))
            ->toThrow(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
    } finally {
        app()['env'] = $originalEnv;
    }
});

// ── CameraPermissionHeaders Tests ──

test('camera permission headers are set correctly', function () {
    $response = $this->get('/_test/camera-headers');
    
    $response->assertStatus(200);
    $response->assertHeader('Permissions-Policy', 'camera=(self), microphone=(self), geolocation=()');
    $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
    $response->assertHeader('Cross-Origin-Embedder-Policy', 'unsafe-none');
    $response->assertHeader('Feature-Policy', "camera 'self'; microphone 'self'");
});

// ── BackupController Tests ──

test('backup controller index shows list of backups and settings', function () {
    $admin = User::factory()->create(['level' => 'Super Admin']);
    
    // Seed fake files
    Storage::put('backup_settings.json', json_encode([
        'backup_frequencies' => ['daily', 'weekly'],
        'backup_time'        => '03:30',
        'updated_at'         => '2026-05-19 12:00:00'
    ]));
    
    // Seed a fake sql backup
    Storage::put('backups/backup_daily_test.sql', 'SELECT 1;');
    
    $response = $this->actingAs($admin)->get(route('admin.backup.index'));
    
    $response->assertStatus(200);
    $response->assertSee('backup_daily_test.sql');
    $response->assertSee('03:30');
});

test('backup controller can save automatic backup settings', function () {
    $admin = User::factory()->create(['level' => 'Super Admin']);
    
    $response = $this->actingAs($admin)
        ->from(route('admin.backup.index'))
        ->post(route('admin.backup.toggle'), [
            'backup_frequencies' => ['daily', 'monthly'],
            'backup_time'        => '12:00',
        ]);
        
    $response->assertRedirect(route('admin.backup.index'));
    $response->assertSessionHas('success');
    
    // Assert settings file is updated
    expect(Storage::exists('backup_settings.json'))->toBeTrue();
    $settings = json_decode(Storage::get('backup_settings.json'), true);
    expect($settings['backup_frequencies'])->toBe(['daily', 'monthly']);
    expect($settings['backup_time'])->toBe('12:00');
});

test('backup controller trigger manual backup creation successfully', function () {
    $admin = User::factory()->create(['level' => 'Super Admin']);
    Artisan::shouldReceive('call')
        ->once()
        ->with('db:auto-backup', ['--force' => true, '--type' => 'manual'])
        ->andReturn(0);
        
    $response = $this->actingAs($admin)
        ->from(route('admin.backup.index'))
        ->post(route('admin.backup.create'));
        
    $response->assertRedirect(route('admin.backup.index'));
    $response->assertSessionHas('success');
});

test('backup controller can upload database backup', function () {
    $admin = User::factory()->create(['level' => 'Super Admin']);
    $file = \Illuminate\Http\UploadedFile::fake()->create('custom_backup.sql', 100);
    
    $response = $this->actingAs($admin)
        ->from(route('admin.backup.index'))
        ->post(route('admin.backup.upload'), [
            'backup_file' => $file
        ]);
        
    $response->assertRedirect(route('admin.backup.index'));
    $response->assertSessionHas('success');
    expect(Storage::exists('backups/custom_backup.sql'))->toBeTrue();
});

test('backup controller can download backup file', function () {
    $admin = User::factory()->create(['level' => 'Super Admin']);
    
    Storage::put('backups/download_test.sql', 'SELECT * FROM users;');

    $response = $this->actingAs($admin)->get(route('admin.backup.download', 'download_test.sql'));
    
    $response->assertStatus(200);
    $response->assertHeader('Content-Disposition', 'attachment; filename=download_test.sql');

    Storage::delete('backups/download_test.sql');
});

test('backup controller can delete backup file', function () {
    $admin = User::factory()->create(['level' => 'Super Admin']);
    Storage::put('backups/delete_test.sql', 'SELECT * FROM users;');
    
    $response = $this->actingAs($admin)
        ->from(route('admin.backup.index'))
        ->delete(route('admin.backup.destroy', 'delete_test.sql'));
        
    $response->assertRedirect(route('admin.backup.index'));
    $response->assertSessionHas('success');
    expect(Storage::exists('backups/delete_test.sql'))->toBeFalse();
});
