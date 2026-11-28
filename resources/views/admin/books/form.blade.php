@extends('admin.layouts.app')

@php
	$editing = $book->exists;
	$assetsReady = file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'));
	$authorRows = old('authors', $editing ? $authorNames : []);
	$authorRows = is_array($authorRows) && $authorRows !== [] ? array_values($authorRows) : [''];
	$detailsValue = old('details', $book->details);
	$indexValue = old('index', $indexJson);
@endphp

@section('title', $editing ? __('admin.books.edit_title', ['title' => $book->title]) : __('admin.books.create_title'))
@section('heading', $editing ? __('admin.books.edit_title', ['title' => $book->title]) : __('admin.books.create_title'))
@section('subheading', __('admin.books.subheading'))

@if ($assetsReady)
	@push('head')
		@vite('resources/js/admin/main.ts')
	@endpush
@endif

@section('actions')
	<a class="btn btn-secondary btn-sm" href="{{ route('admin.books.index') }}">{{ __('admin.common.back') }}</a>
@endsection

@section('content')
	@php
		$selectedExtra = collect(old('extra_categories', $editing ? $book->categories->pluck('id')->all() : []))
			->map(fn ($id) => (int) $id);
	@endphp

	@unless ($assetsReady)
		<div class="alert alert-error">{{ __('admin.books.assets_missing') }}</div>
	@endunless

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
					<select class="input" name="paper_quality">
						<option value="">{{ __('admin.common.not_set') }}</option>
						@foreach ($paperQualities as $quality)
							<option value="{{ $quality }}" @selected(old('paper_quality', $book->paper_quality) === $quality)>{{ $quality }}</option>
						@endforeach
					</select>
					<span class="field-hint">{{ __('admin.books.paper_quality_help') }}</span>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.books.verifier') }}</span>
					<input class="input" type="text" name="verifier" value="{{ old('verifier', $book->verifier) }}" placeholder="{{ __('admin.books.verifier_placeholder') }}" dir="auto" maxlength="150">
				</label>
			</div>

			<div class="field">
				<span class="field-label">{{ __('admin.books.authors') }}</span>
				<div class="author-rows" id="book-author-rows">
					@foreach ($authorRows as $authorName)
						<div class="author-row">
							<input class="input" type="text" name="authors[]" value="{{ $authorName }}" list="book-author-options" placeholder="{{ __('admin.books.author_placeholder') }}" dir="auto" maxlength="255">
							<button type="button" class="btn btn-ghost btn-sm author-remove" aria-label="{{ __('admin.books.remove_author') }}">✕</button>
						</div>
					@endforeach
				</div>
				<datalist id="book-author-options">
					@foreach ($authorOptions as $option)
						<option value="{{ $option }}"></option>
					@endforeach
				</datalist>
				<div>
					<button type="button" class="btn btn-secondary btn-sm" id="book-author-add">+ {{ __('admin.books.add_author') }}</button>
				</div>
				<span class="field-hint">{{ __('admin.books.authors_help') }}</span>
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

			<div class="field">
				<span class="field-label">{{ __('admin.books.details') }}</span>
				@if ($assetsReady)
					<div class="book-details-editor" id="book-details-editor" data-input-id="book-details-input" data-initial="{{ $detailsValue }}" data-placeholder="{{ __('admin.books.details_placeholder') }}"></div>
					<input type="hidden" name="details" id="book-details-input" value="{{ $detailsValue }}">
				@else
					<textarea class="input textarea" name="details" rows="6" dir="auto">{{ $detailsValue }}</textarea>
				@endif
				<span class="field-hint">{{ __('admin.books.details_help') }}</span>
			</div>

			<div class="field">
				<span class="field-label">{{ __('admin.books.index') }}</span>
				@if ($assetsReady)
					<div id="book-index-editor" data-input-id="book-index-input" data-initial="{{ $indexValue }}"></div>
				@endif
				<input type="hidden" name="index" id="book-index-input" value="{{ $indexValue }}">
				<span class="field-hint">{{ __('admin.books.index_help') }}</span>
			</div>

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

	<template id="book-author-template">
		<div class="author-row">
			<input class="input" type="text" name="authors[]" value="" list="book-author-options" placeholder="{{ __('admin.books.author_placeholder') }}" dir="auto" maxlength="255">
			<button type="button" class="btn btn-ghost btn-sm author-remove" aria-label="{{ __('admin.books.remove_author') }}">✕</button>
		</div>
	</template>
@endsection

@push('scripts')
	<script>
		(() => {
			const rows = document.getElementById('book-author-rows');
			const template = document.getElementById('book-author-template');
			const add = document.getElementById('book-author-add');

			if (!rows || !template || !add) return;

			add.addEventListener('click', () => {
				const row = template.content.firstElementChild.cloneNode(true);
				rows.appendChild(row);
				row.querySelector('input')?.focus();
			});

			rows.addEventListener('click', (event) => {
				const button = event.target.closest('.author-remove');
				if (!button) return;

				const row = button.closest('.author-row');
				if (row) row.remove();

				if (rows.children.length === 0) {
					const replacement = template.content.firstElementChild.cloneNode(true);
					rows.appendChild(replacement);
				}
			});
		})();
	</script>
@endpush
