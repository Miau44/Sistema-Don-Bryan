<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_administrator_can_log_in_and_log_out(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('email', 'admin@demo.local')->firstOrFail();

        $this->post(route('login.store'), [
            'email' => 'admin@demo.local',
            'password' => 'Demo1234!',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($admin);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertFalse(Route::has('register'));
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $this->seed(DatabaseSeeder::class);
        User::query()->where('email', 'trabajador01@demo.local')->update(['is_active' => false]);

        $this->post(route('login.store'), [
            'email' => 'trabajador01@demo.local',
            'password' => 'Demo1234!',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
