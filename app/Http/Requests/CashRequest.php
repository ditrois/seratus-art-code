<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CashRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('write-finance') ?? false;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'between:-999999999999,999999999999'],
            'description' => ['required', 'string', 'max:10000'],
            'type' => ['required', 'in:masuk,keluar'],
            'date' => ['required', 'date'],
        ];
    }
}
