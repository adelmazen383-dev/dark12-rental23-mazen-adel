<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\{User, Investor, Apartment, Wallet, WalletTransaction, Booking, AuditLog, Setting};
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Hash;

/**
 * SecurityHardeningTest
 * اختبارات الحماية الأمنية الشاملة لمنصة دَارِك
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $investorUser;
    protected Investor $investor;
    protected Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(); // runs DatabaseSeeder which creates admin, investor, apartments, etc.

        $this->admin        = User::where('email', 'admin@tower.com')->first();
        $this->investorUser = User::where('email', 'investor@tower.com')->first();
        $this->investor     = Investor::where('user_id', $this->investorUser->id)->first();
        $this->wallet       = Wallet::where('investor_id', $this->investor->id)->first();
    }

    // =========================================================
    // 1. أمان تسجيل الدخول – Login Rate Limiting
    // =========================================================

    public function test_login_rate_limiting_blocks_brute_force(): void
    {
        $throttleKey = 'brute@test.com|127.0.0.1';
        RateLimiter::clear($throttleKey);

        // 5 failed attempts
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email'    => 'brute@test.com',
                'password' => 'wrong_' . $i,
            ]);
        }

        // 6th attempt → blocked
        $response = $this->post('/login', [
            'email'    => 'brute@test.com',
            'password' => 'wrong_again',
        ]);

        $this->assertTrue(
            in_array($response->status(), [302, 429]),
            'Expected brute-force block but got status: ' . $response->status()
        );

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'security_brute_force_blocked',
        ]);
    }

    public function test_failed_login_is_logged_to_audit(): void
    {
        RateLimiter::clear('nobody@domain.com|127.0.0.1');

        $this->post('/login', [
            'email'    => 'nobody@domain.com',
            'password' => 'wrongpassword',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'security_failed_login',
        ]);
    }

    public function test_inactive_user_cannot_login(): void
    {
        $inactive = User::factory()->create([
            'email'     => 'inactive_sec@test.com',
            'password'  => Hash::make('Pass@1234'),
            'role'      => 'investor',
            'is_active' => false,
        ]);

        $this->post('/login', [
            'email'    => 'inactive_sec@test.com',
            'password' => 'Pass@1234',
        ]);

        $this->assertGuest();
    }

    // =========================================================
    // 2. أمان صفحات الأدمن – Admin Access Control
    // =========================================================

    public function test_guest_is_redirected_to_login_from_admin_pages(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_investor_gets_403_on_admin_pages_and_is_logged(): void
    {
        $response = $this->actingAs($this->investorUser)->get('/admin');
        $response->assertStatus(403);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'security_unauthorized_admin_access',
        ]);
    }

    public function test_admin_can_access_dashboard(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertStatus(200);
    }

    // =========================================================
    // 3. أمان صفحات المستثمر – Investor Access Control
    // =========================================================

    public function test_guest_is_redirected_to_login_from_investor_dashboard(): void
    {
        $this->get('/investor')->assertRedirect('/login');
    }

    public function test_investor_can_access_own_dashboard(): void
    {
        $this->actingAs($this->investorUser)->get('/investor')->assertStatus(200);
    }

    // =========================================================
    // 4. اختراق مسار الملفات – Storage Path Traversal
    // =========================================================

    public function test_storage_route_blocks_path_traversal_attempts(): void
    {
        $paths = [
            '../.env',
            '../../.env',
            '%2e%2e%2f.env',
            '..%2F..%2F.env',
        ];

        foreach ($paths as $path) {
            $response = $this->get('/storage/' . $path);
            $this->assertTrue(
                in_array($response->status(), [400, 403, 404]),
                "Path traversal not blocked for [{$path}] — got {$response->status()}"
            );
        }
    }

    public function test_storage_route_blocks_sensitive_extensions(): void
    {
        $files = [
            'database.sqlite',
            'config.php',
            'backup.sql',
            'secrets.json',
            'debug.log',
        ];

        foreach ($files as $file) {
            $response = $this->get('/storage/' . $file);
            $this->assertTrue(
                in_array($response->status(), [400, 403, 404]),
                "Sensitive file not blocked [{$file}] — got {$response->status()}"
            );
        }
    }

    // =========================================================
    // 5. رؤوس الأمان – Security Headers
    // =========================================================

    public function test_security_headers_present_on_homepage(): void
    {
        $response = $this->get('/');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-XSS-Protection', '1; mode=block');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_security_headers_present_on_login_page(): void
    {
        $response = $this->get('/login');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    // =========================================================
    // 6. سلامة المحفظة – Wallet Financial Integrity
    // =========================================================

    public function test_wallet_service_rejects_zero_deposit(): void
    {
        $service = new WalletService();
        $this->expectException(\InvalidArgumentException::class);
        $service->deposit($this->wallet, 0.0, 'Zero test');
    }

    public function test_wallet_service_prevents_negative_overdraft(): void
    {
        // Set balance lower than attempted deduction
        $this->wallet->update(['balance' => 50.00]);
        $this->wallet->refresh();

        $service = new WalletService();
        $this->expectException(\Exception::class);
        $service->deposit($this->wallet, -200.0, 'Overdraft test');
    }

    public function test_valid_wallet_deposit_succeeds(): void
    {
        $before  = (float) $this->wallet->fresh()->balance;
        $service = new WalletService();
        $service->deposit($this->wallet, 300.0, 'Security test deposit');

        $this->assertEquals($before + 300.0, (float) $this->wallet->fresh()->balance);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id'  => $this->wallet->id,
            'type'       => 'deposit',
            'amount'     => 300,
        ]);
    }

    public function test_wallet_refund_prevents_double_refund(): void
    {
        $apartment = Apartment::where('investor_id', $this->investor->id)->first();

        if (!$apartment) {
            $this->markTestSkipped('No apartment found for investor.');
        }

        $booking = Booking::create([
            'apartment_id'     => $apartment->id,
            'reference_number' => 'REF-SEC-DUP',
            'customer_name'    => 'اختبار',
            'customer_phone'   => '0500000000',
            'checkin_date'     => now()->addDay()->toDateString(),
            'checkout_date'    => now()->addDays(2)->toDateString(),
            'nights_count'     => 1,
            'daily_rate'       => 500,
            'total_amount'     => 500,
            'status'           => 'confirmed',
        ]);

        // Deduction
        WalletTransaction::create([
            'wallet_id'    => $this->wallet->id,
            'booking_id'   => $booking->id,
            'type'         => 'deduction',
            'amount'       => 150,
            'description'  => 'رسوم حجز #REF-SEC-DUP',
            'balance_after'=> 1000,
        ]);

        // Already refunded
        WalletTransaction::create([
            'wallet_id'    => $this->wallet->id,
            'booking_id'   => $booking->id,
            'type'         => 'refund',
            'amount'       => 150,
            'description'  => 'استرداد رسوم حجز #REF-SEC-DUP',
            'balance_after'=> 1150,
        ]);

        $service = new WalletService();
        $this->expectException(\Exception::class);
        $service->refundBookingFee($this->wallet, $booking);
    }

    // =========================================================
    // 7. وضع التصحيح – Debug Disabled in Production .env
    // =========================================================

    public function test_debug_mode_is_false_in_env_file(): void
    {
        $envContent = file_get_contents(base_path('.env'));
        $this->assertStringContainsString(
            'APP_DEBUG=false',
            $envContent,
            '.env يجب أن يحتوي على APP_DEBUG=false للبيئة الإنتاجية'
        );
    }

    // =========================================================
    // 8. كلمات المرور – Password Hashing
    // =========================================================

    public function test_passwords_are_bcrypt_hashed_not_plain_text(): void
    {
        $plain = 'SuperSecret@999';
        $user  = User::factory()->create(['password' => Hash::make($plain)]);

        $stored = User::find($user->id)->password;
        $this->assertNotEquals($plain, $stored, 'Password must not be stored as plain text');
        $this->assertTrue(Hash::check($plain, $stored), 'Password hash must be verifiable via Hash::check');
    }

    // =========================================================
    // 9. رسوم الحجز والعقد – Fee Configuration
    // =========================================================

    public function test_booking_fee_is_150_sar(): void
    {
        $fee = (float) Setting::getValue('booking_fee', 150);
        $this->assertEquals(150.0, $fee, 'رسوم الحجز يجب أن تكون 150 ريال');
    }

    public function test_contract_service_fee_is_100_sar(): void
    {
        $fee = (float) Setting::getValue('contract_service_fee', 100);
        $this->assertEquals(100.0, $fee, 'رسوم العقد يجب أن تكون 100 ريال');
    }

    // =========================================================
    // 10. المفتاح الخاص لـ VAPID – No Private Key Exposure
    // =========================================================

    public function test_vapid_private_key_not_in_api_response(): void
    {
        // The investor API exposes only the public key
        $response = $this->actingAs($this->investorUser)->get('/investor/api/vapid-key');

        if ($response->status() === 404) {
            $this->markTestSkipped('VAPID route not found.');
        }

        $content = $response->getContent();
        // The hardcoded fallback private key must never leak
        $this->assertStringNotContainsString(
            'SsMiYjafV9nyjHxHn38PLrVUFgb0fN',
            $content,
            'VAPID private key must not appear in API responses'
        );
    }

    // =========================================================
    // 11. CSRF – Token Protection on POST Forms
    // =========================================================

    public function test_post_to_login_with_valid_csrf_token_does_not_return_419(): void
    {
        // Laravel test client auto-injects CSRF — ensure normal post is not 419
        $response = $this->post('/login', [
            'email'    => 'admin@tower.com',
            'password' => 'wrongpass',
        ]);

        $this->assertNotEquals(419, $response->status(), 'CSRF token should be valid in test context');
    }

    // =========================================================
    // 12. تسجيل دخول الأدمن – Admin Login Flow
    // =========================================================

    public function test_correct_admin_credentials_redirect_to_dashboard(): void
    {
        RateLimiter::clear('admin@tower.com|127.0.0.1');

        $response = $this->post('/login', [
            'email'    => 'admin@tower.com',
            'password' => 'admin123',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
    }

    // =========================================================
    // 13. تسجيل المستثمر – Register Page Accessible
    // =========================================================

    public function test_investor_registration_page_loads(): void
    {
        $this->get('/investor/register')->assertStatus(200);
    }

    // =========================================================
    // 14. الواجهة الرئيسية – No Debug/Trace Leaked to Public
    // =========================================================

    public function test_homepage_does_not_leak_debug_info(): void
    {
        $response = $this->get('/');
        $content  = $response->getContent();

        $this->assertStringNotContainsString('APP_KEY', $content);
        $this->assertStringNotContainsString('DB_PASSWORD', $content);
        $this->assertStringNotContainsString('Stack trace', $content);
    }

    // =========================================================
    // 15. منع ثغرات IDOR – Insecure Direct Object References
    // =========================================================

    public function test_investor_cannot_create_contract_for_another_investors_apartment(): void
    {
        // Create another investor with an apartment
        $otherUser = User::factory()->create([
            'email' => 'other_investor@test.com',
            'role' => 'investor',
            'is_active' => true,
        ]);
        $otherInvestor = Investor::create([
            'user_id' => $otherUser->id,
            'full_name' => 'مستثمر آخر',
            'id_number' => '1099887766',
            'phone' => '0501112233',
            'whatsapp' => '0501112233',
            'bank_name' => 'الراجحي',
            'bank_account_name' => 'مستثمر آخر',
            'iban' => 'SA9988000000000000000000',
            'status' => 'approved',
        ]);
        $otherApartment = Apartment::create([
            'investor_id' => $otherInvestor->id,
            'apartment_number' => '999',
            'floor_number' => 9,
            'daily_price' => 500,
            'insurance_amount' => 300,
            'extra_fees' => 0,
            'checkin_time' => '14:00',
            'checkout_time' => '12:00',
            'is_available' => true,
            'is_active' => true,
        ]);

        // Attempt by $this->investorUser to attach otherInvestor's apartment
        $response = $this->actingAs($this->investorUser)->post('/investor/contracts', [
            'apartment_id' => $otherApartment->id,
            'unit_number' => '999',
            'floor_number' => 9,
            'tenant_name' => 'محمد',
            'tenant_national_id' => '1122334455',
            'tenant_phone' => '0501234567',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonths(1)->toDateString(),
            'rent_amount' => 5000,
            'insurance_amount' => 500,
            'payment_type' => 'monthly',
        ]);

        $response->assertStatus(403);
    }

    public function test_investor_cannot_issue_invoice_for_another_investors_contract(): void
    {
        $otherUser = User::factory()->create([
            'email' => 'other_inv2@test.com',
            'role' => 'investor',
            'is_active' => true,
        ]);
        $otherInvestor = Investor::create([
            'user_id' => $otherUser->id,
            'full_name' => 'مستثمر ثان',
            'id_number' => '1099887755',
            'phone' => '0501112244',
            'whatsapp' => '0501112244',
            'bank_name' => 'الراجحي',
            'bank_account_name' => 'مستثمر ثان',
            'iban' => 'SA9988000000000000000001',
            'status' => 'approved',
        ]);
        $otherContract = \App\Models\RentalContract::create([
            'contract_number' => 'CNT-OTHER-001',
            'investor_id' => $otherInvestor->id,
            'unit_number' => '777',
            'floor_number' => 7,
            'tenant_name' => 'علي',
            'tenant_national_id' => '1029384756',
            'tenant_phone' => '0555555555',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonths(6)->toDateString(),
            'rent_amount' => 12000,
            'insurance_amount' => 1000,
            'payment_type' => 'monthly',
            'status' => 'active',
        ]);

        // Attempt by $this->investorUser to link otherContract to their invoice
        $response = $this->actingAs($this->investorUser)->post('/investor/invoices', [
            'rental_contract_id' => $otherContract->id,
            'client_name' => 'علي',
            'issue_date' => now()->toDateString(),
            'items_desc' => ['إيجار'],
            'items_qty' => [1],
            'items_price' => [1000],
        ]);

        $response->assertStatus(403);
    }

    // =========================================================
    // 16. التحقق من صحة مدخلات الإعدادات – Settings Validation
    // =========================================================

    public function test_admin_settings_rejects_negative_financial_values(): void
    {
        $response = $this->actingAs($this->admin)->post('/admin/settings', [
            'booking_fee' => -150,
            'contract_service_fee' => -100,
        ]);

        $response->assertSessionHasErrors(['booking_fee', 'contract_service_fee']);
    }

    // =========================================================
    // 17. جدار الحماية ومراقبة الأنشطة المشبوهة – WAF & Monitoring
    // =========================================================

    public function test_waf_blocks_sqli_probe_and_logs_audit(): void
    {
        $response = $this->get('/?search=1+UNION+SELECT+*+FROM+users');
        $response->assertStatus(403);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'security_suspicious_request_blocked',
        ]);
    }

    public function test_waf_blocks_xss_probe_and_logs_audit(): void
    {
        $response = $this->get('/?q=%3Cscript%3Ealert(1)%3C/script%3E');
        $response->assertStatus(403);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'security_suspicious_request_blocked',
        ]);
    }

    public function test_waf_blocks_sensitive_file_probes(): void
    {
        foreach (['/.env', '/.git/HEAD', '/wp-login.php', '/composer.json', '/phpmyadmin'] as $probe) {
            $response = $this->get($probe);
            $this->assertContains(
                $response->status(),
                [403, 404],
                "Probe {$probe} must be blocked with 403/404, got {$response->status()}"
            );
            $this->assertEquals(403, $response->status(), "WAF should actively block {$probe} with 403");
        }
    }

    public function test_security_headers_include_csp_and_coop_and_hide_powered_by(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $this->assertNotEmpty($response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("object-src 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertNull($response->headers->get('X-Powered-By'));
    }

    // =========================================================
    // 18. منع هجمات SSRF وحماية مفاتيح VAPID السرية
    // =========================================================

    public function test_ssrf_push_endpoints_are_blocked_on_client_and_investor_apis(): void
    {
        $badEndpoints = [
            'http://127.0.0.1/admin',
            'https://169.254.169.254/latest/meta-data/',
            'https://evil-attacker.example.com/steal',
        ];

        foreach ($badEndpoints as $bad) {
            $clientRes = $this->postJson('/client/api/push-subscribe', [
                'endpoint' => $bad,
                'keys' => ['p256dh' => 'test_p256dh_key_value_123456', 'auth' => 'test_auth_1234'],
            ]);
            $clientRes->assertStatus(422);

            $invRes = $this->actingAs($this->investorUser)->postJson('/investor/api/push-subscribe', [
                'endpoint' => $bad,
                'keys' => ['p256dh' => 'test_p256dh_key_value_123456', 'auth' => 'test_auth_1234'],
            ]);
            $invRes->assertStatus(422);
        }

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'security_ssrf_push_endpoint_blocked',
        ]);
    }

    public function test_vapid_private_key_is_not_hardcoded_in_source_code(): void
    {
        $source = file_get_contents(app_path('Services/WebPushService.php'));
        $this->assertStringNotContainsString('DEFAULT_PRIVATE_KEY', $source);
        $this->assertStringNotContainsString('DEFAULT_PUBLIC_KEY', $source);
    }

    // =========================================================
    // 19. أمان الجلسات وإلغاء الحسابات الموقوفة وتشفير OTP
    // =========================================================

    public function test_deactivated_investor_session_is_terminated_immediately(): void
    {
        $this->investorUser->update(['is_active' => false]);

        $response = $this->actingAs($this->investorUser)->get('/investor');
        $response->assertRedirect('/login');
        $this->assertGuest();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'security_inactive_session_terminated',
        ]);
    }

    public function test_admin_pages_send_no_store_and_noindex_headers(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin');
        $response->assertStatus(200);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));
    }

    public function test_logout_rotates_remember_token(): void
    {
        $oldToken = 'initial_remember_token_1234567890abcdef';
        $this->investorUser->forceFill(['remember_token' => $oldToken])->save();

        $this->actingAs($this->investorUser)->post('/logout')->assertRedirect('/login');

        $this->investorUser->refresh();
        $this->assertNotEquals($oldToken, $this->investorUser->remember_token);
    }

    public function test_otp_is_hashed_and_burns_after_five_wrong_guesses(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $emailLower = strtolower($this->investorUser->email);
        RateLimiter::clear('pwd-reset:ip:127.0.0.1');
        RateLimiter::clear('pwd-reset:email:' . hash('sha256', $emailLower));
        RateLimiter::clear('pwd-reset-submit:ip:127.0.0.1');
        RateLimiter::clear('pwd-reset-submit:email:' . hash('sha256', $emailLower));

        $this->post('/password/forgot', ['email' => $this->investorUser->email])->assertStatus(200);

        $record = \Illuminate\Support\Facades\DB::table('password_reset_tokens')
            ->where('email', $this->investorUser->email)
            ->first();
        $this->assertNotNull($record);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $record->token, 'Reset token must be stored as a SHA-256 hash');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/password/reset', [
                'email' => $this->investorUser->email,
                'token' => str_repeat('a', 64),
                'password' => 'StrongPass2026!',
                'password_confirmation' => 'StrongPass2026!',
            ])->assertSessionHasErrors('token');
        }

        // 6th attempt must trigger rate-limit lockout (429 for JSON)
        $this->postJson('/password/reset', [
            'email' => $this->investorUser->email,
            'token' => str_repeat('a', 64),
            'password' => 'StrongPass2026!',
            'password_confirmation' => 'StrongPass2026!',
        ])->assertStatus(429);
    }

    // =========================================================
    // 20. التحقق الصارم من رفع الملفات والمبالغ المالية
    // =========================================================

    public function test_malicious_svg_or_php_receipt_upload_is_rejected(): void
    {
        $apartment = Apartment::firstOrFail();
        $booking = Booking::create([
            'apartment_id' => $apartment->id,
            'customer_name' => 'مختبر أمان',
            'customer_phone' => '0501234567',
            'checkin_date' => now()->addDays(60)->toDateString(),
            'checkout_date' => now()->addDays(62)->toDateString(),
            'nights_count' => 2,
            'daily_rate' => $apartment->daily_price,
            'total_amount' => $apartment->daily_price * 2,
            'status' => 'pending_payment',
        ]);

        $svgFile = \Illuminate\Http\UploadedFile::fake()->createWithContent(
            'exploit.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );

        $res = $this->post("/booking/{$booking->reference_number}/upload-receipt", [
            'receipt' => $svgFile,
        ]);
        $res->assertSessionHasErrors('receipt');
    }

    public function test_receipt_upload_blocked_when_booking_already_confirmed(): void
    {
        $apartment = Apartment::firstOrFail();
        $booking = Booking::create([
            'apartment_id' => $apartment->id,
            'customer_name' => 'عميل مؤكد',
            'customer_phone' => '0509998877',
            'checkin_date' => now()->addDays(70)->toDateString(),
            'checkout_date' => now()->addDays(72)->toDateString(),
            'nights_count' => 2,
            'daily_rate' => $apartment->daily_price,
            'total_amount' => $apartment->daily_price * 2,
            'status' => 'confirmed',
        ]);

        $validImg = \Illuminate\Http\UploadedFile::fake()->image('receipt.jpg');
        $res = $this->post("/booking/{$booking->reference_number}/upload-receipt", [
            'receipt' => $validImg,
        ]);
        $res->assertSessionHas('error');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'security_receipt_upload_invalid_status',
        ]);
    }

    public function test_storage_route_blocks_svg_html_and_private_investor_documents(): void
    {
        $this->get('/storage/evil.svg')->assertStatus(403);
        $this->get('/storage/evil.html')->assertStatus(403);
        $this->get('/storage/shell.php')->assertStatus(403);

        // Create a real file in public storage under investors/ids/ to simulate legacy doc
        $testRel = 'investors/ids/test_private_doc_check.jpg';
        \Illuminate\Support\Facades\Storage::disk('public')->put($testRel, 'fake-id-image-bytes');

        try {
            // Guest MUST be blocked (403)
            $this->get('/storage/' . $testRel)->assertStatus(403);
            // Investor MUST be blocked (403)
            $this->actingAs($this->investorUser)->get('/storage/' . $testRel)->assertStatus(403);
            // Admin is allowed (200)
            $this->actingAs($this->admin)->get('/storage/' . $testRel)->assertStatus(200);
        } finally {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($testRel);
        }
    }

    public function test_booking_ignores_client_tampered_price_and_calculates_server_side(): void
    {
        $apartment = Apartment::where('is_active', true)->where('is_available', true)->firstOrFail();
        $checkin = now()->addDays(80)->toDateString();
        $checkout = now()->addDays(83)->toDateString(); // 3 nights

        $res = $this->post("/apartments/{$apartment->id}/book", [
            'customer_name' => 'عميل تجربة السعر',
            'customer_phone' => '0551122334',
            'checkin_date' => $checkin,
            'checkout_date' => $checkout,
            // Malicious client-supplied price tampering fields:
            'daily_rate' => 1,
            'total_amount' => 1,
            'insurance_amount' => 0,
            'status' => 'confirmed',
        ]);
        $res->assertRedirect();

        $booking = Booking::where('customer_phone', '0551122334')->latest('id')->firstOrFail();
        $expectedTotal = ($apartment->daily_price * 3) + $apartment->insurance_amount + $apartment->extra_fees;

        $this->assertEquals(3, $booking->nights_count);
        $this->assertEquals((float) $apartment->daily_price, (float) $booking->daily_rate);
        $this->assertEquals((float) $expectedTotal, (float) $booking->total_amount);
        $this->assertEquals('pending_payment', $booking->status);
    }
}
