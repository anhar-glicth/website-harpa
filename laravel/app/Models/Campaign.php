<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    protected $fillable = [
        'author_id',
        'group_id',
        'title',
        'description',
        'category',
        'target_amount',
        'current_amount',
        'foto',
        'status',
        'is_internal',
    ];

    protected $casts = [
        'is_internal' => 'boolean',
    ];

    /**
     * Scope kampanye yang tampil di halaman publik (disetujui & bukan campaign internal).
     */
    public function scopePublicVisible($query)
    {
        $query->where('status', 'approved');
        if (\Illuminate\Support\Facades\Schema::hasColumn($this->getTable(), 'is_internal')) {
            $query->where(function ($q) {
                $q->where('is_internal', false)->orWhereNull('is_internal');
            });
        }
        return $query;
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function group()
    {
        return $this->belongsTo(ProgramGroup::class, 'group_id');
    }

    public function donations()
    {
        return $this->hasMany(Donation::class);
    }

    public function distributions()
    {
        return $this->hasMany(Distribution::class, 'campaign_id');
    }

    public function updates()
    {
        return $this->hasMany(CampaignUpdate::class);
    }

    public function targets()
    {
        return $this->hasMany(Target::class, 'program_id');
    }
}
