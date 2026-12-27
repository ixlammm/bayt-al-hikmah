@extends('admin.layouts.app')

@section('title', __('admin.reviews.title'))
@section('heading', __('admin.reviews.title'))
@section('subheading', __('admin.reviews.subheading'))

@section('content')
	<section class="panel">
		<div class="panel-head has-border">
			<div>
				<h2 class="panel-title">{{ __('admin.reviews.queue') }}</h2>
				<p class="panel-desc">{{ __('admin.reviews.subheading') }}</p>
			</div>
			<div style="display: flex; align-items: center; gap: 10px">
				<span class="badge badge-warning">
					{{ trans_choice('admin.reviews.count', $books->total(), ['count' => $books->total()]) }}
				</span>
				@if ($books->isNotEmpty())
					<a class="btn btn-secondary btn-sm" href="{{ route('admin.reviews.show', ['book' => $books->first()->id] + array_filter($filters, fn ($value) => $value !== '')) }}">
						{{ __('admin.reviews.focus') }}
					</a>
				@endif
			</div>
		</div>

		<form method="GET" action="{{ route('admin.reviews.index') }}" class="panel-body">
			<div class="form-grid">
				<label class="field">
					<span class="field-label">{{ __('admin.reviews.search') }}</span>
					<input class="input" type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('admin.reviews.search_placeholder') }}" dir="auto">
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.reviews.library') }}</span>
					<select class="input" name="library">
						<option value="">{{ __('admin.reviews.all') }}</option>
						@foreach ($libraries as $library)
							<option value="{{ $library->id }}" @selected((string) $filters['library'] === (string) $library->id)>{{ $library->name }}</option>
						@endforeach
					</select>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.reviews.category') }}</span>
					<select class="input" name="category">
						<option value="">{{ __('admin.reviews.all') }}</option>
						@foreach ($categories as $category)
							<option value="{{ $category->id }}" @selected((string) $filters['category'] === (string) $category->id)>{{ $category->name }}</option>
						@endforeach
					</select>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.reviews.sort') }}</span>
					<select class="input" name="sort">
						<option value="oldest" @selected($filters['sort'] === 'oldest')>{{ __('admin.reviews.sort_oldest') }}</option>
						<option value="newest" @selected($filters['sort'] === 'newest')>{{ __('admin.reviews.sort_newest') }}</option>
						<option value="title" @selected($filters['sort'] === 'title')>{{ __('admin.reviews.sort_title') }}</option>
					</select>
				</label>

				<div class="field" style="align-self: end; display: flex; gap: 8px">
					<button type="submit" class="btn btn-primary btn-sm">{{ __('admin.reviews.apply') }}</button>
					<a class="btn btn-ghost btn-sm" href="{{ route('admin.reviews.index') }}">{{ __('admin.reviews.clear') }}</a>
				</div>
			</div>
		</form>

		<div class="panel-body flush">
			<div class="table-wrap">
				<table class="data-table">
					<thead>
						<tr>
							<th>{{ __('admin.reviews.book') }}</th>
							<th>{{ __('admin.reviews.library') }}</th>
							<th>{{ __('admin.reviews.category') }}</th>
							<th>{{ __('admin.reviews.volumes') }}</th>
							<th>{{ __('admin.reviews.submitted') }}</th>
							<th>{{ __('admin.reviews.actions') }}</th>
						</tr>
					</thead>
					<tbody>
						@forelse ($books as $book)
							<tr>
								<td>
									<div style="display: flex; align-items: center; gap: 10px">
										@if ($book->images->first())
											<img class="thumb" src="{{ \App\Support\Media::url($book->images->first()->path) }}" alt="" style="width: 36px; height: 52px; object-fit: cover">
										@endif
										<div>
											<a class="cell-main" dir="auto" href="{{ route('admin.reviews.show', ['book' => $book->id] + array_filter($filters, fn ($value) => $value !== '')) }}">{{ $book->title }}</a>
											@if ($book->authors->isNotEmpty())
												<div class="cell-sub" dir="auto">{{ $book->authors->pluck('name')->implode('، ') }}</div>
											@endif
										</div>
									</div>
								</td>
								<td class="cell-main" dir="auto">{{ $book->library?->name }}</td>
								<td class="cell-main" dir="auto">{{ $book->category?->name }}</td>
								<td class="cell-main">{{ $book->volumes_count }}</td>
								<td class="cell-sub">{{ $book->created_at?->format('Y-m-d H:i') }}</td>
								<td>
									<div class="row-actions" style="align-items: flex-start; flex-wrap: wrap">
										<a class="btn btn-secondary btn-sm" href="{{ route('admin.reviews.show', ['book' => $book->id] + array_filter($filters, fn ($value) => $value !== '')) }}">
											{{ __('admin.reviews.open') }}
										</a>
										<form method="POST" action="{{ route('admin.reviews.accept', $book) }}">
											@csrf
											<button type="submit" class="btn btn-primary btn-sm">{{ __('admin.reviews.accept') }}</button>
										</form>
										<form method="POST" action="{{ route('admin.reviews.reject', $book) }}" style="display: flex; align-items: center; gap: 6px">
											@csrf
											<input class="input" type="text" name="message" placeholder="{{ __('admin.reviews.message_placeholder') }}" maxlength="2000" style="width: 220px" dir="auto">
											<button type="submit" class="btn btn-danger btn-sm">{{ __('admin.reviews.reject') }}</button>
										</form>
									</div>
								</td>
							</tr>
						@empty
							<tr class="is-empty">
								<td colspan="6">
									<div class="cell-main">{{ __('admin.reviews.empty_title') }}</div>
									<div class="cell-sub">{{ __('admin.reviews.empty_help') }}</div>
								</td>
							</tr>
						@endforelse
					</tbody>
				</table>
			</div>
		</div>

		<div class="panel-foot">
			<span>{{ trans_choice('admin.reviews.count', $books->total(), ['count' => $books->total()]) }}</span>
			@if ($books->hasPages())
				<span style="display: flex; align-items: center; gap: 8px">
					@if ($books->onFirstPage())
						<span class="btn btn-ghost btn-sm" aria-disabled="true">{{ __('admin.list_previous') }}</span>
					@else
						<a class="btn btn-ghost btn-sm" href="{{ $books->previousPageUrl() }}">{{ __('admin.list_previous') }}</a>
					@endif
					<span class="cell-sub">{{ $books->currentPage() }} / {{ $books->lastPage() }}</span>
					@if ($books->hasMorePages())
						<a class="btn btn-ghost btn-sm" href="{{ $books->nextPageUrl() }}">{{ __('admin.list_next') }}</a>
					@else
						<span class="btn btn-ghost btn-sm" aria-disabled="true">{{ __('admin.list_next') }}</span>
					@endif
				</span>
			@endif
		</div>
	</section>
@endsection
