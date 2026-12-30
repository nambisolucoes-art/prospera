<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get(route('login'));

        $response->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_login_api_returns_validation_and_a_destination_for_the_authenticated_session(): void
    {
        $user = User::factory()->create(['is_saas_admin' => true]);
        $this->getJson(route('login'))->assertOk()
            ->assertJsonPath('page_route', 'login')
            ->assertJsonPath('auth.user', null);
        $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('redirect', route('dashboard'))
            ->assertJsonMissingPath('page_route');
        $this->getJson(route('dashboard'))->assertOk()
            ->assertJsonPath('page_route', 'dashboard')
            ->assertJsonPath('auth.user.id', $user->id);
        $this->getJson(route('saas.accounts.index'))->assertOk()->assertJsonPath('page_route', 'saas.accounts.index');
        $this->getJson('/buttons.html')->assertOk()->assertJsonPath('page_route', 'saas.theme.preview');
        $this->postJson(route('logout'))->assertOk()->assertJsonPath('redirect', route('login'));
        $this->getJson(route('dashboard'))->assertUnauthorized();
    }

    public function test_users_with_two_factor_enabled_are_redirected_to_two_factor_challenge()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $response = $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('two-factor.login'));
        $response->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_users_are_rate_limited()
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertTooManyRequests();
    }
}
