<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', fn (Blueprint $t) => $t->boolean('sales_paused')->default(false));
        Schema::table('parties', fn (Blueprint $t) => $t->boolean('notify_host')->default(true));
    }

    public function down(): void
    {
        Schema::table('parties', fn (Blueprint $t) => $t->dropColumn('notify_host'));
        Schema::table('events', fn (Blueprint $t) => $t->dropColumn('sales_paused'));
    }
};
