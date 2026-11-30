<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إعادة تعيين كلمة المرور - منصة دارك</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background-color: #f8fafc;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            color: #1e293b;
            direction: rtl;
            text-align: right;
        }
        .container {
            max-width: 540px;
            margin: 30px auto;
            background: #ffffff;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.06);
            border: 1px solid #e2e8f0;
        }
        .header {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            padding: 28px 24px;
            text-align: center;
        }
        .header h1 {
            color: #ffffff;
            font-size: 20px;
            margin: 0;
            font-weight: 800;
        }
        .header p {
            color: #fbbf24;
            font-size: 12px;
            margin: 6px 0 0;
            font-weight: 600;
        }
        .content {
            padding: 32px 28px;
        }
        .greeting {
            font-size: 16px;
            font-weight: bold;
            color: #0f172a;
            margin-bottom: 12px;
        }
        .text {
            font-size: 14px;
            line-height: 1.7;
            color: #475569;
            margin-bottom: 24px;
        }
        .cta-wrap {
            text-align: center;
            margin: 28px 0;
        }
        .cta-btn {
            display: inline-block;
            background: #f59e0b;
            color: #0f172a !important;
            text-decoration: none;
            font-weight: 800;
            font-size: 15px;
            padding: 14px 32px;
            border-radius: 12px;
        }
        .timer-notice {
            font-size: 12px;
            color: #92400e;
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 10px;
            padding: 12px 16px;
            margin-top: 16px;
            text-align: center;
        }
        .fallback-url {
            word-break: break-all;
            font-family: monospace;
            font-size: 11px;
            color: #475569;
            background: #f1f5f9;
            padding: 10px 12px;
            border-radius: 8px;
            direction: ltr;
            text-align: left;
            margin-top: 16px;
        }
        .warning-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 16px;
            font-size: 12px;
            color: #64748b;
            line-height: 1.6;
            margin-top: 20px;
        }
        .footer {
            background: #f8fafc;
            padding: 18px;
            text-align: center;
            font-size: 11px;
            color: #94a3b8;
            border-top: 1px solid #e2e8f0;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>منصة دَارِك</h1>
            <p>إعادة تعيين كلمة المرور الآمنة</p>
        </div>
        <div class="content">
            <div class="greeting">مرحباً {{ $name }}،</div>
            <p class="text">
                تلقينا طلباً لإعادة تعيين كلمة المرور الخاصة بحسابك في منصة دَارِك. اضغط على الزر أدناه لتعيين كلمة مرور جديدة:
            </p>
            <div class="cta-wrap">
                <a href="{{ $resetUrl }}" class="cta-btn">تعيين كلمة مرور جديدة</a>
            </div>
            <div class="timer-notice">
                ⏱️ هذا الرابط صالح لمدة <strong>{{ $ttlMinutes }} دقيقة فقط</strong> ويُستخدم لمرة واحدة فقط.
            </div>
            <p class="text" style="margin-top: 20px; margin-bottom: 8px; font-size: 12px;">
                إذا لم يعمل الزر، يمكنك نسخ الرابط التالي ولصقه في المتصفح:
            </p>
            <div class="fallback-url">{{ $resetUrl }}</div>
            <div class="warning-box">
                🔒 <strong>تنبيه أمني:</strong> إذا لم تطلب إعادة تعيين كلمة المرور، يرجى تجاهل هذه الرسالة ولا تشارك هذا الرابط مع أي شخص. عند تغيير كلمة المرور، سيتم تسجيل الخروج تلقائياً من جميع الأجهزة الأخرى لحماية حسابك.
            </div>
        </div>
        <div class="footer">
            &copy; {{ date('Y') }} منصة دَارِك لتنظيم الإيجار — جميع الحقوق محفوظة.
        </div>
    </div>
</body>
</html>
