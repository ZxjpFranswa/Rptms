<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        $demoPassword = env('DEMO_USERS_PASSWORD');
        if (! is_string($demoPassword) || $demoPassword === '') {
            throw new \RuntimeException('Set DEMO_USERS_PASSWORD before seeding demo users.');
        }

        $users = [
            ['username' => 'clerk', 'full_name' => 'Demo Assessment Clerk', 'role' => UserRole::AssessmentClerk, 'email' => 'clerk@example.test'],
            ['username' => 'demo-clerk', 'full_name' => 'Demo Clerk', 'role' => UserRole::AssessmentClerk, 'email' => 'demo-clerk@example.test'],
            ['username' => 'inactive-clerk', 'full_name' => 'Demo Inactive Clerk', 'role' => UserRole::AssessmentClerk, 'email' => 'inactive-clerk@example.test', 'status' => UserStatus::Inactive],
            ['username' => 'assessor', 'full_name' => 'Demo Municipal Assessor', 'role' => UserRole::MunicipalAssessor, 'email' => 'assessor@example.test'],
            ['username' => 'admin', 'full_name' => 'Demo Administrator', 'role' => UserRole::Administrator, 'email' => 'admin@example.test'],
            ['username' => 'revenue', 'full_name' => 'Demo Revenue Clerk', 'role' => UserRole::RevenueClerk, 'email' => 'revenue@example.test'],
            ['username' => 'treasurer', 'full_name' => 'Demo Treasurer', 'role' => UserRole::Treasurer, 'email' => 'treasurer@example.test'],
            ['username' => 'cashier', 'full_name' => 'Demo Cashier', 'role' => UserRole::Cashier, 'email' => 'cashier@example.test'],
            ['username' => 'taxpayer', 'full_name' => 'Sample Taxpayer 2', 'role' => UserRole::Taxpayer, 'email' => 'sample.taxpayer2@example.test'],
            ['username' => 'sample-taxpayer-2-alt', 'full_name' => 'Sample Taxpayer 2', 'role' => UserRole::Taxpayer, 'email' => 'sample.taxpayer2-alt@example.test'],
            ['username' => 'sample-taxpayer-5', 'full_name' => 'Sample Taxpayer 5', 'role' => UserRole::Taxpayer, 'email' => 'sample.taxpayer5@example.test'],
            ['username' => 'sample-taxpayer-7', 'full_name' => 'Sample Taxpayer 7', 'role' => UserRole::Taxpayer, 'email' => 'sample.taxpayer7@example.test'],
            ['username' => 'sample-taxpayer-1', 'full_name' => 'Sample Taxpayer 1', 'role' => UserRole::Taxpayer, 'email' => 'sample.taxpayer1@example.test'],
            ['username' => 'sample-taxpayer-8', 'full_name' => 'Sample Taxpayer 8', 'role' => UserRole::Taxpayer, 'email' => 'sample.taxpayer8@example.test'],
            ['username' => 'sample-taxpayer-6', 'full_name' => 'Sample Taxpayer 6', 'role' => UserRole::Taxpayer, 'email' => 'sample.taxpayer6@example.test'],
            ['username' => 'sample-taxpayer-4', 'full_name' => 'Sample Taxpayer 4', 'role' => UserRole::Taxpayer, 'email' => 'sample.taxpayer4@example.test'],
            ['username' => 'sample-taxpayer-3', 'full_name' => 'Sample Taxpayer 3', 'role' => UserRole::Taxpayer, 'email' => 'sample.taxpayer3@example.test'],
            ['username' => 'sample-taxpayer-9', 'full_name' => 'Sample Taxpayer 9', 'role' => UserRole::Taxpayer, 'email' => 'sample.taxpayer9@example.test'],
        ];

        foreach ($users as $data) {
            User::updateOrCreate(
                ['username' => $data['username']],
                [
                    'email' => $data['email'],
                    'password' => Hash::make($demoPassword),
                    'full_name' => $data['full_name'],
                    'role' => $data['role'],
                    'status' => $data['status'] ?? UserStatus::Active,
                    'last_login_at' => now()->subDays(1),
                ],
            );
        }

        // Link sample taxpayers to their demo user records.
        $taxpayers = \App\Models\Taxpayer::all();
        foreach ($taxpayers as $tp) {
            User::where('role', UserRole::Taxpayer)
                ->where(function ($q) use ($tp) {
                    $q->where('email', $tp->email)
                      ->orWhere('full_name', $tp->full_name);
                })
                ->update(['taxpayer_id' => $tp->id]);
        }
        $tpUser = User::where('username', 'taxpayer')->first();
        $sampleTaxpayer = \App\Models\Taxpayer::where('first_name', 'Sample')->where('last_name', 'Taxpayer 2')->first();
        if ($tpUser && $sampleTaxpayer) {
            $tpUser->taxpayer_id = $sampleTaxpayer->id;
            $tpUser->save();
        }
    }
}
