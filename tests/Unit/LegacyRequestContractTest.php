<?php

namespace Tests\Unit;

use App\Http\Requests\Expense\SaleStoreRequest;
use App\Http\Requests\Expense\TransactionIndexRequest;
use App\Http\Requests\Expense\TransactionUpdateRequest;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** These legacy request classes remain in the denominator even when not routed. */
class LegacyRequestContractTest extends TestCase
{
    public static function classes(): array
    {
        return array_map(fn ($class) => [$class], [
            SaleStoreRequest::class,
            TransactionIndexRequest::class,
            TransactionUpdateRequest::class,
            \App\Http\Requests\OtherIncome\SaleStoreRequest::class,
            \App\Http\Requests\OtherIncome\TransactionIndexRequest::class,
            \App\Http\Requests\OtherIncome\TransactionUpdateRequest::class,
            \App\Http\Requests\Production\TransactionIndexRequest::class,
            \App\Http\Requests\Production\TransactionUpdateRequest::class,
            \App\Http\Requests\Sale\TransactionIndexRequest::class,
        ]);
    }

    #[DataProvider('classes')]
    public function test_legacy_request_autoloads_and_has_executable_rules(string $class): void
    {
        $request = new $class;
        $this->assertTrue($request->authorize());
        $rules = $request->rules();
        $this->assertNotEmpty($rules);
        $valid = ['unique_code' => 'QA', 'amount' => 1000, 'description' => 'QA', 'date' => '2026-12-01', 'source' => 'wa', 'status' => 'pending', 'transaction_id' => 1, 'order' => 'asc', 'perPage' => 10];
        $validator = Validator::make($valid, $rules);
        $this->assertTrue($validator->passes(), json_encode($validator->errors()->toArray()));
    }
}
