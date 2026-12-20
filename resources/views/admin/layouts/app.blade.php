<!DOCTYPE html>
<html lang="en" dir="ltr" class="dark">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="csrf-token" content="{{ csrf_token() }}">
	<title>@yield('title', __('admin.sections.dashboard')) · {{ __('admin.brand') }}</title>
	<script>
		(() => {
			if (localStorage.getItem('kitabok-admin-theme') === 'light') {
				document.documentElement.classList.remove('dark');
			}
		})();
	</script>
	<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23f5f5f5' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M12 7v14'/%3E%3Cpath d='M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z'/%3E%3C/svg%3E">
	<link rel="stylesheet" href="{{ asset('css/admin.css') }}?v=9">
	@stack('head')
</head>
<body>
	<div class="app" id="app">
		<button type="button" class="nav-overlay" id="nav-overlay" aria-label="{{ __('admin.nav_close') }}"></button>

		<aside class="sidebar" id="sidebar">
			<div class="sidebar-brand">
				<a class="brand" href="{{ route('admin.dashboard') }}">
					<span class="brand-mark" aria-hidden="true">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
							<path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/>
						</svg>
					</span>
					<span class="brand-name">{{ __('admin.brand') }}</span>
				</a>
				<span class="brand-sub">{{ __('admin.badge') }}</span>
			</div>

			@php($currentAdmin = auth()->user())
			<nav class="side-nav" aria-label="{{ __('admin.sections.content') }}">
				<p class="side-label">{{ __('admin.sections.content') }}</p>
				<a class="side-link @if (request()->routeIs('admin.dashboard')) is-active @endif" href="{{ route('admin.dashboard') }}">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>
					</svg>
					{{ __('admin.sections.dashboard') }}
				</a>
				@if ($currentAdmin?->hasPermission('menu'))
					<a class="side-link @if (request()->routeIs('admin.menu.*')) is-active @endif" href="{{ route('admin.menu.index') }}">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/>
						</svg>
						{{ __('admin.sections.menu') }}
					</a>
				@endif
				@if ($currentAdmin?->hasPermission('topbar'))
					<a class="side-link @if (request()->routeIs('admin.topbar.*')) is-active @endif" href="{{ route('admin.topbar.index') }}">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>
						</svg>
						{{ __('admin.sections.topbar') }}
					</a>
				@endif
			</nav>

			@if ($currentAdmin?->hasPermission('categories') || $currentAdmin?->hasPermission('libraries') || $currentAdmin?->hasPermission('books') || $currentAdmin?->hasPermission('reviews') || $currentAdmin?->hasPermission('authors'))
				<nav class="side-nav" aria-label="{{ __('admin.sections.catalogue') }}">
					<p class="side-label">{{ __('admin.sections.catalogue') }}</p>
					@if ($currentAdmin?->hasPermission('categories'))
						<a class="side-link @if (request()->routeIs('admin.categories.*')) is-active @endif" href="{{ route('admin.categories.index') }}">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="m12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z"/><path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65"/><path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/>
							</svg>
							{{ __('admin.sections.categories') }}
						</a>
					@endif
					@if ($currentAdmin?->hasPermission('libraries'))
						<a class="side-link @if (request()->routeIs('admin.libraries.*')) is-active @endif" href="{{ route('admin.libraries.index') }}">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M3 9h18"/><path d="M3 9v9a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V9"/><path d="m5 9 2-5h10l2 5"/><path d="M9 13h6"/>
							</svg>
							{{ __('admin.sections.libraries') }}
						</a>
					@endif
					@if ($currentAdmin?->hasPermission('books'))
						<a class="side-link @if (request()->routeIs('admin.books.*')) is-active @endif" href="{{ route('admin.books.index') }}">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H19a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6.5a1 1 0 0 1 0-5H20"/>
							</svg>
							{{ __('admin.sections.books') }}
						</a>
					@endif
					@if ($currentAdmin?->hasPermission('reviews'))
						<a class="side-link @if (request()->routeIs('admin.reviews.*')) is-active @endif" href="{{ route('admin.reviews.index') }}">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>
							</svg>
							{{ __('admin.sections.reviews') }}
						</a>
					@endif
					@if ($currentAdmin?->hasPermission('authors'))
						<a class="side-link @if (request()->routeIs('admin.authors.*')) is-active @endif" href="{{ route('admin.authors.index') }}">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
							</svg>
							{{ __('admin.sections.authors') }}
						</a>
					@endif
				</nav>
			@endif

			@if ($currentAdmin?->hasPermission('users') || $currentAdmin?->hasPermission('ipguard'))
				<nav class="side-nav" aria-label="{{ __('admin.sections.administration') }}">
					<p class="side-label">{{ __('admin.sections.administration') }}</p>
					@if ($currentAdmin?->hasPermission('users'))
						<a class="side-link @if (request()->routeIs('admin.users.*')) is-active @endif" href="{{ route('admin.users.index') }}">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
							</svg>
							{{ __('admin.sections.users') }}
						</a>
					@endif
					@if ($currentAdmin?->hasPermission('ipguard'))
						<a class="side-link @if (request()->routeIs('admin.ipguard.*')) is-active @endif" href="{{ route('admin.ipguard.index') }}">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>
							</svg>
							{{ __('admin.sections.ipguard') }}
						</a>
					@endif
				</nav>
			@endif

			<div class="sidebar-foot">


				<div class="user-card">
					<span class="avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()?->name ?? 'A', 0, 1)) }}</span>
					<div class="user-meta">
						<span class="user-name">{{ auth()->user()?->name }}</span>
						<span class="user-role">{{ $currentAdmin?->isAdmin() ? __('admin.users.role_admin') : __('admin.users.role_member') }}</span>
					</div>
					<form method="POST" action="{{ route('admin.logout') }}" class="user-action">
						@csrf
						<button type="submit" class="btn btn-ghost btn-icon" title="{{ __('admin.sign_out') }}" aria-label="{{ __('admin.sign_out') }}">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>
							</svg>
						</button>
					</form>
				</div>
			</div>
		</aside>

		<div class="main">
			<header class="topbar">
				<button type="button" class="btn btn-icon mobile-menu-btn" id="nav-toggle" aria-label="{{ __('admin.nav_open') }}" aria-expanded="false" aria-controls="sidebar">
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/>
					</svg>
				</button>

				<nav class="crumbs" aria-label="{{ __('admin.breadcrumb') }}">
					<span class="crumb-dot" aria-hidden="true"></span>
					<a class="crumb-link" href="{{ route('admin.dashboard') }}">{{ __('admin.brand') }}</a>
					<span class="crumb-sep" aria-hidden="true">/</span>
					<span class="crumb-current">@yield('title', __('admin.sections.dashboard'))</span>
				</nav>

				<div class="topbar-actions">
					<span class="chip"><span class="dot dot-success" aria-hidden="true"></span> {{ __('admin.sections.content') }}</span>
					<a class="btn btn-secondary btn-sm" href="{{ config('frontend.url') }}" target="_blank" rel="noopener">
						{{ __('admin.view_site') }}
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>
						</svg>
					</a>
					<button type="button" class="btn btn-icon theme-toggle" id="theme-toggle" aria-label="{{ __('admin.theme_toggle') }}">
						<svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>
						</svg>
						<svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>
						</svg>
					</button>
				</div>
			</header>

			<main class="content">
				<div class="page-head">
					<div>
						<h1 class="page-title">@yield('heading', __('admin.sections.dashboard'))</h1>
						@hasSection('subheading')
							<p class="page-desc">@yield('subheading')</p>
						@endif
					</div>
					@hasSection('actions')
						<div class="page-actions">@yield('actions')</div>
					@endif
				</div>

				@if (session('status'))
					<div class="alert alert-success" role="status">{{ session('status') }}</div>
				@endif

				@if (session('error'))
					<div class="alert alert-error" role="alert">{{ session('error') }}</div>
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
			</main>
		</div>
	</div>

	<script>
		(() => {
			const app = document.getElementById('app');
			const toggle = document.getElementById('nav-toggle');
			const overlay = document.getElementById('nav-overlay');

			const syncNavState = () => {
				toggle?.setAttribute('aria-expanded', String(app?.classList.contains('nav-open') ?? false));
			};

			toggle?.addEventListener('click', () => {
				app?.classList.toggle('nav-open');
				syncNavState();
			});

			overlay?.addEventListener('click', () => {
				app?.classList.remove('nav-open');
				syncNavState();
			});

			document.getElementById('theme-toggle')?.addEventListener('click', () => {
				const dark = document.documentElement.classList.toggle('dark');
				localStorage.setItem('kitabok-admin-theme', dark ? 'dark' : 'light');
			});
		})();
	</script>

	@stack('scripts')
</body>
</html>
