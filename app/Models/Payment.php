<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const TX_PENDING = 'pending';
    public const TX_SETTLEMENT = 'settlement';
    public const TX_CAPTURE = 'capture';
    public const TX_DENY = 'deny';
    public const TX_CANCEL = 'cancel';
    public const TX_EXPIRE = 'expire';

    public const PAYMENT_TYPE_LABELS = [
        'bank_transfer' => 'Virtual Account (Bank Transfer)',
        'echannel' => 'Mandiri Bill (Virtual Account)',
        'permata' => 'Permata Virtual Account',
        'qris' => 'QRIS',
        'gopay' => 'GoPay',
        'shopeepay' => 'ShopeePay',
        'cstore' => 'Gerai Retail (Alfamart/Indomaret)',
        'credit_card' => 'Kartu Kredit / Debit',
    ];

    protected $fillable = [
        'order_id',
        'midtrans_order_id',
        'snap_token',
        'snap_redirect_url',
        'proof_path',
        'amount',
        'payment_type',
        'status',
        'transaction_status',
        'fraud_status',
        'midtrans_transaction_id',
        'rejection_reason',
        'verified_by',
        'verified_at',
        'paid_at',
        'is_late_settlement',
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'verified_at' => 'datetime',
            'paid_at' => 'datetime',
            'is_late_settlement' => 'boolean',
            'raw_payload' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isMidtransPending(): bool
    {
        return filled($this->midtrans_order_id)
            && filled($this->snap_token)
            && ($this->transaction_status === self::TX_PENDING || ($this->transaction_status === null && $this->status === 'pending'));
    }

    public function isMidtransPaid(): bool
    {
        return $this->transaction_status === self::TX_SETTLEMENT
            || ($this->transaction_status === self::TX_CAPTURE && $this->fraud_status === 'accept')
            || $this->status === 'settlement';
    }

    public function isMidtransFailed(): bool
    {
        return in_array($this->transaction_status, [self::TX_DENY, self::TX_CANCEL, self::TX_EXPIRE], true)
            || in_array($this->status, [self::TX_DENY, self::TX_CANCEL, self::TX_EXPIRE], true);
    }

    public function paymentTypeLabel(): string
    {
        if (!$this->payment_type) {
            return 'Midtrans Snap';
        }

        return self::PAYMENT_TYPE_LABELS[$this->payment_type]
            ?? ucwords(str_replace('_', ' ', $this->payment_type));
    }

    public function statusBadgeLabel(): string
    {
        $tx = $this->transaction_status ?: $this->status;

        return match ($tx) {
            self::TX_SETTLEMENT, 'approved' => 'Lunas (Settlement)',
            self::TX_CAPTURE => $this->fraud_status === 'accept' ? 'Lunas (Capture)' : 'Menunggu Review Fraud',
            self::TX_PENDING => 'Menunggu Pembayaran',
            self::TX_DENY => 'Ditolak (Deny)',
            self::TX_CANCEL => 'Dibatalkan (Cancel)',
            self::TX_EXPIRE => 'Kedaluwarsa (Expire)',
            'rejected' => 'Ditolak',
            default => strtoupper((string) $tx),
        };
    }
}
