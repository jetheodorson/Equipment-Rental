<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class LoginRequest extends FormRequest
{
    /**
     * Allow unauthenticated users to submit login credentials.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accept credentials from the request body only.
     */
    public function validationData(): array
    {
        return $this->isJson()
            ? $this->json()->all()
            : $this->request->all();
    }

    /**
     * Validate the submitted login credentials.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'email' => [
                'bail',
                'required',
                'string',
                'max:255',
                'email',
            ],
            'password' => [
                'bail',
                'required',
                'string',
            ],
        ];
    }

    /**
     * Preserve the existing authentication API error response structure.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json([
                'error' => 'A valid email address and password are required',
            ], 400)
        );
    }
}
