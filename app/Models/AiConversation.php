<?php

// namespace App\Models;

// use Illuminate\Database\Eloquent\Model;
// use Illuminate\Database\Eloquent\SoftDeletes;
// use Illuminate\Database\Eloquent\Relations\BelongsTo;
// use Illuminate\Database\Eloquent\Relations\HasMany;

// class AiConversation extends Model
// {
//     use SoftDeletes;

//     protected $fillable = [
//         'ai_agent_id',
//         'channel_connection_id',
//         'customer_id',
//         'external_chat_id',
//         'external_user_id',
//         'customer_name',
//         'customer_username',
//         'status',
//         'last_message_at',
//         'order_id',
//         'metadata',
//     ];

//     protected function casts(): array
//     {
//         return [
//             'last_message_at' => 'datetime',
//             'metadata' => 'array',
//         ];
//     }

//     public function agent(): BelongsTo
//     {
//         return $this->belongsTo(AiAgent::class, 'ai_agent_id');
//     }

//     public function channelConnection(): BelongsTo
//     {
//         return $this->belongsTo(
//             ChannelConnection::class,
//             'channel_connection_id'
//         );
//     }

//     public function customer(): BelongsTo
//     {
//         return $this->belongsTo(Customer::class);
//     }

//     public function order(): BelongsTo
//     {
//         return $this->belongsTo(Order::class);
//     }

//     public function messages(): HasMany
//     {
//         return $this->hasMany(AiMessage::class, 'conversation_id');
//     }
// }


namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiConversation extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'ai_agent_id',
        'channel_connection_id',
        'customer_id',
        'external_chat_id',
        'external_user_id',
        'customer_name',
        'customer_username',
        'status',
        'last_message_at',
        'order_id',
        'metadata',
        'ai_paused_at',
        'ai_paused_by',
        'ai_pause_reason',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'ai_paused_at' => 'datetime',
            'ai_paused_by' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(AiAgent::class, 'ai_agent_id');
    }

    public function channelConnection(): BelongsTo
    {
        return $this->belongsTo(
            ChannelConnection::class,
            'channel_connection_id'
        );
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'conversation_id');
    }

    public function aiPausedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ai_paused_by');
    }

    public function isAiPaused(): bool
    {
        return $this->ai_paused_at !== null;
    }
}
