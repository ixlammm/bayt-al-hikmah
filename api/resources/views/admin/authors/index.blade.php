@extends('admin.layouts.app')

@section('title', __('admin.authors.title'))
@section('heading', __('admin.authors.title'))
@section('subheading', __('admin.authors.subheading'))

@section('actions')
	<a class="btn btn-primary btn-sm" href="{{ route('admin.authors.create') }}">+ {{ __('admin.authors.create_action') }}</a>
@endsection

@section('content')
	<section class="panel">
		<div class="panel-head has-border">
			<div>
				<h2 class="panel-title">{{ __('admin.authors.title') }}</h2>
				<p class="panel-desc">{{ __('admin.authors.subheading') }}</p>
			</div>
			<form method="GET" action="{{ route('admin.authors.index') }}" class="panel-actions">
				<input class="input" type="search" name="q" value="{{ $search }}" placeholder="{{ __('admin.authors.search_placeholder') }}" dir="auto" style="width: 220px">
				<button type="submit" class="btn btn-secondary btn-sm">{{ __('admin.authors.search') }}</button>
				@if ($search !== '')
					<a class="btn btn-ghost btn-sm" href="{{ route('admin.authors.index') }}">{{ __('admin.authors.clear_search') }}</a>
				@endif
			</form>
		</div>
		<div class="panel-body flush">
			<div class="table-wrap">
				<table class="data-table">
					<thead>
						<tr>
							<th>{{ __('admin.authors.display_name') }}</th>
							<th>{{ __('admin.authors.source') }}</th>
							<th>{{ __('admin.authors.source_id') }}</th>
							<th>{{ __('admin.authors.books') }}</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						@forelse ($authors as $author)
							<tr>
								<td class="cell-main" dir="auto">{{ $author->display_name }}</td>
								<td>
									@if (filled($author->source))
										<span class="cell-mono">{{ $author->source }}</span>
									@else
										<span class="cell-sub">{{ __('admin.authors.manual') }}</span>
									@endif
								</td>
								<td class="cell-mono">{{ $author->source_id ?: '—' }}</td>
								<td class="cell-main">{{ $author->books_count }}</td>
								<td>
									<div class="row-actions">
										@if (blank($author->source))
											<a class="btn btn-secondary btn-sm" href="{{ route('admin.authors.edit', $author) }}">{{ __('admin.common.edit') }}</a>
										@else
											<span class="cell-sub">{{ __('admin.authors.locked') }}</span>
										@endif
										<form method="POST" action="{{ route('admin.authors.destroy', $author) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('admin.authors.delete_confirm', ['name' => $author->display_name])) }})">
											@csrf
											@method('DELETE')
											<button type="submit" class="btn btn-danger btn-sm">{{ __('admin.common.delete') }}</button>
										</form>
									</div>
								</td>
							</tr>
						@empty
							<tr class="is-empty">
								<td colspan="5">
									<div class="cell-main">{{ $search !== '' ? __('admin.authors.no_results') : __('admin.authors.empty_title') }}</div>
									<div class="cell-sub">{{ __('admin.authors.empty_help') }}</div>
								</td>
							</tr>
						@endforelse
					</tbody>
				</table>
			</div>
		</div>
		<div class="panel-foot">
			<span>{{ trans_choice('admin.authors.count', $authors->total(), ['count' => $authors->total()]) }}</span>
			@if ($authors->hasPages())
				<span>
					@if ($authors->onFirstPage())
						<span class="btn btn-ghost btn-sm" aria-disabled="true">{{ __('admin.list_previous') }}</span>
					@else
						<a class="btn btn-ghost btn-sm" href="{{ $authors->previousPageUrl() }}">{{ __('admin.list_previous') }}</a>
					@endif
					<span class="cell-sub">{{ $authors->currentPage() }} / {{ $authors->lastPage() }}</span>
					@if ($authors->hasMorePages())
						<a class="btn btn-ghost btn-sm" href="{{ $authors->nextPageUrl() }}">{{ __('admin.list_next') }}</a>
					@else
						<span class="btn btn-ghost btn-sm" aria-disabled="true">{{ __('admin.list_next') }}</span>
					@endif
				</span>
			@endif
		</div>
	</section>
@endsection
