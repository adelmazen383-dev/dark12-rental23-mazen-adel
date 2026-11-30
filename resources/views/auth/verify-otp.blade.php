<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="48x48" href="{{ asset('images/favicon-48.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
    <title>تعيين كلمة مرور جديدة - منصة دارك</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        body { font-family: 'Cairo', sans-serif; }
        @keyframes authFloatIn {
            from { opacity: 0; transform: translateY(24px) scale(0.97); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .auth-card-in { animation: authFloatIn 0.55s cubic-bezier(0.16, 1, 0.3, 1) both; }
    </style>
</head>
<body class="bg-slate-900 min-h-screen flex items-center justify-center p-4 selection:bg-amber-500 selection:text-white relative overflow-x-hidden">
    <div class="fixed -top-24 -right-24 w-72 h-72 rounded-full bg-amber-500/15 blur-3xl pointer-events-none"></div>
    <div class="fixed -bottom-24 -left-24 w-72 h-72 rounded-full bg-indigo-500/15 blur-3xl pointer-events-none"></div>
    <div class="relative z-10 max-w-md w-full bg-white rounded-3xl shadow-2xl p-6 sm:p-8 border border-slate-100 auth-card-in">
        <!-- Brand Header -->
        <div class="text-center mb-6">
            <div class="w-20 h-20 mx-auto mb-3 rounded-2xl overflow-hidden bg-white p-1 border-2 border-amber-400 shadow-md flex items-center justify-center">
                <img src="{{ asset('images/dark-logo.jpg') }}" alt="شعار منصة دارك" class="w-full h-full object-cover rounded-xl">
            </div>
            <h2 class="text-xl font-black text-gray-900">تعيين كلمة مرور جديدة</h2>
            <p class="text-xs text-gray-500 mt-1">منصة دَارِك لتنظيم الإيجار</p>
        </div>

        @if(session('success'))
            <div class="mb-4 p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs flex items-center gap-2">
                <i class="fa-solid fa-circle-check text-emerald-600 text-base"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if($errors->any())
            <div class="mb-4 p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
                @foreach($errors->all() as $error)
                    <div class="flex items-start gap-2">
                        <i class="fa-solid fa-circle-exclamation text-rose-600 mt-0.5 flex-shrink-0"></i>
                        <span>{{ $error }}</span>
                    </div>
                @endforeach
            </div>
        @endif

        @if(empty($hasValidLink))
            <div class="mb-5 p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-2 text-center">
                <i class="fa-solid fa-link-slash text-rose-500 text-2xl"></i>
                <p class="font-bold">رابط إعادة تعيين كلمة المرور غير صالح أو ناقص.</p>
                <p class="text-rose-700/90">يرجى فتح الرابط مباشرة من بريدك الإلكتروني أو طلب رابط جديد (صالح لمدة 15 دقيقة فقط).</p>
                <a href="{{ route('password.request') }}" class="inline-flex items-center gap-2 mt-2 px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-black transition">
                    <i class="fa-solid fa-rotate-right"></i>
                    <span>طلب رابط استعادة جديد</span>
                </a>
            </div>
        @else
            <div class="mb-5 p-3 rounded-2xl bg-slate-50 border border-slate-200 text-slate-700 text-xs flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fa-solid fa-shield-check text-emerald-600 text-sm"></i>
                    <span class="truncate max-w-[220px]" dir="ltr">{{ $email }}</span>
                </div>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700">رابط آمن 256-bit</span>
            </div>

            <form action="{{ route('password.update') }}" method="POST" class="space-y-4">
                @csrf
                <input type="hidden" name="email" value="{{ $email }}">
                <input type="hidden" name="token" value="{{ $token }}">

                <!-- New Password -->
                <div>
                    <label class="block text-xs font-bold text-gray-700 mb-1">كلمة المرور الجديدة * (8 خانات كحد أدنى)</label>
                    <div class="relative">
                        <input type="password" id="newPassword" name="password" required minlength="8" maxlength="128" autocomplete="new-password"
                            class="w-full pl-10 pr-3.5 py-2.5 rounded-xl border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-amber-500 text-left" dir="ltr" placeholder="••••••••">
                        <button type="button" onclick="toggleResetPass('newPassword', this)" class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 text-xs">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                </div>

                <!-- Confirm New Password -->
                <div>
                    <label class="block text-xs font-bold text-gray-700 mb-1">تأكيد كلمة المرور الجديدة *</label>
                    <div class="relative">
                        <input type="password" id="confirmPassword" name="password_confirmation" required minlength="8" maxlength="128" autocomplete="new-password"
                            class="w-full pl-10 pr-3.5 py-2.5 rounded-xl border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-amber-500 text-left" dir="ltr" placeholder="••••••••">
                        <button type="button" onclick="toggleResetPass('confirmPassword', this)" class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 text-xs">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="w-full py-3 bg-amber-500 hover:bg-amber-600 text-slate-950 font-black rounded-xl shadow-md transition active:scale-[0.98] text-sm flex items-center justify-center gap-2">
                    <i class="fa-solid fa-lock"></i>
                    <span>حفظ كلمة المرور وتأمين الحساب</span>
                </button>
            </form>
        @endif

        <div class="mt-6 pt-5 border-t border-gray-100 flex items-center justify-between text-xs">
            <a href="{{ route('login') }}" class="text-gray-500 hover:text-gray-800 flex items-center gap-1">
                <i class="fa-solid fa-arrow-right"></i>
                <span>العودة لتسجيل الدخول</span>
            </a>
            <a href="{{ route('client.apartments.index') }}" class="text-amber-600 hover:text-amber-700 font-bold">
                تصفح الشقق
            </a>
        </div>
    </div>
    <script>
        function toggleResetPass(id, btn) {
            const inp = document.getElementById(id);
            if (!inp) return;
            const show = inp.type === 'password';
            inp.type = show ? 'text' : 'password';
            btn.innerHTML = show ? '<i class="fa-regular fa-eye-slash"></i>' : '<i class="fa-regular fa-eye"></i>';
        }
    </script>
</body>
</html>
