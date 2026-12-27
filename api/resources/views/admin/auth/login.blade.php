<!DOCTYPE html>
<html lang="en" dir="ltr" class="dark">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>{{ __('admin.auth.title') }} · {{ __('admin.brand') }}</title>
	<script>
		(() => {
			if (localStorage.getItem('bayt-al-hikmah-admin-theme') === 'light') {
				document.documentElement.classList.remove('dark');
			}
		})();
	</script>
	<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23f5f5f5' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M12 7v14'/%3E%3Cpath d='M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z'/%3E%3C/svg%3E">
	<link rel="stylesheet" href="{{ asset('css/admin.css') }}?v=8">
</head>
<body>
	<div class="login-shell">
		<div class="login-card">
			<div class="login-brand">
				<span class="brand-mark" aria-hidden="true">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
						<path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/>
					</svg>
				</span>
				<span class="brand-name">{{ __('admin.brand') }}</span>
			</div>

			<h1 class="login-title">{{ __('admin.auth.title') }}</h1>
			<p class="login-sub">{{ __('admin.auth.subtitle') }}</p>

			@if ($errors->any())
				<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
			@endif

			<form method="POST" action="{{ route('admin.login.store') }}">
				@csrf
				<label class="field">
					<span class="field-label">{{ __('admin.auth.email') }}</span>
					<input class="input" type="email" name="email" value="{{ old('email') }}" dir="ltr" autocomplete="email" required autofocus>
				</label>
				<label class="field">
					<span class="field-label">{{ __('admin.auth.password') }}</span>
					<input class="input" type="password" name="password" dir="ltr" autocomplete="current-password" required>
				</label>
				<label class="checkbox">
					<input type="checkbox" name="remember" value="1">
					{{ __('admin.auth.remember') }}
				</label>
				<button type="submit" class="btn btn-primary">{{ __('admin.auth.submit') }}</button>
			</form>

			<div class="login-foot">
				<span>{{ __('admin.auth.foot') }}</span>
				<a href="{{ config('frontend.url') }}">{{ __('admin.auth.back') }}</a>
			</div>
		</div>
	</div>
</body>
</html>
