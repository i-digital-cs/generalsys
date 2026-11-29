<?php

namespace App\Models\GeneralHouse;

use Database\Factories\GeneralHouse\GhCustomerAddressFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GhCustomerAddress extends Model
{
    /** @use HasFactory<GhCustomerAddressFactory> */
    use HasFactory;

    protected $table = 'gh_customer_addresses';

    protected $fillable = [
        'customer_id',
        'zone_id',
        'label',
        'building',
        'street',
        'area',
        'directions',
        'latitude',
        'longitude',
        'is_default',
        'default_for_customer_id',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'customer_id' => 'integer',
            'zone_id' => 'integer',
            'default_for_customer_id' => 'integer',
        ];
    }

    protected static function newFactory(): GhCustomerAddressFactory
    {
        return GhCustomerAddressFactory::new();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(GhCustomer::class, 'customer_id');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(GhZone::class, 'zone_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(GhOrder::class, 'address_id');
    }

    /**
     * Complete address text for UI; never truncate for display.
     * Prefer directions (full address). Legacy rows may only have building/street/area.
     */
    public function fullAddressText(): string
    {
        $directions = trim((string) ($this->directions ?? ''));
        if ($directions !== '') {
            return $directions;
        }

        return collect([$this->building, $this->street, $this->area])
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->implode(', ');
    }

    /**
     * Compact card summary — does not rewrite stored text.
     * Long Google Maps URLs are summarized for display only.
     *
     * @return array{text: string, title: string, is_maps_link: bool}
     */
    public function compactDisplayAddress(): array
    {
        $full = $this->fullAddressText();
        $title = $full !== '' ? $full : '—';
        if ($full !== '' && preg_match('#https?://(?:www\.)?(?:google\.com/maps|maps\.google\.com|maps\.app\.goo\.gl|goo\.gl|g\.co)\S*#i', $full)) {
            return [
                'text' => __('gh.location.maps_link_stored'),
                'title' => $title,
                'is_maps_link' => true,
            ];
        }
        if (mb_strlen($full) > 140) {
            return [
                'text' => mb_substr($full, 0, 137).'…',
                'title' => $title,
                'is_maps_link' => false,
            ];
        }

        return [
            'text' => $title,
            'title' => $title,
            'is_maps_link' => false,
        ];
    }
}
