<?php

namespace App\Services\Mail;

use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class SmtpFailure
{
    // Transport errors can contain addresses, credentials and arbitrary server text.
    // Only a fixed, translated diagnosis may cross the HTTP boundary.
    public static function describe(TransportExceptionInterface $error, bool $arabic): string
    {
        $message = $error->getMessage();
        [$en, $ar] = match (true) {
            preg_match('/getaddrinfo|name or service not known|name resolution|nodename nor servname/i', $message) === 1 =>
                ['Cannot resolve the SMTP hostname. Check DNS.', 'تعذّر العثور على عنوان خادم البريد. تحقّق من اسم الخادم وDNS.'],
            preg_match('/failed to authenticate|authenticator supported|^535\b/i', $message) === 1, $error->getCode() === 535 =>
                ['SMTP authentication failed. Check the account and password.', 'فشلت مصادقة SMTP. تحقّق من الحساب وكلمة المرور.'],
            preg_match('/STARTTLS|TLS required|certificate|SSL operation|crypto|handshake/i', $message) === 1 =>
                ['SMTP encryption failed. Check TLS mode, port and certificate.', 'فشل تشفير اتصال البريد. تحقّق من نوع TLS والمنفذ والشهادة.'],
            preg_match('/connection (could not|refused|timed out|reset)|timed out|stream closed|network is unreachable/i', $message) === 1 =>
                ['Cannot connect to SMTP. Check the host, port and network.', 'تعذّر الاتصال بخادم البريد. تحقّق من الخادم والمنفذ والشبكة.'],
            $error->getCode() >= 400 && $error->getCode() < 600 =>
                ['SMTP rejected the request. Check sender, recipient and provider policy.', 'رفض خادم البريد الطلب. تحقّق من المرسل والمستلم وسياسة المزود.'],
            default => ['SMTP request failed.', 'تعذّر إتمام طلب البريد.'],
        };

        return $arabic ? $ar : $en;
    }
}
