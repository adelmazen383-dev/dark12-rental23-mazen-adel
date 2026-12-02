@extends('layouts.client')

@section('title', 'منصة دارك لتأجير الشقق وتنظيم الإيجار | حجز شقق مفروشة في السعودية')
@section('meta_description', 'منصة دارك لتأجير الشقق وتنظيم الإيجار في السعودية - تصفح أفضل الشقق المفروشة والأجنحة السكنية في الرياض وجدة والدمام والخبر ومكة والمدينة مع حجز فوري وتواصل مباشر مع المُلّاك.')
@section('meta_keywords', 'منصة دارك, دارك, دارك لتأجير الشقق, منصة دارك لتنظيم الإيجار, شقق للإيجار السعودية, حجز شقق الرياض, شقق مفروشة جدة, أجنحة فندقية الدمام, إيجار شقق يومي وشهري')
@section('og_title', 'منصة دارك لتأجير الشقق وتنظيم الإيجار في السعودية')
@section('og_description', 'احجز شقتك المثالية عبر منصة دارك في الرياض أو جدة أو الدمام أو أي مدينة سعودية بأمان وسهولة مع إشعارات فورية.')
@section('canonical', url('/'))

@section('structured_data')
@php
    $faqSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => [
            [
                '@type' => 'Question',
                'name' => 'ما هي منصة دارك لتنظيم الإيجار وتأجير الشقق؟',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'منصة دارك هي منصة رقمية سعودية متخصصة في تأجير وتنظيم حجز الشقق المفروشة والوحدات السكنية يومياً وشهرياً وسنوياً، مع تواصل مباشر مع المُلّاك وإصدار كود استقبال مشفر لاستلام المفتاح بأمان.',
                ],
            ],
            [
                '@type' => 'Question',
                'name' => 'كيف أحجز شقة عبر منصة دارك؟',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'تصفح الشقق المتاحة في الصفحة الرئيسية لمنصة دارك، واختر الشقة المناسبة ثم حدد تواريخ الدخول والخروج وأتمم التحويل البنكي ورفع الإيصال ليصلك كود استلام المفتاح وإشعار التأكيد فوراً.',
                ],
            ],
            [
                '@type' => 'Question',
                'name' => 'هل توفر منصة دارك إشعارات فورية للمستثمر والعميل؟',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'نعم، تدعم منصة دارك الإشعارات الفورية في الخلفية عبر الهواتف (بما فيها الآيفون والأندرويد) لإبلاغ المستثمر والعميل لحظياً عند كل رسالة جديدة أو حجز أو تأكيد.',
                ],
            ],
        ],
    ];
@endphp
<script type="application/ld+json">
{!! json_encode($faqSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
</script>
@endsection

@section('content')
<div class="space-y-6">
    <style>
        /* ==========================================================================
           APARTMENTS VIBRANT ANIMATIONS & MOTION EFFECTS
           ========================================================================== */
        @keyframes floatHeroCard {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-8px); }
        }
        @keyframes pulseGlowGold {
            0%, 100% { box-shadow: 0 0 20px rgba(245, 158, 11, 0.2); }
            50% { box-shadow: 0 0 40px rgba(245, 158, 11, 0.45); }
        }
        @keyframes crownTilt {
            0%, 100% { transform: rotate(0deg); }
            25% { transform: rotate(-12deg); }
            75% { transform: rotate(12deg); }
        }
        @keyframes playPulse {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.25); opacity: 0.8; }
        }
        @keyframes shimmerSweep {
            0% { transform: translateX(100%) rotate(25deg); }
            100% { transform: translateX(-200%) rotate(25deg); }
        }
        @keyframes liveDot {
            0% { transform: scale(0.9); opacity: 1; }
            50% { transform: scale(1.6); opacity: 0; }
            100% { transform: scale(0.9); opacity: 0; }
        }
        @keyframes orbDrift {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(18px, -16px) scale(1.08); }
        }
        @keyframes floatParticle {
            0%, 100% { transform: translateY(0) translateX(0); opacity: 0.3; }
            50% { transform: translateY(-22px) translateX(10px); opacity: 0.85; }
        }

        .anim-crown { animation: crownTilt 3s ease-in-out infinite; }
        .anim-play { animation: playPulse 1.8s ease-in-out infinite; }
        .anim-hero-glow { animation: pulseGlowGold 4s infinite; }
        .anim-orb { animation: orbDrift 9s ease-in-out infinite; }
        .anim-float-logo { animation: floatHeroCard 4.5s ease-in-out infinite; }

        /* Apartment Card 3D Tilt & Lift */
        .apartment-card {
            background: #FFFFFF;
            border-radius: 1.5rem;
            border: 1px solid #E2E8F0;
            overflow: hidden;
            position: relative;
            transition: all 0.4s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: 0 4px 15px -3px rgba(0, 0, 0, 0.05);
        }
        .apartment-card:hover {
            transform: translateY(-8px) scale(1.01);
            border-color: #F59E0B;
            box-shadow: 0 20px 40px -15px rgba(245, 158, 11, 0.25), 0 8px 20px -6px rgba(15, 23, 42, 0.1);
        }

        /* Image Shimmer Light Sweep on Hover */
        .image-container {
            position: relative;
            overflow: hidden;
        }
        .image-container::after {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(
                to right,
                rgba(255, 255, 255, 0) 0%,
                rgba(255, 255, 255, 0.25) 50%,
                rgba(255, 255, 255, 0) 100%
            );
            transform: rotate(30deg) translateX(150%);
            pointer-events: none;
            transition: transform 0.8s ease;
        }
        .apartment-card:hover .image-container::after {
            transform: rotate(30deg) translateX(-150%);
        }

        .apartment-card:hover .apartment-photo {
            transform: scale(1.07);
        }
        .apartment-photo {
            transition: transform 0.6s cubic-bezier(0.16, 1, 0.3, 1);
        }

        /* Specification Pill Interactive Bounce */
        .spec-pill {
            transition: all 0.25s ease;
        }
        .spec-pill:hover {
            background-color: #FEF3C7;
            color: #92400E;
            transform: translateY(-2px);
            border-color: #FDE68A;
        }
        .spec-pill:hover i {
            transform: scale(1.2);
        }
        .spec-pill i {
            transition: transform 0.25s ease;
        }

        /* WhatsApp Button Radar Wave */
        .wa-btn-pulse {
            position: relative;
            overflow: hidden;
        }
        .wa-btn-pulse:hover {
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.45);
        }

        /* Radar Ping */
        .radar-ping {
            position: absolute;
            width: 8px;
            height: 8px;
            border-radius: 9999px;
            background-color: #10B981;
            animation: liveDot 1.5s cubic-bezier(0, 0, 0.2, 1) infinite;
        }
    </style>

    <!-- =========================================================================
         SECTION 1: COMPACT CLEAN HEADER (Apartments First - Zero Box Clutter)
         ========================================================================= -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
        <div class="flex items-center gap-3">
            <h1 class="text-xl sm:text-2xl font-black text-slate-900 tracking-tight">
                الشقق المتاحة للحجز
            </h1>
            <span class="sr-only">منصة دَارِك لتنظيم الإيجار وتأجير الشقق</span>
            <span class="px-2.5 py-1 rounded-full text-xs font-black bg-amber-100 text-amber-900 border border-amber-200/80">
                {{ $apartments->total() ?? $apartments->count() }} شقة
            </span>
        </div>

        <a href="{{ route('client.about') }}#guest-guide"
           class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-500 hover:text-amber-700 transition self-start sm:self-auto">
            <i class="fa-solid fa-shield-halved text-amber-500"></i>
            <span>تعليمات الحجز والأسئلة الشائعة</span>
            <i class="fa-solid fa-arrow-left text-[10px]"></i>
        </a>
    </div>

    <!-- =========================================================================
         SECTION 2: APARTMENTS SHOWCASE GRID (Clean, Smooth, Direct Video Play)
         ========================================================================= -->
    @if($apartments->isEmpty())
        <div class="text-center py-16 bg-white rounded-3xl border border-slate-200 p-8 shadow-sm space-y-4">
            <div class="w-20 h-20 bg-amber-50 text-amber-500 rounded-full mx-auto flex items-center justify-center text-3xl">
                <i class="fa-solid fa-door-closed"></i>
            </div>
            <div class="space-y-1">
                <h3 class="text-base sm:text-lg font-black text-slate-900">لا توجد شقق متاحة حالياً للحجز</h3>
                <p class="text-xs text-slate-500 max-w-sm mx-auto">
                    لا تتوفر وحدات شاغرة في الوقت الحالي، يرجى معاودة الزيارة لاحقاً.
                </p>
            </div>
        </div>
    @else
        <!-- Skeleton Loading Grid (Zero Blank White Screen during filter/pagination navigation) -->
        <div id="apartmentsSkeletonGrid" class="hidden grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6" aria-hidden="true">
            @for($sk = 0; $sk < 6; $sk++)
                <div class="bg-white rounded-3xl overflow-hidden border border-slate-200 shadow-sm animate-pulse">
                    <div class="h-52 sm:h-56 bg-slate-200"></div>
                    <div class="p-5 space-y-3">
                        <div class="flex justify-between">
                            <div class="h-4 w-28 bg-slate-200 rounded-lg"></div>
                            <div class="h-4 w-16 bg-amber-100 rounded-lg"></div>
                        </div>
                        <div class="h-3 w-full bg-slate-100 rounded"></div>
                        <div class="h-3 w-2/3 bg-slate-100 rounded"></div>
                        <div class="pt-3 border-t border-slate-100 flex justify-between items-center">
                            <div class="h-6 w-20 bg-slate-200 rounded-lg"></div>
                            <div class="h-9 w-28 bg-amber-200 rounded-xl"></div>
                        </div>
                    </div>
                </div>
            @endfor
        </div>

        <div id="apartmentsRealGrid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach($apartments as $apt)
                @php
                    $coverImage = $apt->images->first();
                    $coverVideo = $apt->videos->first();
                    $hasVideo = (bool) $coverVideo;
                    $videoUrl = $coverVideo ? asset('storage/' . $coverVideo->file_path) : '';
                    $aptTitle = 'شقة ' . $apt->apartment_number . ' - الدور ' . $apt->floor_number;
                    $aptDetailsUrl = route('client.apartments.show', $apt->id);
                    $featuresArr = $apt->features ? array_slice(array_map('trim', explode(',', $apt->features)), 0, 3) : [];
                @endphp
                
                <div class="apartment-card reveal-item flex flex-col justify-between group" style="transition-delay: {{ ($loop->index % 6) * 70 }}ms;">
                    <div>
                        <!-- Image / Video Container with Skeleton Shimmer, Lazy Loading & Direct Video Play -->
                        <div class="image-container h-52 sm:h-56 bg-slate-800 relative {{ $hasVideo ? 'cursor-pointer' : '' }}"
                             @if($hasVideo)
                                 onclick="openCardVideoModal(this)"
                                 data-video-url="{{ $videoUrl }}"
                                 data-apt-title="{{ $aptTitle }}"
                                 data-apt-url="{{ $aptDetailsUrl }}"
                                 title="اضغط لمشاهدة فيديو الشقة مباشرة"
                             @endif>
                            <div class="absolute inset-0 bg-gradient-to-r from-slate-800 via-slate-700 to-slate-800 animate-pulse pointer-events-none js-img-skeleton"></div>
                            @if($coverImage)
                                <img src="{{ asset('storage/' . $coverImage->file_path) }}" 
                                     alt="شقة {{ $apt->apartment_number }}" 
                                     loading="lazy" decoding="async"
                                     class="apartment-photo w-full h-full object-cover relative z-[1] transition-opacity duration-300"
                                     onload="this.previousElementSibling && this.previousElementSibling.remove()"
                                     onerror="this.onerror=null; this.src='{{ asset('images/apartment-default.svg') }}'; this.previousElementSibling && this.previousElementSibling.remove();">
                            @elseif($coverVideo)
                                <div class="w-full h-full bg-gradient-to-br from-slate-900 via-slate-800 to-amber-950/60 relative z-[1] flex items-center justify-center">
                                    <img data-video-thumb="{{ $videoUrl }}"
                                         alt="معاينة فيديو شقة {{ $apt->apartment_number }}"
                                         class="js-video-poster hidden w-full h-full object-cover absolute inset-0 transition-opacity duration-300">
                                    <div class="js-video-placeholder text-center text-slate-400/70 select-none pointer-events-none">
                                        <i class="fa-solid fa-film text-3xl mb-1 block text-amber-400/40"></i>
                                        <span class="text-[11px] font-bold text-slate-300/80">جولة فيديو للشقة</span>
                                    </div>
                                </div>
                            @else
                                <img src="{{ asset('images/apartment-default.svg') }}" 
                                     alt="شقة {{ $apt->apartment_number }}" 
                                     loading="lazy" decoding="async"
                                     class="apartment-photo w-full h-full object-cover relative z-[1]"
                                     onload="this.previousElementSibling && this.previousElementSibling.remove()">
                            @endif

                            @if($hasVideo)
                                <!-- Center Play Overlay Hint -->
                                <div class="absolute inset-0 z-[5] flex items-center justify-center bg-slate-950/15 group-hover:bg-slate-950/30 transition pointer-events-none">
                                    <span class="w-12 h-12 rounded-full bg-slate-950/70 backdrop-blur-md border border-white/30 text-white flex items-center justify-center shadow-lg group-hover:scale-110 transition">
                                        <i class="fa-solid fa-play text-base mr-[-2px]"></i>
                                    </span>
                                </div>
                            @endif

                            <!-- Top Badges: Apartment & Floor -->
                            <div class="absolute top-3 right-3 flex items-center gap-1.5 z-10 pointer-events-none">
                                <span class="px-3 py-1 rounded-xl text-xs font-black bg-slate-950/85 backdrop-blur-md text-amber-400 border border-amber-500/30 shadow-md">
                                    شقة {{ $apt->apartment_number }}
                                </span>
                                <span class="px-2.5 py-1 rounded-xl text-xs font-bold bg-white/95 backdrop-blur-md text-slate-800 shadow-md">
                                    الدور {{ $apt->floor_number }}
                                </span>
                            </div>

                            <!-- Interactive Video Play Button Badge -->
                            @if($hasVideo)
                                <div class="absolute bottom-3 right-3 z-10">
                                    <button type="button"
                                            onclick="event.stopPropagation(); openCardVideoModal(this);"
                                            data-video-url="{{ $videoUrl }}"
                                            data-apt-title="{{ $aptTitle }}"
                                            data-apt-url="{{ $aptDetailsUrl }}"
                                            class="px-3 py-1.5 rounded-xl text-[11px] font-bold bg-rose-600 hover:bg-rose-700 active:scale-95 backdrop-blur-md text-white flex items-center gap-1.5 shadow-md transition">
                                        <i class="fa-solid fa-circle-play text-white anim-play"></i>
                                        <span>شاهد الفيديو</span>
                                    </button>
                                </div>
                            @endif

                            <!-- Featured or Available Badge -->
                            <div class="absolute bottom-3 left-3 z-10">
                                @if($apt->is_featured_on_homepage)
                                    <span class="px-2.5 py-1 rounded-xl text-[10px] font-black bg-gradient-to-r from-amber-500 to-amber-600 text-slate-950 shadow-md flex items-center gap-1.5">
                                        <i class="fa-solid fa-crown text-[10px] anim-crown"></i>
                                        <span>مختارة ومميزة</span>
                                    </span>
                                @else
                                    <span class="px-2.5 py-1 rounded-xl text-[10px] font-bold bg-emerald-600 text-white shadow-md flex items-center gap-1">
                                        <span class="w-1.5 h-1.5 rounded-full bg-white animate-ping"></span>
                                        <span>متاحة للحجز</span>
                                    </span>
                                @endif
                            </div>
                        </div>

                        <!-- Clean Streamlined Specs & Price -->
                        <div class="p-4 space-y-3">
                            <div class="flex items-center justify-between gap-2 text-xs text-slate-600">
                                <span class="font-bold text-slate-700 truncate">
                                    {{ $apt->rooms_count }} غرف
                                    @if($apt->living_rooms_count) • {{ $apt->living_rooms_count }} صالة @endif
                                    • {{ $apt->bathrooms_count }} حمام
                                    @if($apt->view_type) • {{ $apt->view_type }} @endif
                                </span>
                            </div>

                            <div class="flex items-baseline justify-between pt-1">
                                <div class="flex items-baseline gap-1">
                                    <span class="text-xl font-black text-slate-900 font-mono tracking-tight">{{ number_format($apt->daily_price, 0) }}</span>
                                    <span class="text-xs font-bold text-amber-700">ريال / ليلة</span>
                                </div>

                                @if((float) $apt->insurance_amount > 0)
                                    <span class="text-[11px] text-slate-400 font-semibold">تأمين {{ number_format($apt->insurance_amount, 0) }} ر.س</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Card Actions -->
                    <div class="px-4 pb-4">
                        <div class="grid grid-cols-2 gap-2">
                            <a href="{{ route('client.apartments.show', $apt->id) }}" 
                               class="py-2.5 bg-slate-950 hover:bg-slate-800 text-white font-black rounded-xl text-xs transition flex items-center justify-center gap-1.5 shadow-sm btn-press">
                                <i class="fa-solid fa-eye text-amber-400"></i>
                                <span>تفاصيل وحجز</span>
                            </a>

                            <a href="{{ route('client.apartments.show', $apt->id) }}#card-chat" 
                               class="py-2.5 bg-amber-500 hover:bg-amber-600 text-slate-950 font-black rounded-xl text-xs transition flex items-center justify-center gap-1.5 shadow-sm btn-press">
                                <i class="fa-solid fa-comments text-sm text-slate-950"></i>
                                <span>محادثة المالك</span>
                            </a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <!-- Pagination -->
        <div class="mt-6">
            {{ $apartments->links() }}
        </div>
    @endif
</div>

<!-- Direct Video Player Lightbox Modal (Watch Video Directly from Homepage Card) -->
<div id="cardVideoModal"
     class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/90 backdrop-blur-sm p-4"
     onclick="if (event.target === this) closeCardVideoModal()">
    <div class="relative w-full max-w-3xl bg-slate-900 rounded-3xl overflow-hidden border border-white/15 shadow-2xl">
        <div class="flex items-center justify-between px-4 py-3 border-b border-white/10 bg-slate-950/80">
            <div class="flex items-center gap-2 text-white">
                <span class="w-8 h-8 rounded-xl bg-rose-600/20 text-rose-400 flex items-center justify-center">
                    <i class="fa-solid fa-video text-sm"></i>
                </span>
                <span id="cardVideoTitle" class="font-black text-sm">فيديو جولة الشقة</span>
            </div>
            <button type="button" onclick="closeCardVideoModal()"
                    class="w-9 h-9 rounded-xl bg-white/10 hover:bg-rose-600 text-white flex items-center justify-center transition"
                    aria-label="إغلاق الفيديو">
                <i class="fa-solid fa-xmark text-base"></i>
            </button>
        </div>

        <div class="bg-black flex items-center justify-center relative min-h-[260px]">
            <div id="cardVideoSpinner" class="absolute inset-0 flex flex-col items-center justify-center gap-2 text-amber-400 pointer-events-none z-[2]">
                <i class="fa-solid fa-spinner fa-spin text-3xl"></i>
                <span class="text-xs font-bold text-slate-300">جاري تحميل الفيديو...</span>
            </div>
            <video id="cardVideoPlayer" controls playsinline preload="auto"
                   onloadeddata="document.getElementById('cardVideoSpinner')?.classList.add('hidden')"
                   oncanplay="document.getElementById('cardVideoSpinner')?.classList.add('hidden')"
                   onplaying="document.getElementById('cardVideoSpinner')?.classList.add('hidden')"
                   onerror="document.getElementById('cardVideoSpinner')?.classList.add('hidden')"
                   class="w-full max-h-[72vh] object-contain bg-black relative z-[1]"></video>
        </div>

        <div class="flex items-center justify-between gap-3 px-4 py-3 bg-slate-950/80 border-t border-white/10">
            <button type="button" onclick="closeCardVideoModal()"
                    class="px-4 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-bold transition">
                إغلاق
            </button>
            <a id="cardVideoDetailsLink" href="#"
               class="px-5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-black transition flex items-center gap-2">
                <span>تفاصيل وحجز الشقة</span>
                <i class="fa-solid fa-arrow-left text-[11px]"></i>
            </a>
        </div>
    </div>
</div>

<script>
    // Sequential single-socket video poster extractor (NEVER holds >1 HTTP connection, instantly aborts on play!)
    const DarakVideoThumbQueue = (function () {
        const queue = [];
        let activeVideo = null;
        let activeTimer = null;
        let running = false;
        let pausedForPlayback = false;

        function releaseActive() {
            if (activeTimer) {
                clearTimeout(activeTimer);
                activeTimer = null;
            }
            if (activeVideo) {
                try {
                    activeVideo.onloadeddata = null;
                    activeVideo.onseeked = null;
                    activeVideo.onerror = null;
                    activeVideo.pause();
                    activeVideo.removeAttribute('src');
                    activeVideo.load();
                } catch (_) {}
                activeVideo = null;
            }
        }

        function applyPoster(imgEl, dataUrl) {
            imgEl.src = dataUrl;
            imgEl.classList.remove('hidden');
            const holder = imgEl.parentElement?.querySelector('.js-video-placeholder');
            if (holder) holder.classList.add('hidden');
            const sk = imgEl.closest('.image-container')?.querySelector('.js-img-skeleton');
            if (sk) sk.remove();
        }

        function processNext() {
            if (pausedForPlayback || running) return;
            const imgEl = queue.shift();
            if (!imgEl) return;

            const url = imgEl.getAttribute('data-video-thumb');
            if (!url) {
                processNext();
                return;
            }

            // Instant zero-byte hit from sessionStorage if captured earlier
            const cacheKey = 'darak_vthumb:' + url;
            try {
                const cached = sessionStorage.getItem(cacheKey);
                if (cached) {
                    applyPoster(imgEl, cached);
                    processNext();
                    return;
                }
            } catch (_) {}

            running = true;
            const vid = document.createElement('video');
            vid.muted = true;
            vid.playsInline = true;
            vid.preload = 'metadata';
            vid.crossOrigin = 'anonymous';
            activeVideo = vid;

            const finish = () => {
                releaseActive();
                running = false;
                if (!pausedForPlayback) {
                    setTimeout(processNext, 80);
                }
            };

            const captureFrame = () => {
                try {
                    if (vid.videoWidth > 0 && vid.videoHeight > 0) {
                        const scale = Math.min(1, 480 / vid.videoWidth);
                        const canvas = document.createElement('canvas');
                        canvas.width = Math.max(1, Math.round(vid.videoWidth * scale));
                        canvas.height = Math.max(1, Math.round(vid.videoHeight * scale));
                        const ctx = canvas.getContext('2d');
                        ctx.drawImage(vid, 0, 0, canvas.width, canvas.height);
                        const dataUrl = canvas.toDataURL('image/jpeg', 0.72);
                        if (dataUrl && dataUrl.length > 200) {
                            applyPoster(imgEl, dataUrl);
                            try { sessionStorage.setItem(cacheKey, dataUrl); } catch (_) {}
                        }
                    }
                } catch (_) {}
                finish();
            };

            vid.onloadeddata = () => {
                if (vid.readyState >= 2) {
                    try {
                        vid.currentTime = Math.min(0.2, (vid.duration || 1) * 0.05);
                    } catch (_) {
                        captureFrame();
                    }
                }
            };
            vid.onseeked = captureFrame;
            vid.onerror = finish;

            // Never wait more than 4s for a single thumbnail
            activeTimer = setTimeout(finish, 4000);
            vid.src = url;
            vid.load();
        }

        return {
            enqueue(imgEl) {
                const sk = imgEl.closest('.image-container')?.querySelector('.js-img-skeleton');
                if (sk) sk.remove();
                queue.push(imgEl);
                processNext();
            },
            pauseAndAbort() {
                pausedForPlayback = true;
                releaseActive();
                running = false;
            },
            resume() {
                pausedForPlayback = false;
                processNext();
            }
        };
    })();

    function openCardVideoModal(el) {
        const modal = document.getElementById('cardVideoModal');
        const player = document.getElementById('cardVideoPlayer');
        const spinner = document.getElementById('cardVideoSpinner');
        const titleEl = document.getElementById('cardVideoTitle');
        const linkEl = document.getElementById('cardVideoDetailsLink');
        if (!modal || !player || !el) return;

        const videoUrl = el.getAttribute('data-video-url');
        if (!videoUrl) return;

        // Immediately abort any thumbnail fetch so 100% of HTTP sockets & bandwidth serve THIS video
        DarakVideoThumbQueue.pauseAndAbort();

        titleEl.textContent = el.getAttribute('data-apt-title') || 'فيديو جولة الشقة';
        linkEl.setAttribute('href', el.getAttribute('data-apt-url') || '#');

        if (spinner) spinner.classList.remove('hidden');

        player.pause();
        player.removeAttribute('src');
        player.load();
        player.src = videoUrl;
        player.load();

        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.style.overflow = 'hidden';

        const playPromise = player.play();
        if (playPromise && typeof playPromise.catch === 'function') {
            playPromise.catch(() => {
                // On strict mobile policies where autoplay-with-sound is blocked, hide spinner so user taps play cleanly
                if (spinner) spinner.classList.add('hidden');
            });
        }
    }

    function closeCardVideoModal() {
        const modal = document.getElementById('cardVideoModal');
        const player = document.getElementById('cardVideoPlayer');
        const spinner = document.getElementById('cardVideoSpinner');
        if (!modal || !player) return;

        player.pause();
        player.removeAttribute('src');
        player.load();
        if (spinner) spinner.classList.add('hidden');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.style.overflow = '';

        DarakVideoThumbQueue.resume();
    }

    // Hydrate video card thumbnails sequentially (1 socket at a time, cached in sessionStorage)
    (function () {
        const posters = document.querySelectorAll('.js-video-poster[data-video-thumb]');
        if (!posters.length) return;
        posters.forEach((imgEl) => DarakVideoThumbQueue.enqueue(imgEl));
    })();

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeCardVideoModal();
        }
    });

    (function () {
        const realGrid = document.getElementById('apartmentsRealGrid');
        const skeletonGrid = document.getElementById('apartmentsSkeletonGrid');
        if (!realGrid || !skeletonGrid) return;

        function showApartmentsSkeleton() {
            realGrid.classList.add('hidden');
            skeletonGrid.classList.remove('hidden');
            skeletonGrid.classList.add('grid');
        }

        document.querySelectorAll('form[method="GET"], nav[role="navigation"] a').forEach((el) => {
            if (el.tagName === 'FORM') {
                el.addEventListener('submit', showApartmentsSkeleton);
            } else {
                el.addEventListener('click', showApartmentsSkeleton);
            }
        });
    })();
</script>
@endsection
