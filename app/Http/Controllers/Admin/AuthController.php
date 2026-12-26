<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Audit;
use App\Domain\Access\Totp;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('admin.auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = 'login:'.Str::lower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['email' => 'Prea multe încercări. Reîncercați în '.RateLimiter::availableIn($key).' secunde.'])->onlyInput('email');
        }
        if (! Auth::attempt($data + ['active' => true])) {
            RateLimiter::hit($key, 300);

            return back()->withErrors(['email' => 'Adresa sau parola nu sunt corecte.'])->onlyInput('email');
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->forget('2fa_passed');
        Audit::log('autentificare');

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    public function showForgot()
    {
        return view('admin.auth.forgot');
    }

    public function sendReset(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        try {
            Password::sendResetLink($request->only('email'));
        } catch (\Throwable $e) {
            report($e);
        }

        // Același răspuns indiferent dacă adresa există.
        return back()->with('status', 'Dacă adresa există în sistem, veți primi un e-mail cu instrucțiuni.');
    }

    public function showReset(Request $request, string $token)
    {
        return view('admin.auth.reset', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'token' => 'required', 'email' => 'required|email',
            'password' => ['required', 'confirmed', PasswordRule::min(10)->mixedCase()->numbers()],
        ]);
        $status = Password::reset($data + ['password_confirmation' => $request->input('password_confirmation')], function (User $user, string $password) {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('admin.login')->with('status', 'Parola a fost schimbată.')
            : back()->withErrors(['email' => 'Linkul de resetare nu este valid sau a expirat.']);
    }

    public function showTwoFactorSetup(Request $request)
    {
        $user = $request->user();
        abort_if($user->hasTwoFactor(), 403);
        $secret = $request->session()->get('2fa_setup_secret') ?? Totp::generateSecret();
        $request->session()->put('2fa_setup_secret', $secret);

        return view('admin.auth.2fa-setup', ['secret' => $secret, 'uri' => Totp::uri($secret, $user->email, config('app.name'))]);
    }

    public function confirmTwoFactor(Request $request)
    {
        $user = $request->user();
        $secret = $request->session()->get('2fa_setup_secret');
        abort_if(! $secret || $user->hasTwoFactor(), 403);
        $step = Totp::verify($secret, (string) $request->input('code'));
        if ($step === null) {
            return back()->withErrors(['code' => 'Codul nu este corect.']);
        }
        $codes = collect(range(1, 8))->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))->all();
        $user->forceFill([
            'two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step,
            'two_factor_recovery_codes' => array_map(fn ($c) => hash('sha256', $c), $codes),
        ])->save();
        $request->session()->forget('2fa_setup_secret');
        $request->session()->put('2fa_passed', true);
        Audit::log('2fa.activat', $user);

        return view('admin.auth.2fa-codes', ['codes' => $codes]);
    }

    public function showChallenge()
    {
        return view('admin.auth.2fa-challenge');
    }

    public function challenge(Request $request)
    {
        $user = $request->user();
        $key = '2fa:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['code' => 'Prea multe încercări. Reîncercați mai târziu.']);
        }
        $code = trim((string) $request->input('code'));
        $step = Totp::verify($user->two_factor_secret, $code, $user->two_factor_last_step);
        if ($step !== null) {
            $user->forceFill(['two_factor_last_step' => $step])->save();
        } else {
            $hashes = $user->two_factor_recovery_codes ?? [];
            $i = array_search(hash('sha256', Str::lower($code)), $hashes, true);
            if ($i === false) {
                RateLimiter::hit($key, 300);

                return back()->withErrors(['code' => 'Codul nu este corect.']);
            }
            unset($hashes[$i]);
            $user->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();
            Audit::log('2fa.cod_recuperare', $user);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('2fa_passed', true);

        return redirect()->intended(route('admin.dashboard'));
    }
}
