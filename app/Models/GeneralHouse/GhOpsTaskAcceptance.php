<?php

namespace App\Models\GeneralHouse;

use App\Casts\GhUtcDateTime;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GhOpsTaskAcceptance extends Model
{
    protected $table = 'gh_ops_task_acceptance';

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'task_type',
        'accepted_at',
        'accepted_by',
        'accepted_role',
        'arrangement_status',
        'driver_visible',
        'sequenced_at',
        'sequenced_by',
    ];

    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'accepted_by' => 'integer',
            'sequenced_by' => 'integer',
            'driver_visible' => 'boolean',
            'accepted_at' => GhUtcDateTime::class,
            'sequenced_at' => GhUtcDateTime::class,
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(GhOrder::class, 'order_id');
    }

    public function acceptor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    public function isPending(): bool
    {
        return $this->arrangement_status === 'PENDING';
    }
}
