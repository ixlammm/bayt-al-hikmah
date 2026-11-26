@extends('admin.layouts.app')

@section('title', 'القائمة الرئيسية')
@section('eyebrow', 'إدارة المحتوى')
@section('heading', 'القائمة الرئيسية')

@section('content')
	<section class="card">
		<div class="card-head">
			<div>
				<h2>معاينة الشريط</h2>
				<p class="muted">هكذا تظهر العناصر الظاهرة في أعلى الموقع.</p>
			</div>
		</div>
		<div class="card-body" style="padding: 0">
			<div class="site-preview" style="border: 0; border-radius: 0">
				<div class="site-preview-nav">
					@forelse ($items->where('is_visible', true) as $item)
						<span>{{ $item->label }} @if ($item->groups_count)<em>⌄</em>@endif</span>
					@empty
						<span class="muted">لا توجد عناصر ظاهرة.</span>
					@endforelse
				</div>
				<div class="site-preview-foot">ترتيب العناصر هنا هو ترتيب ظهورها في الموقع.</div>
			</div>
		</div>
	</section>

	<section class="card">
		<div class="card-head">
			<div>
				<h2>العناصر ({{ $totalItems }})</h2>
				<p class="muted">استخدم الأسهم لتغيير الترتيب، والتعديل لإدارة القائمة المنسدلة لكل قسم.</p>
			</div>
			<a class="btn btn-primary" href="{{ route('admin.menu.create') }}">+ إضافة عنصر</a>
		</div>

		<ul class="row-list">
			@forelse ($items as $item)
				<li class="row">
					<div class="row-main">
						<span class="index">{{ $loop->iteration }}</span>
						<div>
							<div class="row-title">
								<strong>{{ $item->label }}</strong>
								@if ($item->is_visible)
									<span class="badge">ظاهر</span>
								@else
									<span class="badge badge-muted">مخفي</span>
								@endif
								@if ($item->hasPromo())
									<span class="badge badge-promo">بطاقة عرض</span>
								@endif
								@if ($item->href && $item->href !== '#')
									<span class="badge badge-muted" dir="ltr">{{ $item->href }}</span>
								@endif
							</div>
							<p class="row-meta">
								@if ($item->groups_count)
									{{ $item->groups_count }} {{ $item->groups_count === 1 ? 'مجموعة' : 'مجموعات' }} في القائمة المنسدلة
								@else
									رابط مباشر بدون قائمة منسدلة
								@endif
							</p>
						</div>
					</div>

					<div class="row-actions">
						<div class="arrow-group">
							<form method="POST" action="{{ route('admin.menu.move', [$item, 'up']) }}">
								@csrf
								<button type="submit" class="btn btn-icon" aria-label="تحريك لأعلى" @disabled($loop->first)>
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 7-7 7 7"/><path d="M12 19V5"/></svg>
								</button>
							</form>
							<form method="POST" action="{{ route('admin.menu.move', [$item, 'down']) }}">
								@csrf
								<button type="submit" class="btn btn-icon" aria-label="تحريك لأسفل" @disabled($loop->last)>
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m19 12-7 7-7-7"/><path d="M12 5v14"/></svg>
								</button>
							</form>
						</div>

						<a class="btn btn-secondary btn-sm" href="{{ route('admin.menu.edit', $item) }}">تعديل</a>

						<form method="POST" action="{{ route('admin.menu.destroy', $item) }}" onsubmit="return confirm('حذف «{{ $item->label }}» وجميع روابطه؟')">
							@csrf
							@method('DELETE')
							<button type="submit" class="btn btn-danger btn-sm">حذف</button>
						</form>
					</div>
				</li>
			@empty
				<li class="empty">
					<strong>القائمة فارغة</strong>
					ابدأ بإضافة أول قسم يظهر للزوار.
				</li>
			@endforelse
		</ul>
	</section>
@endsection
