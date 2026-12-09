<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Some legacy installations already have this table without its ledger
        // entry. Adopt only the known shape, preserving every existing value.
        if (Schema::hasTable('settings')) {
            $columns = Schema::getColumnListing('settings');
            sort($columns);
            $expected = ['created_at', 'id', 'key', 'updated_at', 'value'];
            $uniqueKey = collect(Schema::getIndexes('settings'))->contains(
                fn (array $index) => $index['unique'] && $index['columns'] === ['key']
            );
            if ($columns !== $expected || ! $uniqueKey) {
                throw new RuntimeException('Existing settings schema needs explicit review; no data changed.');
            }

            return;
        }
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('value');
            $table->timestamps();
        });

        // Default max saldo value
        DB::table('settings')->insert([
            'key' => 'maksimal_saldo_kas',
            'value' => '50000000',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('settings');
    }
};
