<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'name' => 'Administrator',
                'slug' => 'admin',
                'description' => 'Full system administrator',
            ],
            [
                'name' => 'Manager',
                'slug' => 'manager',
                'description' => 'Business and team manager',
            ],
            [
                'name' => 'Sales Agent',
                'slug' => 'sales_agent',
                'description' => 'Sales and order management',
            ],
            [
                'name' => 'Inventory Manager',
                'slug' => 'inventory_manager',
                'description' => 'Product and stock management',
            ],
            [
                'name' => 'Customer Support',
                'slug' => 'support_agent',
                'description' => 'Customer communication and support',
            ],
            [
                'name' => 'Marketing Manager',
                'slug' => 'marketing_manager',
                'description' => 'Marketing and promotions',
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(
                ['slug' => $role['slug']],
                [
                    'name' => $role['name'],
                    'description' => $role['description'],
                    'is_system' => true,
                ]
            );
        }
    }
}
