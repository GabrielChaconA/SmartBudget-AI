<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SBI-11. En las bases creadas con schema.sql las tablas ya existen: solo se completan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('conversations')) {
            Schema::create('conversations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->text('title');
                $table->timestamps();
            });
        } else {
            // El título se guarda cifrado y no cabe en VARCHAR(255).
            Schema::table('conversations', fn (Blueprint $table) => $table->text('title')->change());
        }

        if (! Schema::hasTable('messages')) {
            Schema::create('messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
                $table->string('sender', 50);
                $table->text('content');
                $table->timestamps();
            });
        }

        // seed.sql inserta IDs explícitos sin avanzar las secuencias de PostgreSQL.
        if (DB::getDriverName() === 'pgsql') {
            foreach (['conversations', 'messages'] as $table) {
                DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), COALESCE((SELECT MAX(id) FROM {$table}), 0) + 1, false)");
            }
        }

        if (! Schema::hasIndex('conversations', 'conversations_user_updated_index')) {
            Schema::table('conversations', fn (Blueprint $table) => $table->index(['user_id', 'updated_at'], 'conversations_user_updated_index'));
        }
        if (! Schema::hasIndex('messages', 'messages_conversation_index')) {
            Schema::table('messages', fn (Blueprint $table) => $table->index('conversation_id', 'messages_conversation_index'));
        }
        foreach (['intent' => 30, 'prompt_version' => 50] as $column => $length) {
            if (! Schema::hasColumn('messages', $column)) {
                Schema::table('messages', fn (Blueprint $table) => $table->string($column, $length)->nullable());
            }
        }

        if (Schema::hasTable('settings') && ! Schema::hasColumn('settings', 'declared_debt')) {
            Schema::table('settings', fn (Blueprint $table) => $table->decimal('declared_debt', 15, 2)->nullable());
        }
    }

    /** Las conversaciones no se borran al revertir: solo se quita lo que agregó esta migración. */
    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('messages_conversation_index');
            $table->dropColumn(['intent', 'prompt_version']);
        });
        Schema::table('conversations', fn (Blueprint $table) => $table->dropIndex('conversations_user_updated_index'));

        if (Schema::hasTable('settings') && Schema::hasColumn('settings', 'declared_debt')) {
            Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('declared_debt'));
        }
    }
};
