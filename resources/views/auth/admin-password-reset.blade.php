<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>إعادة تعيين كلمة مرور المسؤول</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; background: #f6f8fc; color: #172033; font-family: Arial, sans-serif; }
        main { width: min(100%, 440px); padding: 32px; border: 1px solid #e5eaf2; border-radius: 16px; background: #fff; box-shadow: 0 12px 36px rgb(15 23 42 / 7%); }
        h1 { margin: 0 0 8px; font-size: 24px; }
        p { margin: 0 0 24px; color: #64748b; line-height: 1.7; }
        label { display: block; margin: 16px 0 7px; font-weight: 600; }
        input { width: 100%; min-height: 44px; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font: inherit; }
        button { width: 100%; min-height: 46px; margin-top: 24px; border: 0; border-radius: 8px; background: #2563eb; color: white; font: inherit; font-weight: 700; cursor: pointer; }
        .errors { margin: 16px 0; color: #b91c1c; }
    </style>
</head>
<body>
<main>
    <h1>إعادة تعيين كلمة مرور المسؤول</h1>
    <p>اختر كلمة مرور جديدة لا تقل عن 12 حرفًا، ثم سجّل الدخول بها.</p>
    @if ($errors->any())
        <div class="errors" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('admin-password-reset.store') }}">
        @csrf
        <label for="password">كلمة المرور الجديدة</label>
        <input id="password" name="password" type="password" minlength="12" maxlength="72" required autocomplete="new-password">
        <label for="password_confirmation">تأكيد كلمة المرور</label>
        <input id="password_confirmation" name="password_confirmation" type="password" minlength="12" maxlength="72" required autocomplete="new-password">
        <button type="submit">حفظ كلمة المرور الجديدة</button>
    </form>
</main>
</body>
</html>