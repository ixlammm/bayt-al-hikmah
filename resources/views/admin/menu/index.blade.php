@extends('admin.layouts.app')

@section('title', __('admin.menu.title'))
@section('eyebrow', __('admin.menu.eyebrow'))
@section('heading', __('admin.menu.title'))

@section('content')
	<section class="card">
		<div class="card-head">
			<div>
				<h2>{{ __('admin.menu.preview_title') }}</h2>
				<p class="muted">{{ __('admin.menu.preview_help') }}</p>
			</div>
		</div>
		<div class="card-body" style="padding: 0">
			<div class="site-preview" style="border: 0; border-radius: 0">
				<div class="site-preview-nav" dir="rtl">
					@forelse ($items->where('is_visible', true) as $item)
						<span>{{ $item->label }} @if ($item->groups_count)<em>⌄</em>@endif</span>
					@empty
						<span class="muted">{{ __('admin.menu.preview_empty') }}</span>
					@endforelse
				</div>
				<div class="site-preview-foot">{{ __('admin.menu.preview_foot') }}</div>
			</div>
		</div>
	</section>

	<section class="card">
		<div class="card-head">
			<div>
				<h2>{{ __('admin.menu.items_title', ['count' => $totalItems]) }}</h2>
				<p class="muted">{{ __('admin.menu.items_help') }}</p>
			</div>
			<a class="btn btn-primary" href="{{ route('admin.menu.create') }}">+ {{ __('admin.menu.add_item') }}</a>
		</div>

		<ul class="row-list">
			@forelse ($items as $item)
				<li class="row">
					<div class="row-main">
						<span class="index">{{ $loop->iteration }}</span>
						<div>
							<div class="row-title">
								<strong dir="auto">{{ $item->label }}</strong>
								@if ($item->is_visible)
									<span class="badge">{{ __('admin.common.visible') }}</span>
								@else
									<span class="badge badge-muted">{{ __('admin.common.hidden') }}</span>
								@endif
								@if ($item->hasPromo())
									<span class="badge badge-promo">{{ __('admin.common.promo_badge') }}</span>
								@endif
								@if ($item->href && $item->href !== '#')
									<span class="badge badge-muted" dir="ltr">{{ $item->href }}</span>
								@endif
							</div>
							<p class="row-meta">
								@if ($item->groups_count)
									{{ trans_choice('admin.menu.groups_count', $item->groups_count) }} {{ __('admin.menu.in_dropdown') }}
								@else
									{{ __('admin.menu.direct_link') }}
								@endif
							</p>
						</div>
					</div>

					<div class="row-actions">
						<div class="arrow-group">
							<form method="POST" action="{{ route('admin.menu.move', [$item, 'up']) }}">
								@csrf
								<button type="submit" class="btn btn-icon" aria-label="{{ __('admin.common.move_up') }}" @disabled($loop->first)>
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 7-7 7 7"/><path d="M12 19V5"/></svg>
								</button>
							</form>
							<form method="POST" action="{{ route('admin.menu.move', [$item, 'down']) }}">
								@csrf
								<button type="submit" class="btn btn-icon" aria-label="{{ __('admin.common.move_down') }}" @disabled($loop->last)>
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m19 12-7 7-7-7"/><path d="M12 5v14"/></svg>
								</button>
							</form>
						</div>

						<a class="btn btn-secondary btn-sm" href="{{ route('admin.menu.edit', $item) }}">{{ __('admin.common.edit') }}</a>

						<form method="POST" action="{{ route('admin.menu.destroy', $item) }}" data-confirm="{{ __('admin.menu.delete_confirm', ['label' => $item->label]) }}">
							@csrf
							@method('DELETE')
							<button type="submit" class="btn btn-danger btn-sm">{{ __('admin.common.delete') }}</button>
						</form>
					</div>
				</li>
			@empty
				<li class="empty">
					<strong>{{ __('admin.menu.empty_title') }}</strong>
					{{ __('admin.menu.empty_help') }}
				</li>
			@endforelse
		</ul>
	</section>
@endsection
