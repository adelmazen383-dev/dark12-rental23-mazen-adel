<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\{Apartment, Booking, BookingReceipt, PlatformBankAccount};
use App\Services\{AuditService, NotificationService};
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingController extends Controller
{
    public function store(Request $request, Apartment $apartment)
    {
        $validated = $request->validate([
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'required|string|max:20',
            'checkin_date' => 'required|date|after_or_equal:today',
            'checkout_date' => 'required|date|after:checkin_date',
            'notes' => 'nullable|string|max:1000',
        ], [
            'customer_name.required' => 'اسم العميل مطلوب',
            'customer_phone.required' => 'رقم الجوال مطلوب',
            'checkin_date.required' => 'تاريخ الدخول مطلوب',
            'checkin_date.after_or_equal' => 'تاريخ الدخول يجب أن يكون اليوم أو تاريخاً مستقبلياً',
            'checkout_date.required' => 'تاريخ الخروج مطلوب',
            'checkout_date.after' => 'تاريخ الخروج يجب أن يكون بعد تاريخ الدخول',
        ]);

        $checkin = Carbon::parse($validated['checkin_date']);
        $checkout = Carbon::parse($validated['checkout_date']);

        $nights = $checkin->diffInDays($checkout);
        if ($nights < 1) {
            $nights = 1;
        }
        if ($nights > 365) {
            return back()->withInput()->with('error', 'الحد الأقصى لمدة الحجز الواحد هو 365 ليلة.');
        }

        // Atomic lock on apartment row to prevent concurrent double-booking race conditions
        $booking = null;
        $bookingError = null;

        DB::transaction(function () use ($apartment, $checkin, $checkout, $nights, $validated, &$booking, &$bookingError) {
            $lockedApartment = Apartment::where('id', $apartment->id)->lockForUpdate()->first();
            if (!$lockedApartment || !$lockedApartment->is_active || !$lockedApartment->is_available) {
                $bookingError = 'عذراً، هذه الشقة غير متاحة حالياً للحجز.';
                return;
            }

            if ($lockedApartment->investor && !$lockedApartment->investor->isAllowedToDisplayApartments() && !$lockedApartment->admin_approved_override) {
                $bookingError = 'عذراً، لا يمكن استقبال حجوزات جديدة لهذه الشقة في الوقت الحالي.';
                return;
            }

            // Check availability for dates (including bookings and rental contracts)
            if ($lockedApartment->isBookedForDates($checkin, $checkout)) {
                $bookingError = 'عذراً، الشقة محجوزة أو مؤجرة في هذه الفترة المحددة. يرجى اختيار تواريخ أخرى.';
                return;
            }

            // Always calculate pricing strictly server-side from database values (never trust client input)
            $dailyRate = max(0.0, (float) $lockedApartment->daily_price);
            $insurance = max(0.0, (float) $lockedApartment->insurance_amount);
            $extraFees = max(0.0, (float) $lockedApartment->extra_fees);
            $totalAmount = round(($dailyRate * $nights) + $insurance + $extraFees, 2);

            if ($totalAmount <= 0 || !is_finite($totalAmount)) {
                $bookingError = 'تعذر احتساب مبلغ الحجز لهذه الوحدة. يرجى التواصل مع الإدارة.';
                return;
            }

            $booking = Booking::create([
                'apartment_id' => $lockedApartment->id,
                'customer_name' => trim($validated['customer_name']),
                'customer_phone' => trim($validated['customer_phone']),
                'checkin_date' => $checkin->toDateString(),
                'checkout_date' => $checkout->toDateString(),
                'nights_count' => $nights,
                'daily_rate' => $dailyRate,
                'insurance_amount' => $insurance,
                'extra_fees' => $extraFees,
                'total_amount' => $totalAmount,
                'status' => 'pending_payment',
                'notes' => $validated['notes'] ?? null,
            ]);

            AuditService::log('booking_created', $booking, null, [
                'reference' => $booking->reference_number,
                'customer' => $booking->customer_name,
                'total' => $totalAmount,
            ]);
        });

        if ($bookingError || !$booking) {
            return back()->withInput()->with('error', $bookingError ?? 'تعذر إنشاء الحجز في الوقت الحالي.');
        }

        // Alert investor immediately (including background Web Push) when a client requests to rent
        NotificationService::notifyNewBooking($booking);

        // Link client's browser push subscription to this booking if available
        if ($request->filled('push_endpoint')) {
            \App\Models\PushSubscription::where('endpoint', $request->input('push_endpoint'))
                ->update([
                    'booking_reference' => $booking->reference_number,
                    'customer_phone' => $booking->customer_phone,
                ]);
        }

        return redirect()->route('client.booking.payment', $booking->reference_number)
            ->with('success', 'تم تسجيل اختيار الشقة وتفاصيل الحجز بنجاح. يرجى استكمال التحويل البنكي ورفع الإيصال.');
    }

    public function payment(Booking $booking)
    {
        $booking->load(['apartment.investor']);
        $bankAccounts = PlatformBankAccount::activeCached();

        return view('client.booking.payment', compact('booking', 'bankAccounts'));
    }

    public function uploadReceipt(Request $request, Booking $booking)
    {
        // Prevent tampering/reopening bookings that are already confirmed, cancelled, or completed
        if (!in_array($booking->status, ['pending_payment', 'pending_verification'], true)) {
            AuditService::log('security_receipt_upload_invalid_status', $booking, null, [
                'booking_status' => $booking->status,
                'ip' => $request->ip(),
            ]);
            return back()->with('error', 'لا يمكن رفع إيصال جديد لهذا الحجز بعد اعتماده أو إغلاقه.');
        }

        $request->validate([
            'receipt' => 'required|file|mimes:jpeg,png,jpg,webp,pdf|mimetypes:image/jpeg,image/png,image/webp,application/pdf|max:10240',
        ], [
            'receipt.required' => 'يرجى إرفاق إيصال التحويل البنكي',
            'receipt.mimes' => 'يجب أن يكون الإيصال صورة (JPG, PNG, WEBP) أو ملف PDF',
            'receipt.mimetypes' => 'محتوى الملف غير مطابق لصيغ الصور أو PDF المسموحة',
            'receipt.max' => 'الحد الأقصى لحجم الملف هو 10 ميجابايت',
        ]);

        $path = \App\Services\ImageOptimizationService::storeOptimized($request->file('receipt'), 'receipts', 'public');

        DB::transaction(function () use ($booking, $path) {
            BookingReceipt::create([
                'booking_id' => $booking->id,
                'file_path' => $path,
                'status' => 'pending',
            ]);

            $booking->update([
                'status' => 'pending_verification',
            ]);

            AuditService::log('receipt_uploaded', $booking, null, ['file' => $path]);
        });

        // Send notifications via WhatsApp & Web Push
        NotificationService::notifyReceiptUploaded($booking);

        if ($request->filled('push_endpoint')) {
            \App\Models\PushSubscription::where('endpoint', $request->input('push_endpoint'))
                ->update([
                    'booking_reference' => $booking->reference_number,
                    'customer_phone' => $booking->customer_phone,
                ]);
        }

        return redirect()->route('client.booking.confirmation', $booking->reference_number)
            ->with('success', 'تم رفع إيصال التحويل بنجاح! الطلب الآن بانتظار التحقق من الإدارة وسيتم إشعارك فور التأكيد.');
    }

    public function confirmation(Booking $booking)
    {
        $booking->load(['apartment', 'receipts']);
        return view('client.booking.confirmation', compact('booking'));
    }

    public function show(Booking $booking)
    {
        $booking->load(['apartment.investor', 'receipts']);
        return view('client.booking.show', compact('booking'));
    }
}
