<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procesamientos_mensaje', function (Blueprint $table) {
            $table->id();
            $table->string('message_id', 64)->unique();
            $table->string('correlation_id', 64)->index();
            $table->unsignedBigInteger('pedido_id')->nullable();
            $table->string('tipo_evento', 100);
            $table->string('estado_procesamiento', 20)->default('pendiente');
            $table->unsignedInteger('intentos')->default(0);
            $table->timestamp('fecha_publicacion')->nullable();
            $table->timestamp('fecha_inicio')->nullable();
            $table->timestamp('fecha_finalizacion')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['correlation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('procesamientos_mensaje');
    }
};
