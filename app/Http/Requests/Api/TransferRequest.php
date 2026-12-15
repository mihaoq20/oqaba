<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransferRequest extends FormRequest
{
    /**
     * The user is already authenticated via the auth:sanctum middleware.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'to_user_id' => ['required', 'integer', 'exists:users,id', 'not_in:'.(int) $this->user()->id],
            'amount' => ['required', 'numeric', 'min:1', 'max:10000000000'],
            'reference' => ['nullable', 'string', 'max:255'],
        ];
    }
}