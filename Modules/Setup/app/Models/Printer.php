<?php

namespace Modules\Setup\Models;

use App\Core\Tenancy\BelongsToOutlet;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Thermal printer on the outlet's network: bills and/or the KOTs of some stations. */
class Printer extends Model
{
    use BelongsToOutlet, HasUlids, SoftDeletes;

    public const CONNECTIONS = ['network' => 'Network (LAN / Wi-Fi)', 'windows' => 'Windows shared printer (USB)'];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['station_ids' => 'array', 'prints_bills' => 'boolean', 'is_active' => 'boolean'];
    }

    public function printsStation(string $stationId): bool
    {
        return in_array($stationId, $this->station_ids ?? [], true);
    }
}
