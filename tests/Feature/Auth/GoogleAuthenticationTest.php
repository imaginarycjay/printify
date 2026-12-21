<?php

use App\Models\PrintShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteTwoUser;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('services.google', [
        'client_id' => 'test-google-client-id.apps.googleusercontent.com',
        'client_secret' => 'test-google-client-secret',
        'redirect' => 'http://localhost/auth/google/callback',
    ]);
});

test('login and customer registration pages render both Google and Facebook social buttons', function () {
    foreach (['login', 'register'] as $routeName) {
        $this->get(route($routeName))
            ->assertOk()
            ->assertSee('Continue with Google')
            ->assertSee('data-test="google-login-button"', false)
            ->assertSee(route('auth.google.redirect'), false)
            ->assertSee('Connect with Facebook')
            ->assertSee('data-test="facebook-login-button"', false);
    }
});

test('google redirect sends guests to Google OAuth when configured', function () {
    $response = $this->get(route('auth.google.redirect'));

    $response->assertRedirect();
    expect($response->headers->get('Location'))
        ->toStartWith('https://accounts.google.com/o/oauth2/auth')
        ->toContain('prompt=select_account');
});

test('google redirect fails gracefully when credentials are not configured', function () {
    config()->set('services.google.client_id', null);
    config()->set('services.google.client_secret', null);

    $this->followingRedirects()
        ->get(route('auth.google.redirect'))
        ->assertOk()
        ->assertSee('data-test="auth-feedback"', false)
        ->assertSee('Google sign-in unavailable');
});

test('google callback creates a verified customer account for a first-time email and signs them in', function () {
    Socialite::fake('google', SocialiteTwoUser::fake([
        'id' => 'google-new-1001',
        'name' => 'Maria Santos',
        'email' => 'maria.santos@example.com',
        'avatar' => 'https://lh3.googleusercontent.com/a/maria-avatar',
        'email_verified' => true,
    ]));

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticated();

    $user = User::where('email', 'maria.santos@example.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->google_id)->toBe('google-new-1001')
        ->and($user->role)->toBe(User::ROLE_CUSTOMER)
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->avatarUrl())->toBe('https://lh3.googleusercontent.com/a/maria-avatar');
});

test('google callback links an existing print shop owner by verified email without altering their role', function () {
    $owner = User::factory()->create([
        'email' => 'owner@campusprint.test',
        'role' => User::ROLE_BUSINESS_OWNER,
        'google_id' => null,
    ]);

    Socialite::fake('google', SocialiteTwoUser::fake([
        'id' => 'google-owner-2002',
        'name' => 'Owner Google Name',
        'email' => 'OWNER@campusprint.test',
        'avatar' => 'https://lh3.googleusercontent.com/a/owner-avatar',
        'email_verified' => true,
    ]));

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($owner->fresh());
    expect($owner->fresh()->role)->toBe(User::ROLE_BUSINESS_OWNER)
        ->and($owner->fresh()->google_id)->toBe('google-owner-2002');
});

test('google callback rejects accounts whose email is not verified by Google', function () {
    Socialite::fake('google', SocialiteTwoUser::fake([
        'id' => 'google-unverified-3003',
        'name' => 'Unverified User',
        'email' => 'unverified@example.com',
        'email_verified' => false,
    ]));

    $this->followingRedirects()
        ->get(route('auth.google.callback'))
        ->assertOk()
        ->assertSee('data-test="auth-feedback"', false)
        ->assertSee('verified email address');

    $this->assertGuest();
    expect(User::where('email', 'unverified@example.com')->exists())->toBeFalse();
});

test('google callback blocks owners belonging to a suspended print shop', function () {
    $owner = User::factory()->create([
        'email' => 'suspended-owner@example.com',
        'role' => User::ROLE_BUSINESS_OWNER,
    ]);

    PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Suspended Print Hub',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_SUSPENDED,
        'rejection_reason' => 'Unresolved order disputes.',
    ]);

    Socialite::fake('google', SocialiteTwoUser::fake([
        'id' => 'google-suspended-4004',
        'name' => $owner->name,
        'email' => $owner->email,
        'email_verified' => true,
    ]));

    $this->followingRedirects()
        ->get(route('auth.google.callback'))
        ->assertOk()
        ->assertSee('data-test="auth-feedback"', false)
        ->assertSee('Print shop suspended')
        ->assertSee('Unresolved order disputes.');

    $this->assertGuest();
});

test('google callback enforces two-factor authentication challenge when enabled on matched account', function () {
    $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create([
        'email' => 'twofactor@example.com',
    ]);

    Socialite::fake('google', SocialiteTwoUser::fake([
        'id' => 'google-2fa-5005',
        'name' => $user->name,
        'email' => $user->email,
        'email_verified' => true,
    ]));

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    expect(session('login.id'))->toBe($user->id);
});

test('google callback handles user cancellation gracefully', function () {
    $this->followingRedirects()
        ->get(route('auth.google.callback', ['error' => 'access_denied']))
        ->assertOk()
        ->assertSee('data-test="auth-feedback"', false)
        ->assertSee('Google sign-in cancelled');

    $this->assertGuest();
});
