<?php

namespace App\Http\Requests;

use App\Models\Loan;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Gate;
use JsonException;

final class EquipmentCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = $this->isMethod('GET') ? 'viewCheckoutOptions' : 'checkout';

        return Gate::allows($ability, Loan::class);
    }

    private function reject(string $error, int $status = 400): never
    {
        throw new HttpResponseException(response()->json(['error' => $error], $status));
    }

    public function validationData(): array
    {
        $method = $this->getRealMethod();
        if ($method !== $this->method() || ! in_array($method, ['GET', 'POST'], true)
            || $this->query->count() !== 0) {
            $this->reject('Unsupported resource request.');
        }

        // Use the wire value so whitespace cannot turn a malformed date into a valid one.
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
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->reject('Invalid JSON request.');
        }

        return is_array($data) ? $data : [];
    }

    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return [];
        }

        $identifier = ['bail', 'required', 'integer:strict', 'min:1', 'max:2147483647'];

        return [
            'due_date' => ['bail', 'required', 'string', 'regex:/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d'],
            'equipment_id' => $identifier,
            'borrower_id' => $identifier,
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $date = $validator->getData()['due_date'] ?? null;
        if (! is_string($date) || preg_match('/\A[\s\p{Z}\x{FEFF}]*\z/u', $date)) {
            $this->reject('A due date is required for equipment checkout.');
        }
        if ($validator->errors()->has('due_date')) {
            $this->reject('Due date must be a valid date in YYYY-MM-DD format.');
        }

        $this->reject($validator->errors()->has('equipment_id')
            ? 'A valid equipment ID is required.'
            : 'A valid borrower ID is required.');
    }
}
