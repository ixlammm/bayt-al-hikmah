@extends('admin.layouts.app')

@section('title', __('admin.hero.title'))
@section('heading', __('admin.hero.title'))
@section('subheading', __('admin.hero.subheading'))

@section('actions')
	<a class="btn btn-primary btn-sm" href="{{ route('admin.hero-slides.create') }}">+ {{ __('admin.hero.create_action') }}</a>
@endsection

@section('content')
	<section class="panel">
		<div class="panel-head has-border">
			<div>
				<h2 class="panel-title">{{ __('admin.hero.title') }}</h2>
				<p class="panel-desc">{{ __('admin.hero.subheading') }}</p>
			</div>
		</div>
		<div class="panel-body flush">
			<div class="table-wrap">
				<table class="data-table">
					<thead>
						<tr>
							<th>{{ __('admin.hero.card') }}</th>
							<th>{{ __('admin.hero.theme') }}</th>
							<th>{{ __('admin.hero.shelf_books') }}</th>
							<th>{{ __('admin.hero.position') }}</th>
							<th>{{ __('admin.common.visible') }}</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						@forelse ($slides as $slide)
							<tr>
								<td>
									<div class="library-meta">
										@if ($cover = $slide->books->first()?->image)
											<img class="thumb" src="{{ \App\Support\Media::url($cover) }}" alt="">
										@endif
										<div>
											<div class="cell-main" dir="auto">{{ $slide->title }}</div>
											@if (filled($slide->eyebrow))
												<div class="cell-sub" dir="auto">{{ $slide->eyebrow }}</div>
											@endif
										</div>
									</div>
								</td>
								<td><span class="badge badge-muted">{{ __('admin.hero.themes.'.$slide->theme) }}</span></td>
								<td class="cell-main">{{ $slide->books_count }}</td>
								<td class="cell-sub">{{ $slide->position }}</td>
								<td>
									<span class="badge {{ $slide->is_visible ? 'badge-success' : 'badge-muted' }}">
										{{ $slide->is_visible ? __('admin.common.visible') : __('admin.common.hidden') }}
									</span>
								</td>
								<td>
									<div class="row-actions">
										<a class="btn btn-secondary btn-sm" href="{{ route('admin.hero-slides.edit', $slide) }}">{{ __('admin.common.edit') }}</a>
										<form method="POST" action="{{ route('admin.hero-slides.destroy', $slide) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('admin.hero.delete_confirm', ['title' => $slide->title])) }})">
											@csrf
											@method('DELETE')
											<button type="submit" class="btn btn-danger btn-sm">{{ __('admin.common.delete') }}</button>
										</form>
									</div>
								</td>
							</tr>
						@empty
							<tr class="is-empty">
								<td colspan="6">
									<div class="cell-main">{{ __('admin.hero.empty_title') }}</div>
									<div class="cell-sub">{{ __('admin.hero.empty_help') }}</div>
								</td>
							</tr>
						@endforelse
					</tbody>
				</table>
			</div>
		</div>
		<div class="panel-foot">
			<span>{{ trans_choice('admin.hero.count', $slides->count(), ['count' => $slides->count()]) }}</span>
			<span>{{ __('admin.hero.subheading') }}</span>
		</div>
	</section>
@endsection
