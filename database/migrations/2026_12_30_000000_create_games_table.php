<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->char('player', 64)->index()->comment('SHA-256 of the player cookie');
            $table->string('name', 20)->nullable();
            $table->json('state');
            $table->unsignedInteger('rev')->default(1)->comment('Goes up with every move');
            $table->unsignedTinyInteger('day')->default(1);
            $table->bigInteger('score')->nullable();
            $table->string('outcome', 10)->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['score', 'finished_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('games');
    }
};
