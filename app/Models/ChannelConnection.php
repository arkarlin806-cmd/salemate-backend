<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChannelConnection extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'ai_agent_id',
        'channel',
        'name',
        'external_account_id',
        'bot_username',
        'access_token',
        'webhook_secret',
        'is_active',
        'connected_at',
        'last_webhook_at',
        'connected_by',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'is_active' => 'boolean',
            'connected_at' => 'datetime',
            'last_webhook_at' => 'datetime',
            'settings' => 'array',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(AiAgent::class, 'ai_agent_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(
            AiConversation::class,
            'channel_connection_id'
        );
    }
}
