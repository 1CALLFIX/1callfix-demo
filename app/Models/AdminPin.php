<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An admin's secret PIN. Read and written only through App\Services\Security\AdminPins. */
class AdminPin extends Model
{
    protected $fillable = ['user_id', 'pin', 'wrong_tries', 'wait_until'];

    protected $hidden = ['pin'];

    protected $casts = ['wait_until' => 'datetime', 'wrong_tries' => 'integer'];
}
