<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Member extends Model
{
    use HasFactory;

    protected $fillable = [
        'full_name',
        'date_of_birth',
        'age',
        'national_id',
        'email',
        'profile_image',
        'gender',
        'marital_status',
        'primary_school',
        'is_baptized',
        'takes_holy_communion',
        'presbytery',
        'parish',
        'congregation',
        'e_kanisa_number',
        'telephone',
        'location_county',
        'location_subcounty',
        'is_active',
        'email_verified_at',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'is_baptized' => 'boolean',
        'takes_holy_communion' => 'boolean',
        'is_active' => 'boolean',
        'email_verified_at' => 'datetime',
    ];

    public function dependencies()
    {
        return $this->hasMany(Dependency::class);
    }
}
