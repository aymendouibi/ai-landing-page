<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_sends_reset_link_to_existing_user(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'reset@example.com']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'Reset@Example.com'])
            ->assertOk()
            ->assertJsonStructure(['message']);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_forgot_password_gives_same_answer_for_unknown_email(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])
            ->assertOk();

        Notification::assertNothingSent();
    }

    public function test_forgot_password_validates_email(): void
    {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'not-an-email'])
            ->assertStatus(422);
    }

    public function test_forgot_password_refuses_when_production_mail_is_not_configured(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'reset@example.com']);
        $this->app->detectEnvironment(fn () => 'production');
        config(['mail.default' => 'log']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'reset@example.com'])
            ->assertStatus(503)
            ->assertJsonPath('code', 'mail_unavailable');

        Notification::assertNothingSent();
    }

    public function test_reset_page_renders_and_valid_token_changes_password_and_revokes_tokens(): void
    {
        $user = User::factory()->create(['email' => 'reset@example.com']);
        $user->createToken('mobile');
        $token = Password::createToken($user);

        $this->get("/reset-password/{$token}?email=reset@example.com")
            ->assertOk()
            ->assertSee('Choose a new password');

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'reset@example.com',
            'password' => 'NewSecret123!',
            'password_confirmation' => 'NewSecret123!',
        ])->assertOk()->assertSee('Password updated');

        $user->refresh();
        $this->assertTrue(Hash::check('NewSecret123!', $user->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_reset_with_invalid_token_fails(): void
    {
        $user = User::factory()->create(['email' => 'reset@example.com', 'password' => Hash::make('OldSecret123!')]);

        $this->from('/reset-password/bad')
            ->post('/reset-password', [
                'token' => 'bad-token',
                'email' => 'reset@example.com',
                'password' => 'NewSecret123!',
                'password_confirmation' => 'NewSecret123!',
            ])->assertRedirect('/reset-password/bad')->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('OldSecret123!', $user->fresh()->password));
    }
}
