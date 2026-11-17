<?php

namespace App\Services\Auth;

use App\Enums\LoginEvent;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Login with two independent throttles:
 *  - identifier+IP: slows down guessing from one machine
 *  - identifier only: locks the account temporarily against distributed guessing
 * Every attempt is written to login_histories.
 */
class LoginService
{
    public function attempt(Request $request, string $identifier, string $password, bool $remember): User
    {
        $identifier = Str::lower(trim($identifier));
        $ipKey = 'login:'.$identifier.'|'.$request->ip();
        $accountKey = 'login-account:'.$identifier;

        $config = config('itams.auth');

        if (RateLimiter::tooManyAttempts($accountKey, $config['account_lock_threshold'])
            || RateLimiter::tooManyAttempts($ipKey, $config['max_attempts_per_minute'])) {
            $seconds = max(RateLimiter::availableIn($accountKey), RateLimiter::availableIn($ipKey));
            $this->record($request, $identifier, LoginEvent::LockedOut, $this->findUser($identifier));

            throw ValidationException::withMessages([
                'identifier' => 'Too many login attempts. Try again in '.ceil($seconds / 60).' minute(s).',
            ]);
        }

        $field = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        // is_active is part of the credentials, so an inactive account fails with the same generic message.
        if (! Auth::attempt([$field => $identifier, 'password' => $password, 'is_active' => true], $remember)) {
            RateLimiter::hit($ipKey, 60);
            RateLimiter::hit($accountKey, $config['account_lock_minutes'] * 60);
            $this->record($request, $identifier, LoginEvent::Failed, $this->findUser($identifier));

            throw ValidationException::withMessages([
                'identifier' => 'These credentials do not match our records.',
            ]);
        }

        RateLimiter::clear($ipKey);
        RateLimiter::clear($accountKey);

        $request->session()->regenerate();

        /** @var User $user */
        $user = Auth::user();
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->saveQuietly();
        $this->record($request, $identifier, LoginEvent::Login, $user);

        return $user;
    }

    public function logout(Request $request): void
    {
        $user = $request->user();

        if ($user !== null) {
            $this->record($request, $user->username, LoginEvent::Logout, $user);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function findUser(string $identifier): ?User
    {
        return User::where('username', $identifier)->orWhere('email', $identifier)->first();
    }

    private function record(Request $request, string $identifier, LoginEvent $event, ?User $user): void
    {
        LoginHistory::create([
            'user_id' => $user?->id,
            'identifier' => mb_substr($identifier, 0, 150),
            'event' => $event,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);
    }
}
