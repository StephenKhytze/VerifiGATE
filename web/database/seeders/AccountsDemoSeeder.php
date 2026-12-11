<?php

namespace Database\Seeders;

use App\Enums\Accounts\AccountType;
use App\Models\Employee;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AccountsDemoSeeder extends Seeder
{
    /**
     * Run the database seeds. Run it after GateDemoSeeder, which creates FAC-9001 and EMP-9001.
     */
    public function run(): void
    {
        abort_if(app()->environment('production'), 403, 'Demo data is for dev only');

        // [username, type, owner kind, employee no, last, first, middle]   ALL FAKE
        $accounts = [
            ['admin.schuyler', AccountType::Admin, 'employee', 'EMP-9101', 'SCHUYLER', 'MARIA', 'A'],
            ['reyes.carla', AccountType::Faculty, 'faculty', 'FAC-9001', 'REYES', 'CARLA', 'M'],
            ['kyle.mendoza', AccountType::Faculty, 'faculty', 'FAC-9102', 'MENDOZA', 'KYLE', 'P'],
            ['bautista.ricardo', AccountType::Guard, 'employee', 'EMP-9001', 'BAUTISTA', 'RICARDO', 'S'],
            ['cruz.daniel', AccountType::Guard, 'employee', 'EMP-9102', 'CRUZ', 'DANIEL', 'L'],
        ];

        foreach ($accounts as [$username, $type, $kind, $number, $last, $first, $middle]) {
            $names = ['last_name' => $last, 'first_name' => $first, 'middle_name' => $middle];

            $owner = $kind === 'faculty'
                ? Faculty::firstOrCreate(['employee_no' => $number], $names)
                : Employee::firstOrCreate(['employee_no' => $number], $names);

            User::query()->updateOrCreate(['username' => $username], [
                'name' => Str::title(Str::lower("{$owner->first_name} {$owner->last_name}")),
                'account_type' => $type,
                'owner_type' => $type->ownerKey(),
                'owner_id' => $owner->id,
                'password' => 'password', // dev only; the model hashes it
                'must_change_password' => false,
                'deactivated_at' => null,
            ]);
        }
    }
}
