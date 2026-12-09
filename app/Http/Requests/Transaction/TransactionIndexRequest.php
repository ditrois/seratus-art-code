<?php

namespace App\Http\Requests\Transaction;

use Illuminate\Foundation\Http\FormRequest;

class TransactionIndexRequest extends FormRequest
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
        $fields = str_starts_with($this->route()?->getName() ?? '', 'transaction.')
            ? 'id,unique_code,description,status,source,date,created_at,updated_at'
            : 'id,description,date,amount,created_at,updated_at';
        if (str_starts_with($this->route()?->getName() ?? '', 'kas.')) {
            $fields .= ',type';
        }
        return [
            'field' => ['sometimes', 'string', 'in:'.$fields],
            'order' => ['in:asc,desc'],
            'perPage' => ['integer', 'min:1', 'max:200'],
        ];
    }
}
