@extends('admin.layouts.app')

@section('title', $title)
@section('eyebrow', __('admin.topbar.eyebrow'))
@section('heading', $title)

@section('content')
	<form method="POST" action="{{ $action }}">
		@csrf
		@if ($method !== 'POST')
			@method($method)
		@endif

		<section class="card">
			<div class="card-head">
				<div>
					<h2>{{ __('admin.topbar.body_title') }}</h2>
					<p class="muted">{{ __('admin.topbar.body_help') }}</p>
				</div>
			</div>
			<div class="card-body">
				<div class="form-stack">
					<label class="field">
						<span class="field-label">{{ __('admin.topbar.content') }}</span>
						<textarea class="input textarea" id="content" name="content" rows="3" maxlength="300" dir="ltr" required placeholder="{{ __('admin.topbar.content_placeholder') }}">{{ old('content', $message->content) }}</textarea>
						<span class="field-hint">{{ __('admin.topbar.format_hint') }}</span>
					</label>

					<div class="row-actions" style="justify-content: flex-start">
						<button type="button" class="btn btn-secondary btn-sm" data-insert="strong">{{ __('admin.topbar.bold') }}</button>
						<button type="button" class="btn btn-secondary btn-sm" data-insert="link">{{ __('admin.topbar.link') }}</button>
					</div>

					<div class="field">
						<span class="field-label">{{ __('admin.topbar.preview') }}</span>
						<div class="site-preview">
							<div class="site-preview-bar" id="preview" dir="rtl"></div>
						</div>
					</div>

					<div class="checkbox-row">
						<input type="hidden" name="is_active" value="0">
						<label class="checkbox">
							<input type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', $message->is_active))>
							{{ __('admin.topbar.show') }}
						</label>
					</div>
				</div>
			</div>
		</section>

		<div class="form-actions">
			<button type="submit" class="btn btn-primary">{{ __('admin.common.save') }}</button>
			<a class="btn btn-ghost" href="{{ route('admin.topbar.index') }}">{{ __('admin.common.cancel') }}</a>
		</div>
	</form>
@endsection

@push('scripts')
	<script>
		(() => {
			const content = document.getElementById('content');
			const preview = document.getElementById('preview');
			if (!content || !preview) return;

			const emptyText = @js(__('admin.topbar.preview_empty_text'));
			const defaultText = @js(__('admin.topbar.content_placeholder'));

			const update = () => {
				const value = content.value.trim();
				preview.innerHTML = value !== '' ? value : '<span class="muted">' + emptyText + '</span>';
			};

			content.addEventListener('input', update);
			update();

			document.querySelectorAll('[data-insert]').forEach((button) => {
				button.addEventListener('click', () => {
					const start = content.selectionStart ?? content.value.length;
					const end = content.selectionEnd ?? content.value.length;
					const selected = content.value.slice(start, end) || defaultText;
					const snippet = button.dataset.insert === 'strong'
						? '<strong>' + selected + '</strong>'
						: '<a href="#">' + selected + '</a>';

					content.setRangeText(snippet, start, end, 'end');
					content.focus();
					update();
				});
			});
		})();
	</script>
@endpush
