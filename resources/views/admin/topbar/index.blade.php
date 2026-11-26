@extends('admin.layouts.app')

@section('title', __('admin.topbar.title'))
@section('eyebrow', __('admin.topbar.eyebrow'))
@section('heading', __('admin.topbar.title'))

@section('content')
	@php $activeMessages = $messages->where('is_active', true); @endphp

	<section class="card">
		<div class="card-head">
			<div>
				<h2>{{ __('admin.topbar.preview_title') }}</h2>
				<p class="muted">{{ __('admin.topbar.preview_help') }}</p>
			</div>
			<a class="btn btn-primary" href="{{ route('admin.topbar.create') }}">+ {{ __('admin.topbar.new_message') }}</a>
		</div>
		<div class="card-body" style="padding: 0">
			<div class="site-preview" style="border: 0; border-radius: 0">
				<div class="site-preview-bar" dir="rtl">
					@if ($activeMessages->isNotEmpty())
						{!! $activeMessages->first()->content !!}
					@else
						<span class="muted">{{ __('admin.topbar.preview_empty') }}</span>
					@endif
				</div>
				<div class="site-preview-foot">
					{{ __('admin.topbar.active_count', ['active' => $activeMessages->count(), 'total' => $totalMessages]) }}
				</div>
			</div>
		</div>
	</section>

	<section class="card">
		<div class="card-head">
			<div>
				<h2>{{ __('admin.topbar.list_title', ['count' => $totalMessages]) }}</h2>
				<p class="muted">{{ __('admin.topbar.list_help') }}</p>
			</div>
		</div>

		<ul class="row-list">
			@forelse ($messages as $message)
				<li class="row">
					<div class="row-main">
						<span class="index">{{ $loop->iteration }}</span>
						<div>
							<p class="preview-text" dir="rtl">{!! $message->content !!}</p>
							<p class="row-meta">
								@if ($message->is_active)
									<span class="badge">{{ __('admin.common.active') }}</span>
								@else
									<span class="badge badge-muted">{{ __('admin.common.paused') }}</span>
								@endif
								<span>{{ __('admin.common.last_updated', ['time' => $message->updated_at->diffForHumans()]) }}</span>
							</p>
						</div>
					</div>

					<div class="row-actions">
						<div class="arrow-group">
							<form method="POST" action="{{ route('admin.topbar.move', [$message, 'up']) }}">
								@csrf
								<button type="submit" class="btn btn-icon" aria-label="{{ __('admin.common.move_up') }}" @disabled($loop->first)>
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 7-7 7 7"/><path d="M12 19V5"/></svg>
								</button>
							</form>
							<form method="POST" action="{{ route('admin.topbar.move', [$message, 'down']) }}">
								@csrf
								<button type="submit" class="btn btn-icon" aria-label="{{ __('admin.common.move_down') }}" @disabled($loop->last)>
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m19 12-7 7-7-7"/><path d="M12 5v14"/></svg>
								</button>
							</form>
						</div>

						<a class="btn btn-secondary btn-sm" href="{{ route('admin.topbar.edit', $message) }}">{{ __('admin.common.edit') }}</a>

						<form method="POST" action="{{ route('admin.topbar.destroy', $message) }}" data-confirm="{{ __('admin.topbar.delete_confirm') }}">
							@csrf
							@method('DELETE')
							<button type="submit" class="btn btn-danger btn-sm">{{ __('admin.common.delete') }}</button>
						</form>
					</div>
				</li>
			@empty
				<li class="empty">
					<strong>{{ __('admin.topbar.empty_title') }}</strong>
					{{ __('admin.topbar.empty_help') }}
				</li>
			@endforelse
		</ul>
	</section>
@endsection
