<?php

namespace Modules\Setup\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Kitchen station (Kitchen, Bar, Tandoor…). KOT lines are routed by the item's station. */
class Station extends Model
{
    use BelongsToTenant, HasUlids, SoftDeletes;

    protected $guarded = ['id', 'tenant_id'];
}
