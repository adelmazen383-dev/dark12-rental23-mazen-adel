@extends('layouts.investor')

@section('title', 'تعديل شقة ' . $apartment->apartment_number)

@section('content')
<div class="space-y-6 max-w-3xl mx-auto">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-black text-slate-900">تعديل شقة {{ $apartment->apartment_number }}</h1>
            <p class="text-xs text-slate-500 mt-1">يمكنك تعديل كافة البيانات والأسعار والصور والفيديوهات أو حذف الشقة في أي وقت</p>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route('investor.apartments.show', $apartment->id) }}" class="text-xs font-bold text-emerald-700 hover:underline">
                إدارة التواريخ والوسائط
            </a>
            <a href="{{ route('investor.apartments.index') }}" class="text-xs font-bold text-slate-600 hover:text-emerald-600">
                &rarr; العودة
            </a>
        </div>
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

    <form action="{{ route('investor.apartments.update', $apartment->id) }}" method="POST" enctype="multipart/form-data" class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 space-y-6">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">رقم الشقة</label>
                <input type="text" name="apartment_number" value="{{ old('apartment_number', $apartment->apartment_number) }}" maxlength="10"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">رقم الدور</label>
                <input type="number" name="floor_number" value="{{ old('floor_number', $apartment->floor_number) }}" min="1" max="200"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">نوع الإطلالة</label>
                <input type="text" name="view_type" value="{{ old('view_type', $apartment->view_type) }}"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">عدد الغرف</label>
                <input type="number" name="rooms_count" value="{{ old('rooms_count', $apartment->rooms_count) }}" min="0" max="50"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">عدد الصالات</label>
                <input type="number" name="living_rooms_count" value="{{ old('living_rooms_count', $apartment->living_rooms_count) }}" min="0" max="20"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">عدد دورات المياه</label>
                <input type="number" name="bathrooms_count" value="{{ old('bathrooms_count', $apartment->bathrooms_count) }}" min="0" max="20"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">سعر الليلة (ريال)</label>
                <input type="number" name="daily_price" value="{{ old('daily_price', $apartment->daily_price) }}" min="0" max="1000000" step="0.01"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">مبلغ التأمين المسترد (ريال)</label>
                <input type="number" name="insurance_amount" value="{{ old('insurance_amount', $apartment->insurance_amount) }}" min="0" max="1000000" step="0.01"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">رسوم إضافية</label>
                <input type="number" name="extra_fees" value="{{ old('extra_fees', $apartment->extra_fees) }}" min="0" max="1000000" step="0.01"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">وصف الرسوم الإضافية</label>
                <input type="text" name="extra_fees_description" value="{{ old('extra_fees_description', $apartment->extra_fees_description) }}"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">وقت الدخول</label>
                <input type="time" name="checkin_time" value="{{ old('checkin_time', \Illuminate\Support\Str::substr((string) $apartment->checkin_time, 0, 5)) }}"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">وقت الخروج</label>
                <input type="time" name="checkout_time" value="{{ old('checkout_time', \Illuminate\Support\Str::substr((string) $apartment->checkout_time, 0, 5)) }}"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
            </div>
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">المميزات والتجهيزات</label>
            <input type="text" name="features" value="{{ old('features', $apartment->features) }}"
                class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">
        </div>

        <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">الوصف التفصيلي</label>
            <textarea name="description" rows="3" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs focus:ring-2 focus:ring-emerald-500">{{ old('description', $apartment->description) }}</textarea>
        </div>

        <!-- Add More Photos / Video Directly from Edit -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-4 border-t border-slate-100">
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">إضافة صور جديدة للشقة (متعدد)</label>
                <input type="file" name="images[]" multiple accept="image/*"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs bg-slate-50">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">إضافة فيديو جديد للشقة (MP4 / MOV / WEBM)</label>
                <input type="file" name="video" accept="video/*"
                    class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs bg-slate-50">
            </div>
        </div>

        <div class="pt-4 border-t border-slate-100 flex items-center justify-between">
            <label class="flex items-center gap-2 cursor-pointer font-bold text-xs text-slate-800">
                <input type="checkbox" name="is_available" value="1" {{ old('is_available', $apartment->is_available) ? 'checked' : '' }} class="rounded text-emerald-500">
                <span>متاحة للحجز والظهور للنزلاء</span>
            </label>

            <button type="submit" class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-xs transition flex items-center gap-2">
                <i class="fa-solid fa-floppy-disk"></i>
                <span>حفظ جميع التعديلات</span>
            </button>
        </div>
    </form>

    <!-- Existing Media Quick Delete -->
    @if($apartment->media->isNotEmpty())
        <div class="bg-white rounded-2xl p-6 shadow-sm border border-slate-200 space-y-4">
            <h3 class="font-bold text-sm text-slate-900">الصور والفيديوهات الحالية ({{ $apartment->media->count() }})</h3>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                @foreach($apartment->media as $med)
                    <div class="relative rounded-xl overflow-hidden border border-slate-200 bg-slate-900">
                        @if($med->type === 'video')
                            <video class="w-full h-32 object-cover" controls preload="metadata" playsinline>
                                <source src="{{ asset('storage/' . $med->file_path) }}#t=0.1">
                            </video>
                        @else
                            <img src="{{ asset('storage/' . $med->file_path) }}" loading="lazy" decoding="async" class="w-full h-32 object-cover" onerror="this.onerror=null; this.src='{{ asset('images/apartment-default.svg') }}';">
                        @endif
                        <form action="{{ route('investor.apartments.delete-media', [$apartment->id, $med->id]) }}" method="POST" onsubmit="return confirm('هل تريد حذف هذا الملف؟');" class="absolute top-2 left-2">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="p-1.5 bg-rose-600/90 hover:bg-rose-700 text-white rounded-lg text-xs" title="حذف الملف">
                                <i class="fa-solid fa-trash-can"></i>
                            </button>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Danger Zone: Delete Apartment Completely -->
    <div class="bg-rose-50/70 rounded-2xl p-5 border border-rose-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h3 class="font-bold text-sm text-rose-900 flex items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
                <span>حذف الشقة نهائياً</span>
            </h3>
            <p class="text-xs text-rose-700 mt-1">سيتم إزالة الشقة وجميع صورها وفيديوهاتها من المنصة بالكامل ولا يمكن التراجع عن هذا الإجراء.</p>
        </div>
        <form action="{{ route('investor.apartments.destroy', $apartment->id) }}" method="POST" onsubmit="return confirm('هل أنت متأكد من حذف شقة {{ $apartment->apartment_number }} نهائياً مع جميع صورها وفيديوهاتها؟');">
            @csrf
            @method('DELETE')
            <button type="submit" class="px-5 py-2.5 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-xl text-xs transition flex items-center gap-2 whitespace-nowrap">
                <i class="fa-solid fa-trash-can"></i>
                <span>حذف الشقة نهائياً</span>
            </button>
        </form>
    </div>
</div>
@endsection
