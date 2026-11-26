@extends('admin.layouts.app')

@section('title', $title)
@section('eyebrow', 'القائمة الرئيسية')
@section('heading', $title)

@php
	$groupRows = old('groups', $groups->map(fn ($group) => [
		'title' => $group->title,
		'links' => $group->links->map(fn ($link) => ['label' => $link->label, 'href' => $link->href])->all(),
	])->all());

	if (! is_array($groupRows) || $groupRows === []) {
		$groupRows = [['title' => null, 'links' => [['label' => '', 'href' => '']]]];
	}
@endphp

@section('content')
	<form method="POST" action="{{ $action }}">
		@csrf
		@if ($method !== 'POST')
			@method($method)
		@endif

		<section class="card">
			<div class="card-head">
				<div>
					<h2>معلومات العنصر</h2>
					<p class="muted">اسم القسم ورابطه في شريط التصفح.</p>
				</div>
			</div>
			<div class="card-body">
				<div class="form-stack">
					<div class="field-grid">
						<label class="field">
							<span class="field-label">اسم العنصر</span>
							<input class="input" type="text" name="label" value="{{ old('label', $item->label) }}" maxlength="100" placeholder="مثل: القرآن وعلومه" required autofocus>
						</label>
						<label class="field">
							<span class="field-label">الرابط <span class="muted">(اختياري)</span></span>
							<input class="input" type="text" name="href" value="{{ old('href', $item->href) }}" maxlength="255" dir="ltr" placeholder="# أو /books أو https://…">
							<span class="field-hint">اتركه فارغًا إذا كان العنصر يفتح قائمة منسدلة فقط.</span>
						</label>
					</div>

					<div class="checkbox-row">
						<input type="hidden" name="is_visible" value="0">
						<label class="checkbox">
							<input type="checkbox" name="is_visible" value="1" @checked((bool) old('is_visible', $item->is_visible))>
							إظهار العنصر في الموقع
						</label>
					</div>
				</div>
			</div>
		</section>

		<section class="card">
			<div class="card-head">
				<div>
					<h2>القائمة المنسدلة</h2>
					<p class="muted">مجموعات الروابط التي تظهر عند المرور على العنصر.</p>
				</div>
				<button type="button" class="btn btn-secondary btn-sm" id="add-group">+ إضافة مجموعة</button>
			</div>
			<div class="card-body">
				<p class="section-note">
					بدون مجموعات، يعمل العنصر كرابط مباشر. لديك الآن {{ count($groupRows) }} {{ count($groupRows) === 1 ? 'مجموعة' : 'مجموعات' }}.
				</p>

				<div class="groups" id="groups">
					@foreach ($groupRows as $groupIndex => $group)
						@php
							$links = is_array($group['links'] ?? null) ? $group['links'] : [];
							$links = $links === [] ? [['label' => '', 'href' => '']] : $links;
						@endphp
						<div class="group-card" data-group data-group-index="{{ $groupIndex }}" data-link-count="{{ count($links) }}">
							<div class="group-card-head">
								<label class="field">
									<span class="field-label">عنوان المجموعة <span class="muted">(اختياري)</span></span>
									<input class="input" type="text" name="groups[{{ $groupIndex }}][title]" value="{{ $group['title'] ?? '' }}" maxlength="100" placeholder="مثل: التفسير">
								</label>
								<button type="button" class="btn btn-ghost btn-sm danger-text" data-remove-group>حذف المجموعة</button>
							</div>

							<div class="links" data-links>
								@foreach ($links as $linkIndex => $link)
									<div class="link-row" data-link>
										<input class="input" type="text" name="groups[{{ $groupIndex }}][links][{{ $linkIndex }}][label]" value="{{ $link['label'] ?? '' }}" maxlength="100" placeholder="اسم الرابط">
										<input class="input" type="text" dir="ltr" name="groups[{{ $groupIndex }}][links][{{ $linkIndex }}][href]" value="{{ $link['href'] ?? '' }}" maxlength="255" placeholder="# أو https://…">
										<button type="button" class="btn btn-icon danger-text" data-remove-link aria-label="حذف الرابط">×</button>
									</div>
								@endforeach
							</div>

							<div class="group-footer">
								<button type="button" class="btn btn-secondary btn-sm" data-add-link>+ إضافة رابط</button>
								<span class="muted">الروابط الفارغة تُحذف عند الحفظ.</span>
							</div>
						</div>
					@endforeach
				</div>
			</div>
		</section>

		<section class="card">
			<div class="card-head">
				<div>
					<h2>بطاقة العرض <span class="muted">(اختياري)</span></h2>
					<p class="muted">بطاقة تسويقية تظهر بجانب روابط القائمة المنسدلة.</p>
				</div>
			</div>
			<div class="card-body">
				<div class="form-stack">
					<div class="field-grid">
						<label class="field">
							<span class="field-label">العنوان</span>
							<input class="input" type="text" name="promo_title" value="{{ old('promo_title', $item->promo_title) }}" maxlength="150" placeholder="مثل: المصحف الشريف">
						</label>
						<label class="field">
							<span class="field-label">الوصف</span>
							<input class="input" type="text" name="promo_text" value="{{ old('promo_text', $item->promo_text) }}" maxlength="255" placeholder="سطر قصير يشرح العرض">
						</label>
						<label class="field">
							<span class="field-label">نص الزر</span>
							<input class="input" type="text" name="promo_cta" value="{{ old('promo_cta', $item->promo_cta) }}" maxlength="100" placeholder="مثل: تصفّح المصاحف">
						</label>
						<label class="field">
							<span class="field-label">رابط البطاقة</span>
							<input class="input" type="text" name="promo_href" value="{{ old('promo_href', $item->promo_href) }}" maxlength="255" dir="ltr" placeholder="# أو https://…">
						</label>
					</div>
					<p class="field-hint">تظهر البطاقة فقط عند تعبئة العنوان أو نص الزر. اتركها فارغة لإخفائها.</p>
				</div>
			</div>
		</section>

		<div class="form-actions">
			<button type="submit" class="btn btn-primary">حفظ</button>
			<a class="btn btn-ghost" href="{{ route('admin.menu.index') }}">إلغاء</a>
		</div>
	</form>
@endsection

@push('scripts')
	<script>
		(() => {
			const groups = document.getElementById('groups');
			const addGroupButton = document.getElementById('add-group');
			if (!groups || !addGroupButton) return;

			let groupCounter = {{ count($groupRows) }};

			const linkRow = (groupIndex, linkIndex) => `
				<div class="link-row" data-link>
					<input class="input" type="text" name="groups[${groupIndex}][links][${linkIndex}][label]" maxlength="100" placeholder="اسم الرابط">
					<input class="input" type="text" dir="ltr" name="groups[${groupIndex}][links][${linkIndex}][href]" maxlength="255" placeholder="# أو https://…">
					<button type="button" class="btn btn-icon danger-text" data-remove-link aria-label="حذف الرابط">×</button>
				</div>`;

			const groupCard = (groupIndex) => `
				<div class="group-card" data-group data-group-index="${groupIndex}" data-link-count="0">
					<div class="group-card-head">
						<label class="field">
							<span class="field-label">عنوان المجموعة <span class="muted">(اختياري)</span></span>
							<input class="input" type="text" name="groups[${groupIndex}][title]" maxlength="100" placeholder="مثل: التفسير">
						</label>
						<button type="button" class="btn btn-ghost btn-sm danger-text" data-remove-group>حذف المجموعة</button>
					</div>
					<div class="links" data-links></div>
					<div class="group-footer">
						<button type="button" class="btn btn-secondary btn-sm" data-add-link>+ إضافة رابط</button>
						<span class="muted">الروابط الفارغة تُحذف عند الحفظ.</span>
					</div>
				</div>`;

			const bindLink = (row) => {
				row.querySelector('[data-remove-link]')?.addEventListener('click', () => row.remove());
			};

			const bindGroup = (card) => {
				const links = card.querySelector('[data-links]');
				const groupIndex = card.dataset.groupIndex;
				let linkCounter = Number(card.dataset.linkCount || 0);

				const addLink = () => {
					links.insertAdjacentHTML('beforeend', linkRow(groupIndex, 'l' + linkCounter++));
					bindLink(links.lastElementChild);
				};

				card.querySelector('[data-add-link]')?.addEventListener('click', addLink);
				card.querySelector('[data-remove-group]')?.addEventListener('click', () => card.remove());
				links.querySelectorAll('[data-link]').forEach(bindLink);

				if (!links.querySelector('[data-link]')) addLink();
			};

			groups.querySelectorAll('[data-group]').forEach(bindGroup);

			addGroupButton.addEventListener('click', () => {
				const groupIndex = 'g' + groupCounter++;
				groups.insertAdjacentHTML('beforeend', groupCard(groupIndex));
				bindGroup(groups.lastElementChild);
			});
		})();
	</script>
@endpush
