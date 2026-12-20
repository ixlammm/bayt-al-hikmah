@extends('admin.layouts.app')

@php
	$editing = $slide->exists;
	$existingBooks = $editing ? $slide->books->values() : collect();
	$rows = [];
	for ($i = 0; $i < 4; $i++) {
		$book = $existingBooks->get($i);
		$rows[] = [
			'id' => old("books.$i.id", $book?->id),
			'title' => old("books.$i.title", $book?->title ?? ''),
			'image' => $book?->image,
			'image_url' => old("books.$i.image_url", $book && preg_match('#^https?://#i', (string) $book->image) ? $book->image : ''),
		];
	}
@endphp

@section('title', $editing ? __('admin.hero.edit_title', ['title' => $slide->title]) : __('admin.hero.create_title'))
@section('heading', $editing ? __('admin.hero.edit_title', ['title' => $slide->title]) : __('admin.hero.create_title'))
@section('subheading', __('admin.hero.subheading'))

@section('actions')
	<a class="btn btn-secondary btn-sm" href="{{ route('admin.hero-slides.index') }}">{{ __('admin.common.back') }}</a>
@endsection

@section('content')
	<form method="POST" action="{{ $editing ? route('admin.hero-slides.update', $slide) : route('admin.hero-slides.store') }}" enctype="multipart/form-data" class="panel form-panel">
		@csrf
		@if ($editing)
			@method('PUT')
		@endif

		<div class="panel-body form-stack">
			<div class="form-grid">
				<label class="field">
					<span class="field-label">{{ __('admin.hero.theme') }}</span>
					<select class="input" name="theme" required>
						@foreach ($themes as $theme)
							<option value="{{ $theme }}" @selected(old('theme', $slide->theme) === $theme)>{{ __('admin.hero.themes.'.$theme) }}</option>
						@endforeach
					</select>
					<span class="field-hint">{{ __('admin.hero.theme_help') }}</span>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.hero.eyebrow') }}</span>
					<input class="input" type="text" name="eyebrow" value="{{ old('eyebrow', $slide->eyebrow) }}" placeholder="{{ __('admin.hero.eyebrow_placeholder') }}" dir="auto" maxlength="150">
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.hero.position') }}</span>
					<input class="input" type="number" name="position" value="{{ old('position', $slide->position) }}" min="0" max="9999">
					<span class="field-hint">{{ __('admin.hero.position_help') }}</span>
				</label>
			</div>

			<label class="field">
				<span class="field-label">{{ __('admin.hero.title_field') }}</span>
				<input class="input" type="text" name="title" value="{{ old('title', $slide->title) }}" placeholder="{{ __('admin.hero.title_placeholder') }}" dir="auto" maxlength="200" required autofocus>
			</label>

			<label class="field">
				<span class="field-label">{{ __('admin.hero.subtitle') }}</span>
				<input class="input" type="text" name="subtitle" value="{{ old('subtitle', $slide->subtitle) }}" placeholder="{{ __('admin.hero.subtitle_placeholder') }}" dir="auto" maxlength="300">
			</label>

			<div class="form-grid">
				<label class="field">
					<span class="field-label">{{ __('admin.hero.cta') }}</span>
					<input class="input" type="text" name="cta" value="{{ old('cta', $slide->cta) }}" placeholder="{{ __('admin.hero.cta_placeholder') }}" dir="auto" maxlength="100">
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.hero.href') }}</span>
					<input class="input" type="text" name="href" value="{{ old('href', $slide->href) }}" placeholder="{{ __('admin.hero.href_placeholder') }}" dir="ltr" maxlength="255">
					<span class="field-hint">{{ __('admin.hero.href_help') }}</span>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.hero.note') }}</span>
					<input class="input" type="text" name="note" value="{{ old('note', $slide->note) }}" placeholder="{{ __('admin.hero.note_placeholder') }}" dir="auto" maxlength="150">
				</label>
			</div>

			<div>
				<input type="hidden" name="is_visible" value="0">
				<label class="checkbox">
					<input type="checkbox" name="is_visible" value="1" @checked(old('is_visible', $slide->is_visible))>
					{{ __('admin.hero.show_on_site') }}
				</label>
			</div>

			<div class="panel-head has-border" style="padding-left: 0; padding-right: 0">
				<div>
					<h2 class="panel-title">{{ __('admin.hero.shelf_books') }}</h2>
					<p class="panel-desc">{{ __('admin.hero.shelf_books_help') }}</p>
				</div>
			</div>

			@foreach ($rows as $i => $row)
				<section class="hero-book-slot">
					<h3 class="hero-book-slot-title">{{ __('admin.hero.shelf_book', ['number' => $i + 1]) }}</h3>
					@if (filled($row['id']))
						<input type="hidden" name="books[{{ $i }}][id]" value="{{ $row['id'] }}">
					@endif

					<div class="form-grid">
						<label class="field">
							<span class="field-label">{{ __('admin.hero.book_title') }}</span>
							<input class="input" type="text" name="books[{{ $i }}][title]" value="{{ $row['title'] }}" placeholder="{{ __('admin.hero.book_title_placeholder') }}" dir="auto" maxlength="150">
						</label>

						<label class="field">
							<span class="field-label">{{ __('admin.hero.book_image_url') }}</span>
							<input class="input" id="hero-book-{{ $i }}-url" type="text" name="books[{{ $i }}][image_url]" value="{{ $row['image_url'] }}" placeholder="https://…" dir="ltr" maxlength="500">
						</label>

						<label class="field">
							<span class="field-label">{{ __('admin.hero.book_upload') }}</span>
							<input class="input" id="hero-book-{{ $i }}-file" type="file" name="books[{{ $i }}][image_upload]" accept="image/*">
							<span class="field-hint">{{ __('admin.hero.book_upload_help') }}</span>
						</label>

						@if ($catalogueCovers !== [])
							<label class="field">
								<span class="field-label">{{ __('admin.hero.catalogue_cover') }}</span>
								<select class="input" data-cover-picker="hero-book-{{ $i }}-url" data-cover-file="hero-book-{{ $i }}-file" data-cover-preview="hero-book-{{ $i }}-preview" data-cover-remove="hero-book-{{ $i }}-remove">
									<option value="">{{ __('admin.hero.catalogue_cover_placeholder') }}</option>
									@foreach ($catalogueCovers as $cover)
										<option value="{{ $cover['image'] }}">{{ $cover['title'] }}</option>
									@endforeach
								</select>
								<span class="field-hint">{{ __('admin.hero.catalogue_cover_help') }}</span>
							</label>
						@endif
					</div>

					<div class="hero-book-current">
						<img class="thumb" id="hero-book-{{ $i }}-preview" @if (filled($row['image'])) src="{{ \App\Support\Media::url($row['image']) }}" @endif alt="" @if (blank($row['image'])) hidden @endif>
						@if (filled($row['image']))
							<label class="checkbox">
								<input type="checkbox" id="hero-book-{{ $i }}-remove" name="books[{{ $i }}][remove_image]" value="1">
								{{ __('admin.hero.remove_book_image') }}
							</label>
						@endif
					</div>
				</section>
			@endforeach
		</div>

		<div class="panel-foot">
			<a class="btn btn-ghost btn-sm" href="{{ route('admin.hero-slides.index') }}">{{ __('admin.common.cancel') }}</a>
			<button type="submit" class="btn btn-primary btn-sm">{{ __('admin.common.save') }}</button>
		</div>
	</form>
@endsection

@push('scripts')
	<script>
		(() => {
			document.querySelectorAll('[data-cover-picker]').forEach((picker) => {
				picker.addEventListener('change', () => {
					const image = picker.value;
					if (!image) return;

					const url = document.getElementById(picker.dataset.coverPicker);
					const file = document.getElementById(picker.dataset.coverFile);
					const preview = document.getElementById(picker.dataset.coverPreview);
					const remove = document.getElementById(picker.dataset.coverRemove);

					if (url) url.value = image;
					if (file) file.value = '';
					if (remove) remove.checked = false;
					if (preview) {
						preview.src = image;
						preview.hidden = false;
					}
					picker.value = '';
				});
			});
		})();
	</script>
@endpush
