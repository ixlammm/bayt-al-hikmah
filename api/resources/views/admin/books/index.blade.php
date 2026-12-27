@extends('admin.layouts.app')

@section('title', __('admin.books.title'))
@section('heading', __('admin.books.title'))
@section('subheading', __('admin.books.subheading'))

@section('actions')
	<a class="btn btn-primary btn-sm" href="{{ route('admin.books.create') }}">+ {{ __('admin.books.create_action') }}</a>
@endsection

@section('content')
	<section class="panel">
		<div class="panel-head has-border">
			<div>
				<h2 class="panel-title">{{ __('admin.books.title') }}</h2>
				<p class="panel-desc">{{ __('admin.books.subheading') }}</p>
			</div>
		</div>
		<div class="panel-body flush">
			<div class="table-wrap">
				<table class="data-table">
					<thead>
						<tr>
							<th>{{ __('admin.books.title_field') }}</th>
							<th>{{ __('admin.books.category') }}</th>
							<th>{{ __('admin.books.library') }}</th>
							<th>{{ __('admin.books.status') }}</th>
							<th>{{ __('admin.books.price') }}</th>
							<th>{{ __('admin.books.volumes') }}</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						@forelse ($books as $book)
							<tr>
								<td>
									<div class="cell-main" dir="auto">{{ $book->title }}</div>
									@if ($book->authors->isNotEmpty())
										<div class="cell-sub" dir="auto">{{ $book->authors->pluck('name')->implode('، ') }}</div>
									@endif
								</td>
								<td>
									<span class="cell-main" dir="auto">{{ $book->category?->name }}</span>
									<div class="cell-mono">/{{ $book->category?->slug }}</div>
								</td>
								<td class="cell-main" dir="auto">{{ $book->library?->name }}</td>
								<td>
									<span class="badge {{ $book->status === \App\Models\Book::STATUS_PUBLISHED ? 'badge-success' : ($book->status === \App\Models\Book::STATUS_UNDER_REVIEW ? 'badge-warning' : 'badge-muted') }}">
										{{ __('admin.books.status_'.$book->status) }}
									</span>
								</td>
								<td class="cell-main">{{ $book->price !== null ? number_format($book->price) : '—' }}</td>
								<td class="cell-main">{{ $book->volumes_count }}</td>
								<td>
									<div class="row-actions">
										<a class="btn btn-secondary btn-sm" href="{{ route('admin.books.edit', $book) }}">{{ __('admin.common.edit') }}</a>
										<form method="POST" action="{{ route('admin.books.destroy', $book) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('admin.books.delete_confirm', ['title' => $book->title])) }})">
											@csrf
											@method('DELETE')
											<button type="submit" class="btn btn-danger btn-sm">{{ __('admin.common.delete') }}</button>
										</form>
									</div>
								</td>
							</tr>
						@empty
							<tr class="is-empty">
								<td colspan="7">
									<div class="cell-main">{{ __('admin.books.empty_title') }}</div>
									<div class="cell-sub">{{ __('admin.books.empty_help') }}</div>
								</td>
							</tr>
						@endforelse
					</tbody>
				</table>
			</div>
		</div>
		<div class="panel-foot">
			<span>{{ trans_choice('admin.common.books_count', $books->total(), ['count' => $books->total()]) }}</span>
			@if ($books->hasPages())
				<span>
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
