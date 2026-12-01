<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Conversation;
use App\Models\PushSubscription;
use App\Services\WebPushService;
use Illuminate\Http\Request;

class PushController extends Controller
{
    /**
     * Return VAPID public key for client-side Web Push subscription.
     */
    public function vapidKey()
    {
        return response()->json([
            'publicKey' => WebPushService::getPublicKey(),
        ]);
    }

    /**
     * Subscribe a client browser/device (iPhone PWA, Android, Desktop) to instant push notifications.
     */
    public function subscribe(Request $request)
    {
        $validated = $request->validate([
            'endpoint' => 'required|url|max:2000',
            'keys.p256dh' => 'required|string|max:500',
            'keys.auth' => 'required|string|max:500',
            'contentEncoding' => 'nullable|string|in:aes128gcm,aesgcm|max:30',
            'conversation_token' => 'nullable|string|max:100',
            'booking_reference' => 'nullable|string|max:50',
            'device_label' => 'nullable|string|max:100',
        ]);

        if (!WebPushService::isValidPushEndpoint($validated['endpoint'])) {
            \App\Services\AuditService::log('security_ssrf_push_endpoint_blocked', null, null, [
                'endpoint_host' => parse_url($validated['endpoint'], PHP_URL_HOST),
                'ip' => $request->ip(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'عنوان نقطة الإشعار غير مدعوم أو غير آمن.',
            ], 422);
        }

        // Prevent unauthenticated client endpoint from hijacking an investor/admin subscription's ownership,
        // while allowing the same physical phone to also attach client chat/booking context for seamless testing.
        $existingPriv = PushSubscription::where('endpoint', $validated['endpoint'])
            ->whereIn('subscriber_type', ['investor', 'admin'])
            ->first();
        if ($existingPriv) {
            $updates = ['last_seen_at' => now()];
            if (!empty($validated['conversation_token'])) {
                $conv = Conversation::where('customer_token', $validated['conversation_token'])->first();
                if ($conv) {
                    $updates['conversation_token'] = $conv->customer_token;
                    $updates['customer_phone'] = $conv->customer_phone;
                }
            }
            if (!empty($validated['booking_reference'])) {
                $bk = Booking::where('reference_number', $validated['booking_reference'])->first();
                if ($bk) {
                    $updates['booking_reference'] = $bk->reference_number;
                    $updates['customer_phone'] = $updates['customer_phone'] ?? $bk->customer_phone;
                }
            }
            $existingPriv->update($updates);
            return response()->json(['success' => true, 'id' => $existingPriv->id, 'protected' => true]);
        }

        $conversationToken = null;
        $bookingReference = null;
        $customerPhone = null;

        if (!empty($validated['conversation_token'])) {
            $conversation = Conversation::where('customer_token', $validated['conversation_token'])->first();
            if ($conversation) {
                $conversationToken = $conversation->customer_token;
                $customerPhone = $conversation->customer_phone;
                if ($conversation->booking) {
                    $bookingReference = $conversation->booking->reference_number;
                }
            }
        }

        if (!empty($validated['booking_reference'])) {
            $booking = Booking::where('reference_number', $validated['booking_reference'])->first();
            if ($booking) {
                $bookingReference = $booking->reference_number;
                $customerPhone = $customerPhone ?: $booking->customer_phone;
            }
        }

        $sub = WebPushService::saveClientSubscription(
            $validated['endpoint'],
            $validated['keys']['p256dh'],
            $validated['keys']['auth'],
            $validated['contentEncoding'] ?? 'aes128gcm',
            $conversationToken,
            $bookingReference,
            $customerPhone,
            $validated['device_label'] ?? null
        );

        return response()->json([
            'success' => true,
            'id' => $sub->id,
        ]);
    }

    /**
     * Send an instant or delayed test notification to the client's subscribed endpoint.
     */
    public function testPush(Request $request)
    {
        $validated = $request->validate([
            'endpoint' => 'required|string|max:2000',
            'url' => 'nullable|string|max:500',
        ]);

        if (!WebPushService::isValidPushEndpoint($validated['endpoint'])) {
            return response()->json([
                'success' => false,
                'message' => 'عنوان نقطة الإشعار غير صالح.',
            ], 422);
        }

        // Match any registered subscription for this device endpoint (supports testing client view on an investor's own phone)
        $sub = PushSubscription::where('endpoint', $validated['endpoint'])->first();
        if (!$sub) {
            return response()->json([
                'success' => false,
                'message' => 'هذا الجهاز غير مسجل بعد، يرجى الضغط على «تفعيل الإشعارات» أولاً.',
            ], 404);
        }

        $targetUrl = !empty($validated['url']) && str_starts_with($validated['url'], url('/'))
            ? $validated['url']
            : route('client.apartments.index');

        $sent = WebPushService::sendToEndpoint(
            $validated['endpoint'],
            '🔔 تم تفعيل إشعارات منصة دارك بنجاح!',
            'سيصلك إشعار فوري على هذا الجهاز بمجرد رد المالك أو تأكيد حجزك حتى لو أغلقت الموقع.',
            $targetUrl,
            'client-test-' . time()
        );

        return response()->json([
            'success' => $sent > 0,
            'sent_count' => $sent,
            'message' => $sent > 0
                ? 'تم إرسال إشعار تجريبي إلى جهازك بنجاح!'
                : 'تعذر إرسال الإشعار التجريبي، يرجى التأكد من السماح بالإشعارات وإعادة المحاولة.',
        ]);
    }

    /**
     * Rotate an endpoint from Service Worker pushsubscriptionchange without requiring auth.
     */
    public function rotate(Request $request)
    {
        $validated = $request->validate([
            'old_endpoint' => 'nullable|url|max:2000',
            'endpoint' => 'required|url|max:2000',
            'keys.p256dh' => 'required|string|max:500',
            'keys.auth' => 'required|string|max:500',
            'contentEncoding' => 'nullable|string|in:aes128gcm,aesgcm|max:30',
        ]);

        if (!WebPushService::isValidPushEndpoint($validated['endpoint'])) {
            return response()->json(['success' => false, 'message' => 'عنوان نقطة الإشعار غير صالح.'], 422);
        }

        $rotated = WebPushService::rotateSubscription(
            $validated['old_endpoint'] ?? null,
            $validated['endpoint'],
            $validated['keys']['p256dh'],
            $validated['keys']['auth'],
            $validated['contentEncoding'] ?? 'aes128gcm'
        );

        return response()->json(['success' => $rotated]);
    }

    /**
     * Lightweight polling endpoint for live booking status updates on client confirmation/details page.
     */
    public function bookingStatus(Booking $booking)
    {
        return response()->json([
            'reference_number' => $booking->reference_number,
            'status' => $booking->status,
            'status_label' => $booking->status_label,
            'reception_code' => $booking->status === 'confirmed' ? $booking->reception_code : null,
            'updated_at' => $booking->updated_at?->toIso8601String(),
        ]);
    }
}
