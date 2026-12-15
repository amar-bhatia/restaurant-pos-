<?php

namespace Modules\Setup\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A named set of tax components, e.g. "GST 5%" = CGST 2.5% + SGST 2.5%. */
class TaxGroup extends Model
{
    use BelongsToTenant, HasUlids, SoftDeletes;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['components' => 'array'];
    }

    public function totalRate(): float
    {
        return round(collect($this->components)->sum(fn ($c) => (float) $c['rate']), 3);
    }

    /** Standard Indian restaurant GST slabs, created for new restaurants. */
    public static function defaults(): array
    {
        return [
            ['name' => 'GST 5%', 'components' => [['name' => 'CGST', 'rate' => 2.5], ['name' => 'SGST', 'rate' => 2.5]]],
            ['name' => 'GST 18%', 'components' => [['name' => 'CGST', 'rate' => 9], ['name' => 'SGST', 'rate' => 9]]],
            ['name' => 'No Tax', 'components' => []],
        ];
    }
}
