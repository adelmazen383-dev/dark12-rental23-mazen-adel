@extends('layouts.investor')

@section('title', 'الاشتراك الشهري')

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-slate-900">الاشتراك الشهري في المنصة</h1>
            <p class="text-xs text-slate-500 mt-1">إدارة خطة الاشتراك، متابعة تاريخ التجديد، وسداد الدفعات الشهرية</p>
        </div>
    </div>

    <!-- Active Subscription Status Banner -->
    <div class="bg-gradient-to-r from-slate-900 via-slate-800 to-sky-950 text-white rounded-2xl p-6 shadow-md">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-6">
            <div>
                <span class="text-xs text-slate-300 font-semibold block mb-1">حالة الاشتراك الشهري</span>
                @if($activeSubscription)
                    <div class="flex items-baseline gap-2">
                        <span class="text-3xl font-black text-sky-400">نشط ومفعل</span>
                        <span class="text-xs text-slate-300">({{ $activeSubscription->daysRemaining() }} يوم متبقي)</span>
                    </div>
                    <div class="mt-2 text-xs text-slate-300 space-y-1">
                        <div>تاريخ البداية: <strong>{{ $activeSubscription->start_date->format('Y-m-d') }}</strong></div>
                        <div>تاريخ الانتهاء والتجديد: <strong>{{ $activeSubscription->end_date->format('Y-m-d') }}</strong></div>
                    </div>
                @else
                    <div class="text-2xl font-black text-rose-400">الاشتراك منتهي أو غير مفعل</div>
                    <p class="text-xs text-slate-300 mt-1">يتم إيقاف ظهور الشقق الجديدة في الباركود عند انتهاء الاشتراك.</p>
                @endif
            </div>

            <!-- Fee info -->
            <div class="bg-slate-800/80 rounded-xl p-4 border border-slate-700/80 text-xs sm:max-w-xs">
                <span class="text-amber-400 font-bold block mb-1">قيمة الاشتراك الشهري:</span>
                <div class="text-xl font-black text-white mb-1">{{ number_format($monthlyFee, 2) }} ريال / شهر</div>
                <p class="text-slate-400 text-[10px]">
                    * الاشتراك الشهري منفصل تماماً عن رصيد المحفظة ويشمل خدمة عرض الشقق والاستقبال والربط بالباركود.
                </p>
            </div>
        </div>
    </div>

    <!-- Renewal Guide -->
    <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 space-y-4">
        <div class="flex items-center gap-2 border-b pb-3">
            <div class="w-8 h-8 rounded-lg bg-sky-100 text-sky-700 flex items-center justify-center text-sm font-bold">
                <i class="fa-solid fa-arrows-rotate"></i>
            </div>
            <div>
                <h3 class="font-bold text-sm text-slate-900">طريقة تجديد الاشتراك الشهري</h3>
                <p class="text-xs text-slate-500">تواصل معنا عبر واتساب وسنرسل لك طريقة الدفع المناسبة، وفور التأكد سيتم تفعيل اشتراكك مباشرة</p>
            </div>
        </div>

        @php
            $adminPhone = \App\Models\Setting::getValue('admin_whatsapp', '0500000000');
            $waDigits = preg_replace('/[^0-9]/', '', $adminPhone);
            if (str_starts_with($waDigits, '05') && strlen($waDigits) === 10) {
                $waDigits = '966' . substr($waDigits, 1);
            } elseif (str_starts_with($waDigits, '01') && strlen($waDigits) === 11) {
                $waDigits = '20' . substr($waDigits, 1);
            }
        @endphp
        <div class="p-4 rounded-xl bg-emerald-50/60 border border-emerald-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-2 text-xs text-emerald-900">
                <i class="fa-brands fa-whatsapp text-xl text-emerald-600"></i>
                <span>تواصل مع واتساب الإدارة لتجديد الاشتراك: <strong class="font-mono" dir="ltr">{{ $adminPhone }}</strong></span>
            </div>
            <a href="https://wa.me/{{ $waDigits }}?text={{ urlencode('مرحباً إدارة منصة دارك، أود تجديد الاشتراك الشهري كمستثمر باسم: ' . $investor->full_name . ' — يرجى إرسال طريقة الدفع المناسبة.') }}" target="_blank"
                class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-xs transition flex items-center justify-center gap-2 shadow-sm">
                <i class="fa-brands fa-whatsapp text-sm"></i>
                <span>تواصل عبر واتساب للتجديد</span>
            </a>
        </div>
    </div>

    <!-- Subscription History Table -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="p-4 border-b border-slate-100">
            <h3 class="font-bold text-sm text-slate-900">سجل الاشتراكات السابقة</h3>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs">
                <thead class="bg-slate-50 text-slate-500 font-semibold border-b">
                    <tr>
                        <th class="p-3">الفترة</th>
                        <th class="p-3">تاريخ البداية</th>
                        <th class="p-3">تاريخ الانتهاء</th>
                        <th class="p-3">المبلغ المدفوع</th>
                        <th class="p-3">الحالة</th>
                        <th class="p-3">مرجع السداد</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($subscriptions as $sub)
                        <tr>
                            <td class="p-3 font-bold text-slate-900">اشتراك شهري</td>
                            <td class="p-3">{{ $sub->start_date->format('Y-m-d') }}</td>
                            <td class="p-3">{{ $sub->end_date->format('Y-m-d') }}</td>
                            <td class="p-3 font-bold text-emerald-700">{{ number_format($sub->amount, 2) }} ر.س</td>
                            <td class="p-3">
                                <span class="px-2.5 py-0.5 rounded text-[10px] font-bold {{ $sub->isActive() ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-700' }}">
                                    {{ $sub->isActive() ? 'نشط' : 'منتهي' }}
                                </span>
                            </td>
                            <td class="p-3 font-mono text-slate-500">{{ $sub->payment_reference ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-8 text-center text-slate-400">لا توجد اشتراكات سابقة مسجلة.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-slate-100">
            {{ $subscriptions->links() }}
        </div>
    </div>

</div>
@endsection
