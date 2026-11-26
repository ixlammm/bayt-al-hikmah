@extends('admin.layouts.app')

@section('title', 'لوحة التحكم')
@section('eyebrow', 'نظرة عامة')
@section('heading', 'لوحة التحكم')

@section('content')
	<div class="stat-grid">
		<div class="stat">
			<p class="stat-label">عناصر القائمة الرئيسية</p>
			<p class="stat-value">{{ $navItemCount }}</p>
			<p class="stat-hint">تظهر في الشريط أعلى الموقع</p>
		</div>
		<div class="stat">
			<p class="stat-label">عناصر مخفية</p>
			<p class="stat-value">{{ $hiddenItemCount }}</p>
			<p class="stat-hint">محفوظة لكنها غير ظاهرة للزوار</p>
		</div>
		<div class="stat">
			<p class="stat-label">رسائل الشريط العلوي</p>
			<p class="stat-value">{{ $topBarMessageCount }}</p>
			<p class="stat-hint">تتبدّل تلقائيًا كل ٦ ثوانٍ</p>
		</div>
		<div class="stat">
			<p class="stat-label">رسائل نشطة</p>
			<p class="stat-value">{{ $activeMessageCount }}</p>
			<p class="stat-hint">المعروضة حاليًا على الموقع</p>
		</div>
	</div>

	<div class="panel-grid">
		<section class="card">
			<div class="card-head">
				<div>
					<h2>الشريط العلوي</h2>
					<p class="muted">الرسائل التي تظهر أعلى الصفحة قبل الترويسة.</p>
				</div>
				<a class="btn btn-secondary btn-sm" href="{{ route('admin.topbar.index') }}">إدارة</a>
			</div>
			<div class="card-body">
				<div class="site-preview">
					<div class="site-preview-bar">
						@if ($firstMessage)
							{!! $firstMessage->content !!}
						@else
							<span class="muted">لا توجد رسالة نشطة حاليًا.</span>
						@endif
					</div>
				</div>
				<div>
					<a class="btn btn-primary btn-sm" href="{{ route('admin.topbar.create') }}">+ رسالة جديدة</a>
				</div>
			</div>
		</section>

		<section class="card">
			<div class="card-head">
				<div>
					<h2>القائمة الرئيسية</h2>
					<p class="muted">أقسام الموقع كما تظهر في شريط التصفح.</p>
				</div>
				<a class="btn btn-secondary btn-sm" href="{{ route('admin.menu.index') }}">إدارة</a>
			</div>
			<div class="card-body">
				<div class="site-preview">
					<div class="site-preview-nav">
						@forelse ($navPreview as $label)
							<span>{{ $label }} <em>⌄</em></span>
						@empty
							<span class="muted">القائمة فارغة — أضف أول قسم.</span>
						@endforelse
					</div>
				</div>
				<div>
					<a class="btn btn-primary btn-sm" href="{{ route('admin.menu.create') }}">+ عنصر جديد</a>
				</div>
			</div>
		</section>
	</div>

	<div class="card">
		<div class="card-body">
			<p class="section-note">
				يقرأ الموقع هذا المحتوى من <code>GET /api/site</code>؛ أي تعديل هنا يظهر في الواجهة عند تحديث الصفحة.
			</p>
		</div>
	</div>
@endsection
