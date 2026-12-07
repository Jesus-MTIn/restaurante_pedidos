<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mensajes_enrutamiento', function (Blueprint $table) {
            $table->id();
            $table->string('message_id', 64)->unique();
            $table->string('correlation_id', 100)->index();
            $table->string('tipo', 100)->index();
            $table->string('prioridad', 10);
            $table->unsignedBigInteger('pedido_id')->nullable()->index();
            $table->json('datos')->nullable();
            $table->string('estado', 30)->default('recibido')->index();
            $table->string('destino', 100)->nullable();
            $table->string('routing_key', 100)->nullable();
            $table->string('filtro_resultado', 20)->nullable();
            $table->text('filtro_motivo')->nullable();
            $table->string('consumidor', 100)->nullable();
            $table->text('resultado_procesamiento')->nullable();
            $table->unsignedInteger('intentos')->default(0);
            $table->timestamp('fecha_publicacion')->nullable();
            $table->timestamp('fecha_procesamiento')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['correlation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mensajes_enrutamiento');
    }
};
