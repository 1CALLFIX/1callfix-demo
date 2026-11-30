<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AdminOpsAlertNotification;
use App\Notifications\Channels\PushChannel;
use App\Notifications\Support\ChannelResolver;
use Illuminate\Support\Facades\Log;

/**
 * Fans a single operational event out to every admin who opted in to
 * order alerts (users.push_ops_alerts = true AND has an fcm_token). One
 * place so the two hook sites — booking creation and Razorpay capture —
 * stay one line each and can't drift.
 *
 * Best-effort: a failure here must never roll back a booking or a
 * payment-capture webhook, so every send is guarded.
 */
class AdminOpsAlertService
{
    /**
     * Critical alert types that are also emailed to admins (0d). Key = the
     * setting suffix (alerts.email.<key>), value = label on the Alert Emails
     * screen. Default ON when the setting was never saved. Email is
     * independent of push: no opt-in flag and no fcm_token needed.
     */
    public const EMAIL_TYPES = [
        'payment_amount_mismatch' => 'Payment amount mismatch',
        'refund_failed' => 'Refund failed (any refund path)',
        'mismatch_refund_escalation' => 'Mismatch refund approval escalation',
        'dispute_refund_escalation' => 'Pricing-dispute refund approval escalation',
        'charge_waiver_escalation' => 'Charge waiver approval escalation',
        'cancel_payout_failed' => 'Cancellation payout failed',
        'dispatch_job_failure' => 'Dispatch job failure',
        'parcel_refused' => 'Parcel refused at pickup by the rider',
        'backup_failed' => 'Off-site backup late or failing (and when it works again)',
        // Owner 2026-11-30: a franchise enquiry is a possible sale, so the Super Admins hear about it at once.
        'franchise_enquiry' => 'New franchise enquiry (to Super Admins, the moment it arrives)',
    ];

    public static function emailSettingKey(string $type): string
    {
        return "alerts.email.{$type}";
    }

    public function emailEnabled(string $type): bool
    {
        if (! array_key_exists($type, self::EMAIL_TYPES)) {
            return false;
        }

        $value = Setting::get(self::emailSettingKey($type));

        return ($value === null || trim((string) $value) === '') ? true : (bool) (int) $value;
    }

    /**
     * Emails the alert to every admin account (Super Admin or anyone holding
     * a role assignment) for whom $eligible() is true — the same audience
     * test the push fan-out applies, minus the push opt-in and fcm_token.
     * Suspended and email-less accounts are skipped. Best-effort per admin.
     *
     * The same admins also get it in their Admin Inbox (owner 2026-11-30), even when its email is switched off.
     *
     * @param  callable(User): bool  $eligible
     */
    private function emailTo(string $type, string $event, \Illuminate\Database\Eloquent\Model $subject, callable $eligible, bool $inbox = true): void
    {
        if ($inbox) {
            $this->toInbox($event, $subject, $eligible);
        }

        if (! $this->emailEnabled($type)) {
            return;
        }

        User::query()
            ->whereNotNull('email')->where('email', '!=', '')
            ->where('status', '!=', 'suspended')
            ->where(fn ($q) => $q->where('role', 'super_admin')->orWhereHas('roleAssignments'))
            ->chunkById(200, function ($admins) use ($type, $event, $subject, $eligible) {
                foreach ($admins as $admin) {
                    try {
                        if (! $eligible($admin)) {
                            continue;
                        }

                        $admin->notify(new AdminOpsAlertNotification($event, $subject, ['mail']));
                    } catch (\Throwable $e) {
                        Log::warning('AdminOpsAlertService: failed to queue alert email.', [
                            'type' => $type,
                            'event' => $event,
                            'admin_id' => $admin->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }

    /** A critical alert as an Admin Inbox item: the push wording, linking to the same admin page. */
    private function toInbox(string $event, \Illuminate\Database\Eloquent\Model $subject, callable $eligible): void
    {
        try {
            $alert = new AdminOpsAlertNotification($event, $subject, []);
            $copy = $alert->toPush(null);
            [$route, $params] = $alert->pushTarget();

            app(AdminInbox::class)->deliver('system_alert', $copy['title'], $copy['body'], $route, $params, null, $subject->exists ? $subject : null, $eligible);
        } catch (\Throwable $e) {
            Log::warning('AdminOpsAlertService: failed to add an alert to the inbox.', ['event' => $event, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Owner 2026-11-30: a new franchise enquiry (Partner page, role "Franchise owner") emails every Super Admin unless
     * switched off on Alert Emails, and pushes to the Super Admins who turned on order alerts. The Inbox item itself
     * is written by AdminInbox::partnerLead() for everyone who can open Partner leads.
     */
    public function franchiseEnquiry(\App\Models\PartnerLead $lead): void
    {
        $superAdmin = fn (User $admin) => $admin->role === 'super_admin';

        $this->emailTo('franchise_enquiry', 'franchise_enquiry', $lead, $superAdmin, inbox: false);

        $channels = array_values(array_intersect(ChannelResolver::resolve([]), [PushChannel::class]));
        if (empty($channels)) {
            return;
        }

        User::query()->where('role', 'super_admin')->where('status', '!=', 'suspended')
            ->where('push_ops_alerts', true)->whereNotNull('fcm_token')
            ->chunkById(200, function ($admins) use ($lead, $channels) {
                foreach ($admins as $admin) {
                    try {
                        $admin->notify(new AdminOpsAlertNotification('franchise_enquiry', $lead, $channels));
                    } catch (\Throwable $e) {
                        Log::warning('AdminOpsAlertService: failed to queue franchise enquiry push.', ['lead_id' => $lead->id, 'admin_id' => $admin->id, 'error' => $e->getMessage()]);
                    }
                }
            });
    }

    private function bookingScope(Booking $booking): array
    {
        $booking->loadMissing('franchise');

        return array_filter([
            'zone_id' => $booking->zone_id,
            'franchise_id' => $booking->franchise_id,
            'city_id' => $booking->franchise?->city_id,
            'country_id' => $booking->franchise?->country_id,
        ]);
    }

    /** Email audience for the booking-scoped alerts: operations.view covering the booking (Super Admin always). */
    private function emailToBookingOperators(string $type, string $event, Booking $booking): void
    {
        $authz = app(\App\Services\AuthorizationService::class);
        $scope = $this->bookingScope($booking);

        $this->emailTo($type, $event, $booking, fn (User $admin) => $authz->can($admin, 'operations.view', $scope));
    }

    public function bookingCreated(Booking $booking): void
    {
        $this->fanOut('booking_created', $booking);
    }

    public function paymentCaptured(Payment $payment): void
    {
        $this->fanOut('payment_captured', $payment);
    }

    /** RazorpayWebhookHandler: the gateway reported a captured amount that differs from the Payment row. */
    public function paymentAmountMismatch(Payment $payment): void
    {
        $this->fanOut('payment_amount_mismatch', $payment);

        // Email: whoever may act on it — payments.refund_mismatch over this payment's franchise (Super Admin always).
        $queue = app(\App\Services\Payments\MismatchRefundService::class);
        $franchiseId = $queue->franchiseIdFor($payment);

        $this->emailTo('payment_amount_mismatch', 'payment_amount_mismatch', $payment, fn (User $admin) => $queue->levelOf($admin, $franchiseId) !== null);
    }

    /**
     * A gateway refund call failed (RefundAlertingGateway — covers every
     * refund path, including ones that catch and only log). Email-only:
     * operations.view over the payment's franchise (Super Admin always);
     * an unknown or franchise-less payment reaches global holders only.
     */
    public function refundFailed(string $gatewayPaymentId): void
    {
        $payment = Payment::where('gateway_payment_id', $gatewayPaymentId)->latest('id')->first()
            ?? new Payment(['gateway_payment_id' => $gatewayPaymentId]);

        $queue = app(\App\Services\Payments\MismatchRefundService::class);
        $authz = app(\App\Services\AuthorizationService::class);
        $scope = $queue->scopeFor($payment->exists ? $queue->franchiseIdFor($payment) : null);

        $this->emailTo('refund_failed', 'refund_failed', $payment, fn (User $admin) => $authz->can($admin, 'operations.view', $scope));
    }

    /**
     * Parcel pickup safety (2026-10-29): a rider refused a parcel at the pickup point (banned item, sender would not
     * let them check it, or something else not right). Email-only: parcel_orders.view over the order's area (Super
     * Admin always), so the franchise team can follow up — and call the police if it is serious.
     */
    public function parcelRefused(\App\Models\ParcelOrder $order): void
    {
        $order->loadMissing('franchise');
        $scope = array_filter([
            'zone_id' => $order->zone_id, 'franchise_id' => $order->franchise_id,
            'city_id' => $order->franchise?->city_id, 'country_id' => $order->franchise?->country_id,
        ]);
        $authz = app(\App\Services\AuthorizationService::class);

        $this->emailTo('parcel_refused', 'parcel_refused', $order, fn (User $admin) => $authz->can($admin, 'parcel_orders.view', $scope));
    }

    /**
     * REF 1CF-IMPLEMENT-20260922-L01 — the T+5 dispatch-escalation alert
     * (DispatchDeadlineSweepService). Deliberately NOT routed through the
     * unscoped fanOut() above (finding C-03: that method targets every
     * admin with push_ops_alerts=true platform-wide, no geography check at
     * all) — a franchise-scoped admin in Mumbai has no business being
     * paged about a stuck booking in Chennai. Scoped per-admin against
     * their real role_assignments via AuthorizationService::can(), the
     * same additive/fail-safe coverage semantics scopeQuery() already
     * documents (super_admin and any 'global' grant see everything; a
     * covering franchise/zone/city/country grant sees its own; zero
     * covering grants sees nothing) — just applied user-by-user rather
     * than as a row filter, because the admin (not the booking) is the
     * subject being tested here.
     */
    public function dispatchEscalation(Booking $booking, bool $jobFailed = false): void
    {
        $this->fanOutScoped($jobFailed ? 'dispatch_job_failure' : 'dispatch_escalation', $booking);

        if ($jobFailed) {
            $this->emailToBookingOperators('dispatch_job_failure', 'dispatch_job_failure', $booking);
        }
    }

    /**
     * REF 1CF-IMPLEMENT-20260922-L01 — payment-failure visibility is a
     * release safeguard, not optional: DispatchDeadlineSweepService's
     * T+30 auto-cancel now survives a failing refund (the cancellation
     * itself is no longer rolled back — see that class's own docblock),
     * but "survives silently" still leaves real money stuck needing
     * manual reconciliation with nobody told. Same scoped fan-out as
     * dispatchEscalation() above, for the same reason (franchise-scoped,
     * not platform-wide).
     */
    public function autoCancelRefundFailed(Booking $booking): void
    {
        $this->fanOutScoped('dispatch_refund_failed', $booking);
        $this->emailToBookingOperators('refund_failed', 'dispatch_refund_failed', $booking);
    }

    /**
     * REF 1CF-SCHEDULING-DISPATCH-001 (Part "B" early-warning milestone) —
     * scheduled_at minus the admin-configurable early-warning-hours
     * (default 3), still unassigned. Same scoped fan-out as
     * dispatchEscalation() — franchise-scoped, not platform-wide.
     */
    public function scheduledEarlyWarning(Booking $booking): void
    {
        $this->fanOutScoped('scheduled_early_warning', $booking);
    }

    /**
     * REF 1CF-SCHEDULING-DISPATCH-001 — the urgent milestone at
     * scheduled_at minus the unified customer-scheduling buffer (Part 1),
     * still unassigned. Admin-only — no customer copy at this point (the
     * customer's own "still finding your professional" notice already
     * went out at the earlier early-warning milestone).
     */
    public function scheduledUrgentAlert(Booking $booking): void
    {
        $this->fanOutScoped('scheduled_urgent_alert', $booking);
    }

    /** REF 1CF-JOURNEY-001 — a job in progress was flagged (provider left / cannot continue). Scoped like the dispatch alerts. */
    public function jobAtRisk(Booking $booking): void
    {
        $this->fanOutScoped('job_at_risk', $booking);
    }

    /** REF 1CF-CANCEL-POLICY-001 — `cancel_charge_unpaid` | `interim_dispute` | `cancel_payout_failed`. Scoped like the dispatch alerts. */
    public function cancellationEvent(string $event, Booking $booking): void
    {
        $this->fanOutScoped($event, $booking);

        if ($event === 'cancel_payout_failed') {
            $this->emailToBookingOperators('cancel_payout_failed', 'cancel_payout_failed', $booking);
        }
    }

    /**
     * MANUAL MONEY ACTIONS escalation — a mismatch refund has sat open past
     * refund.mismatch.escalate_after_hours. Goes ONLY to holders of the
     * target level for that row's franchise (1 franchise, 2 HQ, 3 Super
     * Admin), never platform-wide, so many branches stay quiet.
     */
    public function mismatchRefundEscalation(\App\Models\MismatchRefund $refund, int $level): void
    {
        $queue = app(\App\Services\Payments\MismatchRefundService::class);
        $this->emailTo('mismatch_refund_escalation', 'mismatch_refund_escalation', $refund, fn (User $admin) => $queue->levelOf($admin, $refund->franchise_id) === $level);

        $channels = array_values(array_intersect(ChannelResolver::resolve([]), [PushChannel::class]));

        if (empty($channels)) {
            return;
        }

        $service = app(\App\Services\Payments\MismatchRefundService::class);

        User::query()
            ->where('push_ops_alerts', true)
            ->whereNotNull('fcm_token')
            ->chunkById(200, function ($admins) use ($refund, $level, $channels, $service) {
                foreach ($admins as $admin) {
                    if ($service->levelOf($admin, $refund->franchise_id) !== $level) {
                        continue;
                    }

                    try {
                        $admin->notify(new AdminOpsAlertNotification('mismatch_refund_escalation', $refund, $channels));
                    } catch (\Throwable $e) {
                        Log::warning('AdminOpsAlertService: failed to queue mismatch refund escalation.', [
                            'refund_id' => $refund->id,
                            'admin_id' => $admin->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }

    /**
     * A2/A3 — a pricing-dispute refund has waited too long at a lower level. Push + email, once per level (the caller
     * escalates each level once), to admins at exactly the target level for the dispute's franchise. Same shape as
     * mismatchRefundEscalation(); the email honours the alerts.email.dispute_refund_escalation switch.
     */
    /** F1/F2 — a charge waiver waiting too long reached $level: email (alerts.email.charge_waiver_escalation) + push to that level. */
    public function chargeWaiverEscalation(\App\Models\ChargeWaiver $waiver, int $level): void
    {
        $queue = app(\App\Services\ChargeWaiverService::class);
        $this->emailTo('charge_waiver_escalation', 'charge_waiver_escalation', $waiver, fn (User $admin) => $queue->levelOf($admin, $waiver->franchise_id) === $level);

        $channels = array_values(array_intersect(ChannelResolver::resolve([]), [PushChannel::class]));
        if (empty($channels)) {
            return;
        }

        User::query()
            ->where('push_ops_alerts', true)
            ->whereNotNull('fcm_token')
            ->chunkById(200, function ($admins) use ($waiver, $level, $channels, $queue) {
                foreach ($admins as $admin) {
                    if ($queue->levelOf($admin, $waiver->franchise_id) !== $level) {
                        continue;
                    }

                    try {
                        $admin->notify(new AdminOpsAlertNotification('charge_waiver_escalation', $waiver, $channels));
                    } catch (\Throwable $e) {
                        Log::warning('AdminOpsAlertService: failed to queue charge waiver escalation.', ['waiver_id' => $waiver->id, 'admin_id' => $admin->id, 'error' => $e->getMessage()]);
                    }
                }
            });
    }

    public function disputeRefundEscalation(\App\Models\BookingDispute $dispute, int $level): void
    {
        $queue = app(\App\Services\BookingDisputeService::class);
        $this->emailTo('dispute_refund_escalation', 'dispute_refund_escalation', $dispute, fn (User $admin) => $queue->levelOf($admin, $dispute->franchise_id) === $level);

        $channels = array_values(array_intersect(ChannelResolver::resolve([]), [PushChannel::class]));

        if (empty($channels)) {
            return;
        }

        User::query()
            ->where('push_ops_alerts', true)
            ->whereNotNull('fcm_token')
            ->chunkById(200, function ($admins) use ($dispute, $level, $channels, $queue) {
                foreach ($admins as $admin) {
                    if ($queue->levelOf($admin, $dispute->franchise_id) !== $level) {
                        continue;
                    }

                    try {
                        $admin->notify(new AdminOpsAlertNotification('dispute_refund_escalation', $dispute, $channels));
                    } catch (\Throwable $e) {
                        Log::warning('AdminOpsAlertService: failed to queue dispute refund escalation.', [
                            'dispute_id' => $dispute->id,
                            'admin_id' => $admin->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }

    private function fanOutScoped(string $event, Booking $booking): void
    {
        $channels = array_values(array_intersect(ChannelResolver::resolve([]), [PushChannel::class]));

        if (empty($channels)) {
            return;
        }

        $booking->loadMissing('franchise');

        $scope = array_filter([
            'zone_id' => $booking->zone_id,
            'franchise_id' => $booking->franchise_id,
            'city_id' => $booking->franchise?->city_id,
            'country_id' => $booking->franchise?->country_id,
        ]);

        $authz = app(\App\Services\AuthorizationService::class);

        User::query()
            ->where('push_ops_alerts', true)
            ->whereNotNull('fcm_token')
            ->chunkById(200, function ($admins) use ($event, $booking, $channels, $authz, $scope) {
                foreach ($admins as $admin) {
                    if (! $authz->can($admin, 'operations.view', $scope)) {
                        continue;
                    }

                    try {
                        $admin->notify(new AdminOpsAlertNotification($event, $booking, $channels));
                    } catch (\Throwable $e) {
                        Log::warning('AdminOpsAlertService: failed to queue scoped alert.', [
                            'event' => $event,
                            'admin_id' => $admin->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }

    /**
     * Off-site backup late/failing ($event 'failing') or fixed ('recovered'), from backups:check-offsite. Goes to
     * everyone who can open Backup & Restore (backups.restore; Super Admin always): email unless switched off on
     * the Alert Emails screen (alerts.email.backup_failed), push to those who opted in to ops alerts.
     *
     * @param  list<string>  $problems
     * @return int admins the alert was queued for
     */
    public function backupAlert(string $event, array $problems, ?string $reason = null): int
    {
        $emailOn = $this->emailEnabled('backup_failed');
        $push = array_values(array_intersect(ChannelResolver::resolve([]), [PushChannel::class]));
        $sent = 0;

        // Inbox (owner 2026-11-30): everyone who can open Backup & Restore, whatever their email / push choice.
        $copy = (new \App\Notifications\BackupAlertNotification($event, $problems, $reason, []))->toPush(null);
        app(AdminInbox::class)->deliver($event === 'recovered' ? 'system_ok' : 'system_alert', $copy['title'], $copy['body'],
            'admin.operations.backup-restore', [], null, null, fn (User $admin) => $admin->hasPermissionAnywhere('backups.restore'));

        User::query()
            ->where('status', '!=', 'suspended')
            ->where(fn ($q) => $q->where('role', 'super_admin')->orWhereHas('roleAssignments'))
            ->chunkById(200, function ($admins) use ($event, $problems, $reason, $emailOn, $push, &$sent) {
                foreach ($admins as $admin) {
                    try {
                        if (! $admin->hasPermissionAnywhere('backups.restore')) {
                            continue;
                        }

                        $channels = [];
                        if ($emailOn && trim((string) $admin->email) !== '') {
                            $channels[] = 'mail';
                        }
                        if ($push && $admin->push_ops_alerts && $admin->fcm_token) {
                            $channels = array_merge($channels, $push);
                        }
                        if ($channels === []) {
                            continue;
                        }

                        $admin->notify(new \App\Notifications\BackupAlertNotification($event, $problems, $reason, $channels));
                        $sent++;
                    } catch (\Throwable $e) {
                        Log::warning('AdminOpsAlertService: failed to queue backup alert.', [
                            'event' => $event,
                            'admin_id' => $admin->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        return $sent;
    }

    private function fanOut(string $event, Booking|Payment $subject): void
    {
        // Push ONLY — this is an operational nudge, not an inbox item, and
        // AdminOpsAlertNotification deliberately has no toMail(). Still
        // gated on the global notifications.channels setting: intersecting
        // with the resolved list means turning push off platform-wide
        // silences these too, rather than bypassing the setting.
        $channels = array_values(array_intersect(ChannelResolver::resolve([]), [PushChannel::class]));

        if (empty($channels)) {
            return;
        }

        User::query()
            ->where('push_ops_alerts', true)
            ->whereNotNull('fcm_token')
            ->chunkById(200, function ($admins) use ($event, $subject, $channels) {
                foreach ($admins as $admin) {
                    try {
                        $admin->notify(new AdminOpsAlertNotification($event, $subject, $channels));
                    } catch (\Throwable $e) {
                        Log::warning('AdminOpsAlertService: failed to queue alert.', [
                            'event' => $event,
                            'admin_id' => $admin->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });
    }
}
