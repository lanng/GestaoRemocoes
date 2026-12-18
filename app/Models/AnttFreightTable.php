<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnttFreightTable extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'name',
        'effective_from',
        'diesel_reference_price',
        'is_active',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'diesel_reference_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<AnttFreightCoefficient, $this>
     */
    public function coefficients(): HasMany
    {
        return $this->hasMany(AnttFreightCoefficient::class);
    }

    public static function active(): ?self
    {
        return self::query()
            ->where('is_active', true)
            ->latest('effective_from')
            ->latest('id')
            ->first();
    }
}
