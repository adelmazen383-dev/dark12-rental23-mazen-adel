# Technical Specification (`spec.md`) — Darak Platform Security, Architecture & Performance Hardening

**Project:** Darak Platform (`tower-rental` — `https://darak.thiqa.me`)  
**Mode:** (B) Full Audit & Phased Hardening of Existing Production Codebase  
**Tech Stack:** Laravel 12 (`v12.74.0`), PHP `8.4.28` (`argon2id`, `phpredis`, `gd` WebP, `imagick`), MySQL, Redis (`127.0.0.1:6379` active — `PONG`), Blade + Tailwind CSS  
**Expected Traffic Scale:** Medium-to-High (thousands of daily concurrent clients, investors & admins on single VPS with Redis-backed cache/rate-limits/queues & Cron worker — architected cleanly for future horizontal scaling)  
**Date:** 2026-11-30

---

## 1. Read-Only Pre-Spec Audit Findings (Current Gaps Identified)

| Audit Area | Current State in `tower-rental` | Target State (Production-Grade) |
| :--- | :--- | :--- |
| **1.1 Frontend Secret Keys** | ✅ Zero secret API keys in Blade/JS; VAPID private key rotated & stored only in `.env` (`0600`). | Keep 100% server-only + add Monthly Spending Limit reminder for external SMTP/API providers in deployment notes. |
| **1.2 DB Access / RLS** | MySQL engine (Postgres RLS N/A). Live DB user `thiqa@%` has `ALL PRIVILEGES ON thiqa.*`. | Enforce strict Laravel owner/tenant authorization & scoping on every query + document hosting-panel least-privilege MySQL grant recommendation. |
| **1.3 Server Validation** | Mostly hardened (`BookingController`, `WalletService`, `ContractController`, `InvoiceController`). | Audit remaining endpoints & add adversarial `price: 0` / `-5` / negative tampering test assertions. |
| **1.4 Rate Limiting Store** | Currently `CACHE_STORE=database` in live `.env` (single DB bottleneck) despite **Redis already running (`PONG`)** with `phpredis` installed! | Switch live `CACHE_STORE=redis` (namespaced `darak_cache_`) so all Rate Limiters are centralized, distributed, and atomic in Redis. |
| **1.5 `.env` & Git Hygiene** | `.env` was **never** committed (`git log` shows only `.env.example`). `.gitignore` blocks `.env*`. Old hardcoded VAPID key existed in historical commits (`a80ed21`..`cac5c40`) and was **already rotated live**. Default admin password still flagged. | Maintain strict `.gitignore`; confirm whether user wants Git history scrub + admin password rotation. |
| **2.1–2.5 Forgot Password** | ❌ Uses 6-digit OTP; returns `exists:users,email` error (**Email Enumeration**); runs DB + SMTP synchronously inside HTTP (**Timing Attack + blocking**); uses Bcrypt instead of Argon2id; no Cron purge. | ✅ Constant-time unified `200 OK` response (~30ms); **32-byte CSPRNG** (`bin2hex(random_bytes(32))`) reset link; `SHA-256` `token_hash` only; `15-min` TTL; single-use; **Redis Queue + Worker + Retry (3x backoff)**; **`Argon2id`** password hash; atomic revocation of ALL sessions + `remember_token`; scheduled Cron purge every 15m; dual Redis rate limits (`3/hr/email`, `10/hr/IP`). |
| **3.1 DB Indexes & `N+1`** | ❌ Missing composite/filter indexes on `bookings`, `apartments`, `conversations`, `messages`, `wallet_transactions`, `audit_logs`, `investors`, `rental_contracts`, `invoices`, `subscriptions`, `inspection_requests`. ❌ Confirmed `N+1` bugs: `$apt->images`/`$apt->videos` inside loops (ignoring eager-loaded `media`), `$c->unreadMessagesFor*Count()` inside chat loops, `$inv->apartments->count()` & `$inv->wallet` in admin loops, `$apt->investor->isAllowedToDisplayApartments()` in admin apartment loop. | ✅ Comprehensive composite index migration + eliminate ALL `N+1` queries via `media` collection filtering, `withCount(...)`, and proper eager loading (`with(...)`), verified via automated SQL query-count assertions. |
| **3.2 Pagination** | Mostly paginated (`10–25`), except ❌ `Client\ChatController::index` (`->get()`), chat message feeds (`->get()`), `Admin\ReportController::export` (`->get()` loading all rows in memory). | ✅ Paginate `Client\ChatController::index` (`paginate(20)`), bound chat message feeds (latest 100 + cursor load-older), stream CSV export in chunks (`lazyById(500)`). |
| **3.3 Image WebP & Lazy Load** | ❌ Uploaded apartment/receipt images saved raw uncompressed JPG/PNG (up to 10MB). ❌ Zero `<img>` tags have `loading="lazy"`. | ✅ `ImageOptimizationService` auto-resizes (max 1600px), strips EXIF metadata, and converts uploaded JPG/PNG to lightweight **WebP** (~75% smaller). Add `loading="lazy" decoding="async"` to all below-the-fold images. |
| **3.4 Static/Settings Caching** | ❌ `Setting::getValue()` queries MySQL on every call! `PlatformBankAccount::active()`, homepage available floors, and admin sidebar badge query DB on every request. | ✅ Redis-backed caching (`Cache::remember`) with automatic invalidation on write (`Setting::setValue`, bank account CRUD, apartment/investor updates). |
| **3.5 Skeleton Loading** | ❌ Async chat feeds, alert panels, and initial apartment media/cards lack shimmer Skeleton placeholders. | ✅ Add Tailwind CSS shimmer Skeleton Loading placeholders matching exact card/chat layout geometry with smooth hydration on load/fetch. |

---

## 2. Detailed Technical Design

### 2.1 Password Reset Architecture (Zero-Shortcut Security)
- **Table `password_reset_tokens`:**
  - `email` (PK / indexed), `token` (stores ONLY `hash('sha256', $rawToken)` — 64 hex chars), `expires_at` (`timestamp`, indexed), `created_at` (`timestamp`).
- **Endpoint `POST /password/send-otp` (and alias `POST /password/forgot`):**
  1. Validates email format ONLY (`required|email|max:255`) — **NO `exists:users,email`** rule!
  2. Checks dual Redis-backed Rate Limiters:
     - `pwd-reset:ip:{ip}` -> max **10 requests / 3600 seconds** (1 hour).
     - `pwd-reset:email:{sha256(lower(email))}` -> max **3 requests / 3600 seconds** (1 hour).
     - Exceeding either returns `429 Too Many Requests` (JSON) or unified rate-limit error.
  3. Immediately dispatches `ProcessPasswordResetRequestJob::dispatch($normalizedEmail, $request->ip())` onto the `emails` queue (Redis in production; sync/fake in test) — **zero DB user lookup and zero SMTP call in the HTTP request path!**
  4. Returns **unified `200 OK`** with identical message whether the email exists or not:
     - `"إذا كان هذا البريد الإلكتروني مسجلاً لدينا، فقد تم إرسال رابط إعادة تعيين كلمة المرور إليه (صالح لمدة 15 دقيقة)."`
     - Constant-time floor jitter/pad not needed beyond sub-millisecond dispatch because NO DB lookup or email call occurs on the request thread (~10–30ms identical for existing and non-existing emails!).
- **Async Worker `ProcessPasswordResetRequestJob`:**
  - Configured with `$tries = 3`, `$backoff = [10, 30, 60]`, `$timeout = 30`, queue `emails`.
  - Looks up `User` by normalized email; if absent or inactive, exits cleanly without error.
  - Generates `$rawToken = bin2hex(random_bytes(32))` (256-bit CSPRNG, 64 hex chars).
  - Stores `$tokenHash = hash('sha256', $rawToken)` with `expires_at = now()->addMinutes(15)` in `password_reset_tokens` (atomic `updateOrInsert`).
  - Applies dynamic `MailConfigService::apply()` and sends `PasswordResetLinkMail` containing the signed/raw reset URL: `route('password.verify', ['token' => $rawToken, 'email' => $user->email])`.
  - On transient SMTP failure, throws to trigger automatic Queue Worker retry with backoff.
- **Endpoint `GET /password/verify-otp` (and `/password/reset`) & `POST /password/reset`:**
  - Accepts `email`, `token` (64-hex string), `password` (`min:8|max:128|confirmed`).
  - Rate limited via Redis (`10 attempts / 15 min per email+IP`).
  - Computes `$incomingHash = hash('sha256', $token)`.
  - Inside `DB::transaction()` with `lockForUpdate()` on `password_reset_tokens`:
    - Verifies record exists, `!Carbon::parse($record->expires_at)->isPast()`, and `hash_equals($record->token, $incomingHash)`.
    - **Single-use:** Immediately deletes the `password_reset_tokens` row inside the transaction.
    - Updates user password hashed with **`Argon2id`** (`Hash::driver('argon2id')->make($validated['password'])`).
    - Rotates `$user->remember_token = Str::random(60)`.
    - **Global Session & Refresh Token Revocation:** Deletes ALL rows in `sessions` for `user_id = $user->id`, invalidates current session, and logs `password_reset_success`.
- **Automatic Expired-Token Cleanup:**
  - Artisan command `auth:purge-expired-tokens` deletes all rows where `expires_at < now()` or `created_at < now()->subMinutes(15)`.
  - Scheduled in `routes/console.php` via `Schedule::command('auth:purge-expired-tokens')->everyFifteenMinutes()`.

### 2.2 Authentication & Distributed Redis Rate Limiting
- **Password Hashing (`config/hashing.php`):**
  - Default driver set to `argon2id` (`memory: 65536`, `threads: 1`, `time: 4`, `verify: true`).
  - Transparent backward compatibility: Laravel's `HashManager` automatically verifies existing `$2y$` Bcrypt hashes on login and transparently rehashes them to `$argon2id$` on successful login (`Hash::needsRehash()`).
- **Distributed Redis Configuration (Production VPS):**
  - `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `REDIS_CLIENT=phpredis`, `REDIS_PREFIX=darak_prod_`.
  - All `RateLimiter` keys live in Redis automatically when `CACHE_STORE=redis` (Laravel uses the default cache store / `cache.limiter` = `redis`).
  - Rate limits:
    - Login (`POST /login`): max **5 failed attempts / 15 minutes** per `email|IP` (900s decay) + **20 req / 15 min per IP**.
    - Sign Up (`POST /investor/register`): max **5 req / hour per IP**.
    - Forgot Password (`POST /password/send-otp` & `/password/forgot`): max **3 req / hour per email** AND **10 req / hour per IP**.
    - Reset Submit (`POST /password/reset` & `/password/verify-otp`): max **10 req / 15 min per IP**.
- **Production Crontab (`thiqa` user on VPS):**
  - `* * * * * cd /home/thiqa/laravel-app && php artisan schedule:run >> /dev/null 2>&1`
  - Resilient Queue Worker: `* * * * * flock -n /tmp/darak-queue.lock php /home/thiqa/laravel-app/artisan queue:work redis --queue=emails,default --sleep=1 --tries=3 --backoff=10,30,60 --max-time=55 >> /home/thiqa/laravel-app/storage/logs/queue-worker.log 2>&1`

### 2.3 Database Indexes & Zero `N+1` Strategy
- **New Migration `2026_11_30_000001_add_performance_indexes_and_token_expiry.php`:**
  - `password_reset_tokens`: add `expires_at` nullable timestamp + index `prt_expires_idx(expires_at)`.
  - `investors`: index `investors_status_idx(status)`, `investors_user_id_idx(user_id)`.
  - `apartments`: composite `apt_visible_sort_idx(is_active, is_available, is_featured_on_homepage, homepage_order, floor_number)`, `apt_investor_active_idx(investor_id, is_active)`.
  - `apartment_media`: composite `apt_media_type_sort_idx(apartment_id, type, sort_order)`.
  - `bookings`: composite `bk_apt_status_dates_idx(apartment_id, status, checkin_date, checkout_date)`, `bk_status_created_idx(status, created_at)`, `bk_phone_idx(customer_phone)`, `bk_checkin_status_idx(status, reception_checked_in_at, reception_checked_out_at)`.
  - `booking_receipts`: composite `br_status_created_idx(status, created_at)`.
  - `subscriptions`: composite `sub_inv_status_end_idx(investor_id, status, end_date)`.
  - `wallet_transactions`: composite `wt_wallet_created_idx(wallet_id, created_at)`, `wt_type_created_idx(type, created_at)`.
  - `rental_contracts`: composite `rc_apt_status_dates_idx(apartment_id, status, start_date, end_date)`, `rc_inv_status_idx(investor_id, status)`.
  - `invoices`: composite `inv_investor_created_idx(investor_id, created_at)`, `inv_status_idx(status)`.
  - `conversations`: composite `conv_phone_lastmsg_idx(customer_phone, last_message_at)`, `conv_inv_lastmsg_idx(investor_id, last_message_at)`, `conv_apt_phone_status_idx(apartment_id, customer_phone, status)`.
  - `messages`: composite `msg_conv_unread_inv_idx(conversation_id, sender_type, is_read_by_investor)`, `msg_conv_unread_cust_idx(conversation_id, sender_type, is_read_by_customer)`, `msg_conv_unread_adm_idx(conversation_id, is_read_by_admin)`.
  - `inspection_requests`: composite `insp_status_created_idx(status, created_at)`.
  - `audit_logs`: composite `audit_action_created_idx(action, created_at)`.
  - `notification_logs`: composite `notif_created_idx(created_at)`.
- **`N+1` Elimination Targets:**
  - `Apartment` model accessors/helpers: when `media` relation is loaded, filter `$this->media` in-memory for cover image / images / videos instead of firing separate `images()`/`videos()` SQL queries inside loops!
  - `Conversation` model + Chat Controllers (Admin, Investor, Client): use `withCount([...])` for unread counters (`unread_for_admin_count`, `unread_for_investor_count`, `unread_for_customer_count`) and read precomputed attributes in `unreadMessagesFor*Count()`.
  - `Admin\ApartmentController::index`: eager load `['investor.wallet', 'investor.subscriptions', 'media']`.
  - `Admin\InvestorController::index`: eager load `['wallet', 'user']` + `withCount('apartments')`.
  - `Admin\ContractController::create` & `Admin\InvoiceController::create`: eager load `['wallet']`.
  - `routes/web.php` (`/sitemap.xml`): filter eager-loaded `media` instead of calling `$apt->images->first()` per apartment.

### 2.4 Pagination, Image WebP Optimization, Caching & Skeleton Loading
- **Pagination:**
  - `Client\ChatController::index`: change `->get()` to `->paginate(20)->withQueryString()`.
  - Chat polling APIs (`getMessages`): support `after_id` incremental fetch + cap initial payload to latest `100` messages (with `has_more` flag).
  - `Admin\ReportController::export`: stream response with `response()->streamDownload()` using `->lazyById(500)` (constant memory regardless of row count).
- **Image Optimization (`ImageOptimizationService`):**
  - Converts uploaded JPG/JPEG/PNG/WEBP images via PHP GD (`imagecreatefromstring` -> proportional downscale if width > `1600px` -> `imagewebp($dst, ..., 82)` -> saves `.webp` file; strips EXIF automatically).
  - Graceful fallback if non-image (e.g., PDF receipt) or tiny fake test image: preserves valid file safely without crashing.
  - Applied to `Investor\ApartmentController`, `Admin\ApartmentController`, and `Client\BookingController::uploadReceipt` (for image receipts; PDFs untouched).
  - Add `loading="lazy" decoding="async"` to all non-above-the-fold `<img>` tags across client, investor, and admin views.
- **Caching Layer:**
  - `Setting::getValue()` & `Setting::getAllCached()`: backed by `Cache::remember('darak:settings:all', 3600, ...)` and automatically busted on `Setting::setValue()`.
  - `PlatformBankAccount::activeCached()`: `Cache::remember('darak:bank_accounts:active', 1800, ...)` invalidated on save/delete.
  - Available homepage floors: cached for 120s (`darak:client:floors`), invalidated when apartments change.
  - Admin layout pending-investor badge count: cached for 60s (`darak:admin:pending_investors_count`), invalidated on investor register/approve/reject.
- **Skeleton Loading UI:**
  - Reusable shimmer skeleton component/utility (`animate-pulse`) rendered during async JS fetch/hydration on:
    - Client homepage apartment cards (image shimmer placeholder until loaded + filter transition skeleton).
    - Client/Investor/Admin chat message lists & live polling refresh.
    - Investor dashboard unread alerts panel.

---

## 3. Phased Implementation Plan (With Two-Way Review After Each Phase)

1. **Phase 1 — Password Reset Core (`Argon2id`, 32-Byte Hashed Tokens, Unified Constant-Time `200 OK`, Global Session Revocation & Cron Cleanup)**
2. **Phase 2 — Distributed Redis Rate Limiting (`3/hr/email`, `10/hr/IP`, `5/15m` Login) & Async Email Queue Job + Worker + Retry**
3. **Phase 3 — Database Indexes Migration, Zero `N+1` Query Fixes & Mandatory Pagination / Streaming Export**
4. **Phase 4 — WebP Image Optimization Service, `loading="lazy"`, Redis Caching Layer & Skeleton Loading UI**
5. **Phase 5 — Adversarial Security & Performance Test Suite (100-Request Rate-Limit Stress, Timing/Enumeration Parity, Token/Argon2id/Revocation, `N+1` Query Cap, Tampering, WebP) + Production Deployment, Live Redis/Cron Activation & Pre-Launch Checklist**

---

## 4. Decisions to Confirm Before Starting Phase 1

1. **Forgot Password UX Migration:** Replace the legacy 6-digit OTP reset flow with the **256-bit (`random_bytes(32)`) secure reset link** via email (matching Section 2.2 strictly)?
2. **Live Redis & Crontab Activation:** Enable `CACHE_STORE=redis` + `QUEUE_CONNECTION=redis` (namespaced `darak_prod_`) + `crontab` scheduler & queue worker on `191.218.161.215` during Phase 5 deployment?
3. **Admin Password & Git History:** Keep Git history as-is (since `.env` was never committed and the old VAPID key is already rotated & revoked), and should we also prompt/help you rotate the `admin@tower.com` password during deployment?
