<?php

namespace App\Support;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Owner 2026-11-30 (Zoho CPaaS weekly summary: 188 sent, 101 hard bounced, 53%, "exceeded the 5% limit ... to avoid
 * account block"): the Daily Digest and admin alerts were going to the test logins (@1callfix.test) every day. A
 * reserved domain (RFC 2606 / 6761) can never receive mail, so no email is ever sent to one, whatever sends it: those
 * addresses are taken off every outgoing message, and a message left with nobody to send to is not sent at all.
 */
final class UndeliverableEmail
{
    /** Top-level domains that never receive mail. */
    private const RESERVED_TLDS = ['test', 'example', 'invalid', 'localhost', 'local'];

    /** Second-level domains reserved for documentation. */
    private const RESERVED_DOMAINS = ['example.com', 'example.net', 'example.org'];

    public static function is(?string $email): bool
    {
        $email = strtolower(trim((string) $email));
        $at = strrpos($email, '@');
        if ($at === false) {
            return true;
        }
        $domain = rtrim(substr($email, $at + 1), '.');
        if ($domain === '' || ! str_contains($domain, '.')) {
            return true;
        }

        foreach (self::RESERVED_DOMAINS as $reserved) {
            if ($domain === $reserved || str_ends_with($domain, '.'.$reserved)) {
                return true;
            }
        }

        return in_array(substr($domain, strrpos($domain, '.') + 1), self::RESERVED_TLDS, true);
    }

    /** MessageSending listener: false cancels the send (Laravel's Mailer::shouldSendMessage). */
    public static function filter(MessageSending $event): ?bool
    {
        $message = $event->message;
        if (! $message instanceof Email) {
            return null;
        }

        $dropped = [];
        $keep = function (array $addresses) use (&$dropped): array {
            return array_values(array_filter($addresses, function (Address $address) use (&$dropped) {
                if (self::is($address->getAddress())) {
                    $dropped[] = $address->getAddress();

                    return false;
                }

                return true;
            }));
        };

        $to = $keep($message->getTo());
        $cc = $keep($message->getCc());
        $bcc = $keep($message->getBcc());

        if ($dropped === []) {
            return null;
        }

        Log::info('Email not sent to an address that cannot receive mail', ['to' => $dropped, 'subject' => $message->getSubject()]);

        if ($to === [] && $cc === [] && $bcc === []) {
            return false;
        }

        // Headers are replaced only after we know someone is left to receive it.
        $message->getHeaders()->remove('To');
        $message->getHeaders()->remove('Cc');
        $message->getHeaders()->remove('Bcc');
        if ($to !== []) {
            $message->to(...$to);
        }
        if ($cc !== []) {
            $message->cc(...$cc);
        }
        if ($bcc !== []) {
            $message->bcc(...$bcc);
        }

        return null;
    }
}
