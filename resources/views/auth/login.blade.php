<x-guest-layout>
<div class="auth-page">
    <section class="auth-visual">
        <div class="auth-brand"><span class="brand-mark"><svg viewBox="0 0 24 24" fill="none"><path d="M4 19V5h5l3 4 3-4h5v14h-5v-7l-3 4-3-4v7H4Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg></span><span><strong>Companies House</strong><small>GATEWAY</small></span></div>
        <div class="visual-copy">
            <div class="eyebrow"><span></span> ACCOUNTS FILING, CONNECTED</div>
            <h1>Your accounts<br>filing workspace.</h1>
            <p>A guided workspace to import approved accounts figures, validate statutory disclosures and manage Companies House filing submissions.</p>
            <div class="visual-decoration"><div class="orbit orbit-one"></div><div class="orbit orbit-two"></div><div class="visual-core"><svg viewBox="0 0 64 64" fill="none"><path d="M13 49V15h12l7 10 7-10h12v34H39V32l-7 10-7-10v17H13Z" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round"/></svg></div><span class="float-chip chip-one">Companies</span><span class="float-chip chip-two">UK Registry</span><span class="float-chip chip-three">API Gateway</span></div>
        </div>
        <div class="visual-foot"><span>BUILT FOR CLARITY</span><span>SECURE BY DESIGN</span></div>
    </section>
    <section class="auth-panel"><div class="auth-panel-inner">
        <div class="mobile-auth-brand">COMPANIES HOUSE <span>GATEWAY</span></div>
        <div class="auth-heading">
            <div class="auth-icon"><svg viewBox="0 0 24 24" fill="none"><path d="M7 10V7a5 5 0 0 1 10 0v3M5 10h14v10H5zM12 14v2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <div class="eyebrow dark-eyebrow">WELCOME BACK</div><h2>Sign in to your account</h2><p>Sign in to prepare and track eligible micro-entity accounts filings.</p>
        </div>
        <x-auth-session-status class="auth-status" :status="session('status')" />
        <form method="POST" action="{{ route('login') }}" class="auth-form">
            @csrf
            <div class="field-group"><label for="email">Email address</label><div class="field-wrap"><svg viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg><input id="email" type="email" name="email" value="{{ old('email') }}" placeholder="name@company.com" required autofocus autocomplete="username"></div><x-input-error :messages="$errors->get('email')" class="field-error" /></div>
            <div class="field-group"><div class="label-row"><label for="password">Password</label>@if (Route::has('password.request'))<a href="{{ route('password.request') }}">Forgot password?</a>@endif</div><div class="field-wrap"><svg viewBox="0 0 24 24" fill="none"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg><input id="password" type="password" name="password" placeholder="Enter your password" required autocomplete="current-password"></div><x-input-error :messages="$errors->get('password')" class="field-error" /></div>
            <label class="remember-row"><input type="checkbox" name="remember"> <span>Keep me signed in</span></label>
            <button type="submit" class="sign-in-button">Sign in <svg viewBox="0 0 24 24" fill="none"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
        </form>
        <div class="auth-security"><span><svg viewBox="0 0 24 24" fill="none"><path d="M12 3 5 6v5c0 4.5 2.8 8 7 10 4.2-2 7-5.5 7-10V6l-7-3Z" stroke="currentColor" stroke-width="1.6"/><path d="m9 12 2 2 4-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span> Your connection is protected with secure authentication.</div>
        <div class="auth-register-prompt">New to the workspace? <a href="{{ route('register') }}">Create an account</a></div>
        <div class="auth-copyright">© {{ date('Y') }} Companies House Gateway. All rights reserved.</div>
    </div></section>
</div>
</x-guest-layout>