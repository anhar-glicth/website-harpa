<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Prospect extends Model
{
    protected $fillable = [
        'name',
        'phone',
        'email',
        'office_id',
        'pic_id',
        'fundraiser_id',
        'media_id',
        'method_id',
        'type_id',
        'response_id',
        'program_group_id',
        'campaign_id',
        'segment',
        'potential_amount',
        'address',
        'notes',
        'prospect_date',
        'converted_user_id',
        'converted_at',
        'is_active',
    ];

    protected $casts = [
        'potential_amount' => 'decimal:2',
        'prospect_date'    => 'date',
        'converted_at'     => 'datetime',
        'is_active'        => 'boolean',
    ];

    public function office()
    {
        return $this->belongsTo(Office::class);
    }

    public function pic()
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    public function fundraiser()
    {
        return $this->belongsTo(Fundraiser::class);
    }

    public function media()
    {
        return $this->belongsTo(ProspectMedia::class, 'media_id');
    }

    public function method()
    {
        return $this->belongsTo(ProspectMethod::class, 'method_id');
    }

    public function type()
    {
        return $this->belongsTo(ProspectType::class, 'type_id');
    }

    public function masterResponse()
    {
        return $this->belongsTo(MasterProspectResponse::class, 'response_id');
    }

    public function programGroup()
    {
        return $this->belongsTo(ProgramGroup::class);
    }

    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }

    public function convertedUser()
    {
        return $this->belongsTo(User::class, 'converted_user_id');
    }

    public function responses()
    {
        return $this->hasMany(ProspectResponse::class);
    }

    public function latestResponse()
    {
        return $this->hasOne(ProspectResponse::class)->latestOfMany();
    }
}
