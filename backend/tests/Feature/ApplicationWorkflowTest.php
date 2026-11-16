<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Services\ApplicationService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApplicationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_registration_gets_a_unique_sequential_fourteen_digit_pin(): void
    {
        $user = User::factory()->create();
        $service = app(ApplicationService::class);
        $payload = [
            'taxpayerName' => 'Sample Taxpayer',
            'propertyType' => 'Residential',
            'barangay' => 'Poblacion',
            'property' => [
                'pin' => '12345678901234',
                'arpNumber' => 'ARP-001',
                'landClassification' => 'Residential',
                'actualUse' => 'Residential',
                'totalArea' => 100,
            ],
        ];

        $first = $service->create($payload, $user, true);
        $second = $service->create($payload, $user, true);

        $firstPin = $first->propertyDetail->pin;
        $secondPin = $second->propertyDetail->pin;

        $this->assertMatchesRegularExpression('/^\d{14}$/', $firstPin);
        $this->assertSame('00000000000001', $firstPin);
        $this->assertSame('00000000000002', $secondPin);
        $this->assertNotSame($firstPin, $secondPin);

        $updated = $service->update($first, $payload, $user);
        $this->assertSame($firstPin, $updated->propertyDetail->pin);
    }

    public function test_assessor_can_approve_application(): void
    {
        $assessor = User::factory()->create([
            'username' => 'assessor',
            'role' => UserRole::MunicipalAssessor,
            'password' => Hash::make('demo'),
        ]);

        $application = Application::factory()->create([
            'status' => ApplicationStatus::UnderReview,
        ]);

        Sanctum::actingAs($assessor);

        $this->postJson("/api/applications/{$application->id}/approve", [
            'remarks' => 'Looks good',
        ])->assertOk()
            ->assertJsonPath('status', ApplicationStatus::Active->value);
    }
}
