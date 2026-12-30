<?php

declare(strict_types=1);

namespace App\Modules\Support\Models;

use App\Models\User;
use App\Modules\Support\Enums\TicketKind;
use App\Modules\Support\Enums\TicketPriority;
use App\Modules\Support\Enums\TicketStatus;
use App\Modules\Tenancy\Models\Condominium;
use App\Modules\Tenancy\Models\Organization;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * SP1 (PLT-08): un pedido de una administradora al soporte de la plataforma. No es de un condominio:
 * `source_condominium_id` solo dice desde dónde se abrió.
 *
 * @property int $id
 * @property int $organization_id
 * @property int|null $source_condominium_id
 * @property int|null $opened_by
 * @property TicketKind $kind
 * @property TicketPriority $priority
 * @property string $subject
 * @property TicketStatus $status
 * @property string|null $page_url
 * @property string|null $user_agent
 * @property CarbonInterface $last_message_at
 * @property bool $last_from_platform
 * @property CarbonInterface|null $resolved_at
 * @property int|null $resolved_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Organization $organization
 * @property-read Condominium|null $sourceCondominium
 * @property-read User|null $opener
 */
final class SupportTicket extends Model
{
    protected $fillable = ['organization_id', 'source_condominium_id', 'opened_by', 'kind', 'priority', 'subject', 'page_url', 'user_agent', 'last_message_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'open', 'priority' => 'normal', 'last_from_platform' => false];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => TicketKind::class,
            'priority' => TicketPriority::class,
            'status' => TicketStatus::class,
            'last_message_at' => 'datetime',
            'last_from_platform' => 'boolean',
            'resolved_at' => 'datetime',
            'organization_id' => 'integer',
            'source_condominium_id' => 'integer',
            'opened_by' => 'integer',
            'resolved_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<Condominium, $this>
     */
    public function sourceCondominium(): BelongsTo
    {
        return $this->belongsTo(Condominium::class, 'source_condominium_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return HasMany<SupportMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class, 'ticket_id');
    }
}
