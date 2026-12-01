<?php

namespace App\Http\Controllers\Investor;

use App\Http\Controllers\Controller;
use App\Models\{Apartment, ApartmentBlockedDate, ApartmentMedia};
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ApartmentController extends Controller
{
    public function index()
    {
        $investor = auth()->user()->investor;
        $apartments = $investor->apartments()->with('media')->latest()->paginate(10);

        return view('investor.apartments.index', compact('apartments', 'investor'));
    }

    public function create()
    {
        $investor = auth()->user()->investor;
        if ($investor->status !== 'approved') {
            return redirect()->route('investor.apartments.index')
                ->with('error', 'لا يمكنك إضافة شقق جديدة حتى يتم اعتماد حسابك من الإدارة.');
        }

        return view('investor.apartments.create');
    }

    public function store(Request $request)
    {
        $investor = auth()->user()->investor;
        if ($investor->status !== 'approved') {
            abort(403);
        }

        $validated = $request->validate([
            'apartment_number' => 'nullable|string|max:10',
            'floor_number' => 'nullable|integer|min:1|max:200',
            'description' => 'nullable|string|max:5000',
            'rooms_count' => 'nullable|integer|min:0|max:50',
            'living_rooms_count' => 'nullable|integer|min:0|max:20',
            'bathrooms_count' => 'nullable|integer|min:0|max:20',
            'view_type' => 'nullable|string|max:100',
            'features' => 'nullable|string|max:2000',
            'daily_price' => 'nullable|numeric|min:0|max:1000000',
            'insurance_amount' => 'nullable|numeric|min:0|max:1000000',
            'extra_fees' => 'nullable|numeric|min:0|max:1000000',
            'extra_fees_description' => 'nullable|string|max:255',
            'checkin_time' => 'nullable|string|max:20',
            'checkout_time' => 'nullable|string|max:20',
            'images' => 'nullable|array|max:15',
            'images.*' => 'nullable|file|mimes:jpeg,jpg,png,webp|mimetypes:image/jpeg,image/png,image/webp|max:10240',
            'video' => 'nullable|file|mimes:mp4,mov,avi,webm|mimetypes:video/mp4,video/quicktime,video/x-msvideo,video/webm|max:51200',
        ]);

        $floorNumber = isset($validated['floor_number']) && $validated['floor_number'] !== ''
            ? (int) $validated['floor_number']
            : 1;

        $aptNumber = trim((string) ($validated['apartment_number'] ?? ''));
        if ($aptNumber === '') {
            // Auto-generate a short unique unit code so investor can upload photos/video only
            $seq = Apartment::where('floor_number', $floorNumber)->count() + 1;
            do {
                $candidate = 'U-' . $floorNumber . str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
                $seq++;
            } while (
                Apartment::where('apartment_number', $candidate)->where('floor_number', $floorNumber)->exists()
                && $seq < 9999
            );
            $aptNumber = substr($candidate, 0, 10);
        } else {
            $exists = Apartment::where('apartment_number', $aptNumber)
                ->where('floor_number', $floorNumber)
                ->exists();
            if ($exists) {
                return back()->withInput()->withErrors([
                    'apartment_number' => 'رقم الشقة مسجل مسبقاً في نفس الدور، يرجى اختيار رقم مختلف أو تغيير رقم الدور.',
                ]);
            }
        }

        $apartment = Apartment::create([
            'investor_id' => $investor->id,
            'apartment_number' => $aptNumber,
            'floor_number' => $floorNumber,
            'description' => $validated['description'] ?? null,
            'rooms_count' => $validated['rooms_count'] ?? 1,
            'living_rooms_count' => $validated['living_rooms_count'] ?? 1,
            'bathrooms_count' => $validated['bathrooms_count'] ?? 1,
            'view_type' => $validated['view_type'] ?? null,
            'features' => $validated['features'] ?? null,
            'daily_price' => $validated['daily_price'] ?? 0,
            'insurance_amount' => $validated['insurance_amount'] ?? 0,
            'extra_fees' => $validated['extra_fees'] ?? 0,
            'extra_fees_description' => $validated['extra_fees_description'] ?? null,
            'checkin_time' => !empty($validated['checkin_time']) ? $validated['checkin_time'] : '14:00',
            'checkout_time' => !empty($validated['checkout_time']) ? $validated['checkout_time'] : '12:00',
            'is_available' => true,
            'is_active' => true,
        ]);

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $index => $image) {
                $path = \App\Services\ImageOptimizationService::storeOptimized($image, 'apartments/images', 'public');
                ApartmentMedia::create([
                    'apartment_id' => $apartment->id,
                    'type' => 'image',
                    'file_path' => $path,
                    'sort_order' => $index,
                ]);
            }
        }

        if ($request->hasFile('video')) {
            $path = $request->file('video')->store('apartments/videos', 'public');
            ApartmentMedia::create([
                'apartment_id' => $apartment->id,
                'type' => 'video',
                'file_path' => $path,
                'sort_order' => 99,
            ]);
        }

        AuditService::log('investor_added_apartment', $apartment);

        return redirect()->route('investor.apartments.index')->with('success', 'تمت إضافة الشقة بنجاح! يمكنك تعديل أي بيانات أو إضافة صور وفيديو في أي وقت.');
    }

    public function show(Apartment $apartment)
    {
        $investor = auth()->user()->investor;
        if ($apartment->investor_id !== $investor->id) {
            abort(403);
        }

        $apartment->load(['media', 'blockedDates' => fn($q) => $q->orderBy('start_date', 'desc'), 'bookings' => fn($q) => $q->latest()->take(10)]);
        return view('investor.apartments.show', compact('apartment'));
    }

    public function edit(Apartment $apartment)
    {
        $investor = auth()->user()->investor;
        if ($apartment->investor_id !== $investor->id) {
            abort(403);
        }

        $apartment->load('media');
        return view('investor.apartments.edit', compact('apartment'));
    }

    public function update(Request $request, Apartment $apartment)
    {
        $investor = auth()->user()->investor;
        if ($apartment->investor_id !== $investor->id) {
            abort(403);
        }

        $validated = $request->validate([
            'apartment_number' => 'nullable|string|max:10',
            'floor_number' => 'nullable|integer|min:1|max:200',
            'rooms_count' => 'nullable|integer|min:0|max:50',
            'living_rooms_count' => 'nullable|integer|min:0|max:20',
            'bathrooms_count' => 'nullable|integer|min:0|max:20',
            'description' => 'nullable|string|max:5000',
            'view_type' => 'nullable|string|max:100',
            'features' => 'nullable|string|max:2000',
            'daily_price' => 'nullable|numeric|min:0|max:1000000',
            'insurance_amount' => 'nullable|numeric|min:0|max:1000000',
            'extra_fees' => 'nullable|numeric|min:0|max:1000000',
            'extra_fees_description' => 'nullable|string|max:255',
            'checkin_time' => 'nullable|string|max:20',
            'checkout_time' => 'nullable|string|max:20',
            'is_available' => 'boolean',
            'images' => 'nullable|array|max:15',
            'images.*' => 'nullable|file|mimes:jpeg,jpg,png,webp|mimetypes:image/jpeg,image/png,image/webp|max:10240',
            'video' => 'nullable|file|mimes:mp4,mov,avi,webm|mimetypes:video/mp4,video/quicktime,video/x-msvideo,video/webm|max:51200',
        ]);

        $newAptNumber = trim((string) ($validated['apartment_number'] ?? ''));
        if ($newAptNumber === '') {
            $newAptNumber = $apartment->apartment_number;
        }
        $newFloorNumber = isset($validated['floor_number']) && $validated['floor_number'] !== ''
            ? (int) $validated['floor_number']
            : $apartment->floor_number;

        // Enforce unique (apartment_number, floor_number) pair cleanly
        $conflict = Apartment::where('apartment_number', $newAptNumber)
            ->where('floor_number', $newFloorNumber)
            ->where('id', '!=', $apartment->id)
            ->exists();
        if ($conflict) {
            return back()->withInput()->withErrors([
                'apartment_number' => 'رقم الشقة مسجل مسبقاً في نفس الدور، يرجى اختيار رقم مختلف.',
            ]);
        }

        $old = $apartment->toArray();

        $apartment->update([
            'apartment_number' => $newAptNumber,
            'floor_number' => $newFloorNumber,
            'rooms_count' => array_key_exists('rooms_count', $validated) && $validated['rooms_count'] !== null ? (int) $validated['rooms_count'] : $apartment->rooms_count,
            'living_rooms_count' => array_key_exists('living_rooms_count', $validated) && $validated['living_rooms_count'] !== null ? (int) $validated['living_rooms_count'] : $apartment->living_rooms_count,
            'bathrooms_count' => array_key_exists('bathrooms_count', $validated) && $validated['bathrooms_count'] !== null ? (int) $validated['bathrooms_count'] : $apartment->bathrooms_count,
            'description' => $validated['description'] ?? null,
            'view_type' => $validated['view_type'] ?? null,
            'features' => $validated['features'] ?? null,
            'daily_price' => array_key_exists('daily_price', $validated) && $validated['daily_price'] !== null ? $validated['daily_price'] : $apartment->daily_price,
            'insurance_amount' => array_key_exists('insurance_amount', $validated) && $validated['insurance_amount'] !== null ? $validated['insurance_amount'] : $apartment->insurance_amount,
            'extra_fees' => array_key_exists('extra_fees', $validated) && $validated['extra_fees'] !== null ? $validated['extra_fees'] : 0,
            'extra_fees_description' => $validated['extra_fees_description'] ?? null,
            'checkin_time' => !empty($validated['checkin_time']) ? $validated['checkin_time'] : $apartment->checkin_time,
            'checkout_time' => !empty($validated['checkout_time']) ? $validated['checkout_time'] : $apartment->checkout_time,
            'is_available' => $request->boolean('is_available', false),
        ]);

        if ($request->hasFile('images')) {
            $currentCount = $apartment->images()->count();
            foreach ($request->file('images') as $index => $image) {
                $path = \App\Services\ImageOptimizationService::storeOptimized($image, 'apartments/images', 'public');
                ApartmentMedia::create([
                    'apartment_id' => $apartment->id,
                    'type' => 'image',
                    'file_path' => $path,
                    'sort_order' => $currentCount + $index,
                ]);
            }
        }

        if ($request->hasFile('video')) {
            $path = $request->file('video')->store('apartments/videos', 'public');
            ApartmentMedia::create([
                'apartment_id' => $apartment->id,
                'type' => 'video',
                'file_path' => $path,
                'sort_order' => 99,
            ]);
        }

        AuditService::log('investor_updated_apartment', $apartment, $old, $apartment->fresh()->toArray());

        return redirect()->route('investor.apartments.index')->with('success', 'تم حفظ جميع التعديلات على الشقة بنجاح.');
    }

    public function destroy(Apartment $apartment)
    {
        $investor = auth()->user()->investor;
        if ($apartment->investor_id !== $investor->id) {
            abort(403);
        }

        $apartment->load('media');
        foreach ($apartment->media as $media) {
            try {
                Storage::disk('public')->delete($media->file_path);
            } catch (\Throwable) {
                // Ignore already missing files
            }
        }

        $snapshot = [
            'apartment_id' => $apartment->id,
            'apartment_number' => $apartment->apartment_number,
            'floor_number' => $apartment->floor_number,
        ];

        $apartment->delete();

        AuditService::log('investor_deleted_apartment', null, $snapshot);

        return redirect()->route('investor.apartments.index')->with('success', 'تم حذف الشقة وجميع صورها وفيديوهاتها نهائياً بنجاح.');
    }

    public function uploadMedia(Request $request, Apartment $apartment)
    {
        $investor = auth()->user()->investor;
        if ($apartment->investor_id !== $investor->id) {
            abort(403);
        }

        $request->validate([
            'images' => 'nullable|array|max:15',
            'images.*' => 'nullable|file|mimes:jpeg,jpg,png,webp|mimetypes:image/jpeg,image/png,image/webp|max:10240',
            'video' => 'nullable|file|mimes:mp4,mov,avi,webm|mimetypes:video/mp4,video/quicktime,video/x-msvideo,video/webm|max:51200',
        ]);

        if ($request->hasFile('images')) {
            $currentCount = $apartment->images()->count();
            foreach ($request->file('images') as $index => $image) {
                $path = \App\Services\ImageOptimizationService::storeOptimized($image, 'apartments/images', 'public');
                ApartmentMedia::create([
                    'apartment_id' => $apartment->id,
                    'type' => 'image',
                    'file_path' => $path,
                    'sort_order' => $currentCount + $index,
                ]);
            }
        }

        if ($request->hasFile('video')) {
            $path = $request->file('video')->store('apartments/videos', 'public');
            ApartmentMedia::create([
                'apartment_id' => $apartment->id,
                'type' => 'video',
                'file_path' => $path,
                'sort_order' => 99,
            ]);
        }

        return back()->with('success', 'تم رفع الوسائط بنجاح.');
    }

    public function deleteMedia(Apartment $apartment, ApartmentMedia $media)
    {
        $investor = auth()->user()->investor;
        if ($apartment->investor_id !== $investor->id || $media->apartment_id !== $apartment->id) {
            abort(403);
        }

        Storage::disk('public')->delete($media->file_path);
        $media->delete();

        return back()->with('success', 'تم حذف الملف بنجاح.');
    }

    /**
     * Store a blocked date period for this apartment
     */
    public function storeBlockedDate(Request $request, Apartment $apartment)
    {
        $investor = auth()->user()->investor;
        if ($apartment->investor_id !== $investor->id) {
            abort(403);
        }

        $validated = $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'required|string|max:100',
            'notes' => 'nullable|string|max:500',
        ], [
            'start_date.required' => 'تاريخ البداية مطلوب',
            'end_date.required' => 'تاريخ النهاية مطلوب',
            'end_date.after_or_equal' => 'تاريخ النهاية يجب أن يكون مساوياً أو بعد تاريخ البداية',
            'reason.required' => 'يرجى تحديد سبب الإغلاق',
        ]);

        $validated['apartment_id'] = $apartment->id;
        $validated['investor_id'] = $investor->id;

        $blocked = ApartmentBlockedDate::create($validated);

        AuditService::log('investor_blocked_apartment_dates', $apartment, null, [
            'start_date' => $blocked->start_date->toDateString(),
            'end_date' => $blocked->end_date->toDateString(),
            'reason' => $blocked->reason,
        ]);

        return back()->with('success', 'تم إغلاق وتحديد فترة عدم التوفر بنجاح، ولن يتم قبول أي حجوزات في هذه الفترة.');
    }

    /**
     * Remove a blocked date period (re-open dates)
     */
    public function deleteBlockedDate(Apartment $apartment, ApartmentBlockedDate $blockedDate)
    {
        $investor = auth()->user()->investor;
        if ($apartment->investor_id !== $investor->id || $blockedDate->apartment_id !== $apartment->id) {
            abort(403);
        }

        $blockedDate->delete();

        AuditService::log('investor_unblocked_apartment_dates', $apartment);

        return back()->with('success', 'تم فتح التواريخ وإتاحتها للحجز من جديد.');
    }
}
