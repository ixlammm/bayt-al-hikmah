@extends('admin.layouts.app')

@section('title', $title)
@section('eyebrow', 'الشريط العلوي')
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
					<h2>نص الرسالة</h2>
					<p class="muted">سطر واحد قصير يظهر وسط الشريط.</p>
				</div>
			</div>
			<div class="card-body">
				<div class="form-stack">
					<label class="field">
						<span class="field-label">الرسالة</span>
						<textarea class="input textarea" id="content" name="content" rows="3" maxlength="300" dir="ltr" required placeholder="مثل: خصم 15% على مختارات طلاب العلم هذا الأسبوع">{{ old('content', $message->content) }}</textarea>
						<span class="field-hint">يمكنك تمييز جزء بالخط العريض أو إضافته كرابط من الأزرار أدناه.</span>
					</label>

					<div class="row-actions" style="justify-content: flex-start">
						<button type="button" class="btn btn-secondary btn-sm" data-insert="strong">خط عريض</button>
						<button type="button" class="btn btn-secondary btn-sm" data-insert="link">رابط</button>
					</div>

					<div class="field">
						<span class="field-label">المعاينة</span>
						<div class="site-preview">
							<div class="site-preview-bar" id="preview"></div>
						</div>
					</div>

					<div class="checkbox-row">
						<input type="hidden" name="is_active" value="0">
						<label class="checkbox">
							<input type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', $message->is_active))>
							إظهار الرسالة في الموقع
						</label>
					</div>
				</div>
			</div>
		</section>

		<div class="form-actions">
			<button type="submit" class="btn btn-primary">حفظ</button>
			<a class="btn btn-ghost" href="{{ route('admin.topbar.index') }}">إلغاء</a>
		</div>
	</form>
@endsection

@push('scripts')
	<script>
		(() => {
			const content = document.getElementById('content');
			const preview = document.getElementById('preview');
			if (!content || !preview) return;

			const update = () => {
				const value = content.value.trim();
				preview.innerHTML = value !== '' ? value : '<span class="muted">ستظهر المعاينة هنا…</span>';
			};

			content.addEventListener('input', update);
			update();

			document.querySelectorAll('[data-insert]').forEach((button) => {
				button.addEventListener('click', () => {
					const start = content.selectionStart ?? content.value.length;
					const end = content.selectionEnd ?? content.value.length;
					const selected = content.value.slice(start, end) || 'النص';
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
