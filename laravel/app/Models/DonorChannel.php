<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DonorChannel extends Model
{
    protected $fillable = ['name', 'code', 'status'];

    public function donations()
    {
        return $this->hasMany(Donation::class, 'donor_channel_id');
    }
}
