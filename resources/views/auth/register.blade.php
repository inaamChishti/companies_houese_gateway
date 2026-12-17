<x-guest-layout>
<div class="auth-page">
    <section class="auth-visual">
        <div class="auth-brand"><span class="brand-mark"><svg viewBox="0 0 24 24" fill="none"><path d="M4 19V5h5l3 4 3-4h5v14h-5v-7l-3 4-3-4v7H4Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg></span><span><strong>Companies House</strong><small>GATEWAY</small></span></div>
        <div class="visual-copy"><div class="eyebrow"><span></span> YOUR ACCOUNTS FILING WORKSPACE</div><h1>Start your<br>filing workspace.</h1><p>Create an account to prepare and manage eligible micro-entity accounts filings.</p></div>
        <div class="visual-foot"><span>BUILT FOR CLARITY</span><span>SECURE BY DESIGN</span></div>
    </section>
    <section class="auth-panel"><div class="auth-panel-inner">
        <div class="mobile-auth-brand">COMPANIES HOUSE <span>GATEWAY</span></div>
        <div class="auth-heading"><div class="auth-icon"><svg viewBox="0 0 24 24" fill="none"><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m6-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm8-1v6m-3-3h6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg></div><div class="eyebrow dark-eyebrow">CREATE YOUR ACCOUNT</div><h2>Set up your access</h2><p>Enter your details to create a workspace account.</p></div>
        <form method="POST" action="{{ route('register') }}" class="auth-form">
            @csrf
            <div class="field-group"><label for="name">Full name</label><div class="field-wrap"><input id="name" type="text" name="name" value="{{ old('name') }}" placeholder="Your name" required autofocus autocomplete="name"></div><x-input-error :messages="$errors->get('name')" class="field-error" /></div>
            <div class="field-group"><label for="email">Email address</label><div class="field-wrap"><input id="email" type="email" name="email" value="{{ old('email') }}" placeholder="name@company.com" required autocomplete="username"></div><x-input-error :messages="$errors->get('email')" class="field-error" /></div>
            <div class="field-group"><label for="password">Password</label><div class="field-wrap"><input id="password" type="password" name="password" placeholder="Create a strong password" required autocomplete="new-password"></div><x-input-error :messages="$errors->get('password')" class="field-error" /></div>
            <div class="field-group"><label for="password_confirmation">Confirm password</label><div class="field-wrap"><input id="password_confirmation" type="password" name="password_confirmation" placeholder="Enter your password again" required autocomplete="new-password"></div><x-input-error :messages="$errors->get('password_confirmation')" class="field-error" /></div>
            <button type="submit" class="sign-in-button">Create account <svg viewBox="0 0 24 24" fill="none"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
        </form>
        <div class="auth-register-prompt">Already have an account? <a href="{{ route('login') }}">Sign in</a></div>
        <div class="auth-copyright">© {{ date('Y') }} Companies House Gateway. All rights reserved.</div>
    </div></section>
</div>
</x-guest-layout>