<?php

namespace App\Models;

use App\Contracts\Orderable;
use App\Support\Modules;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Phase 22.2: implements Orderable — see PHASE_22_2_ORDER_ENGINE_
 * ARCHITECTURE_DECISION.md. Every method below is a one-line delegation to
 * a column this class already had; this is a zero-behavior-change addition,
 * not a refactor.
 */
class Booking extends Model implements Orderable
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'bookings';

    protected static function booted(): void
    {
        // THUMB RULE: a booking that carries a coupon benefit can never switch payment method
        // afterwards (web, API, provider app, admin alike) — in particular never to cash.
        static::updating(function (Booking $booking) {
            // A child of a coupon bundle keeps the bundle's method even when its own coupon_id is empty
            // (e.g. a member-priced child), so no child can diverge from the parent.
            $inBenefitBundle = $booking->isDirty('payment_method') && $booking->booking_bundle_id
                && BookingBundle::whereKey($booking->booking_bundle_id)->whereNotNull('coupon_id')->exists();

            \App\Services\Payments\OnlinePaymentGuard::assertMethodUnchanged(
                $booking,
                $booking->isDirty('payment_method') && ($booking->hasCouponBenefit() || $inBenefitBundle || $booking->hasFlashSaleBenefit() || $booking->hasMemberDiscountBenefit() || (float) $booking->referral_balance_used > 0)
            );
        });

        // Step 5: freeze the cancellation policy in force at booking time; every later fee reads this.
        static::creating(function (Booking $booking) {
            if ($booking->cancellation_policy_snapshot === null) {
                $booking->cancellation_policy_snapshot = \App\Services\Cancellation\PolicySettings::snapshot($booking);
            }
        });
    }

    public function quotes() { return $this->hasMany(BookingQuote::class); }

    /**
     * What the customer actually pays for the quoted service: gross
     * price_quoted minus the coupon discount (decision D1 — price_quoted
     * itself stays gross so commission/payout/fee bases are untouched).
     * EVERY place that collects money for a booking reads this, never
     * price_quoted. Approved extras are never discounted. The part paid
     * from the referral balance (owner decision 2026-10-17) is subtracted
     * the same way, so Razorpay collects only the rest.
     */
    /**
     * Owner rule 2026-11-07 — NO PAYMENT, NO BOOKING. An online booking whose payment has not arrived is only a
     * payment attempt: the customer, admin lists, counts and alerts never see it as a booking, nothing is sent to a
     * professional, and it expires unpaid (UnpaidAttemptSweep). Razorpay's capture turns it into the booking.
     * (Status 'pending' = not yet paid; 'cancelled' = an attempt that expired or was replaced.)
     */
    public function isPaymentAttempt(): bool
    {
        // A booking just created has no payment_status loaded yet: the column's default is 'pending'.
        return $this->payment_method === 'online'
            && ($this->payment_status ?? 'pending') === 'pending'
            && in_array($this->status ?? 'pending', ['pending', 'cancelled'], true);
    }

    /** Real bookings only: every list, count and report a person reads. */
    public function scopeBooked($query)
    {
        return $query->where(fn ($q) => $q->where('payment_method', '!=', 'online')
            ->orWhereNull('payment_method')
            ->orWhere('payment_status', '!=', 'pending')
            ->orWhereNotIn('status', ['pending', 'cancelled']));
    }

    /** Payment attempts only (Admin → Bookings → "Payment attempts (not booked)"). */
    public function scopePaymentAttempts($query)
    {
        return $query->where('payment_method', 'online')->where('payment_status', 'pending')->whereIn('status', ['pending', 'cancelled']);
    }

    public function amountPayable(): float
    {
        return round(max((float) $this->price_quoted - (float) ($this->coupon_discount_amount ?? 0) - (float) ($this->referral_balance_used ?? 0), 0), 2);
    }

    /** True when this booking carries a coupon benefit (THUMB RULE: it must be paid online and can never switch to cash). */
    public function hasCouponBenefit(): bool
    {
        return $this->coupon_id !== null || (float) ($this->coupon_discount_amount ?? 0) > 0;
    }

    /** True when this booking was priced from a flash sale (a benefit: online payment only, never switchable to cash). */
    public function hasFlashSaleBenefit(): bool
    {
        return $this->exists && FlashSaleRedemption::where('booking_id', $this->id)->exists();
    }

    /** True when a Prime / membership price discount was consumed for this booking (online payment only, never switchable to cash). */
    public function hasMemberDiscountBenefit(): bool
    {
        return $this->exists && UsageLedger::where('booking_id', $this->id)
            ->where('event_type', 'consume')->where('monetary_delta', '<', 0)->exists();
    }

    public function coupon() { return $this->belongsTo(Coupon::class); }
    public function callAttempts() { return $this->hasMany(BookingCallAttempt::class); }

    protected $fillable = [
        'code',
        'booking_bundle_id',
        'franchise_id',
        'zone_id',
        'customer_id',
        'provider_id',
        'assigned_worker_id',
        'service_id',
        'address_id',
        'status',
        'dispatch_deadline_at',
        'dispatch_escalated_at',
        'scheduled_offers_sent_at',
        'scheduled_last_offer_at',
        'scheduled_early_warning_at',
        'scheduled_urgent_alert_at',
        'scheduled_reminder_1_at',
        'scheduled_reminder_2_at',
        'scheduled_at',
        'price_quoted',
        'price_final',
        'payment_status',
        'payment_method',
        'is_priority',
        'coupon_id',
        'coupon_discount_amount',
        'coupon_snapshot',
        'cancellation_reason_id',
        'cancellation_note',
        'cancellation_fee',
        'customer_note',
        'acquisition',
        'start_otp',
        'start_otp_expires_at',
        'start_otp_attempts',
        'start_otp_verified_at',
        'completion_otp',
        'completion_otp_expires_at',
        'completion_otp_attempts',
        'completion_otp_verified_at',
        'completed_at',
        'hold_category',
        'hold_reason',
        'hold_note',
        'on_hold_since',
        // REF 1CF-CANCEL-POLICY-001
        'cancelled_by_role',
        'spares_sourced_by',
        'spares_expected_at',
        'interim_progress_percent',
        'interim_amount',
        'interim_parts_cost',
        'interim_evidence',
        'interim_declared_at',
        'interim_dispute_status',
        'interim_disputed_at',
        'interim_dispute_note',
        'cancellation_fee_basis',
        'spares_notices',
        'cancellation_policy_snapshot',
        'arrival_lat',
        'arrival_lng',
        'arrival_verified_at',
        'arrival_distance_m',
    ];

    /** The service's own part of price_quoted, without the minimum-bill and distance parts (VisitCharges). */
    public function servicePrice(): float
    {
        return round((float) $this->price_quoted - (float) $this->minimum_topup - (float) $this->distance_charge, 2);
    }

    protected $casts = [
        'is_priority' => 'boolean',
        'scheduled_at' => 'datetime',
        'completed_at' => 'datetime',
        // REF 1CF-IMPLEMENT-20260922-L01
        'dispatch_deadline_at' => 'datetime',
        'dispatch_escalated_at' => 'datetime',
        // REF 1CF-SCHEDULING-DISPATCH-001
        'scheduled_offers_sent_at' => 'datetime',
        'scheduled_last_offer_at' => 'datetime',
        'scheduled_early_warning_at' => 'datetime',
        'scheduled_urgent_alert_at' => 'datetime',
        'scheduled_reminder_1_at' => 'datetime',
        'scheduled_reminder_2_at' => 'datetime',
        'on_hold_since' => 'datetime',
        'spares_expected_at' => 'date',
        'interim_evidence' => 'array',
        'interim_amount' => 'decimal:2',
        'interim_declared_at' => 'datetime',
        'interim_disputed_at' => 'datetime',
        'cancellation_fee_basis' => 'array',
        'spares_notices' => 'array',
        'cancellation_policy_snapshot' => 'array',
        'acquisition' => 'array',
        'coupon_snapshot' => 'array',
        'arrival_verified_at' => 'datetime',
        // Phase E5 — booking OTP hardening metadata (see BookingOtpService).
        'start_otp_expires_at' => 'datetime',
        'start_otp_verified_at' => 'datetime',
        'completion_otp_expires_at' => 'datetime',
        'completion_otp_verified_at' => 'datetime',
    ];
    public function franchise() { return $this->belongsTo(Franchise::class); }
    public function zone() { return $this->belongsTo(Zone::class); }
    public function customer() { return $this->belongsTo(User::class, 'customer_id'); }
    public function provider() { return $this->belongsTo(Provider::class); }
    /** Phase B0.2 — who is physically executing this booking, if delegated. provider_id (accountable Partner) is unaffected either way. */
    public function assignedWorker() { return $this->belongsTo(FieldWorker::class, 'assigned_worker_id'); }
    public function service() { return $this->belongsTo(Service::class); }
    public function address() { return $this->belongsTo(Address::class); }
    public function options() { return $this->hasMany(BookingOption::class); }
    public function extraItems() { return $this->hasMany(BookingExtraItem::class); }
    public function statusHistory() { return $this->hasMany(BookingStatusHistory::class); }
    public function dispatchAttempts() { return $this->hasMany(DispatchAttempt::class); }
    /** Phase 21 item TECH-4 -- ChatMessage::booking() already existed since Phase 6; this is just the missing inverse side, not a schema change. */
    public function chatMessages() { return $this->hasMany(ChatMessage::class); }
    public function payment() { return $this->hasOne(Payment::class); }
    /** Phase E1 — the multi-service wrapper this booking belongs to, if any. NULL for every standalone single-service booking. */
    public function bundle() { return $this->belongsTo(BookingBundle::class, 'booking_bundle_id'); }
    public function commission() { return $this->hasOne(Commission::class); }
    public function compensations() { return $this->hasMany(BookingCompensation::class); }
    public function review() { return $this->hasOne(Review::class); }
    public function cancellationRequests() { return $this->hasMany(BookingCancellationRequest::class); }
    public function cancellationReason() { return $this->belongsTo(CancellationReason::class); }

    // ============================== Orderable ==============================

    public function moduleCode(): string { return Modules::SERVICE; }
    public function orderCode(): string { return $this->code; }
    public function orderFranchiseId(): int { return $this->franchise_id; }
    public function orderZoneId(): ?int { return $this->zone_id; }
    public function orderCustomerId(): int { return $this->customer_id; }
    public function orderTotalPrice(): float { return (float) ($this->price_final ?? $this->price_quoted); }
    public function orderStatus(): string { return $this->status; }
}
