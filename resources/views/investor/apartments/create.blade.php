@extends('layouts.investor')

@section('title', 'إضافة شقة جديدة')

@section('content')
<div class="space-y-6 max-w-3xl mx-auto">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-black text-slate-900">إضافة شقة جديدة للبرج</h1>
            <p class="text-xs text-slate-500 mt-1">يمكنك رفع الصور أو الفيديو فقط دون الحاجة لملء جميع البيانات، وتعديل أي تفصيل لاحقاً في أي وقت</p>
        </div>
        <a href="{{ route('investor.apartments.index') }}" class="text-xs font-bold text-slate-600 hover:text-emerald-600">
            &rarr; العودة
        </a>
    </div>

    @if($errors->any())
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
            @foreach($errors->all() as $error)
                <div class="flex items-center gap-2">
                    <i class="fa-solid fa-circle-exclamation text-rose-600"></i>
                    <span>{{ $error }}</span>
                </div>
            @endforeach
        </div>
    @endif

    <form action="{{ route('investor.apartments.store') }}" method="POST" enctype="multipart/form-data" class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 space-y-6">
        @csrf

        <!-- Media Upload First (Primary & Quickest) -->
        <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 space-y-4">
            <div class="flex items-center gap-2">
                <i class="fa-solid fa-photo-film text-emerald-600 text-base"></i>
                <div>
                    <h3 class="text-xs font-black text-emerald-950">صور وفيديو الشقة</h3>
                    <p class="text-[11px] text-emerald-800">يمكنك الاكتفاء برفع الصور أو الفيديو فقط والضغط على «إضافة الشقة» — باقي الحقول اختيارية بالكامل</p>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">صور الشقة (متعدد — يتم تحسينها تلقائياً)</label>
                    <input type="file" name="images[]" multiple accept="image/*"
                        class="w-full px-3 py-2 rounded-xl border border-emerald-300 text-xs bg-white">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">فيديو جولة للشقة (MP4 / MOV / WEBM)</label>
                    <input type="file" name="video" accept="video/*"
                        class="w-full px-3 py-2 rounded-xl border border-emerald-300 text-xs bg-white">
                </div>
            </div>
        </div>

        <!-- Optional Apartment Details -->
        <div class="space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                <h3 class="text-xs font-black text-slate-800">تفاصيل الشقة والأسعار (اختياري — يمكن تعديلها في أي وقت)</h3>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">كل الحقول اختيارية</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">رقم الشقة</label>
                    <input type="text" name="apartment_number" value="{{ old('apartment_number') }}" maxlength="10"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500" placeholder="تلقائي إذا تُرك فارغاً (مثل 602)">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">رقم الدور</label>
                    <input type="number" name="floor_number" value="{{ old('floor_number') }}" min="1" max="200"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500" placeholder="افتراضي: 1">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">نوع الإطلالة</label>
                    <input type="text" name="view_type" value="{{ old('view_type') }}"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500" placeholder="بحرية / مدينة">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">عدد الغرف</label>
                    <input type="number" name="rooms_count" value="{{ old('rooms_count') }}" min="0" max="50"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500" placeholder="افتراضي: 1">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">عدد الصالات</label>
                    <input type="number" name="living_rooms_count" value="{{ old('living_rooms_count') }}" min="0" max="20"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500" placeholder="افتراضي: 1">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">عدد دورات المياه</label>
                    <input type="number" name="bathrooms_count" value="{{ old('bathrooms_count') }}" min="0" max="20"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500" placeholder="افتراضي: 1">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">سعر الليلة (ريال)</label>
                    <input type="number" name="daily_price" value="{{ old('daily_price') }}" min="0" max="1000000" step="0.01"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500" placeholder="اختياري">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">مبلغ التأمين المسترد (ريال)</label>
                    <input type="number" name="insurance_amount" value="{{ old('insurance_amount') }}" min="0" max="1000000" step="0.01"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500" placeholder="اختياري">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">رسوم إضافية</label>
                    <input type="number" name="extra_fees" value="{{ old('extra_fees') }}" min="0" max="1000000" step="0.01"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500" placeholder="0">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">وصف الرسوم الإضافية</label>
                    <input type="text" name="extra_fees_description" value="{{ old('extra_fees_description') }}"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500" placeholder="مثل: رسوم نظافة">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">وقت الدخول</label>
                    <input type="time" name="checkin_time" value="{{ old('checkin_time', '14:00') }}"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">وقت الخروج</label>
                    <input type="time" name="checkout_time" value="{{ old('checkout_time', '12:00') }}"
                        class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">المميزات والتجهيزات</label>
                <input type="text" name="features" value="{{ old('features') }}"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500" placeholder="مطبخ متكامل، واي فاي، دخول ذكي">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">الوصف التفصيلي</label>
                <textarea name="description" rows="3" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">{{ old('description') }}</textarea>
            </div>
        </div>

        <div class="pt-4 border-t border-slate-100 flex justify-end">
            <button type="submit" class="px-6 py-3 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-xs transition flex items-center gap-2">
                <i class="fa-solid fa-plus"></i>
                <span>إضافة الشقة</span>
            </button>
        </div>
    </form>
</div>
@endsection
