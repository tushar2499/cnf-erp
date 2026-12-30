<?php

namespace App\Models\NasFreights;

use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Model;

class NasFreightsBranch extends Model
{
    use HasAuditUsers;

    protected $table = 'nas_freights_branches';

    protected $fillable = [
        'name', 'code', 'export_job_code', 'address', 'phone', 'sea_license_no', 'air_license_no', 'road_license_no', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** The branch's license number for a job's shipment mode. */
    public function licenseNoFor(?string $mode): ?string
    {
        return match ($mode) {
            'Sea'   => $this->sea_license_no,
            'Air'   => $this->air_license_no,
            'Road'  => $this->road_license_no,
            default => null,
        };
    }
}
