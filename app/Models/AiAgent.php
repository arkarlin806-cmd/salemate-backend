<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiAgent extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'provider',
        'model',
        'system_prompt',
        'welcome_message',
        'fallback_message',
        'temperature',
        'max_tokens',
        'is_active',
        'auto_reply_enabled',
        'order_creation_enabled',
        'require_customer_confirmation',
        'supports_myanmar',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'temperature' => 'decimal:2',
            'max_tokens' => 'integer',
            'is_active' => 'boolean',
            'auto_reply_enabled' => 'boolean',
            'order_creation_enabled' => 'boolean',
            'require_customer_confirmation' => 'boolean',
            'supports_myanmar' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
