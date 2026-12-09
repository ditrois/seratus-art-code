<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\OtherIncome;
use App\Models\Permission;
use App\Models\Production;
use App\Models\Role;
use App\Models\Saldo;
use App\Models\Sale;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WriteFailureTest extends TestCase
{
    use RefreshDatabase;

    public static function adminResources(): array
    {
        $rows = [];
        foreach (['user' => User::class, 'role' => Role::class, 'permission' => Permission::class] as $path => $model) {
            foreach (['create', 'update', 'delete'] as $operation) {
                $rows[] = [$path, $model, $operation];
            }
        }

        return $rows;
    }

    #[DataProvider('adminResources')]
    public function test_admin_model_failure_rolls_back_and_preserves_existing_data(string $path, string $model, string $operation): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('superadmin');
        $this->actingAs($admin);
        $record = $path === 'user' ? User::factory()->create() : $model::create(['name' => 'QA protected '.$path, 'guard_name' => 'web']);
        $record->refresh();
        $before = $record->getRawOriginal();
        $count = $model::count();
        $payload = $path === 'user'
            ? ['name' => 'QA changed', 'email' => $record->email, 'password' => 'synthetic-password', 'password_confirmation' => 'synthetic-password', 'role' => 'operator']
            : ['name' => $record->name, 'permissions' => ['read user']];
        $dispatcher = $model::getEventDispatcher();
        $model::setEventDispatcher(clone $dispatcher);
        $event = $operation === 'delete' ? 'deleting' : 'saving';
        $model::$event(fn () => throw new \RuntimeException('Synthetic admin database failure'));
        try {
            $response = match ($operation) {
                'create' => $this->post('/'.$path, array_replace($payload, ['name' => 'QA new', 'email' => 'new-qa@example.invalid'])),
                'update' => $this->put('/'.$path.'/'.$record->id, $payload),
                'delete' => $this->delete('/'.$path.'/'.$record->id),
            };
            $response->assertSessionHasNoErrors()->assertSessionHas('error');
        } finally {
            $model::setEventDispatcher($dispatcher);
        }
        $this->assertSame($before, $record->fresh()->getRawOriginal());
        $this->assertSame($count, $model::count());
    }

    public static function resources(): array
    {
        $rows = [];
        foreach (['sale' => Sale::class, 'production' => Production::class, 'expense' => Expense::class, 'other-income' => OtherIncome::class, 'kas' => Saldo::class, 'transaction' => Transaction::class] as $path => $model) {
            foreach (['create', 'update', 'delete'] as $operation) {
                $rows[] = [$path, $model, $operation];
            }
        }

        return $rows;
    }

    #[DataProvider('resources')]
    public function test_failed_write_is_reported_and_existing_row_is_preserved(string $path, string $model, string $operation): void
    {
        $this->withoutVite();
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
        $actor = User::factory()->create();
        $actor->assignRole("superadmin");
        $this->actingAs($actor);
        $parent = Transaction::create(['description' => 'QA parent', 'source' => 'wa', 'status' => 'pending', 'date' => '2026-12-01']);
        $payload = $path === 'transaction'
            ? ['unique_code' => 'FAIL-QA', 'description' => 'QA transaction', 'source' => 'wa', 'status' => 'pending', 'date' => '2026-12-01']
            : ['transaction_id' => $parent->id, 'amount' => 1000, 'description' => 'QA write', 'date' => '2026-12-01'];
        if ($path === 'kas') {
            unset($payload['transaction_id']);
            $payload['type'] = 'masuk';
        }
        $record = $model::create($payload);
        $record->refresh();
        $before = $record->getRawOriginal();
        $count = $model::count();
        $dispatcher = $model::getEventDispatcher();
        $model::setEventDispatcher(clone $dispatcher);
        $event = $operation === 'delete' ? 'deleting' : 'saving';
        $model::$event(fn () => throw new \RuntimeException('Synthetic database write failure'));
        try {
            $response = match ($operation) {
                'create' => $this->post('/'.$path, array_replace($payload, ['unique_code' => 'SECOND-FAIL-QA'])),
                'update' => $this->put('/'.$path.'/'.$record->id, $payload),
                'delete' => $this->delete('/'.$path.'/'.$record->id),
            };
            $response->assertRedirect()->assertSessionHas('error');
        } finally {
            $model::setEventDispatcher($dispatcher);
        }
        $this->assertSame($before, $record->fresh()->getRawOriginal());
        $this->assertSame($count, $model::count());
    }
}
