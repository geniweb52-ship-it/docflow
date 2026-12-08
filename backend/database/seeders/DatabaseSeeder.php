<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ReferenceSeeder::class,
            AccessSeeder::class,
        ]);

        // Comptes et Store de démonstration : jamais en recette ni en production
        if (app()->environment(['local', 'testing'])) {
            $this->call([DemoUserSeeder::class, DemoLocationSeeder::class, DemoArchiveSeeder::class, DemoLoanSeeder::class, DemoInventorySeeder::class, DemoDocumentSeeder::class, DemoDisposalSeeder::class]);
        }
    }
}
