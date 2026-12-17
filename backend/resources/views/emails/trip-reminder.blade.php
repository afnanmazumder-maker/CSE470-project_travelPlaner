{{-- R18: reminder and daily digest email. --}}
<!doctype html>
<html>
<body style="font-family: Arial, sans-serif; background: #f4f7f8; padding: 24px; color: #1f2933;">
    <div style="max-width: 520px; margin: 0 auto; background: #ffffff; border-radius: 10px; padding: 24px;">
        <p style="margin: 0 0 4px; font-size: 12px; letter-spacing: .08em; text-transform: uppercase; color: #6d28d9;">{{ $notification->type_label }}</p>
        <h2 style="margin: 0 0 12px; font-size: 18px;">{{ $notification->title }}</h2>
        <p style="line-height: 1.5;">{!! nl2br(e($notification->message)) !!}</p>
        @if ($link)
            <p style="margin-top: 20px;">
                <a href="{{ $link }}" style="background: #2563eb; color: #ffffff; padding: 10px 16px; border-radius: 6px; text-decoration: none;">Open in Voyenta</a>
            </p>
        @endif
        <p style="font-size: 11px; color: #94a3b8; margin-top: 20px;">You can change which reminders you get in Voyenta → Notifications → Settings.</p>
    </div>
</body>
</html>
