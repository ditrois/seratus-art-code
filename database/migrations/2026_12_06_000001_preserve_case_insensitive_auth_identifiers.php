<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }
        foreach (['users', 'password_resets'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('email')->collation('NOCASE')->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }
        foreach (['users', 'password_resets'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('email')->collation('BINARY')->change();
            });
        }
    }
};
