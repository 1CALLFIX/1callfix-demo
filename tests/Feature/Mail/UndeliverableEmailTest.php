<?php

namespace Tests\Feature\Mail;

use App\Services\Reporting\DailyDigestDispatchService;
use App\Support\UndeliverableEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Rbac\RbacTestHelpers;
use Tests\TestCase;

/**
 * Owner 2026-11-30, Zoho weekly summary: 188 sent, 101 hard bounced (53%), "exceeded the 5% limit". The Daily Digest
 * and alerts went to the test logins (@1callfix.test) every day. No email is ever sent to an address that cannot
 * receive mail.
 */
class UndeliverableEmailTest extends TestCase
{
    use RbacTestHelpers;
    use RefreshDatabase;

    /** @return \Illuminate\Support\Collection<int, \Symfony\Component\Mailer\SentMessage> */
    private function sent()
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages();
    }

    private function recipients(int $index): array
    {
        return array_map(fn ($a) => $a->getAddress(), $this->sent()[$index]->getOriginalMessage()->getTo());
    }

    public function test_reserved_domains_are_undeliverable_and_real_ones_are_not(): void
    {
        foreach (['test.franchise@1callfix.test', 'a@example.com', 'a@mail.example.org', 'x@foo.invalid', 'x@localhost', 'no-at-sign', '', 'x@nodot'] as $bad) {
            $this->assertTrue(UndeliverableEmail::is($bad), $bad);
        }
        foreach (['info@1callfix.com', 'someone@gmail.com', 'a@testing.in', 'a@example.co.in', 'A@GMAIL.COM'] as $good) {
            $this->assertFalse(UndeliverableEmail::is($good), $good);
        }
    }

    public function test_a_message_only_for_test_logins_is_not_sent_at_all(): void
    {
        Mail::mailer('array')->raw('Hello', fn ($m) => $m->to('test.franchise@1callfix.test')->subject('Digest'));

        $this->assertCount(0, $this->sent());
    }

    public function test_test_logins_are_taken_off_a_message_that_also_has_a_real_recipient(): void
    {
        Mail::mailer('array')->raw('Hello', fn ($m) => $m->to(['test.support@1callfix.test', 'info@1callfix.com'])
            ->cc('test.city-admin@1callfix.test')->subject('Alert'));

        $this->assertCount(1, $this->sent());
        $this->assertSame(['info@1callfix.com'], $this->recipients(0));
        $this->assertSame([], $this->sent()[0]->getOriginalMessage()->getCc());
        $this->assertStringNotContainsString('1callfix.test', $this->sent()[0]->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertCount(1, $this->sent()[0]->getEnvelope()->getRecipients());
    }

    public function test_the_daily_digest_reaches_the_real_admin_only(): void
    {
        $real = $this->makeSuperAdmin();
        $real->forceFill(['email' => 'boss@1callfix.com'])->save();
        $testLogin = $this->makeSuperAdmin();
        $testLogin->forceFill(['email' => 'test.country-admin@1callfix.test'])->save();

        app(DailyDigestDispatchService::class)->sendToday();

        $to = $this->sent()->map(fn ($m) => $m->getOriginalMessage()->getTo()[0]->getAddress())->all();
        $this->assertContains('boss@1callfix.com', $to);
        $this->assertNotContains('test.country-admin@1callfix.test', $to);
    }
}
