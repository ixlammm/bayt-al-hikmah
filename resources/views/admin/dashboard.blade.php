@extends('admin.layouts.app')

@section('title', __('admin.dashboard.title'))
@section('eyebrow', __('admin.dashboard.eyebrow'))
@section('heading', __('admin.dashboard.title'))

@section('content')
	<div class="stat-grid">
		<div class="stat">
			<p class="stat-label">{{ __('admin.dashboard.stats.menu_items') }}</p>
			<p class="stat-value">{{ $navItemCount }}</p>
			<p class="stat-hint">{{ __('admin.dashboard.stats.menu_items_hint') }}</p>
		</div>
		<div class="stat">
			<p class="stat-label">{{ __('admin.dashboard.stats.hidden_items') }}</p>
			<p class="stat-value">{{ $hiddenItemCount }}</p>
			<p class="stat-hint">{{ __('admin.dashboard.stats.hidden_items_hint') }}</p>
		</div>
		<div class="stat">
			<p class="stat-label">{{ __('admin.dashboard.stats.topbar_messages') }}</p>
			<p class="stat-value">{{ $topBarMessageCount }}</p>
			<p class="stat-hint">{{ __('admin.dashboard.stats.topbar_messages_hint') }}</p>
		</div>
		<div class="stat">
			<p class="stat-label">{{ __('admin.dashboard.stats.active_messages') }}</p>
			<p class="stat-value">{{ $activeMessageCount }}</p>
			<p class="stat-hint">{{ __('admin.dashboard.stats.active_messages_hint') }}</p>
		</div>
	</div>

	<div class="panel-grid">
		<section class="card">
			<div class="card-head">
				<div>
					<h2>{{ __('admin.dashboard.top_bar') }}</h2>
					<p class="muted">{{ __('admin.dashboard.top_bar_help') }}</p>
				</div>
				<a class="btn btn-secondary btn-sm" href="{{ route('admin.topbar.index') }}">{{ __('admin.common.manage') }}</a>
			</div>
			<div class="card-body">
				<div class="site-preview">
					<div class="site-preview-bar" dir="rtl">
						@if ($firstMessage)
							{!! $firstMessage->content !!}
						@else
							<span class="muted">{{ __('admin.dashboard.no_active_message') }}</span>
						@endif
					</div>
				</div>
				<div>
					<a class="btn btn-primary btn-sm" href="{{ route('admin.topbar.create') }}">+ {{ __('admin.dashboard.new_message') }}</a>
				</div>
			</div>
		</section>

		<section class="card">
			<div class="card-head">
				<div>
					<h2>{{ __('admin.dashboard.main_menu') }}</h2>
					<p class="muted">{{ __('admin.dashboard.main_menu_help') }}</p>
				</div>
				<a class="btn btn-secondary btn-sm" href="{{ route('admin.menu.index') }}">{{ __('admin.common.manage') }}</a>
			</div>
			<div class="card-body">
				<div class="site-preview">
					<div class="site-preview-nav" dir="rtl">
						@forelse ($navPreview as $label)
							<span>{{ $label }} <em>⌄</em></span>
						@empty
							<span class="muted">{{ __('admin.dashboard.empty_menu') }}</span>
						@endforelse
					</div>
				</div>
				<div>
					<a class="btn btn-primary btn-sm" href="{{ route('admin.menu.create') }}">+ {{ __('admin.dashboard.new_item') }}</a>
				</div>
			</div>
		</section>
	</div>

	<div class="card">
		<div class="card-body">
			<p class="section-note">
				{!! __('admin.dashboard.api_note', ['endpoint' => '<code>GET /api/site</code>']) !!}
			</p>
		</div>
	</div>
@endsection
