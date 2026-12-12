<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

final class AddressChallenge extends Mailable
{
    public function __construct(public readonly string $digits, private readonly string $purpose, private readonly bool $arabic) {}

    public function build(): self
    {
        $purpose = match ($this->purpose) {
            'contact' => $this->arabic ? 'تأكيد بريد جهة الاتصال' : 'Confirm contact email',
            'signup' => $this->arabic ? 'تأكيد بريد التسجيل' : 'Confirm signup email',
        };
        $body = $this->arabic
            ? "رمز التحقق من بريدك هو <bdi>{$this->digits}</bdi>. تنتهي صلاحيته بعد خمس دقائق. إذا لم تطلب الرمز فتجاهل هذه الرسالة."
            : "Your email verification code is {$this->digits}. It expires in five minutes. Ignore this email if you did not request it.";
        $dir = $this->arabic ? 'rtl' : 'ltr';

        return $this->subject($purpose)->html("<div dir=\"$dir\"><p>$purpose</p><p>$body</p></div>");
    }
}
