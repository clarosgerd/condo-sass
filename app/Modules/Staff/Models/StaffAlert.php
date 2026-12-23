<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Shared\Tenancy\BelongsToCondominium;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PE4 (PER-09): un turno sin cubrir del que ya se avisó. La clave es la del turno en el día
 * (`AttendanceDay`), así cada uno se avisa una sola vez.
 *
 * @property int $id
 * @property int $condominium_id
 * @property string $slot_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StaffAlert extends Model
{
    use BelongsToCondominium;
}
