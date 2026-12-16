<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnttFreightCoefficient extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'antt_freight_table_id',
        'table_code',
        'cargo_type',
        'axles',
        'ccd',
        'cc',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'axles' => 'integer',
            'ccd' => 'decimal:4',
            'cc' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<AnttFreightTable, $this>
     */
    public function table(): BelongsTo
    {
        return $this->belongsTo(AnttFreightTable::class, 'antt_freight_table_id');
    }
}
