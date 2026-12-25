<?php

// namespace App\Models;

// use Illuminate\Database\Eloquent\Model;
// use Illuminate\Database\Eloquent\Relations\BelongsTo;

// class TelegramOutboundMessage extends Model
// {
//     protected $fillable = [
//         'channel_connection_id',
//         'telegram_update_id',
//         'conversation_id',
//         'inbound_message_id',
//         'chat_id',
//         'content',
//         'status',
//         'telegram_message_id',
//         'attempts',
//         'last_error',
//         'sending_started_at',
//         'sent_at',
//     ];

//     protected function casts(): array
//     {
//         return [
//             'telegram_update_id' => 'integer',
//             'conversation_id' => 'integer',
//             'inbound_message_id' => 'integer',
//             'attempts' => 'integer',
//             'sending_started_at' => 'datetime',
//             'sent_at' => 'datetime',
//         ];
//     }

//     public function channelConnection(): BelongsTo
//     {
//         return $this->belongsTo(ChannelConnection::class);
//     }

//     public function conversation(): BelongsTo
//     {
//         return $this->belongsTo(
//             AiConversation::class,
//             'conversation_id'
//         );
//     }

//     public function inboundMessage(): BelongsTo
//     {
//         return $this->belongsTo(
//             AiMessage::class,
//             'inbound_message_id'
//         );
//     }
// }


namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramOutboundMessage extends Model
{
    protected $fillable = [
        'channel_connection_id',
        'telegram_update_id',
        'conversation_id',
        'inbound_message_id',
        'chat_id',
        'content',
        'status',
        'telegram_message_id',
        'attempts',
        'last_error',
        'sending_started_at',
        'sent_at',
        'created_by_user_id',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'telegram_update_id' => 'integer',
            'conversation_id' => 'integer',
            'inbound_message_id' => 'integer',
            'created_by_user_id' => 'integer',
            'attempts' => 'integer',
            'sending_started_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function channelConnection(): BelongsTo
    {
        return $this->belongsTo(ChannelConnection::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(
            AiConversation::class,
            'conversation_id'
        );
    }

    public function inboundMessage(): BelongsTo
    {
        return $this->belongsTo(
            AiMessage::class,
            'inbound_message_id'
        );
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
