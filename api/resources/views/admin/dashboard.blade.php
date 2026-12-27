@extends('admin.layouts.app')

@section('title', __('admin.dashboard.title'))
@section('heading', __('admin.dashboard.title'))
@section('subheading', __('admin.dashboard.subheading'))

@section('actions')
	@if (auth()->user()?->hasPermission('users') || auth()->user()?->hasPermission('ipguard') || auth()->user()?->hasPermission('crowdsec'))
		<a class="btn btn-primary btn-sm" href="{{ route('admin.advanced.index') }}">
			<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>
			</svg>
			{{ __('admin.advanced.open_dashboard') }}
		</a>
	@endif
@endsection



@section('content')
	@php
		$visibleItemCount = $navItemCount - $hiddenItemCount;
		$hiddenPercent = $navItemCount > 0 ? ($hiddenItemCount / $navItemCount) * 100 : 0;
		$activePercent = $topBarMessageCount > 0 ? ($activeMessageCount / $topBarMessageCount) * 100 : 0;
		$maxGroupSize = max(1, ...($groupSizes === [] ? [1] : $groupSizes));
	@endphp

	<div class="stat-grid">
		<article class="kpi">
			<div class="kpi-head">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="18" y2="18"/>
				</svg>
				<span class="kpi-label">{{ __('admin.dashboard.stats.menu_items') }}</span>
				<span class="kpi-scope">{{ __('admin.dashboard.live') }}</span>
			</div>
			<div class="kpi-body">
				<div class="kpi-value">{{ $navItemCount }}</div>
				<p class="kpi-note">{{ __('admin.dashboard.stats.visible_note', ['visible' => $visibleItemCount]) }}</p>
			</div>
			<div class="kpi-visual">
				<div class="meter" role="progressbar" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('admin.dashboard.stats.menu_items') }}">
					<span class="meter-fill is-success" style="width: 100%"></span>
				</div>
			</div>
			<div class="kpi-foot">
				<a href="{{ route('admin.menu.index') }}">
					{{ __('admin.dashboard.open_menu') }}
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
				</a>
			</div>
		</article>

		<article class="kpi">
			<div class="kpi-head">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.723-5.483"/><path d="m2 2 20 20"/>
				</svg>
				<span class="kpi-label">{{ __('admin.dashboard.stats.hidden_items') }}</span>
				<span class="kpi-scope">{{ __('admin.dashboard.stats.hidden_note', ['total' => $navItemCount]) }}</span>
			</div>
			<div class="kpi-body">
				<div class="kpi-value">{{ $hiddenItemCount }}</div>
				<p class="kpi-note">{{ $hiddenItemCount === 0 ? __('admin.dashboard.hidden_none') : __('admin.dashboard.hidden_some') }}</p>
			</div>
			<div class="kpi-visual">
				<div class="meter" role="progressbar" aria-valuenow="{{ round($hiddenPercent) }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('admin.dashboard.stats.hidden_items') }}">
					<span class="meter-fill {{ $hiddenItemCount > 0 ? 'is-danger' : '' }}" style="width: {{ $hiddenPercent }}%"></span>
				</div>
			</div>
			<div class="kpi-foot">
				<a href="{{ route('admin.menu.index') }}">
					{{ __('admin.dashboard.review_visibility') }}
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
				</a>
			</div>
		</article>

		<article class="kpi">
			<div class="kpi-head">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>
				</svg>
				<span class="kpi-label">{{ __('admin.dashboard.stats.topbar_messages') }}</span>
				<span class="kpi-scope">{{ __('admin.dashboard.stats.active_note', ['active' => $activeMessageCount]) }}</span>
			</div>
			<div class="kpi-body">
				<div class="kpi-value">{{ $topBarMessageCount }}</div>
				<p class="kpi-note">{{ __('admin.dashboard.stats.topbar_messages_hint') }}</p>
			</div>
			<div class="kpi-visual">
				<div class="meter" role="progressbar" aria-valuenow="{{ round($activePercent) }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('admin.dashboard.stats.topbar_messages') }}">
					<span class="meter-fill is-success" style="width: {{ $activePercent }}%"></span>
				</div>
			</div>
			<div class="kpi-foot">
				<a href="{{ route('admin.topbar.index') }}">
					{{ __('admin.dashboard.open_topbar') }}
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
				</a>
			</div>
		</article>

		<article class="kpi">
			<div class="kpi-head">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>
				</svg>
				<span class="kpi-label">{{ __('admin.dashboard.stats.dropdown_links') }}</span>
				<span class="kpi-scope">{{ __('admin.dashboard.stats.dropdown_links_hint', ['count' => $groupCount]) }}</span>
			</div>
			<div class="kpi-body">
				<div class="kpi-value">{{ $linkCount }}</div>
				<p class="kpi-note">{{ __('admin.dashboard.dropdown_links_note') }}</p>
			</div>
			<div class="kpi-visual">
				<div class="mini-bars" aria-hidden="true">
					@forelse ($groupSizes as $size)
						<span class="{{ $size > 0 ? 'is-accent' : '' }}" style="height: {{ max(8, (int) round(($size / $maxGroupSize) * 100)) }}%"></span>
					@empty
						<span style="height: 8%"></span>
					@endforelse
				</div>
			</div>
			<div class="kpi-foot">
				<a href="{{ route('admin.menu.index') }}">
					{{ __('admin.dashboard.edit_structure') }}
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
				</a>
			</div>
		</article>
	</div>

	<div class="dash-grid">
		<section class="panel">
			<div class="panel-head has-border">
				<div>
					<h2 class="panel-title">{{ __('admin.dashboard.top_bar') }}</h2>
					<p class="panel-desc">{{ __('admin.dashboard.top_bar_help') }}</p>
				</div>
				<div class="panel-actions">
					<a class="btn btn-secondary btn-sm" href="{{ route('admin.topbar.index') }}">{{ __('admin.common.manage') }}</a>
				</div>
			</div>
			<div class="panel-body flush">
				<div class="site-preview" style="border: 0">
					<div class="site-preview-bar" dir="rtl">
						@if ($firstMessage)
							{!! $firstMessage->content !!}
						@else
							<span class="muted">{{ __('admin.dashboard.no_active_message') }}</span>
						@endif
					</div>
				</div>
			</div>
			<div class="panel-foot">
				<span>{{ __('admin.dashboard.stats.messages_meta', ['active' => $activeMessageCount, 'total' => $topBarMessageCount]) }}</span>
				<a href="{{ route('admin.topbar.index') }}">
					{{ __('admin.dashboard.open_short') }}
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
				</a>
			</div>
		</section>

		<section class="panel">
			<div class="panel-head has-border">
				<div>
					<h2 class="panel-title">{{ __('admin.dashboard.main_menu') }}</h2>
					<p class="panel-desc">{{ __('admin.dashboard.main_menu_help') }}</p>
				</div>
				<div class="panel-actions">
					<a class="btn btn-secondary btn-sm" href="{{ route('admin.menu.index') }}">{{ __('admin.common.manage') }}</a>
				</div>
			</div>
			<div class="panel-body flush">
				<div class="site-preview" style="border: 0">
					<div class="site-preview-nav" dir="rtl">
						@forelse ($navPreview as $label)
							<span>{{ $label }} <em>⌄</em></span>
						@empty
							<span class="muted">{{ __('admin.dashboard.empty_menu') }}</span>
						@endforelse
					</div>
				</div>
			</div>
			<div class="panel-foot">
				<span>{{ __('admin.dashboard.stats.items_meta', ['count' => $visibleItemCount]) }}</span>
				<a href="{{ route('admin.menu.index') }}">
					{{ __('admin.dashboard.open_short') }}
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
				</a>
			</div>
		</section>
	</div>

	@if (auth()->user()?->hasPermission('hero'))
		<section class="panel">
			<div class="panel-head has-border">
				<div>
					<h2 class="panel-title">{{ __('admin.hero.title') }}</h2>
					<p class="panel-desc">{{ __('admin.hero.subheading') }}</p>
				</div>
				<div class="panel-actions">
					<a class="btn btn-secondary btn-sm" href="{{ route('admin.hero-slides.index') }}">{{ __('admin.common.manage') }}</a>
				</div>
			</div>
			<div class="panel-body flush">
				<div class="site-preview" style="border: 0">
					<div class="site-preview-bar" dir="rtl">
						@if ($firstHero)
							@if (filled($firstHero->eyebrow))
								<strong>{{ $firstHero->eyebrow }}</strong> —
							@endif
							{{ $firstHero->title }}
						@else
							<span class="muted">{{ __('admin.hero.empty_title') }}</span>
						@endif
					</div>
				</div>
			</div>
			<div class="panel-foot">
				<span>{{ trans_choice('admin.hero.count', $heroSlideCount, ['count' => $heroSlideCount]) }} · {{ __('admin.dashboard.stats.visible_note', ['visible' => $heroVisibleCount]) }}</span>
				<a href="{{ route('admin.hero-slides.index') }}">
					{{ __('admin.dashboard.open_short') }}
					<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
				</a>
			</div>
		</section>
	@endif

	<p class="dash-note">{!! __('admin.dashboard.api_note', ['endpoint' => '<code>GET /api/site</code>']) !!}</p>
@endsection
