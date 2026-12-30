<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The goods were replaced, so runs in progress can't continue. High scores stay. */
    public function up(): void
    {
        DB::table('games')->whereNull('finished_at')->delete();
    }

    public function down(): void {}
};
