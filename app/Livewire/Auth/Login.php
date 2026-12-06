<?php

namespace App\Livewire\Auth;

use App\Actions\Auth\ThrottleBackofficeLoginAction;
use App\Enums\BackofficeLoginMethod;
use App\Enums\BackofficeLoginThrottleStep;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\Auth\BackofficeLoginMarker;
use App\Support\Auth\EntraSso;
use App\Support\Auth\PasskeyDeviceCookies;
use App\Support\Http\PhoneUserAgent;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest')]
#[Title('WinProx')]
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function login()
    {
        if (PhoneUserAgent::isPhone(request()->userAgent())) {
            return $this->redirectRoute('login', navigate: false);
        }

        $request = new LoginRequest;

        $this->validate($request->rules(), $request->messages());

        $throttle = app(ThrottleBackofficeLoginAction::class);
        $ip = (string) request()->ip();

        $seconds = $throttle->handle($this->email, $ip, BackofficeLoginThrottleStep::Check);
        if ($seconds !== null) {
            $this->addError('email', __('auth.errors.throttle', ['seconds' => $seconds]));

            return;
        }

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password, 'is_active' => true], $this->remember)) {
            $throttle->handle($this->email, $ip, BackofficeLoginThrottleStep::Failure);
            $this->addError('email', __('auth.errors.failed'));

            return;
        }

        $throttle->handle($this->email, $ip, BackofficeLoginThrottleStep::Success);
        session()->regenerate();
        BackofficeLoginMarker::mark(session()->driver(), BackofficeLoginMethod::Password, now()->timestamp);

        return $this->redirectRoute('dashboard', navigate: false);
    }

    public function render()
    {
        return view('livewire.auth.login', [
            'entraEnabled' => EntraSso::enabled(),
            // Zonder passkey op dit toestel toont Windows bij de knop alleen telefoon of USB-sleutel.
            'passkeyOnDevice' => PasskeyDeviceCookies::any(request(), PasskeyDeviceCookies::KNOWN),
        ])->layoutData(['hideAuthLogo' => true, 'title' => __('auth.title').' — WinProx']);
    }
}
