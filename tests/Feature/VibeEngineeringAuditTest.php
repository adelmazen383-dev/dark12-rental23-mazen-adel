<?php

namespace Tests\Feature;

use App\Jobs\ProcessPasswordResetRequestJob;
use App\Mail\PasswordResetLinkMail;
use App\Models\{Apartment, ApartmentMedia, Investor, Setting, User};
use App\Services\{ImageOptimizationService, PasswordResetService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Artisan, Cache, DB, Hash, Mail, Queue, RateLimiter, Storage};
use Tests\TestCase;

/**
 * VibeEngineeringAuditTest
 * Mandatory Adversarial Security, Architecture & Performance Verification Suite (Spec Section 4)
 */
class VibeEngineeringAuditTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $investorUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@tower.com')->firstOrFail();
        $this->investorUser = User::where('email', 'investor@tower.com')->firstOrFail();
    }

    // =========================================================================
    // TEST 1: Enumeration & Timing Parity (Async Queue Offload + Unified 200 OK)
    // =========================================================================

    public function test_forgot_password_unified_200_response_and_timing_parity(): void
    {
        Queue::fake();

        // Warmup request to eliminate cold-boot skew
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->postJson('/password/forgot', ['email' => 'warmup@example.com'])
            ->assertStatus(200);

        $existingTimes = [];
        $missingTimes = [];

        for ($i = 0; $i < 3; $i++) {
            $ipA = "10.1.0.{$i}";
            $t0 = hrtime(true);
            $resExisting = $this->withServerVariables(['REMOTE_ADDR' => $ipA])
                ->postJson('/password/forgot', ['email' => $this->investorUser->email]);
            $existingTimes[] = (hrtime(true) - $t0) / 1e6; // ms

            $ipB = "10.2.0.{$i}";
            $t1 = hrtime(true);
            $resMissing = $this->withServerVariables(['REMOTE_ADDR' => $ipB])
                ->postJson('/password/forgot', ['email' => "nonexistent_attacker_{$i}@example.com"]);
            $missingTimes[] = (hrtime(true) - $t1) / 1e6; // ms

            // Identical HTTP status (200) and byte-for-byte identical JSON response body
            $resExisting->assertStatus(200);
            $resMissing->assertStatus(200);
            $this->assertSame(
                $resExisting->getContent(),
                $resMissing->getContent(),
                'Response body must be byte-for-byte identical for existing vs non-existing emails'
            );
        }

        // Verify jobs were dispatched asynchronously to the `emails` queue
        Queue::assertPushedOn('emails', ProcessPasswordResetRequestJob::class);

        // Statistical timing parity check (async dispatch eliminates DB/SMTP timing leak)
        $avgExisting = array_sum($existingTimes) / count($existingTimes);
        $avgMissing = array_sum($missingTimes) / count($missingTimes);
        $deltaMs = abs($avgExisting - $avgMissing);

        $this->assertLessThan(
            80.0,
            $deltaMs,
            "Timing delta between existing ({$avgExisting}ms) and missing ({$avgMissing}ms) exceeded safe parity threshold"
        );
    }

    // =========================================================================
    // TEST 2: 100-Request Rate Limiter Stress Test (3/hr/email, 10/hr/IP, 5/15m Login)
    // =========================================================================

    public function test_rate_limiter_stress_test_100_consecutive_requests(): void
    {
        Queue::fake();

        // 2a. Forgot Password: 3/hr per email across different IPs
        $targetEmail = 'stress-email-limit@example.com';
        $emailAllowed = 0;
        $emailBlocked = 0;

        for ($i = 1; $i <= 10; $i++) {
            $res = $this->withServerVariables(['REMOTE_ADDR' => "192.168.10.{$i}"])
                ->postJson('/password/forgot', ['email' => $targetEmail]);
            if ($res->status() === 200) {
                $emailAllowed++;
            } elseif ($res->status() === 429) {
                $emailBlocked++;
            }
        }
        $this->assertSame(3, $emailAllowed, 'Forgot Password must allow exactly 3 requests/hour per email');
        $this->assertSame(7, $emailBlocked, 'Requests 4..10 for the same email must be rejected with 429');

        // 2b. Forgot Password: 100 consecutive requests from one IP across distinct emails -> max 10/hr per IP
        $ipAllowed = 0;
        $ipBlocked = 0;

        for ($i = 1; $i <= 100; $i++) {
            $res = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
                ->postJson('/password/forgot', ['email' => "enum_target_{$i}@example.com"]);
            if ($res->status() === 200) {
                $ipAllowed++;
            } elseif ($res->status() === 429) {
                $ipBlocked++;
            }
        }
        $this->assertSame(10, $ipAllowed, 'Forgot Password must allow exactly 10 requests/hour per IP');
        $this->assertSame(90, $ipBlocked, 'Remaining 90 of 100 consecutive requests from same IP must return 429');

        // 2c. Login: 100 consecutive failed attempts -> max 5 attempts / 15 min
        $loginBlocked = 0;
        for ($i = 1; $i <= 100; $i++) {
            $res = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.55'])
                ->postJson('/login', [
                    'email' => 'victim@tower.com',
                    'password' => "wrong_pass_{$i}",
                ]);
            if ($res->status() === 429) {
                $loginBlocked++;
            }
        }
        $this->assertSame(95, $loginBlocked, 'Login must block 95 of 100 consecutive brute-force attempts with 429 (5/15min)');
    }

    // =========================================================================
    // TEST 3: 32-Byte Token Hash, 15m TTL, Single-Use, Argon2id, Session Revocation & Cron Purge
    // =========================================================================

    public function test_token_hardening_argon2id_session_revocation_and_cron_cleanup(): void
    {
        Mail::fake();

        // Plant active attacker sessions & old remember_token
        $oldRemember = 'stale_attacker_remember_token_1234567890';
        $this->investorUser->forceFill(['remember_token' => $oldRemember])->save();

        DB::table('sessions')->insert([
            [
                'id' => 'attacker_session_1',
                'user_id' => $this->investorUser->id,
                'ip_address' => '203.0.113.99',
                'user_agent' => 'AttackerBrowser',
                'payload' => base64_encode('a:0:{}'),
                'last_activity' => time(),
            ],
            [
                'id' => 'attacker_session_2',
                'user_id' => $this->investorUser->id,
                'ip_address' => '203.0.113.100',
                'user_agent' => 'AttackerMobile',
                'payload' => base64_encode('a:0:{}'),
                'last_activity' => time(),
            ],
        ]);
        $this->assertEquals(2, DB::table('sessions')->where('user_id', $this->investorUser->id)->count());

        // Trigger async job directly (simulating queue worker execution)
        $job = new ProcessPasswordResetRequestJob($this->investorUser->email, '127.0.0.1');
        $this->assertSame(3, $job->tries);
        $this->assertSame([10, 30, 60], $job->backoff);
        $job->handle();

        // Capture raw 32-byte (64-hex) token from email
        $rawToken = null;
        Mail::assertSent(PasswordResetLinkMail::class, function (PasswordResetLinkMail $mail) use (&$rawToken) {
            $rawToken = $mail->rawToken;
            return $mail->ttlMinutes === 15;
        });

        $this->assertNotNull($rawToken);
        $this->assertSame(64, strlen($rawToken), 'Token must be 32 random bytes (64 hex chars)');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $rawToken);

        // Database must store ONLY SHA-256 hash + expires_at within 15 minutes
        $row = DB::table('password_reset_tokens')->where('email', $this->investorUser->email)->first();
        $this->assertNotNull($row);
        $this->assertNotSame($rawToken, $row->token, 'Plaintext token must NEVER be stored in DB');
        $this->assertSame(hash('sha256', $rawToken), $row->token);
        $this->assertNotNull($row->expires_at);

        // Execute password reset
        $resetRes = $this->postJson('/password/reset', [
            'email' => $this->investorUser->email,
            'token' => $rawToken,
            'password' => 'UltraSecureArgon2026!',
            'password_confirmation' => 'UltraSecureArgon2026!',
        ]);
        $resetRes->assertStatus(200);

        // Verify Argon2id hash, remember_token rotation, and global session revocation
        $this->investorUser->refresh();
        $this->assertStringStartsWith('$argon2id$', $this->investorUser->password, 'Password must be hashed with Argon2id');
        $this->assertTrue(Hash::check('UltraSecureArgon2026!', $this->investorUser->password));
        $this->assertNotSame($oldRemember, $this->investorUser->remember_token);
        $this->assertEquals(0, DB::table('sessions')->where('user_id', $this->investorUser->id)->count(), 'ALL active sessions must be revoked globally');

        // Replay attack with exact same token must FAIL (strict single-use)
        $replayRes = $this->postJson('/password/reset', [
            'email' => $this->investorUser->email,
            'token' => $rawToken,
            'password' => 'HijackedPass2026!',
            'password_confirmation' => 'HijackedPass2026!',
        ]);
        $replayRes->assertStatus(422);

        // Expired token (>15m) must be rejected & purged by Cron command
        $expiredRaw = PasswordResetService::generateRawToken();
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $this->investorUser->email],
            [
                'token' => PasswordResetService::hashToken($expiredRaw),
                'expires_at' => now()->subMinute(),
                'created_at' => now()->subMinutes(16),
            ]
        );
        $this->assertNull(PasswordResetService::verifyAndConsumeToken($this->investorUser->email, $expiredRaw, 'AnotherPass123!'));

        // Insert another expired token and test scheduled Cron purge command
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'expired_cron_test@example.com'],
            [
                'token' => hash('sha256', 'dead'),
                'expires_at' => now()->subMinutes(5),
                'created_at' => now()->subMinutes(20),
            ]
        );
        Artisan::call('auth:purge-expired-tokens');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'expired_cron_test@example.com']);
    }

    public function test_legacy_bcrypt_user_is_transparently_upgraded_to_argon2id_on_login(): void
    {
        $legacyUser = User::factory()->create([
            'email' => 'legacy_bcrypt@tower.com',
            'password' => 'TemporaryPass2026!',
            'role' => 'admin',
            'is_active' => true,
        ]);

        // Simulate an existing production MySQL user whose password was stored with legacy Bcrypt ($2y$)
        $bcryptHash = Hash::driver('bcrypt')->make('LegacyPass2026!');
        DB::table('users')->where('id', $legacyUser->id)->update(['password' => $bcryptHash]);
        $legacyUser->refresh();
        $this->assertStringStartsWith('$2y$', $legacyUser->password);

        $this->post('/login', [
            'email' => 'legacy_bcrypt@tower.com',
            'password' => 'LegacyPass2026!',
        ])->assertRedirect('/admin');

        $legacyUser->refresh();
        $this->assertStringStartsWith('$argon2id$', $legacyUser->password, 'Legacy Bcrypt user must be transparently rehashed to Argon2id on login');
    }

    // =========================================================================
    // TEST 4: Server-Side Validation & Direct API Tampering Rejection
    // =========================================================================

    public function test_direct_api_price_tampering_zero_and_negative_is_rejected(): void
    {
        // Attempt creating apartment with negative daily_price (-5)
        $negRes = $this->actingAs($this->admin)->postJson('/admin/apartments', [
            'investor_id' => $this->investorUser->investor->id,
            'apartment_number' => '888',
            'floor_number' => 8,
            'rooms_count' => 2,
            'living_rooms_count' => 1,
            'bathrooms_count' => 1,
            'daily_price' => -5,
            'insurance_amount' => -10,
            'checkin_time' => '14:00',
            'checkout_time' => '12:00',
        ]);
        $negRes->assertStatus(422)->assertJsonValidationErrors(['daily_price', 'insurance_amount']);

        // Attempt booking with tampered price: 0 and status: confirmed
        $apt = Apartment::where('is_active', true)->where('is_available', true)->firstOrFail();
        $this->post("/apartments/{$apt->id}/book", [
            'customer_name' => 'مختبر تلاعب السعر',
            'customer_phone' => '0590001122',
            'checkin_date' => now()->addDays(95)->toDateString(),
            'checkout_date' => now()->addDays(97)->toDateString(),
            'daily_rate' => 0,
            'total_amount' => -500,
            'status' => 'confirmed',
        ])->assertRedirect();

        $booking = \App\Models\Booking::where('customer_phone', '0590001122')->latest('id')->firstOrFail();
        $this->assertGreaterThan(0, (float) $booking->total_amount);
        $this->assertEquals((float) $apt->daily_price, (float) $booking->daily_rate);
        $this->assertSame('pending_payment', $booking->status);
    }

    // =========================================================================
    // TEST 5: Zero N+1 Queries, Caching & Pagination Verification
    // =========================================================================

    public function test_homepage_zero_n_plus_1_and_settings_cache(): void
    {
        // Add 6 more apartments with media to prove query count does NOT scale linearly (N+1)
        $investor = $this->investorUser->investor;
        for ($i = 1; $i <= 6; $i++) {
            $apt = Apartment::create([
                'investor_id' => $investor->id,
                'apartment_number' => 'P' . (500 + $i),
                'floor_number' => 5,
                'rooms_count' => 2,
                'living_rooms_count' => 1,
                'bathrooms_count' => 1,
                'daily_price' => 450,
                'insurance_amount' => 200,
                'extra_fees' => 0,
                'checkin_time' => '14:00',
                'checkout_time' => '12:00',
                'is_available' => true,
                'is_active' => true,
                'admin_approved_override' => true,
            ]);
            ApartmentMedia::create([
                'apartment_id' => $apt->id,
                'type' => 'image',
                'file_path' => "apartments/images/test_{$i}.webp",
                'sort_order' => 0,
            ]);
        }

        // Warm caches first
        $this->get('/')->assertStatus(200);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $res = $this->get('/');
        $res->assertStatus(200);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // With 7+ apartments, zero N+1 means total homepage queries stay strictly bounded (<= 8 queries, NOT 20+!)
        $mediaQueries = collect($queries)->filter(fn ($q) => str_contains($q['query'], 'apartment_media'))->count();
        $this->assertLessThanOrEqual(1, $mediaQueries, 'Expected at most 1 eager-loaded apartment_media query (zero N+1)');

        // Verify Setting::getValue() hits Cache (0 SQL queries on second read) and busts on write
        Setting::clearCache();
        Setting::setValue('site_name', 'منصة دارك السريعة');
        $this->assertSame('منصة دارك السريعة', Setting::getValue('site_name')); // primes cache

        DB::flushQueryLog();
        DB::enableQueryLog();
        $cachedVal = Setting::getValue('site_name');
        $settingQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame('منصة دارك السريعة', $cachedVal);
        $this->assertSame(0, $settingQueries, 'Setting::getValue() must be served from cache with 0 DB queries');
    }

    // =========================================================================
    // TEST 6: Automatic WebP Optimization, Lazy Loading & Skeleton Loading UI
    // =========================================================================

    public function test_image_optimization_converts_to_webp_and_homepage_has_lazy_and_skeletons(): void
    {
        Storage::fake('public');

        // Create a real oversized JPEG image (2200x1200) via UploadedFile::fake()->image()
        $uploaded = UploadedFile::fake()->image('huge_room_photo.jpg', 2200, 1200);
        $storedPath = ImageOptimizationService::storeOptimized($uploaded, 'apartments/images', 'public', 1600, 82);

        $this->assertStringEndsWith('.webp', $storedPath, 'Uploaded JPEG must be automatically converted to WebP');
        Storage::disk('public')->assertExists($storedPath);

        $bytes = Storage::disk('public')->get($storedPath);
        $this->assertStringStartsWith('RIFF', $bytes);
        $this->assertSame('WEBP', substr($bytes, 8, 4), 'Stored file must be a genuine WebP binary');

        // Verify dimensions were downscaled to max 1600px wide
        $img = @imagecreatefromstring($bytes);
        $this->assertNotFalse($img);
        $this->assertLessThanOrEqual(1600, imagesx($img));
        imagedestroy($img);

        // Verify homepage includes lazy loading & skeleton loading placeholders
        $html = $this->get('/')->assertStatus(200)->getContent();
        $this->assertStringContainsString('loading="lazy"', $html);
        $this->assertStringContainsString('apartmentsSkeletonGrid', $html);
        $this->assertStringContainsString('animate-pulse', $html);
    }

    // =========================================================================
    // TEST 7: Investor Flexible Media-Only Upload, Full Edit & Delete (+ Anti-IDOR)
    // =========================================================================

    public function test_investor_can_create_apartment_with_media_only_edit_all_fields_and_delete_with_idor_protection(): void
    {
        Storage::fake('public');

        // 1. Create apartment with ONLY an image (no number, floor, price, or rooms supplied)
        $photo1 = UploadedFile::fake()->image('apt_only_photo.jpg', 1200, 800);
        $createRes = $this->actingAs($this->investorUser)->post('/investor/apartments', [
            'images' => [$photo1],
        ]);
        $createRes->assertRedirect('/investor/apartments');

        $apt = Apartment::where('investor_id', $this->investorUser->investor->id)->latest('id')->firstOrFail();
        $this->assertNotEmpty($apt->apartment_number);
        $this->assertEquals(1, $apt->floor_number);
        $this->assertEquals(1, $apt->media()->count());
        $mediaPath = $apt->media()->first()->file_path;
        $this->assertStringEndsWith('.webp', $mediaPath);
        Storage::disk('public')->assertExists($mediaPath);

        // 2. Edit EVERY field of the apartment + upload another photo directly on update
        $photo2 = UploadedFile::fake()->image('apt_edit_photo.png', 900, 600);
        $updateRes = $this->actingAs($this->investorUser)->put("/investor/apartments/{$apt->id}", [
            'apartment_number' => '777',
            'floor_number' => 7,
            'rooms_count' => 3,
            'living_rooms_count' => 2,
            'bathrooms_count' => 2,
            'view_type' => 'إطلالة بحرية بانورامية',
            'features' => 'واي فاي، موقف خاص، دخول ذكي',
            'description' => 'وصف معدل بالكامل',
            'daily_price' => 650,
            'insurance_amount' => 400,
            'extra_fees' => 75,
            'extra_fees_description' => 'تنظيف',
            'checkin_time' => '15:00',
            'checkout_time' => '11:00',
            'is_available' => '1',
            'images' => [$photo2],
        ]);
        $updateRes->assertRedirect('/investor/apartments');

        $apt->refresh();
        $this->assertSame('777', $apt->apartment_number);
        $this->assertEquals(7, $apt->floor_number);
        $this->assertEquals(3, $apt->rooms_count);
        $this->assertEquals(2, $apt->living_rooms_count);
        $this->assertEquals(2, $apt->bathrooms_count);
        $this->assertEquals(650.0, (float) $apt->daily_price);
        $this->assertEquals(400.0, (float) $apt->insurance_amount);
        $this->assertEquals(75.0, (float) $apt->extra_fees);
        $this->assertSame('تنظيف', $apt->extra_fees_description);
        $this->assertEquals(2, $apt->media()->count());

        // 3. Anti-IDOR: Another investor CANNOT edit or delete this apartment
        $otherUser = User::factory()->create(['email' => 'other_inv_del@test.com', 'role' => 'investor', 'is_active' => true]);
        Investor::create([
            'user_id' => $otherUser->id,
            'full_name' => 'مستثمر آخر',
            'id_number' => '1011223344',
            'phone' => '0551112222',
            'whatsapp' => '0551112222',
            'status' => 'approved',
        ]);
        $this->actingAs($otherUser)->put("/investor/apartments/{$apt->id}", ['daily_price' => 1])->assertStatus(403);
        $this->actingAs($otherUser)->delete("/investor/apartments/{$apt->id}")->assertStatus(403);
        $this->assertDatabaseHas('apartments', ['id' => $apt->id]);

        // 4. Owner deletes the apartment completely -> DB row & media files removed
        $delRes = $this->actingAs($this->investorUser)->delete("/investor/apartments/{$apt->id}");
        $delRes->assertRedirect('/investor/apartments');
        $this->assertDatabaseMissing('apartments', ['id' => $apt->id]);
        Storage::disk('public')->assertMissing($mediaPath);
    }

    public function test_video_only_apartment_renders_video_preview_instead_of_default_placeholder_card(): void
    {
        $investor = $this->investorUser->investor;
        $videoApt = Apartment::create([
            'investor_id' => $investor->id,
            'apartment_number' => 'V901',
            'floor_number' => 9,
            'rooms_count' => 1,
            'living_rooms_count' => 1,
            'bathrooms_count' => 1,
            'daily_price' => 350,
            'insurance_amount' => 100,
            'extra_fees' => 0,
            'checkin_time' => '14:00',
            'checkout_time' => '12:00',
            'is_available' => true,
            'is_active' => true,
            'admin_approved_override' => true,
        ]);

        ApartmentMedia::create([
            'apartment_id' => $videoApt->id,
            'type' => 'video',
            'file_path' => 'apartments/videos/tour_v901.mp4',
            'sort_order' => 99,
        ]);

        // Client homepage card must show zero-socket video poster extractor (no idle <video> socket starvation) and direct popup video modal trigger
        $homeHtml = $this->get('/')->assertStatus(200)->getContent();
        $this->assertStringContainsString('data-video-thumb="', $homeHtml);
        $this->assertStringContainsString('apartments/videos/tour_v901.mp4', $homeHtml);
        $this->assertStringContainsString('DarakVideoThumbQueue', $homeHtml);
        $this->assertStringNotContainsString('loop playsinline autoplay', $homeHtml);
        $this->assertStringContainsString('openCardVideoModal(this)', $homeHtml);
        $this->assertStringContainsString('id="cardVideoModal"', $homeHtml);

        // Client apartment detail page must show video player and NOT render the default SVG fallback card
        $showHtml = $this->get("/apartments/{$videoApt->id}")->assertStatus(200)->getContent();
        $this->assertStringContainsString('apartments/videos/tour_v901.mp4', $showHtml);
        $this->assertStringNotContainsString('images/apartment-default.svg', $showHtml);
    }
}
