<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use JsonException;

final class UserManagementRequest extends FormRequest
{
    // The staff gate runs before validation. Writes recheck UserPolicy
    // against the current database roles inside the transaction.
    public function authorize(): bool
    {
        return true;
    }

    private function reject(string $error, int $status = 400): never
    {
        throw new HttpResponseException(response()->json(['error' => $error], $status));
    }

    /** Preserve the wire-level checks previously performed by the bridge. */
    public function validationData(): array
    {
        $method = $this->getRealMethod();
        if ($method !== $this->method() || $this->query->count() !== 0
            || ! in_array($method, ['GET', 'POST', 'PUT', 'DELETE'], true)) {
            $this->reject('Unsupported resource request.');
        }

        $body = $this->getContent();
        if ($body === '') {
            return [];
        }
        if ($method === 'GET') {
            $this->reject('Unexpected request body.');
        }
        if (! $this->isJson()) {
            $this->reject('Unsupported content type.', 415);
        }

        try {
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->reject('Invalid JSON request.');
        }

        if ($method === 'DELETE') {
            return [];
        }

        // Read the original body. Never trim a password or normalize a role.
        $data = is_array($payload) ? $payload : [];
        foreach (['name' => 100, 'email' => 255] as $key => $limit) {
            $value = $data[$key] ?? null;
            if (is_string($value)) {
                // Express checks the submitted length in UTF-16 code units.
                if (strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')) > $limit * 2) {
                    $this->reject('Invalid user data');
                }
                $data[$key] = self::trimText($value);
            }
        }

        return $data;
    }

    private static function trimText(string $text): string
    {
        return preg_replace('/\A[\s\p{Z}\x{FEFF}]+|[\s\p{Z}\x{FEFF}]+\z/u', '', $text) ?? $text;
    }

    public function rules(): array
    {
        if (! in_array($this->method(), ['POST', 'PUT'], true)) {
            return [];
        }

        $rules = [
            'name' => ['bail', 'required', 'string', 'max:100', 'not_regex:/\x00/'],
            'email' => [
                'bail', 'required', 'string', 'max:255',
                'regex:/\A[^\s@]+@[^\s@]+\.[^\s@]+\z/u', 'email',
            ],
            'role' => ['bail', 'required', 'string', Rule::enum(UserRole::class)],
        ];

        if ($this->isMethod('POST')) {
            $rules['password'] = [
                'bail', 'required', 'string',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    // bcrypt cannot represent NUL or distinguish bytes past 72.
                    if (self::trimText($value) === '' || str_contains($value, "\0")
                        || strlen($value) > 72) {
                        $fail('Invalid user data');
                    }
                },
            ];
        } else {
            $rules['is_active'] = [
                'bail', 'required',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! in_array($value, [true, false, 0, 1], true)) {
                        $fail('Invalid user data');
                    }
                },
            ];
        }

        return $rules;
    }

    protected function failedValidation(Validator $validator): void
    {
        if ($this->isMethod('POST')) {
            $data = $validator->getData();
            foreach (['name', 'email', 'password', 'role'] as $key) {
                $value = $data[$key] ?? null;
                if ($value === null || $value === false || $value === 0
                    || (is_string($value) && self::trimText($value) === '')) {
                    $this->reject('All fields are required');
                }
            }
        }

        $this->reject('Invalid user data');
    }
}
