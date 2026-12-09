<?php

namespace App\Http\Requests\Sale;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class SaleUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'transaction_id' => [$this->routeIs('sale.update') ? 'required' : 'nullable', 'integer', 'exists:transactions,id,deleted_at,NULL'],
            'source' => ['nullable', 'string', 'max:2048'],
            'payment_channel' => ['nullable', 'string', 'max:2048'],
            'payment_type' => ['nullable', 'string', 'max:2048'],
            'proof_of_payment' => ['nullable', 'string', 'max:2048'],
            'amount' => ['required', 'numeric', 'between:-999999999999,999999999999'],
            'price' => ['nullable', 'numeric', 'between:-999999999999,999999999999'],
            'description' => ['required', 'string', 'max:10000'],
            'date' => ['required', 'date'],
        ];
    }
}
