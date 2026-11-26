@extends('admin.layouts.app')

@section('title', 'الشريط العلوي')
@section('eyebrow', 'إدارة المحتوى')
@section('heading', 'الشريط العلوي')

@section('content')
	<section class="card">
		<div class="card-head">
			<div>
				<h2>معاينة الشريط</h2>
				<p class="muted">الرسائل النشطة تتبدّل تلقائيًا في أعلى الموقع.</p>
			</div>
			<a class="btn btn-primary" href="{{ route('admin.topbar.create') }}">+ رسالة جديدة</a>
		</div>
		<div class="card-body" style="padding: 0">
			<div class="site-preview" style="border: 0; border-radius: 0">
				<div class="site-preview-bar">
					@php $activeMessages = $messages->where('is_active', true); @endphp
					@if ($activeMessages->isNotEmpty())
						{!! $activeMessages->first()->content !!}
					@else
						<span class="muted">لا توجد رسالة نشطة — الشريط مخفي على الموقع.</span>
					@endif
				</div>
				<div class="site-preview-foot">
					{{ $activeMessages->count() }} {{ $activeMessages->count() === 1 ? 'رسالة نشطة' : 'رسائل نشطة' }} من أصل {{ $totalMessages }}
				</div>
			</div>
		</div>
	</section>

	<section class="card">
		<div class="card-head">
			<div>
				<h2>الرسائل ({{ $totalMessages }})</h2>
				<p class="muted">يمكن تمييز جزء بالخط العريض أو تحويله إلى رابط.</p>
			</div>
		</div>

		<ul class="row-list">
			@forelse ($messages as $message)
				<li class="row">
					<div class="row-main">
						<span class="index">{{ $loop->iteration }}</span>
						<div>
							<p class="preview-text">{!! $message->content !!}</p>
							<p class="row-meta">
								@if ($message->is_active)
									<span class="badge">نشطة</span>
								@else
									<span class="badge badge-muted">متوقفة</span>
								@endif
								<span>آخر تعديل {{ $message->updated_at->diffForHumans() }}</span>
							</p>
						</div>
					</div>

					<div class="row-actions">
						<div class="arrow-group">
							<form method="POST" action="{{ route('admin.topbar.move', [$message, 'up']) }}">
								@csrf
								<button type="submit" class="btn btn-icon" aria-label="تحريك لأعلى" @disabled($loop->first)>
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 7-7 7 7"/><path d="M12 19V5"/></svg>
								</button>
							</form>
							<form method="POST" action="{{ route('admin.topbar.move', [$message, 'down']) }}">
								@csrf
								<button type="submit" class="btn btn-icon" aria-label="تحريك لأسفل" @disabled($loop->last)>
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m19 12-7 7-7-7"/><path d="M12 5v14"/></svg>
								</button>
							</form>
						</div>

						<a class="btn btn-secondary btn-sm" href="{{ route('admin.topbar.edit', $message) }}">تعديل</a>

						<form method="POST" action="{{ route('admin.topbar.destroy', $message) }}" onsubmit="return confirm('حذف هذه الرسالة؟')">
							@csrf
							@method('DELETE')
							<button type="submit" class="btn btn-danger btn-sm">حذف</button>
						</form>
					</div>
				</li>
			@empty
				<li class="empty">
					<strong>لا توجد رسائل</strong>
					أضف رسالة ليظهر الشريط العلوي للزوار.
				</li>
			@endforelse
		</ul>
	</section>
@endsection
