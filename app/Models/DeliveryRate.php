<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryRate extends Model
{
    protected $fillable = [
        'delivery_service_id',
        'delivery_township_id',
        'base_fee',
        'additional_weight_fee',
        'free_delivery_minimum',
        'estimated_days_min',
        'estimated_days_max',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'base_fee' => 'decimal:2',
            'additional_weight_fee' => 'decimal:2',
            'free_delivery_minimum' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function deliveryService(): BelongsTo
    {
        return $this->belongsTo(DeliveryService::class);
    }

    public function township(): BelongsTo
    {
        return $this->belongsTo(DeliveryTownship::class, 'delivery_township_id');
    }
}
