
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_updates', function (Blueprint $table) {
            $table->foreignId('inbound_message_id')
                ->nullable()
                ->after('update_id')
                ->constrained('ai_messages')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('telegram_updates', function (Blueprint $table) {
            $table->dropForeign(['inbound_message_id']);
            $table->dropColumn('inbound_message_id');
        });
    }
};
