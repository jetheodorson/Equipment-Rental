<?php

namespace App\Http\Requests;

use App\Models\Loan;
use App\Services\ReturnException;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use JsonException;

final class EquipmentReturnRequest extends FormRequest
{
    private function reject(string $error, int $status = 400): never
    {
        throw new HttpResponseException(response()->json(['error' => $error], $status));
    }

    public function validationData(): array
    {
        if ($this->getRealMethod() !== 'PATCH' || $this->query->count() !== 0) {
            $this->reject('Unsupported resource request.');
        }

        $body = $this->getContent();
        if ($body !== '' && ! $this->isJson()) {
            $this->reject('Unsupported content type.', 415);
        }

        try {
            $data = $body === '' ? null : json_decode($body, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->reject('Invalid JSON request.');
        }

        // Only the path identifies the loan. Never bind client-supplied dates or model fields.
        $condition = $data->condition ?? null;
        $notes = $data->conditionNotes ?? null;
        if (is_string($notes)) {
            $notes = $this->trimText($notes);
        }

        return [
            'id' => $this->route('id'),
            'condition' => is_string($condition) ? strtolower($this->trimText($condition)) : null,
            'conditionNotes' => $notes === '' ? null : $notes,
        ];
    }

    private function trimText(string $text): string
    {
        // Match JavaScript trim(), including non-breaking spaces and BOM.
        $space = '[\p{Z}\x{FEFF}\x09-\x0D]';

        // Start each candidate trailing match once, even in long runs of internal spaces.
        return preg_replace("/\\A{$space}++|(?<!{$space}){$space}++\\z/u", '', $text);
    }

    public function rules(): array
    {
        return [
            'id' => ['bail', 'required', 'integer', 'min:1', 'max:2147483647'],
            'condition' => ['bail', 'required', 'string', Rule::in([
                'excellent', 'good', 'fair', 'poor', 'damaged', 'working', 'missing_parts',
            ])],
            'conditionNotes' => ['bail', 'nullable', 'string', static function ($attribute, $value, $fail) {
                // MySQL TEXT is limited by bytes, not characters.
                if (strlen($value) > 65535) {
                    $fail('Condition notes exceed 65535 bytes.');
                }
            }],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $data = $validator->getData();
        if (in_array($data['condition'], [null, ''], true)) {
            $this->reject('A valid return condition is required.');
        }

        // Express checks for an open loan before reporting unsupported grades or notes.
        // Only invalid payloads need this lookup. Valid writes recheck under lock.
        if ($validator->errors()->has('id')
            || ! Loan::query()->whereKey($data['id'])->whereNull('return_date')->exists()) {
            $this->reject(ReturnException::inactive()->getMessage(), 404);
        }

        if ($validator->errors()->has('condition')) {
            $this->reject('Invalid return condition.');
        }
        $this->reject($validator->errors()->first('conditionNotes'));
    }

    public function messages(): array
    {
        return ['conditionNotes.string' => 'Condition notes must be text.'];
    }
}
