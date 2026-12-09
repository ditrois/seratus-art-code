<?php

namespace App\Http\Requests\Transaction;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class TransactionUpdateRequest extends FormRequest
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
            'unique_code' => ['nullable', 'string', 'max:255', \Illuminate\Validation\Rule::unique('transactions', 'unique_code')->ignore($this->route('transaction'))],
            'description' => 'required|string|max:10000',
            'status' => 'required|in:pending,done',
            'date' => 'required|date',
            'closed_at' => 'nullable|date|after_or_equal:date',
            'source' => 'required|string|max:100',
        ];
    }
}
