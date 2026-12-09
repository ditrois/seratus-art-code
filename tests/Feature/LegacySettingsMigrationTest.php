<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class LegacySettingsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_settings_are_adopted_without_reseeding_or_changing_values(): void
    {
        DB::table('settings')->where('key', 'maksimal_saldo_kas')->update(['value' => '12345678']);
        $before = DB::table('settings')->get()->toJson();
        $migration = require database_path('migrations/2025_02_07_082128_create_settings_table.php');
        $migration->up();
        $this->assertSame($before, DB::table('settings')->get()->toJson());
    }

    public function test_unrecognized_existing_table_shape_is_not_silently_adopted(): void
    {
        Schema::drop('settings');
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('unexpected');
        });
        $migration = require database_path('migrations/2025_02_07_082128_create_settings_table.php');
        $this->expectException(RuntimeException::class);
        $migration->up();
    }

    public function test_existing_settings_without_unique_key_are_not_silently_adopted(): void
    {
        Schema::drop('settings');
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->string('value');
            $table->timestamps();
        });
        $migration = require database_path('migrations/2025_02_07_082128_create_settings_table.php');
        $this->expectException(RuntimeException::class);
        $migration->up();
    }

    public function test_sqlite_auth_collation_migration_roundtrip_preserves_user_values(): void
    {
        $user = User::factory()->create(['email' => 'MixedCase@example.invalid']);
        $before = $user->fresh()->getAttributes();
        $migration = require database_path('migrations/2026_12_06_000001_preserve_case_insensitive_auth_identifiers.php');
        $migration->down();
        $migration->up();
        $this->assertSame($before, $user->fresh()->getAttributes());
        $this->assertDatabaseCount('users', 1);
    }
}
