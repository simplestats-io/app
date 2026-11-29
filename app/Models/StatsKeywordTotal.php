<?php

namespace App\Models;

use App\Concerns\HasProjectAccessScope;
use App\Concerns\HasTeamScope;
use Illuminate\Database\Eloquent\Model;

class StatsKeywordTotal extends Model
{
    use HasProjectAccessScope;
    use HasTeamScope;

    public $timestamps = false;

    protected $guarded = [];
}
