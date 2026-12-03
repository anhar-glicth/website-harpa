<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Donation extends Model
{
    protected $fillable = [
        'campaign_id',
        'user_id',
        'worker_id',
        'payment_via_id',
        'donor_channel_id',
        'pic_user_id',
        'transaction_id',
        'donor_name',
        'donor_phone',
        'donor_email',
        'amount',
        'message',
        'notes',
        'payment_method',
        'bank',
        'source',
        'pic',
        'payment_status',
        'tracking_status',
        'proof_image',
        'admin_note',
        'donation_date',
    ];

    protected $casts = [
        'donation_date' => 'datetime',
    ];

    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function collector()
    {
        return $this->belongsTo(User::class, 'worker_id');
    }

    public function paymentVia()
    {
        return $this->belongsTo(PaymentVia::class, 'payment_via_id');
    }

    public function donorChannel()
    {
        return $this->belongsTo(DonorChannel::class, 'donor_channel_id');
    }

    public function picUser()
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }
}
