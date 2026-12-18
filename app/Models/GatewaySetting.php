<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GatewaySetting extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['companies_house_api_key' => 'encrypted', 'presenter_authentication_code' => 'encrypted'];
}
