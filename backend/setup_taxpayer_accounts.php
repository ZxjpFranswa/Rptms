<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\StatementOfAccount;
use App\Models\TaxBill;
use App\Models\TaxDeclaration;
use App\Models\Taxpayer;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

$demoPassword = env('DEMO_USERS_PASSWORD');
if (! is_string($demoPassword) || $demoPassword === '') {
    throw new RuntimeException('Set DEMO_USERS_PASSWORD before configuring taxpayer accounts.');
}

$setupFile = env('TAXPAYER_SETUP_FILE');
if (! is_string($setupFile) || $setupFile === '' || ! is_file($setupFile)) {
    throw new RuntimeException('Set TAXPAYER_SETUP_FILE to a private JSON file containing taxpayer setup data.');
}

$setupJson = file_get_contents($setupFile);
if ($setupJson === false) {
    throw new RuntimeException('Unable to read TAXPAYER_SETUP_FILE.');
}

$taxpayerDefs = json_decode($setupJson, true, 512, JSON_THROW_ON_ERROR);
if (! is_array($taxpayerDefs) || $taxpayerDefs === [] || ! array_is_list($taxpayerDefs)) {
    throw new RuntimeException('TAXPAYER_SETUP_FILE must contain a non-empty JSON array of taxpayer records.');
}

$requiredFields = [
    'username',
    'first_name',
    'last_name',
    'email',
    'tin',
    'contact',
    'address',
    'intake_ref',
    'td_number',
];

foreach ($taxpayerDefs as $index => $def) {
    if (! is_array($def)) {
        throw new RuntimeException("Taxpayer record at index {$index} must be a JSON object.");
    }

    foreach ($requiredFields as $field) {
        if (! isset($def[$field]) || ! is_string($def[$field]) || trim($def[$field]) === '') {
            throw new RuntimeException("Taxpayer record at index {$index} requires a non-empty string for '{$field}'.");
        }
    }

    if (isset($def['middle_name']) && ! is_string($def['middle_name'])) {
        throw new RuntimeException("Taxpayer record at index {$index} has an invalid 'middle_name'.");
    }

    if (isset($def['alt_username']) && (! is_string($def['alt_username']) || trim($def['alt_username']) === '')) {
        throw new RuntimeException("Taxpayer record at index {$index} has an invalid 'alt_username'.");
    }
}

foreach ($taxpayerDefs as $def) {
    $taxpayer = Taxpayer::where('email', $def['email'])->first()
        ?? Taxpayer::where('first_name', $def['first_name'])->where('last_name', $def['last_name'])->first();

    $taxpayerData = [
        'first_name' => $def['first_name'],
        'last_name' => $def['last_name'],
        'middle_name' => $def['middle_name'] ?? null,
        'email' => $def['email'],
        'tin' => $def['tin'],
        'contact' => $def['contact'],
        'address' => $def['address'],
    ];

    if (! $taxpayer) {
        $taxpayer = Taxpayer::create($taxpayerData);
        echo "Created Taxpayer: {$taxpayer->full_name}\n";
    } else {
        $taxpayer->update($taxpayerData);
        echo "Updated Taxpayer: {$taxpayer->full_name}\n";
    }

    $application = Application::where('intake_ref', $def['intake_ref'])->first();
    if ($application) {
        $application->taxpayer_id = $taxpayer->id;
        $application->save();
        echo "  Linked App {$application->intake_ref} to {$taxpayer->full_name}\n";
    }

    $taxDeclaration = TaxDeclaration::where('td_number', $def['td_number'])->first();
    if ($taxDeclaration) {
        TaxBill::where('tax_declaration_id', $taxDeclaration->id)->update(['taxpayer_id' => $taxpayer->id]);
        StatementOfAccount::where('tax_declaration_id', $taxDeclaration->id)->update(['taxpayer_id' => $taxpayer->id]);
        echo "  Linked TD {$taxDeclaration->td_number} bills & SOAs to {$taxpayer->full_name}\n";
    }

    $usernames = [$def['username']];
    if (! empty($def['alt_username'])) {
        $usernames[] = $def['alt_username'];
    }

    foreach ($usernames as $index => $username) {
        $userEmail = $index === 0 ? $def['email'] : str_replace('@', "+{$username}@", $def['email']);
        $user = User::where('username', $username)->first();
        $userData = [
            'email' => $userEmail,
            'password' => Hash::make($demoPassword),
            'full_name' => $taxpayer->full_name,
            'role' => UserRole::Taxpayer,
            'taxpayer_id' => $taxpayer->id,
            'status' => UserStatus::Active,
        ];

        if ($user) {
            $user->update($userData);
            echo "  Updated User account '{$username}'\n";
        } else {
            User::create(array_merge(['username' => $username], $userData));
            echo "  Created User account '{$username}'\n";
        }
    }
}

echo "\nAll taxpayer accounts configured successfully!\n";
