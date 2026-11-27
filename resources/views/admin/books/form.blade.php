@extends('admin.layouts.app')

@php
	$editing = $book->exists;
@endphp

@section('title', $editing ? __('admin.books.edit_title', ['title' => $book->title]) : __('admin.books.create_title'))
@section('heading', $editing ? __('admin.books.edit_title', ['title' => $book->title]) : __('admin.books.create_title'))
@section('subheading', __('admin.books.subheading'))

@section('actions')
	<a class="btn btn-secondary btn-sm" href="{{ route('admin.books.index') }}">{{ __('admin.common.back') }}</a>
@endsection

@section('content')
	@php
		$selectedExtra = collect(old('extra_categories', $editing ? $book->categories->pluck('id')->all() : []))
			->map(fn ($id) => (int) $id);
	@endphp

	<form method="POST" action="{{ $editing ? route('admin.books.update', $book) : route('admin.books.store') }}" enctype="multipart/form-data" class="panel form-panel">
		@csrf
		@if ($editing)
			@method('PUT')
		@endif

		<div class="panel-body form-stack">
			<div class="form-grid">
				<label class="field" style="grid-column: 1 / -1">
					<span class="field-label">{{ __('admin.books.title_field') }}</span>
					<input class="input" type="text" name="title" value="{{ old('title', $book->title) }}" placeholder="{{ __('admin.books.title_placeholder') }}" dir="auto" maxlength="200" required autofocus>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.books.library') }}</span>
					<select class="input" name="library_id" required>
						<option value="">—</option>
						@foreach ($libraries as $library)
							<option value="{{ $library->id }}" @selected((int) old('library_id', $book->library_id) === $library->id)>{{ $library->name }}</option>
						@endforeach
					</select>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.books.category') }}</span>
					<select class="input" name="category_id" required>
						<option value="">—</option>
						@foreach ($categories as $category)
							<option value="{{ $category->id }}" @selected((int) old('category_id', $book->category_id) === $category->id)>{{ $category->name }}</option>
						@endforeach
					</select>
					<span class="field-hint">{{ __('admin.books.category_help') }}</span>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.books.volumes') }}</span>
					<input class="input" type="number" name="volumes_count" value="{{ old('volumes_count', $book->volumes_count) }}" min="1" max="100" required>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.books.paper_quality') }}</span>
					<input class="input" type="text" name="paper_quality" value="{{ old('paper_quality', $book->paper_quality) }}" placeholder="{{ __('admin.books.paper_quality_placeholder') }}" dir="auto" maxlength="100">
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.books.verifier') }}</span>
					<input class="input" type="text" name="verifier" value="{{ old('verifier', $book->verifier) }}" placeholder="{{ __('admin.books.verifier_placeholder') }}" dir="auto" maxlength="150">
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.books.authors') }}</span>
					<input class="input" type="text" name="authors" value="{{ old('authors', $authorsText) }}" dir="auto" maxlength="1000">
					<span class="field-hint">{{ __('admin.books.authors_help') }}</span>
				</label>
			</div>

			<div class="field">
				<span class="field-label">{{ __('admin.books.extra_categories') }}</span>
				<div class="checkbox-grid">
					@foreach ($categories as $category)
						<label class="checkbox">
							<input type="checkbox" name="extra_categories[]" value="{{ $category->id }}" @checked($selectedExtra->contains($category->id))>
							<span dir="auto">{{ $category->name }}</span>
						</label>
					@endforeach
				</div>
				<span class="field-hint">{{ __('admin.books.extra_categories_help') }}</span>
			</div>

			<label class="field">
				<span class="field-label">{{ __('admin.books.details') }}</span>
				<textarea class="input textarea" name="details" rows="4" dir="auto" maxlength="5000">{{ old('details', $book->details) }}</textarea>
			</label>

			<label class="field">
				<span class="field-label">{{ __('admin.books.index') }}</span>
				<textarea class="input textarea" name="book_index" rows="4" dir="auto" maxlength="10000">{{ old('book_index', $book->book_index) }}</textarea>
				<span class="field-hint">{{ __('admin.books.index_help') }}</span>
			</label>

			<div class="panel-head has-border" style="padding-left: 0; padding-right: 0">
				<div>
					<h2 class="panel-title">{{ __('admin.books.images') }}</h2>
					<p class="panel-desc">{{ __('admin.books.images_help') }}</p>
				</div>
			</div>

			@if ($editing && $book->images->isNotEmpty())
				<div>
					<span class="field-label">{{ __('admin.books.current_images') }}</span>
					<div class="image-list" style="margin-top: 8px">
						@foreach ($book->images as $image)
							<div class="image-item">
								<img src="{{ \App\Support\Media::url($image->path) }}" alt="">
								<label class="checkbox">
									<input type="checkbox" name="remove_images[]" value="{{ $image->id }}">
									{{ __('admin.books.remove_image') }}
								</label>
							</div>
						@endforeach
					</div>
				</div>
			@endif

			<label class="field">
				<span class="field-label">{{ __('admin.books.images') }}</span>
				<input class="input" type="file" name="images[]" accept="image/*" multiple>
			</label>
		</div>

		<div class="panel-foot">
			<a class="btn btn-ghost btn-sm" href="{{ route('admin.books.index') }}">{{ __('admin.common.cancel') }}</a>
			<button type="submit" class="btn btn-primary btn-sm">{{ __('admin.common.save') }}</button>
		</div>
	</form>
@endsection
