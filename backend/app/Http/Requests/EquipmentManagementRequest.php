<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

final class EquipmentManagementRequest extends FormRequest
{
    /**
     * Supported equipment availability statuses.
     */
    private const STATUSES = [
        'available',
        'checked_out',
        'maintenance',
        'retired',
    ];

    /**
     * Supported physical equipment conditions.
     */
    private const CONDITIONS = [
        'excellent',
        'good',
        'fair',
        'poor',
        'damaged',
    ];

    /**
     * Route middleware verifies staff access before validation.
     * EquipmentPolicy provides operation-specific authorization
     * within the equipment controller.
     */
    public function authorize(): bool
    {
        return true;
    }

        /**
     * Match JavaScript String.trim() whitespace handling.
     */
    public static function trimEquipmentText(string $value): string
    {
        return preg_replace(
            '/\A[\p{Zs}\x{0009}-\x{000D}\x{2028}\x{2029}\x{FEFF}]+|'
            .'[\p{Zs}\x{0009}-\x{000D}\x{2028}\x{2029}\x{FEFF}]+\z/u',
            '',
            $value
        ) ?? $value;
    }

    /**
     * Accept equipment attributes from the JSON request body only.
     *
     * Read the original JSON to preserve existing Express validation
     * behavior before Laravel's automatic string normalization.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        $body = $this->getContent();

        if ($body === '') {
            return [];
        }

        $payload = json_decode($body, false, 512, JSON_THROW_ON_ERROR);

        if (! is_object($payload)) {
            return [];
        }

        $data = (array) $payload;

        // Reject whitespace-only identifiers while retaining their
        // original lengths for compatibility with Express validation.
        foreach (['name', 'asset_tag'] as $field) {
            if (
                isset($data[$field])
                && is_string($data[$field])
                && self::trimEquipmentText($data[$field]) === ''
            ) {
                $data[$field] = '';
            }
        }

        // Express validates location length after trimming.
        if (isset($data['location']) && is_string($data['location'])) {
            $data['location'] = self::trimEquipmentText($data['location']);
        }

        return $data;
    }

    /**
     * Validate equipment creation and modification requests.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        $rules = [
            'name' => [
                'bail',
                'required',
                'string',
                $this->maximumLength(150),
            ],

            'asset_tag' => [
                'bail',
                'required',
                'string',
                $this->maximumLength(100),
            ],

            'description' => [
                'bail',
                'nullable',
                'string',
            ],

            'location' => [
                'bail',
                'nullable',
                'string',
                $this->maximumLength(150),
            ],

            'status' => [
                'bail',
                ...($creating ? ['sometimes'] : []),
                'required',
                'string',
                Rule::in(self::STATUSES),
            ],

            'equipment_condition' => [
                'bail',
                ...($creating ? ['sometimes'] : []),
                'required',
                'string',
                Rule::in(self::CONDITIONS),
            ],
        ];

        // Status and condition preservation apply exclusively to updates.
        // Only actual JSON Boolean values are accepted.
        if (! $creating) {
            foreach (['preserve_status', 'preserve_condition'] as $field) {
                $rules[$field] = [
                    'bail',
                    'sometimes',
                    'required',
                    static function (
                        string $attribute,
                        mixed $value,
                        Closure $fail
                    ): void {
                        if (! is_bool($value)) {
                            $fail('Invalid equipment data');
                        }
                    },
                ];
            }
        }

        return $rules;
    }

    /**
     * Prepare validated equipment attributes for persistence.
     *
     * Preserve existing Express normalization behavior while
     * excluding protected and unrecognized request attributes.
     *
     * @return array<string, mixed>
     */
    public function equipmentData(): array
    {
        $validated = $this->validated();

        $description = $validated['description'] ?? null;
        $location = $validated['location'] ?? null;

        $data = [
            'name' => self::trimEquipmentText($validated['name']),
            'asset_tag' => self::trimEquipmentText($validated['asset_tag']),
            'description' => $description === '' ? null : $description,
            'location' => $location === '' ? null : $location,
        ];

        // Preserve creation defaults when optional fields are omitted.
        if (array_key_exists('status', $validated)) {
            $data['status'] = $validated['status'];
        }

        if (array_key_exists('equipment_condition', $validated)) {
            $data['equipment_condition'] = $validated['equipment_condition'];
        }

        // Preservation instructions apply exclusively to updates.
        // Omitted flags retain existing API modification behavior.
        if ($this->isMethod('PUT')) {
            $data['preserve_status'] = $validated['preserve_status'] ?? false;
            $data['preserve_condition'] = $validated['preserve_condition'] ?? false;
        }

        return $data;
    }

    /**
     * Match JavaScript string length measurements, including
     * characters represented by UTF-16 surrogate pairs.
     */
    private function maximumLength(int $maximum): Closure
    {
        return static function (
            string $attribute,
            mixed $value,
            Closure $fail
        ) use ($maximum): void {
            if (! is_string($value)) {
                return;
            }

            $length = strlen(
                mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')
            ) / 2;

            if ($length > $maximum) {
                $fail("The {$attribute} exceeds its maximum length.");
            }
        };
    }

    /**
     * Preserve the existing equipment API validation messages
     * and HTTP 400 response structure.
     */
    protected function failedValidation(Validator $validator): void
    {
        $errors = $validator->errors();

        $message = 'Invalid equipment data';

        if ($this->isMethod('POST')) {
            $message = match (true) {
                $errors->has('name'),
                $errors->has('asset_tag') =>
                    'Valid equipment name and asset tag are required',

                $errors->has('status') =>
                    'Invalid equipment status',

                $errors->has('equipment_condition') =>
                    'Invalid equipment condition',

                $errors->has('description') =>
                    'Description must be text',

                $errors->has('location') =>
                    'Location must be text and no longer than 150 characters',

                default => 'Invalid equipment data',
            };
        }

        throw new HttpResponseException(
            response()->json([
                'error' => $message,
            ], 400)
        );
    }
}
