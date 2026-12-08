<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O disparo deixou de ter a opção "Todos os contatos": agora é sempre para os inscritos dos eventos marcados.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('disparos', function (Blueprint $table) {
            $table->dropColumn('todos_contatos');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('disparos', function (Blueprint $table) {
            $table->boolean('todos_contatos')->default(false)->after('whatsapp_mensagem_id');
        });
    }
};
