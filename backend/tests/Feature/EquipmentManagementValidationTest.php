<?php

namespace Tests\Feature;

use App\Models\Equipment;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class EquipmentManagementValidationTest extends EquipmentManagementTestCase
{
    /**
     * Provide invalid equipment creation and modification values.
     *
     * @return array<string, array{string, mixed, string}>
     */
    public static function invalidFieldProvider(): array
    {
        $identifierError =
            'Valid equipment name and asset tag are required';

        $statusError = 'Invalid equipment status';

        $conditionError = 'Invalid equipment condition';

        $descriptionError = 'Description must be text';

        $locationError =
            'Location must be text and no longer than 150 characters';

        return [
            // Equipment name validation.
            'Empty name' => [
                'name', '', $identifierError,
            ],
            'Whitespace name' => [
                'name', '   ', $identifierError,
            ],
            'Unicode whitespace name' => [
                'name', "\u{00A0}\u{FEFF}", $identifierError,
            ],
            'Null name' => [
                'name', null, $identifierError,
            ],
            'Integer name' => [
                'name', 123, $identifierError,
            ],
            'Boolean name' => [
                'name', true, $identifierError,
            ],
            'Array name' => [
                'name', ['Camera'], $identifierError,
            ],
            'Oversized name' => [
                'name', str_repeat('A', 151), $identifierError,
            ],
            'Oversized padded name' => [
                'name', ' '.str_repeat('A', 150), $identifierError,
            ],
            'Oversized UTF-16 name' => [
                'name', str_repeat('📷', 76), $identifierError,
            ],

            // Asset tag validation.
            'Empty asset tag' => [
                'asset_tag', '', $identifierError,
            ],
            'Whitespace asset tag' => [
                'asset_tag', '   ', $identifierError,
            ],
            'Unicode whitespace asset tag' => [
                'asset_tag', "\u{2003}\u{FEFF}", $identifierError,
            ],
            'Null asset tag' => [
                'asset_tag', null, $identifierError,
            ],
            'Integer asset tag' => [
                'asset_tag', 123, $identifierError,
            ],
            'Boolean asset tag' => [
                'asset_tag', false, $identifierError,
            ],
            'Array asset tag' => [
                'asset_tag', ['CAM-001'], $identifierError,
            ],
            'Oversized asset tag' => [
                'asset_tag', str_repeat('A', 101), $identifierError,
            ],
            'Oversized padded asset tag' => [
                'asset_tag', ' '.str_repeat('A', 100), $identifierError,
            ],
            'Oversized UTF-16 asset tag' => [
                'asset_tag', str_repeat('📷', 51), $identifierError,
            ],

            // Equipment status validation.
            'Unsupported status' => [
                'status', 'lost', $statusError,
            ],
            'Uppercase status' => [
                'status', 'AVAILABLE', $statusError,
            ],
            'Padded status' => [
                'status', ' available ', $statusError,
            ],
            'Empty status' => [
                'status', '', $statusError,
            ],
            'Null status' => [
                'status', null, $statusError,
            ],
            'Integer status' => [
                'status', 1, $statusError,
            ],
            'Boolean status' => [
                'status', true, $statusError,
            ],
            'Array status' => [
                'status', ['available'], $statusError,
            ],

            // Physical equipment condition validation.
            'Unsupported condition' => [
                'equipment_condition', 'broken', $conditionError,
            ],
            'Return-only working condition' => [
                'equipment_condition', 'working', $conditionError,
            ],
            'Return-only missing parts condition' => [
                'equipment_condition', 'missing_parts', $conditionError,
            ],
            'Uppercase condition' => [
                'equipment_condition', 'GOOD', $conditionError,
            ],
            'Padded condition' => [
                'equipment_condition', ' good ', $conditionError,
            ],
            'Empty condition' => [
                'equipment_condition', '', $conditionError,
            ],
            'Null condition' => [
                'equipment_condition', null, $conditionError,
            ],
            'Integer condition' => [
                'equipment_condition', 1, $conditionError,
            ],
            'Boolean condition' => [
                'equipment_condition', false, $conditionError,
            ],
            'Array condition' => [
                'equipment_condition', ['good'], $conditionError,
            ],

            // Optional description validation.
            'Integer description' => [
                'description', 123, $descriptionError,
            ],
            'Boolean description' => [
                'description', true, $descriptionError,
            ],
            'Array description' => [
                'description', ['Camera'], $descriptionError,
            ],
            'Object description' => [
                'description', (object) ['text' => 'Camera'], $descriptionError,
            ],

            // Optional equipment location validation.
            'Integer location' => [
                'location', 123, $locationError,
            ],
            'Boolean location' => [
                'location', false, $locationError,
            ],
            'Array location' => [
                'location', ['Room 204'], $locationError,
            ],
            'Object location' => [
                'location', (object) ['room' => 204], $locationError,
            ],
            'Oversized location' => [
                'location', str_repeat('A', 151), $locationError,
            ],
            'Oversized UTF-16 location' => [
                'location', str_repeat('📷', 76), $locationError,
            ],
        ];
    }

    /**
     * Verify invalid creation requests preserve existing
     * field-specific validation messages.
     */
    #[DataProvider('invalidFieldProvider')]
    public function test_creation_rejects_invalid_equipment_fields(
        string $field,
        mixed $value,
        string $message
    ): void {
        $this->authenticateUser();

        $response = $this->createEquipment(
            $this->equipmentPayload([
                $field => $value,
            ])
        );

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => $message,
        ]);

        $this->assertDatabaseCount('equipment', 0);
        $this->assertDatabaseCount('loans', 0);

        Http::assertNothingSent();
    }

    /**
     * Verify invalid update requests preserve the existing
     * generic error response and leave equipment unchanged.
     */
    #[DataProvider('invalidFieldProvider')]
    public function test_update_rejects_invalid_equipment_fields(
        string $field,
        mixed $value,
        string $message
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $equipment->refresh();

        $originalAttributes = $equipment->getRawOriginal();

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                $field => $value,
            ])
        );

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Invalid equipment data',
        ]);

        $this->assertSame(
            $originalAttributes,
            $equipment->refresh()->getRawOriginal()
        );

        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('loans', 0);

        Http::assertNothingSent();
    }

    /**
     * Provide required equipment creation fields.
     *
     * @return array<string, array{string}>
     */
    public static function requiredCreationFieldProvider(): array
    {
        return [
            'Missing name' => ['name'],
            'Missing asset tag' => ['asset_tag'],
        ];
    }

    /**
     * Verify equipment creation requires both identifiers.
     */
    #[DataProvider('requiredCreationFieldProvider')]
    public function test_creation_rejects_missing_required_fields(
        string $field
    ): void {
        $this->authenticateUser();

        $payload = $this->equipmentPayload();

        unset($payload[$field]);

        $response = $this->createEquipment($payload);

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Valid equipment name and asset tag are required',
        ]);

        $this->assertDatabaseCount('equipment', 0);

        Http::assertNothingSent();
    }

    /**
     * Provide required equipment modification fields.
     *
     * @return array<string, array{string}>
     */
    public static function requiredUpdateFieldProvider(): array
    {
        return [
            'Missing name' => ['name'],
            'Missing asset tag' => ['asset_tag'],
            'Missing status' => ['status'],
            'Missing condition' => ['equipment_condition'],
        ];
    }

    /**
     * Verify updates require complete equipment identifiers,
     * status, and physical condition.
     */
    #[DataProvider('requiredUpdateFieldProvider')]
    public function test_update_rejects_missing_required_fields(
        string $field
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $equipment->refresh();

        $originalAttributes = $equipment->getRawOriginal();

        $payload = $this->equipmentPayload();

        unset($payload[$field]);

        $response = $this->updateEquipment(
            $equipment->id,
            $payload
        );

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Invalid equipment data',
        ]);

        $this->assertSame(
            $originalAttributes,
            $equipment->refresh()->getRawOriginal()
        );

        Http::assertNothingSent();
    }

    /**
     * Provide invalid status preservation values.
     *
     * @return array<string, array{mixed}>
     */
    public static function invalidPreservationProvider(): array
    {
        return [
            'String true' => ['true'],
            'String false' => ['false'],
            'String one' => ['1'],
            'String zero' => ['0'],
            'Integer one' => [1],
            'Integer zero' => [0],
            'Null value' => [null],
            'Empty string' => [''],
            'Empty array' => [[]],
            'Object value' => [(object) ['value' => true]],
        ];
    }

    /**
     * Verify status preservation accepts actual Boolean values only.
     */
    #[DataProvider('invalidPreservationProvider')]
    public function test_update_rejects_invalid_preservation_values(
        mixed $value
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $equipment->refresh();

        $originalAttributes = $equipment->getRawOriginal();

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                'preserve_status' => $value,
            ])
        );

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Invalid equipment data',
        ]);

        $this->assertSame(
            $originalAttributes,
            $equipment->refresh()->getRawOriginal()
        );

        Http::assertNothingSent();
    }

    /**
     * Verify preservation does not bypass status validation.
     */
    public function test_preservation_still_requires_valid_status(): void
    {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                'status' => 'invalid',
                'preserve_status' => true,
            ])
        );

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Invalid equipment data',
        ]);

        $this->assertSame(
            'available',
            $equipment->refresh()->status
        );

        Http::assertNothingSent();
    }

    /**
     * Provide valid maximum-length equipment attributes,
     * including UTF-16 surrogate pair boundaries.
     *
     * @return array<string, array{string, string}>
     */
    public static function validBoundaryProvider(): array
    {
        return [
            'Maximum name length' => [
                'name', str_repeat('A', 150),
            ],
            'Maximum asset tag length' => [
                'asset_tag', str_repeat('B', 100),
            ],
            'Maximum location length' => [
                'location', str_repeat('C', 150),
            ],
            'Maximum UTF-16 name length' => [
                'name', str_repeat('📷', 75),
            ],
            'Maximum UTF-16 asset tag length' => [
                'asset_tag', str_repeat('📷', 50),
            ],
            'Maximum UTF-16 location length' => [
                'location', str_repeat('📷', 75),
            ],
        ];
    }

    /**
     * Verify creation accepts valid maximum-length attributes.
     */
    #[DataProvider('validBoundaryProvider')]
    public function test_creation_accepts_valid_field_boundaries(
        string $field,
        string $value
    ): void {
        $this->authenticateUser();

        $response = $this->createEquipment(
            $this->equipmentPayload([
                $field => $value,
            ])
        );

        $response->assertCreated();

        $this->assertDatabaseHas('equipment', [
            'id' => $response->json('equipmentId'),
            $field => $value,
        ]);

        $this->assertDatabaseCount('equipment', 1);

        Http::assertNothingSent();
    }

    /**
     * Verify updates accept valid maximum-length attributes.
     */
    #[DataProvider('validBoundaryProvider')]
    public function test_update_accepts_valid_field_boundaries(
        string $field,
        string $value
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                $field => $value,
            ])
        );

        $response->assertOk();

        $this->assertSame(
            $value,
            $equipment->refresh()->getAttribute($field)
        );

        $this->assertDatabaseCount('equipment', 1);

        Http::assertNothingSent();
    }

    /**
     * Provide every supported equipment status and
     * physical condition combination.
     *
     * @return array<string, array{string, string}>
     */
    public static function validStatusConditionProvider(): array
    {
        $statuses = [
            'available',
            'checked_out',
            'maintenance',
            'retired',
        ];

        $conditions = [
            'excellent',
            'good',
            'fair',
            'poor',
            'damaged',
        ];

        $combinations = [];

        foreach ($statuses as $status) {
            foreach ($conditions as $condition) {
                $combinations["{$status} / {$condition}"] = [
                    $status,
                    $condition,
                ];
            }
        }

        return $combinations;
    }

    /**
     * Verify every supported equipment status and condition
     * combination can be created.
     */
    #[DataProvider('validStatusConditionProvider')]
    public function test_creation_accepts_supported_status_and_condition(
        string $status,
        string $condition
    ): void {
        $this->authenticateUser();

        $response = $this->createEquipment(
            $this->equipmentPayload([
                'status' => $status,
                'equipment_condition' => $condition,
            ])
        );

        $response->assertCreated();

        $this->assertDatabaseHas('equipment', [
            'id' => $response->json('equipmentId'),
            'status' => $status,
            'equipment_condition' => $condition,
        ]);

        $this->assertDatabaseCount('loans', 0);

        Http::assertNothingSent();
    }

    /**
     * Verify equipment without active loans accepts every
     * supported status and condition combination.
     */
    #[DataProvider('validStatusConditionProvider')]
    public function test_update_accepts_supported_status_and_condition(
        string $status,
        string $condition
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'status' => 'available',
            'equipment_condition' => 'good',
        ]);

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                'status' => $status,
                'equipment_condition' => $condition,
            ])
        );

        $response->assertOk();

        $equipment->refresh();

        $this->assertSame($status, $equipment->status);
        $this->assertSame($condition, $equipment->equipment_condition);

        $this->assertDatabaseCount('loans', 0);

        Http::assertNothingSent();
    }

    /**
     * Provide equipment attribute normalization scenarios.
     *
     * @return array<string, array{string, mixed, mixed}>
     */
    public static function normalizationProvider(): array
    {
        return [
            'Trim equipment name' => [
                'name', '  Digital Camera  ', 'Digital Camera',
            ],
            'Trim asset tag' => [
                'asset_tag', '  CAM-001  ', 'CAM-001',
            ],
            'Trim equipment location' => [
                'location', '  Room 204  ', 'Room 204',
            ],
            'Trim Unicode equipment name' => [
                'name',
                "\u{00A0}Digital Camera\u{FEFF}",
                'Digital Camera',
            ],
            'Trim Unicode asset tag' => [
                'asset_tag',
                "\u{2003}CAM-001\u{00A0}",
                'CAM-001',
            ],
            'Trim Unicode location' => [
                'location',
                "\u{FEFF}Room 204\u{2003}",
                'Room 204',
            ],
            'Location length after trimming' => [
                'location',
                '  '.str_repeat('A', 150).'  ',
                str_repeat('A', 150),
            ],
            'Empty description becomes null' => [
                'description', '', null,
            ],
            'Empty location becomes null' => [
                'location', '', null,
            ],
            'Whitespace location becomes null' => [
                'location', '   ', null,
            ],
            'Unicode whitespace location becomes null' => [
                'location', "\u{00A0}\u{FEFF}", null,
            ],
            'Null description remains null' => [
                'description', null, null,
            ],
            'Null location remains null' => [
                'location', null, null,
            ],
            'Preserve description whitespace' => [
                'description', '  Camera details  ', '  Camera details  ',
            ],
            'Preserve whitespace-only description' => [
                'description', '   ', '   ',
            ],
            'Preserve zero string name' => [
                'name', '0', '0',
            ],
            'Preserve zero string asset tag' => [
                'asset_tag', '0', '0',
            ],
            'Preserve zero string description' => [
                'description', '0', '0',
            ],
            'Preserve zero string location' => [
                'location', '0', '0',
            ],
            'Preserve internal whitespace' => [
                'name', '  Digital   Camera  ', 'Digital   Camera',
            ],
        ];
    }

    /**
     * Verify creation preserves existing equipment attribute
     * normalization and nullable field behavior.
     */
    #[DataProvider('normalizationProvider')]
    public function test_creation_normalizes_equipment_attributes(
        string $field,
        mixed $value,
        mixed $expected
    ): void {
        $this->authenticateUser();

        $response = $this->createEquipment(
            $this->equipmentPayload([
                $field => $value,
            ])
        );

        $response->assertCreated();

        $equipment = Equipment::query()->findOrFail(
            $response->json('equipmentId')
        );

        $this->assertSame(
            $expected,
            $equipment->getAttribute($field)
        );

        Http::assertNothingSent();
    }

    /**
     * Verify modification preserves existing equipment attribute
     * normalization and nullable field behavior.
     */
    #[DataProvider('normalizationProvider')]
    public function test_update_normalizes_equipment_attributes(
        string $field,
        mixed $value,
        mixed $expected
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create();

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                $field => $value,
            ])
        );

        $response->assertOk();

        $this->assertSame(
            $expected,
            $equipment->refresh()->getAttribute($field)
        );

        Http::assertNothingSent();
    }

    /**
     * Verify omitted optional update fields clear previous values
     * consistently with the existing Express PUT implementation.
     */
    public function test_update_clears_omitted_optional_fields(): void
    {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'description' => 'Existing description',
            'location' => 'Existing location',
        ]);

        $payload = $this->equipmentPayload();

        unset($payload['description'], $payload['location']);

        $response = $this->updateEquipment(
            $equipment->id,
            $payload
        );

        $response->assertOk();

        $equipment->refresh();

        $this->assertNull($equipment->description);
        $this->assertNull($equipment->location);

        Http::assertNothingSent();
    }

    /**
     * Verify condition preservation accepts actual Boolean
     * values exclusively and rejects invalid request types.
     */
    #[DataProvider('invalidPreservationProvider')]
    public function test_update_rejects_invalid_condition_preservation_values(
        mixed $value
    ): void {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'status' => 'maintenance',
            'equipment_condition' => 'damaged',
        ]);

        $equipment->refresh();

        $originalAttributes = $equipment->getRawOriginal();

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                'preserve_condition' => $value,
            ])
        );

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Invalid equipment data',
        ]);

        $this->assertSame(
            $originalAttributes,
            $equipment->refresh()->getRawOriginal()
        );

        Http::assertNothingSent();
    }

    /**
     * Verify condition preservation cannot bypass validation
     * of the submitted physical equipment condition.
     */
    public function test_condition_preservation_requires_valid_condition(): void
    {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'equipment_condition' => 'damaged',
        ]);

        $equipment->refresh();

        $originalAttributes = $equipment->getRawOriginal();

        $response = $this->updateEquipment(
            $equipment->id,
            $this->equipmentPayload([
                'equipment_condition' => 'invalid',
                'preserve_condition' => true,
            ])
        );

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Invalid equipment data',
        ]);

        $this->assertSame(
            $originalAttributes,
            $equipment->refresh()->getRawOriginal()
        );

        Http::assertNothingSent();
    }

    /**
     * Verify condition preservation does not permit omission
     * of the required equipment condition attribute.
     */
    public function test_condition_preservation_rejects_missing_condition(): void
    {
        $this->authenticateUser();

        $equipment = Equipment::factory()->create([
            'equipment_condition' => 'damaged',
        ]);

        $equipment->refresh();

        $originalAttributes = $equipment->getRawOriginal();

        $payload = $this->equipmentPayload([
            'preserve_condition' => true,
        ]);

        unset($payload['equipment_condition']);

        $response = $this->updateEquipment(
            $equipment->id,
            $payload
        );

        $response->assertStatus(400);

        $response->assertExactJson([
            'error' => 'Invalid equipment data',
        ]);

        $this->assertSame(
            $originalAttributes,
            $equipment->refresh()->getRawOriginal()
        );

        Http::assertNothingSent();
    }
}
