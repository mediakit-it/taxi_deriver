<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Аудит 04.12.2026, C1: POST /api/updateProfile не должен позволять
 * менять роль, пароль и служебные поля через массовое обновление.
 */
class ProfileSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function authHeaders(User $user): array
    {
        $token = auth('api')->login($user);

        return ['Authorization' => 'Bearer ' . $token];
    }

    public function test_update_profile_cannot_escalate_role_or_change_password(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
            'password' => Hash::make('old-password-123'),
        ]);

        $response = $this->postJson('/api/updateProfile', [
            'first_name' => 'Новое',
            'role' => 'superadmin',
            'password' => 'hacked-password',
            'is_blocked' => false,
            'current_car_id' => 123,
        ], $this->authHeaders($user));

        $response->assertOk()->assertJson(['status' => true]);

        $fresh = $user->fresh();
        $this->assertSame('Новое', $fresh->first_name);
        $this->assertSame('user', $fresh->role);
        $this->assertNull($fresh->current_car_id);
        $this->assertTrue(Hash::check('old-password-123', $fresh->password));
    }

    public function test_update_profile_validates_email_uniqueness(): void
    {
        $other = User::factory()->create();
        $user = User::factory()->create();

        $this->postJson('/api/updateProfile', [
            'email' => $other->email,
        ], $this->authHeaders($user))->assertUnprocessable();

        $this->assertNotSame($other->email, $user->fresh()->email);
    }

    public function test_update_password_requires_min_length(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('old-password-123'),
        ]);

        $this->postJson('/api/updatePassword', [
            'newPassword' => 'short',
        ], $this->authHeaders($user))->assertUnprocessable();

        $this->assertTrue(Hash::check('old-password-123', $user->fresh()->password));

        $this->postJson('/api/updatePassword', [
            'newPassword' => 'new-password-456',
        ], $this->authHeaders($user))->assertOk();

        $this->assertTrue(Hash::check('new-password-456', $user->fresh()->password));
    }
}
