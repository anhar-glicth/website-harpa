<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RoleAccountsSeeder extends Seeder
{
    /**
     * Sinkronisasi akun role resmi Harapan Palestina (PDF + role media).
     */
    public function run(): void
    {
        $password = Hash::make('password123');

        $accounts = [
            ['name' => 'Super Admin Harpa', 'username' => 'admin_harpa', 'email' => 'admin@harpa.id', 'role' => 'admin'],
            ['name' => 'Staff Marketing & Ads Harpa', 'username' => 'marketing_harpa', 'email' => 'marketing@harpa.id', 'role' => 'marketing'],
            ['name' => 'Staff Keuangan Harpa', 'username' => 'finance_harpa', 'email' => 'finance@harpa.id', 'role' => 'finance'],
            ['name' => 'Staff CRM & Telemarketing Harpa', 'username' => 'crm_harpa', 'email' => 'crm@harpa.id', 'role' => 'crm_staff'],
            ['name' => 'Manager Program Harpa', 'username' => 'program_harpa', 'email' => 'program@harpa.id', 'role' => 'program_manager'],
            ['name' => 'Operator Data Entry Harpa', 'username' => 'operator_harpa', 'email' => 'operator@harpa.id', 'role' => 'operator'],
            ['name' => 'Petugas Lapangan Harpa', 'username' => 'petugas_harpa', 'email' => 'petugas@harpa.id', 'role' => 'field_worker'],
            ['name' => 'Donatur Publik Harpa', 'username' => 'donatur_harpa', 'email' => 'donatur@harpa.id', 'role' => 'user'],
            ['name' => 'Staff Media & Konten Harpa', 'username' => 'media_harpa', 'email' => 'media@harpa.id', 'role' => 'media'],
        ];

        foreach ($accounts as $data) {
            $user = User::where('email', $data['email'])->first();

            if ($user) {
                $user->update([
                    'name'     => $data['name'],
                    'username' => $data['username'],
                    'role'     => $data['role'],
                    'password' => $password,
                ]);
            } else {
                $usernameInUse = User::where('username', $data['username'])->exists();
                $targetUsername = $usernameInUse ? $data['username'] . '_harpa' : $data['username'];

                User::create([
                    'name'     => $data['name'],
                    'username' => $targetUsername,
                    'email'    => $data['email'],
                    'role'     => $data['role'],
                    'password' => $password,
                ]);
            }
        }
    }
}
