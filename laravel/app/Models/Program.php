<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Program extends Model
{
    use HasFactory;

    protected $table = 'programs';

    protected $fillable = [
        'code',
        'name',
        'program_group_id',
        'wilayah',
        'jenis_bantuan',
        'jenis_dana',
        'penerima',
        'momen',
        'description',
        'status',
    ];

    public function programGroup()
    {
        return $this->belongsTo(ProgramGroup::class, 'program_group_id');
    }

    public function distributions()
    {
        return $this->hasMany(Distribution::class, 'program_id');
    }

    public function marketingAds()
    {
        return $this->hasMany(MarketingAdsData::class, 'program_id');
    }
}
