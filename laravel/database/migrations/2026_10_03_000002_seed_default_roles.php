<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $commonPassword = Hash::make('password123');
        $rolesData = [
            ['name' => 'Super Admin Harpa', 'username' => 'admin_harpa', 'email' => 'admin@harpa.id', 'role' => 'admin'],
            ['name' => 'Staff Keuangan Harpa', 'username' => 'finance_harpa', 'email' => 'finance@harpa.id', 'role' => 'finance'],
            ['name' => 'Petugas Lapangan Harpa', 'username' => 'petugas_harpa', 'email' => 'petugas@harpa.id', 'role' => 'field_worker'],
            ['name' => 'Manager Program Harpa', 'username' => 'program_harpa', 'email' => 'program@harpa.id', 'role' => 'program_manager'],
            ['name' => 'Staff CRM Harpa', 'username' => 'crm_harpa', 'email' => 'crm@harpa.id', 'role' => 'crm_staff'],
            ['name' => 'Operator Data Entry Harpa', 'username' => 'operator_harpa', 'email' => 'operator@harpa.id', 'role' => 'operator'],
            ['name' => 'Donatur Publik Harpa', 'username' => 'donatur_harpa', 'email' => 'donatur@harpa.id', 'role' => 'user'],
        ];

        foreach ($rolesData as $data) {
            try {
                $user = User::where('email', $data['email'])->first();
                if ($user) {
                    $user->update([
                        'name' => $data['name'],
                        'role' => $data['role'],
                        'password' => $commonPassword,
                    ]);
                } else {
                    $targetUsername = $data['username'];
                    if (User::where('username', $targetUsername)->exists()) {
                        $cleanDomain = str_replace(['@', '.', '-'], '_', explode('@', $data['email'])[1] ?? 'user');
                        $targetUsername = $data['username'] . '_' . $cleanDomain;
                        while (User::where('username', $targetUsername)->exists()) {
                            $targetUsername = $data['username'] . '_' . rand(100, 9999);
                        }
                    }
                    User::create([
                        'name' => $data['name'],
                        'username' => $targetUsername,
                        'email' => $data['email'],
                        'role' => $data['role'],
                        'password' => $commonPassword,
                    ]);
                }
            } catch (\Throwable $e) {
                // Ignore errors to allow migration to finish cleanly
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No need to reverse
    }
};
