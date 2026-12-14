<?php

namespace App\Models\GeneralHouse;

use App\Casts\GhUtcDateTime;
use App\Models\User;
use App\Services\GeneralHouse\Orders\GhPickupEligibilityService;
use App\Support\GeneralHouse\GhOrderStatus;
use Database\Factories\GeneralHouse\GhOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class GhOrder extends Model
{
    /**
     * Scope only: rows are soft-deleted exclusively by GhOrderDeletionService, which stamps
     * deleted_at in UTC through the cast. Never call ->delete() on an order directly.
     *
     * @use HasFactory<GhOrderFactory>
     */
    use HasFactory, SoftDeletes;

    protected $table = 'gh_orders';

    /**
     * Status, drivers, and transition timestamps are service-authored (forceFill).
     * Notes/scheduling remain fillable for non-authoritative updates.
     *
     * @var list<string>
     */
    protected $fillable = [
        'notes',
        'scheduling_notes',
    ];

    protected function casts(): array
    {
        return [
            // Operational instants: UTC via GhUtcDateTime (not app.timezone).
            'pickup_starts_at' => GhUtcDateTime::class,
            'pickup_ends_at' => GhUtcDateTime::class,
            'scheduled_delivery_at' => GhUtcDateTime::class,
            'picked_up_at' => GhUtcDateTime::class,
            'invoice_issued_at' => GhUtcDateTime::class,
            'delivered_at' => GhUtcDateTime::class,
            'cancelled_at' => GhUtcDateTime::class,
            'deleted_at' => GhUtcDateTime::class,
            'auto_promote_held' => 'boolean',
            'auto_promote_held_at' => GhUtcDateTime::class,
            'estimated_subtotal' => 'decimal:2',
            'customer_id' => 'integer',
            'address_id' => 'integer',
            'zone_id' => 'integer',
            'contract_id' => 'integer',
            'pickup_driver_id' => 'integer',
            'delivery_driver_id' => 'integer',
            'pickup_confirmed_by' => 'integer',
            'delivered_by' => 'integer',
            'cancelled_by' => 'integer',
            'deleted_by' => 'integer',
            'auto_promote_held_by' => 'integer',
        ];
    }

    protected static function newFactory(): GhOrderFactory
    {
        return GhOrderFactory::new();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(GhCustomer::class, 'customer_id');
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(GhCustomerAddress::class, 'address_id');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(GhZone::class, 'zone_id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(GhB2bContract::class, 'contract_id');
    }

    public function pickupDriver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pickup_driver_id');
    }

    public function deliveryDriver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivery_driver_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(GhOrderLine::class, 'order_id')->orderBy('sort_order')->orderBy('id');
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(GhInvoice::class, 'order_id');
    }

    public function cashCollections(): HasMany
    {
        return $this->hasMany(GhDriverCashCollection::class, 'order_id')->orderBy('collected_at')->orderBy('id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(GhOrderAssignment::class, 'order_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(GhOrderEvent::class, 'order_id')->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function acceptance(): HasOne
    {
        return $this->hasOne(GhOpsTaskAcceptance::class, 'order_id')
            ->where('task_type', 'PICKUP');
    }

    public function receivedLines(): HasMany
    {
        return $this->hasMany(GhOrderReceivedLine::class, 'order_id')->orderBy('sort_order')->orderBy('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(GhOrderAttempt::class, 'order_id')->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function pickupConfirmedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pickup_confirmed_by');
    }

    public function deliveredByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }

    public function cancelledByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function deletedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function isEditableOperationally(): bool
    {
        if ($this->invoice_issued_at !== null || $this->picked_up_at !== null) {
            return false;
        }

        if ($this->status === GhOrderStatus::CANCELLED) {
            return false;
        }

        return GhOrderStatus::isPrePickup($this->status);
    }

    public function isPickupEligible(?Carbon $now = null): bool
    {
        return app(GhPickupEligibilityService::class)
            ->isEligibleForPickup($this->pickup_starts_at, $now);
    }
}
