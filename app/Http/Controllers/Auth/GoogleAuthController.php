<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

class GoogleAuthController extends Controller
{
    /**
     * Redirect the guest to Google's OAuth 2.0 consent screen.
     */
    public function redirect(): SymfonyRedirectResponse
    {
        if (! $this->isConfigured()) {
            return redirect()->route('login')->withErrors([
                'google' => __('Google sign-in is not configured yet. Please sign in with your email and password.'),
            ]);
        }

        $driver = Socialite::driver('google');

        if ($driver instanceof AbstractProvider) {
            $driver->with(['prompt' => 'select_account']);
        }

        return $driver->redirect();
    }

    /**
     * Handle the OAuth 2.0 callback from Google and sign in or create the user.
     */
    public function callback(Request $request): RedirectResponse
    {
        if (! $this->isConfigured()) {
            return redirect()->route('login')->withErrors([
                'google' => __('Google sign-in is not configured yet. Please sign in with your email and password.'),
            ]);
        }

        if ($request->filled('error')) {
            return redirect()->route('login')->withErrors([
                'google' => __('Google sign-in was cancelled. You can try again or sign in with your email and password.'),
            ]);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable) {
            return redirect()->route('login')->withErrors([
                'google' => __('Google sign-in could not be completed. Please try again.'),
            ]);
        }

        $googleId = trim((string) $googleUser->getId());
        $email = Str::lower(trim((string) $googleUser->getEmail()));

        if ($googleId === '' || $email === '' || ! $this->hasVerifiedEmail($googleUser)) {
            return redirect()->route('login')->withErrors([
                'google' => __('Your Google account must have a verified email address to sign in.'),
            ]);
        }

        $user = $this->resolveOrCreateUser($googleUser, $googleId, $email);

        $suspendedShop = $user->suspendedShop();
        if ($suspendedShop !== null) {
            $reason = $suspendedShop->rejection_reason;
            $message = $reason
                ? "Your print shop account is currently suspended: {$reason}"
                : 'Your print shop account is currently suspended. Contact the platform administrator.';

            return redirect()->route('login')->withErrors([
                Fortify::username() => $message,
            ]);
        }

        if (Features::enabled(Features::twoFactorAuthentication()) && $user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put([
                'login.id' => $user->getKey(),
                'login.remember' => true,
            ]);

            TwoFactorAuthenticationChallenged::dispatch($user);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Check whether Google OAuth credentials are configured.
     */
    private function isConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'));
    }

    /**
     * Confirm Google explicitly verified the user's email address before linking or registering.
     */
    private function hasVerifiedEmail(SocialiteUser $googleUser): bool
    {
        if (! $googleUser instanceof AbstractUser) {
            return false;
        }

        $raw = $googleUser->getRaw();
        $verified = $raw['email_verified'] ?? $raw['verified_email'] ?? false;

        return $verified === true || $verified === 'true' || $verified === 1;
    }

    /**
     * Match an existing account by google_id or verified email, or provision a new customer account.
     */
    private function resolveOrCreateUser(SocialiteUser $googleUser, string $googleId, string $email): User
    {
        $avatar = trim((string) $googleUser->getAvatar());
        $resolvedAvatar = $avatar !== '' ? $avatar : null;

        $user = User::query()->where('google_id', $googleId)->first()
            ?? User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user instanceof User) {
            $updates = [];

            if ($user->google_id === null) {
                $updates['google_id'] = $googleId;
            }

            if ($user->avatar === null && $resolvedAvatar !== null) {
                $updates['avatar'] = $resolvedAvatar;
            }

            if ($user->email_verified_at === null) {
                $updates['email_verified_at'] = now();
            }

            if ($updates !== []) {
                $user->forceFill($updates)->save();
            }

            return $user;
        }

        $name = trim((string) ($googleUser->getName() ?: $googleUser->getNickname() ?: Str::before($email, '@')));
        if ($name === '') {
            $name = 'PressQueue Customer';
        }

        $user = User::create([
            'name' => Str::limit($name, 255, ''),
            'email' => $email,
            'google_id' => $googleId,
            'avatar' => $resolvedAvatar,
            'password' => Str::password(32),
            'role' => User::ROLE_CUSTOMER,
        ]);

        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }
}
