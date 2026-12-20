<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            [
                'email' => 'admin@alaiya.id',
                'name' => 'Admin alaiya.id',
                'password' => Hash::make('password'),
                'role' => 'admin',
                'phone' => '0811-2233-4455',
                'address' => 'Studio alaiya.id, Bandung',
                'postal_code' => '40153',
            ],
            [
                'email' => 'siti@mahasiswa.ac.id',
                'name' => 'Siti Aisyah',
                'password' => Hash::make('password'),
                'role' => 'customer',
                'phone' => '0812-3456-7890',
                'address' => 'Jl. Gegerkalong Hilir No. 45, Kec. Sukasari, Kota Bandung',
                'postal_code' => '40153',
            ],
            [
                'email' => 'rina@pegawai.id',
                'name' => 'Rina Putri',
                'password' => Hash::make('password'),
                'role' => 'customer',
                'phone' => '0813-9876-5432',
                'address' => 'Jl. Setiabudi No. 112, Kota Bandung',
                'postal_code' => '40141',
            ],
        ];

        foreach ($users as $user) {
            User::updateOrCreate(['email' => $user['email']], $user);
        }
    }
}