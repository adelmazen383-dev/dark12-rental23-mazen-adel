<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\{User, Investor, Apartment, ApartmentMedia, Wallet};
use App\Services\{AuditService, NotificationService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

class InvestorRegisterController extends Controller
{
    public function showRegistrationForm()
    {
        // When explicitly choosing to register a new investor account, log out any existing session so they can enter their own credentials cleanly
        if (Auth::check()) {
            Auth::logout();
            request()->session()->invalidate();
            request()->session()->regenerateToken();
        }

        return view('auth.investor-register');
    }

    public function register(Request $request)
    {
        // Security: Rate limiting per IP to prevent spam signups
        $throttleKey = 'register-investor:' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()->withInput()->withErrors([
                'email' => "تم تجاوز الحد المسموح به لمحاولات التسجيل لأسباب أمنية. يرجى المحاولة بعد {$seconds} ثانية.",
            ]);
        }
        RateLimiter::hit($throttleKey, 3600);

        $validated = $request->validate([
            // Account info
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|max:128|confirmed',
            // Investor info
            'full_name' => 'required|string|max:255',
            'id_number' => 'required|string|max:20',
            'id_image' => 'nullable|file|mimes:jpeg,png,jpg,webp,pdf|mimetypes:image/jpeg,image/png,image/webp,application/pdf|max:10240',
            'phone' => 'required|string|max:20',
            'whatsapp' => 'required|string|max:20',
            // Bank info
            'bank_name' => 'required|string|max:100',
            'bank_account_name' => 'required|string|max:255',
            'iban' => 'required|string|max:34',
            // Tourism license
            'license_number' => 'required|string|max:50',
            'license_name' => 'required|string|max:255',
            'license_image' => 'nullable|file|mimes:jpeg,png,jpg,webp,pdf|mimetypes:image/jpeg,image/png,image/webp,application/pdf|max:10240',
            // Initial Apartment info
            'apartment_number' => 'required|string|max:10',
            'floor_number' => 'required|integer|min:1|max:200',
            'description' => 'nullable|string|max:5000',
            'rooms_count' => 'required|integer|min:1|max:50',
            'living_rooms_count' => 'required|integer|min:0|max:20',
            'bathrooms_count' => 'required|integer|min:1|max:20',
            'view_type' => 'nullable|string|max:100',
            'features' => 'nullable|string|max:2000',
            'daily_price' => 'required|numeric|min:0|max:1000000',
            'insurance_amount' => 'required|numeric|min:0|max:1000000',
            'extra_fees' => 'nullable|numeric|min:0|max:1000000',
            'checkin_time' => 'required|string|max:20',
            'checkout_time' => 'required|string|max:20',
            'apartment_images' => 'nullable|array|max:15',
            'apartment_images.*' => 'nullable|file|mimes:jpeg,png,jpg,webp|mimetypes:image/jpeg,image/png,image/webp|max:10240',
            'apartment_video' => 'nullable|file|mimes:mp4,mov,avi,webm|mimetypes:video/mp4,video/quicktime,video/x-msvideo,video/webm|max:51200',
        ], [
            'required' => 'حقل :attribute مطلوب.',
            'unique' => ':attribute مسجل مسبقاً في النظام.',
            'confirmed' => 'تأكيد كلمة المرور غير متطابق.',
            'mimes' => 'صيغة الملف غير مدعومة.',
        ]);

        $investor = DB::transaction(function () use ($request, $validated) {
            // 1. Create User
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => 'investor',
                'is_active' => true,
                'phone' => $validated['phone'],
            ]);

            // 2. Upload Private Investor Documents safely to private 'local' disk (optimized WebP for images, NEVER public webroot)
            $idImagePath = 'investors/ids/id_doc.png';
            if ($request->hasFile('id_image')) {
                try {
                    Storage::disk('local')->makeDirectory('investors/ids');
                    $idImagePath = \App\Services\ImageOptimizationService::storeOptimized($request->file('id_image'), 'investors/ids', 'local');
                } catch (\Throwable $e) {
                    Log::warning('id_image storage error: ' . $e->getMessage());
                }
            }

            $licenseImagePath = 'investors/licenses/license_doc.png';
            if ($request->hasFile('license_image')) {
                try {
                    Storage::disk('local')->makeDirectory('investors/licenses');
                    $licenseImagePath = \App\Services\ImageOptimizationService::storeOptimized($request->file('license_image'), 'investors/licenses', 'local');
                } catch (\Throwable $e) {
                    Log::warning('license_image storage error: ' . $e->getMessage());
                }
            }

            // 3. Create Investor
            $investor = Investor::create([
                'user_id' => $user->id,
                'full_name' => $validated['full_name'],
                'id_number' => $validated['id_number'],
                'id_image' => $idImagePath,
                'phone' => $validated['phone'],
                'whatsapp' => $validated['whatsapp'],
                'bank_name' => $validated['bank_name'],
                'bank_account_name' => $validated['bank_account_name'],
                'iban' => $validated['iban'],
                'license_number' => $validated['license_number'],
                'license_name' => $validated['license_name'],
                'license_image' => $licenseImagePath,
                'status' => 'pending',
            ]);

            // 4. Create Wallet
            Wallet::firstOrCreate(
                ['investor_id' => $investor->id],
                ['balance' => 0.00]
            );

            // 5. Create Initial Apartment (inactive until investor approved)
            $apartment = Apartment::create([
                'investor_id' => $investor->id,
                'apartment_number' => $validated['apartment_number'],
                'floor_number' => $validated['floor_number'],
                'description' => $validated['description'] ?? '',
                'rooms_count' => $validated['rooms_count'],
                'living_rooms_count' => $validated['living_rooms_count'],
                'bathrooms_count' => $validated['bathrooms_count'],
                'view_type' => $validated['view_type'] ?? '',
                'features' => $validated['features'] ?? '',
                'daily_price' => $validated['daily_price'],
                'insurance_amount' => $validated['insurance_amount'],
                'extra_fees' => $validated['extra_fees'] ?? 0,
                'checkin_time' => $validated['checkin_time'],
                'checkout_time' => $validated['checkout_time'],
                'is_available' => true,
                'is_active' => false, // Will become active after admin approval
            ]);

            // Upload Apartment Images safely
            if ($request->hasFile('apartment_images')) {
                try { Storage::disk('public')->makeDirectory('apartments/images'); } catch (\Throwable) {}
                foreach ($request->file('apartment_images') as $index => $image) {
                    try {
                        $imagePath = \App\Services\ImageOptimizationService::storeOptimized($image, 'apartments/images', 'public');
                        ApartmentMedia::create([
                            'apartment_id' => $apartment->id,
                            'type' => 'image',
                            'file_path' => $imagePath,
                            'sort_order' => $index,
                        ]);
                    } catch (\Throwable $e) {
                        Log::warning('apartment_image storage error: ' . $e->getMessage());
                    }
                }
            }

            // Upload Apartment Video safely
            if ($request->hasFile('apartment_video')) {
                try {
                    $videoPath = $request->file('apartment_video')->store('apartments/videos', 'public');
                    ApartmentMedia::create([
                        'apartment_id' => $apartment->id,
                        'type' => 'video',
                        'file_path' => $videoPath,
                        'sort_order' => 99,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('apartment_video storage error: ' . $e->getMessage());
                }
            }

            try {
                AuditService::log('investor_registered', $investor, null, ['investor_id' => $investor->id, 'name' => $investor->full_name]);
            } catch (\Throwable $e) {
                Log::warning('Audit log error during registration: ' . $e->getMessage());
            }

            return $investor;
        });

        // Notify Admin via WhatsApp & WebPush safely
        try {
            NotificationService::sendWhatsApp(
                \App\Models\Setting::getValue('admin_whatsapp', '0500000000'),
                "🏢 طلب تسجيل مستثمر جديد\nالاسم: {$investor->full_name}\nالجوال: {$investor->phone}\nرقم الشقة: {$request->apartment_number}\nيرجى مراجعة الطلب والترخيص في لوحة الإدارة.",
                'admin',
                'investor',
                $investor->id
            );

            \App\Services\WebPushService::sendToAdmins(
                "🏢 طلب تسجيل مستثمر جديد: {$investor->full_name}",
                "شقة {$request->apartment_number} | الجوال: {$investor->phone} — بانتظار المراجعة",
                route('admin.investors.show', $investor->id),
                'admin-investor-new-' . $investor->id
            );
        } catch (\Throwable $e) {
            Log::warning('Admin registration notification error: ' . $e->getMessage());
        }

        return redirect()->route('login')->with('success', 'تم تقديم طلب التسجيل بنجاح! طلبك الآن قيد المراجعة والتدقيق لدى إدارة البرج، وسيتم إشعارك فور الاعتماد.');
    }
}
