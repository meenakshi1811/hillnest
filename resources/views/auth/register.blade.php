@extends('layouts.app')

@section('title', $loginMode ? 'Log in with a code — HillNest' : 'Create account — HillNest')
@section('robots', 'noindex')

@section('content')
<section class="auth-page" aria-labelledby="register-title">
    <div class="auth-shell">
        <div class="auth-card auth-card--register">
            <aside class="auth-story auth-story--register" aria-label="Hillnest membership benefits">
                <div class="auth-story__badge">Start your Hillnest journey</div>
                <h2>Create a warmer way to shop pure ghee.</h2>
                <p>Save your details once, track every order, and make it simple to bring Himalayan bilona ghee back to your table.</p>
                <ul class="auth-benefits" aria-label="Membership benefits">
                    <li>
                        <span>01</span>
                        <strong>Quick checkout</strong>
                    </li>
                    <li>
                        <span>02</span>
                        <strong>Order history</strong>
                    </li>
                    <li>
                        <span>03</span>
                        <strong>Fresh updates</strong>
                    </li>
                </ul>
            </aside>

            <div class="auth-panel">
                @php
                    $onCodeStep = (bool) $pending;
                    $codeError = $errors->first('code') ?: ($onCodeStep ? $errors->first('email') : null);
                    $resendIn = $pending['resend_in'] ?? 0;
                @endphp

                {{-- Step 1: email --}}
                <div class="otp-step" data-otp-step="email" @if($onCodeStep) hidden @endif>
                    <div class="auth-panel__header">
                        <p class="auth-eyebrow">{{ $loginMode ? 'Sign in with a code' : 'Create account' }}</p>
                        <h1 id="register-title">{{ $loginMode ? 'Log in with your email' : 'Join Hillnest' }}</h1>
                        <p>Just your email. We’ll send you a 6-digit code, so there’s no password to remember.</p>
                    </div>

                    @include('auth.partials.google-button')
                    <div class="auth-divider" role="separator"><span>or</span></div>

                    <form method="POST" action="{{ route('register.otp.send') }}" class="auth-form" data-otp-email-form novalidate>
                        @csrf
                        <div class="auth-field">
                            <label for="email">Email address</label>
                            <div @class(['auth-input-wrap', 'is-invalid' => !$onCodeStep && $errors->has('email')])>
                                <svg aria-hidden="true" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4 4h16v16H4z"/><path d="m22 6-10 7L2 6"/></svg>
                                <input id="email" type="email" name="email" value="{{ old('email', $pending['email'] ?? '') }}" required autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false" placeholder="you@example.com" @unless($onCodeStep) autofocus @endunless>
                            </div>
                            <p class="auth-error" data-field-error="email" role="alert" @if($onCodeStep || !$errors->has('email')) hidden @endif>{{ $onCodeStep ? '' : $errors->first('email') }}</p>
                        </div>

                        <button type="submit" class="auth-submit auth-submit--gold" data-otp-email-submit>
                            <span class="auth-submit__loader" hidden aria-hidden="true"></span>
                            <span class="auth-submit__text">Send code</span>
                            <svg class="auth-submit__icon" aria-hidden="true" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                        </button>

                        <p class="otp-fineprint">New here? Your account is created as soon as you verify. Already a customer? The same code signs you in.</p>
                    </form>

                    <div class="auth-switch">
                        @if($loginMode)
                            <span>Prefer your password?</span>
                            <a href="{{ route('login') }}">Log in with password</a>
                        @else
                            <span>Already have an account?</span>
                            <a href="{{ route('login') }}">Log in</a>
                        @endif
                    </div>
                </div>

                {{-- Step 2: code --}}
                <div class="otp-step" data-otp-step="code" @unless($onCodeStep) hidden @endunless>
                    <div class="auth-panel__header otp-head">
                        <span class="otp-mail-icon" aria-hidden="true">
                            <svg width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                        </span>
                        <p class="auth-eyebrow">Check your inbox</p>
                        <h2 class="otp-title">Enter your code</h2>
                        <p>We sent a 6-digit code to<br><strong class="otp-email" data-otp-email>{{ $pending['email'] ?? '' }}</strong></p>
                        <form method="POST" action="{{ route('register.otp.reset') }}" class="otp-change" data-otp-change-form>
                            @csrf
                            <button type="submit" class="otp-link">
                                <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                                Change email
                            </button>
                        </form>
                    </div>

                    <form method="POST" action="{{ route('register.otp.verify') }}" class="auth-form otp-form" data-otp-code-form novalidate>
                        @csrf
                        <fieldset @class(['otp-boxes', 'is-invalid' => (bool) $codeError]) data-otp-boxes>
                            <legend class="otp-sr">6-digit code</legend>
                            @for($i = 0; $i < 6; $i++)
                                <input type="text" inputmode="numeric" maxlength="{{ $i === 0 ? 6 : 1 }}"
                                       class="otp-box" data-otp-digit aria-label="Digit {{ $i + 1 }}"
                                       autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}">
                            @endfor
                        </fieldset>
                        <input type="hidden" name="code" data-otp-code>
                        <p class="auth-error otp-error" data-field-error="code" role="alert" @unless($codeError) hidden @endunless>{{ $codeError }}</p>

                        <button type="submit" class="auth-submit auth-submit--gold" data-otp-code-submit>
                            <span class="auth-submit__loader" hidden aria-hidden="true"></span>
                            <span class="auth-submit__text">Verify &amp; continue</span>
                            <svg class="auth-submit__icon" aria-hidden="true" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                        </button>
                    </form>

                    <form method="POST" action="{{ route('register.otp.send') }}" class="otp-resend" data-otp-resend-form>
                        @csrf
                        <span class="otp-resend__wait" data-otp-wait @if($resendIn <= 0) hidden @endif>
                            Didn’t get it? Resend in <strong data-otp-countdown>{{ sprintf('%d:%02d', intdiv($resendIn, 60), $resendIn % 60) }}</strong>
                        </span>
                        <span class="otp-resend__ready" data-otp-ready @if($resendIn > 0) hidden @endif>
                            Didn’t get it?
                            <button type="submit" class="otp-link" data-otp-resend>Resend code</button>
                        </span>
                    </form>
                    <p class="otp-fineprint otp-fineprint--center">The code is valid for 10 minutes. Can’t find it? Check your spam or promotions folder.</p>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>window.hillnestOtp = @json(['resendIn' => $pending['resend_in'] ?? 0]);</script>
<script src="{{ asset('js/otp-auth.js') }}?v={{ filemtime(public_path('js/otp-auth.js')) }}"></script>
@endpush
