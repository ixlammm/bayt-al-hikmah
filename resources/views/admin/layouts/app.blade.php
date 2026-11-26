<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="csrf-token" content="{{ csrf_token() }}">
	<title>@yield('title', __('admin.sections.dashboard')) · {{ __('admin.brand') }}</title>
	<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23ab8b64' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M12 7v14'/%3E%3Cpath d='M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z'/%3E%3C/svg%3E">
	<link rel="stylesheet" href="{{ asset('css/admin.css') }}?v=2">
	@stack('head')
</head>
<body>
	<div class="shell">
		<aside class="sidebar">
			<div>
				<a class="brand" href="{{ route('admin.dashboard') }}">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/>
					</svg>
					<span>{{ __('admin.brand') }}</span>
				</a>
				<p class="brand-sub">{{ __('admin.subtitle') }}</p>
			</div>

			<nav class="side-nav" aria-label="{{ __('admin.sections.content') }}">
				<p class="side-label">{{ __('admin.sections.content') }}</p>
				<a class="side-link @if (request()->routeIs('admin.dashboard')) is-active @endif" href="{{ route('admin.dashboard') }}">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>
					</svg>
					{{ __('admin.sections.dashboard') }}
				</a>
				<a class="side-link @if (request()->routeIs('admin.menu.*')) is-active @endif" href="{{ route('admin.menu.index') }}">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/>
					</svg>
					{{ __('admin.sections.menu') }}
				</a>
				<a class="side-link @if (request()->routeIs('admin.topbar.*')) is-active @endif" href="{{ route('admin.topbar.index') }}">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>
					</svg>
					{{ __('admin.sections.topbar') }}
				</a>
			</nav>

			<div class="sidebar-foot">
				<a class="side-link" href="{{ config('frontend.url') }}" target="_blank" rel="noopener">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>
					</svg>
					{{ __('admin.view_site') }}
				</a>
			</div>
		</aside>

		<main class="main">
			<div class="main-inner">
				<header class="topbar">
					<div>
						<p class="eyebrow">@yield('eyebrow', __('admin.sections.dashboard'))</p>
						<h1>@yield('heading', __('admin.sections.dashboard'))</h1>
					</div>
					<div class="user-box">
						<span class="user-name">{{ auth()->user()?->name }}</span>
						<form method="POST" action="{{ route('admin.logout') }}">
							@csrf
							<button type="submit" class="btn btn-ghost btn-sm">{{ __('admin.sign_out') }}</button>
						</form>
					</div>
				</header>

				@if (session('status'))
					<div class="alert alert-success" role="status">{{ session('status') }}</div>
				@endif

				@if ($errors->any())
					<div class="alert alert-error" role="alert">
						<strong>{{ __('admin.errors.title') }}</strong>
						<ul>
							@foreach ($errors->all() as $error)
								<li>{{ $error }}</li>
							@endforeach
						</ul>
					</div>
				@endif

				@yield('content')
			</div>
		</main>
	</div>

	<script>
		document.addEventListener('submit', (event) => {
			const form = event.target.closest('form[data-confirm]');
			if (form && !confirm(form.dataset.confirm)) event.preventDefault();
		});
	</script>

	@stack('scripts')
</body>
</html>
