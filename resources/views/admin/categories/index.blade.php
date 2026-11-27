@extends('admin.layouts.app')

@section('title', __('admin.categories.title'))
@section('heading', __('admin.categories.title'))
@section('subheading', __('admin.categories.subheading'))

@section('actions')
	<a class="btn btn-primary btn-sm" href="{{ route('admin.categories.create') }}">+ {{ __('admin.categories.create_action') }}</a>
@endsection

@section('content')
	<section class="panel">
		<div class="panel-head has-border">
			<div>
				<h2 class="panel-title">{{ __('admin.categories.title') }}</h2>
				<p class="panel-desc">{{ __('admin.categories.subheading') }}</p>
			</div>
		</div>
		<div class="panel-body flush">
			<div class="table-wrap">
				<table class="data-table">
					<thead>
						<tr>
							<th>{{ __('admin.categories.name') }}</th>
							<th>{{ __('admin.categories.slug') }}</th>
							<th>{{ __('admin.categories.books') }}</th>
							<th>{{ __('admin.categories.position') }}</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						@forelse ($categories as $category)
							<tr>
								<td>
									<div class="cell-main" dir="auto">{{ $category->name }}</div>
									@if (filled($category->description))
										<div class="cell-sub" dir="auto">{{ \Illuminate\Support\Str::limit($category->description, 80) }}</div>
									@endif
								</td>
								<td><span class="cell-mono">/{{ $category->slug }}</span></td>
								<td>
									<span class="cell-main">{{ $category->books_count }}</span>
									<span class="cell-sub">· {{ $category->additional_books_count }}</span>
								</td>
								<td class="cell-sub">{{ $category->position }}</td>
								<td>
									<div class="row-actions">
										<a class="btn btn-secondary btn-sm" href="{{ route('admin.categories.edit', $category) }}">{{ __('admin.common.edit') }}</a>
										<form method="POST" action="{{ route('admin.categories.destroy', $category) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('admin.categories.delete_confirm', ['name' => $category->name])) }})">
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
									<div class="cell-main">{{ __('admin.categories.empty_title') }}</div>
									<div class="cell-sub">{{ __('admin.categories.empty_help') }}</div>
								</td>
							</tr>
						@endforelse
					</tbody>
				</table>
			</div>
		</div>
		<div class="panel-foot">
			<span>{{ trans_choice('admin.common.books_count', $categories->sum('books_count'), ['count' => $categories->sum('books_count')]) }}</span>
			<span>{{ __('admin.categories.subheading') }}</span>
		</div>
	</section>
@endsection
