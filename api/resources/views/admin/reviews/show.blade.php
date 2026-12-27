<!DOCTYPE html>
<html lang="en" dir="ltr" class="dark">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="csrf-token" content="{{ csrf_token() }}">
	<title>{{ __('admin.reviews.position', ['position' => $position, 'total' => $total]) }} · {{ __('admin.brand') }}</title>
	<script>
		(() => {
			if (localStorage.getItem('bayt-al-hikmah-admin-theme') === 'light') {
				document.documentElement.classList.remove('dark');
			}
		})();
	</script>
	<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23f5f5f5' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M12 7v14'/%3E%3Cpath d='M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z'/%3E%3C/svg%3E">
	<link rel="stylesheet" href="{{ asset('css/admin.css') }}?v=8">
	<style>
		.review-page {
			min-height: 100vh;
			background: var(--background);
			color: var(--foreground);
			font-family: var(--font);
		}

		.review-topbar {
			position: sticky;
			top: 0;
			z-index: 20;
			display: flex;
			align-items: center;
			justify-content: space-between;
			gap: 16px;
			padding: 12px 24px;
			border-bottom: 1px solid var(--border);
			background: color-mix(in oklch, var(--background) 92%, transparent);
			backdrop-filter: blur(12px);
		}

		.review-progress {
			display: flex;
			flex-direction: column;
			align-items: center;
			gap: 2px;
			text-align: center;
		}

		.review-count {
			font-size: 14px;
			font-weight: 700;
		}

		.review-hint {
			font-size: 11px;
			color: var(--muted-foreground);
		}

		.review-pager {
			display: flex;
			align-items: center;
			gap: 8px;
		}

		.review-content {
			display: grid;
			grid-template-columns: minmax(0, 1fr) 360px;
			gap: 32px;
			width: min(1500px, 100%);
			margin: 0 auto;
			padding: 32px 24px 64px;
		}

		.review-book {
			min-width: 0;
		}

		.review-kicker {
			margin: 0 0 8px;
			font-size: 12px;
			font-weight: 700;
			color: var(--muted-foreground);
		}

		.review-title {
			margin: 0;
			font-family: var(--font-arabic);
			font-size: clamp(30px, 4vw, 52px);
			line-height: 1.25;
			font-weight: 700;
		}

		.review-authors {
			margin: 10px 0 0;
			font-family: var(--font-arabic);
			font-size: 18px;
			color: var(--muted-foreground);
		}

		.review-meta {
			display: flex;
			flex-wrap: wrap;
			gap: 8px;
			margin-top: 20px;
		}

		.review-chip {
			display: inline-flex;
			align-items: center;
			gap: 6px;
			padding: 5px 10px;
			border: 1px solid var(--border);
			background: var(--card);
			font-size: 12px;
			color: var(--muted-foreground);
		}

		.review-chip strong {
			color: var(--foreground);
			font-weight: 600;
		}

		.review-section {
			margin-top: 32px;
			padding-top: 24px;
			border-top: 1px solid var(--border);
		}

		.review-section h2,
		.review-actions h2 {
			margin: 0 0 14px;
			font-size: 13px;
			font-weight: 700;
			letter-spacing: 0.04em;
			text-transform: uppercase;
			color: var(--muted-foreground);
		}

		.review-rich {
			font-family: var(--font-arabic);
			font-size: 16px;
			line-height: 2;
			color: var(--foreground);
		}

		.review-rich p { margin: 0 0 12px; }
		.review-rich ul,
		.review-rich ol { margin: 0 0 12px; padding-inline-start: 22px; }
		.review-rich h1,
		.review-rich h2,
		.review-rich h3 { margin: 18px 0 8px; font-weight: 700; }
		.review-rich a { color: var(--info); }

		.review-index-list {
			margin: 0;
			padding-inline-start: 20px;
			font-family: var(--font-arabic);
			line-height: 2;
		}

		.review-index-list .review-index-list {
			margin-top: 2px;
			color: var(--muted-foreground);
		}

		.review-side {
			position: sticky;
			top: 88px;
			align-self: start;
			display: flex;
			flex-direction: column;
			gap: 24px;
		}

		.review-cover {
			border: 1px solid var(--border);
			background: var(--card);
			padding: 16px;
		}

		.review-cover-main {
			display: flex;
			align-items: center;
			justify-content: center;
			min-height: 260px;
			background: var(--muted);
		}

		.review-cover-main img {
			max-width: 100%;
			max-height: 360px;
			object-fit: contain;
		}

		.review-thumbs {
			display: flex;
			flex-wrap: wrap;
			gap: 8px;
			margin-top: 12px;
		}

		.review-thumbs a {
			display: block;
			width: 48px;
			height: 68px;
			border: 1px solid var(--border);
			overflow: hidden;
		}

		.review-thumbs img {
			width: 100%;
			height: 100%;
			object-fit: cover;
		}

		.review-actions {
			border: 1px solid var(--border);
			background: var(--card);
			padding: 16px;
		}

		.review-actions .btn {
			width: 100%;
			justify-content: center;
		}

		.review-actions textarea {
			width: 100%;
			min-height: 88px;
			margin: 14px 0 10px;
			padding: 10px;
			border: 1px solid var(--input);
			background: transparent;
			color: inherit;
			font: inherit;
			font-size: 13px;
			resize: vertical;
		}

		.review-actions .hint {
			margin: 12px 0 0;
			font-size: 11px;
			line-height: 1.6;
			color: var(--muted-foreground);
		}

		.review-flash {
			width: min(1500px, 100%);
			margin: 16px auto 0;
		}

		.review-empty {
			font-family: var(--font-arabic);
			color: var(--muted-foreground);
		}

		@media (max-width: 1024px) {
			.review-content {
				grid-template-columns: 1fr;
			}

			.review-side {
				position: static;
			}

			.review-topbar {
				flex-wrap: wrap;
			}
		}
	</style>
</head>
<body class="review-page">
	@php
		$filterQuery = array_filter($filters, fn ($value) => $value !== '' && $value !== null);
		$focusUrl = fn (int $id) => route('admin.reviews.show', ['book' => $id] + $filterQuery);
		$indexTree = $book->indexTree();
		$images = $book->images;
	@endphp

	<header class="review-topbar">
		<a class="btn btn-secondary btn-sm" href="{{ route('admin.reviews.index', $filterQuery) }}">
			{{ __('admin.reviews.back') }}
		</a>

		<div class="review-progress">
			<span class="review-count">
				{{ __('admin.reviews.position', ['position' => $position, 'total' => $total]) }}
			</span>
			<span class="review-hint">{{ __('admin.reviews.keyboard_hint') }}</span>
		</div>

		<nav class="review-pager" aria-label="{{ __('admin.reviews.title') }}">
			@if ($previousId)
				<a class="btn btn-secondary btn-sm" data-prev href="{{ $focusUrl($previousId) }}">
					{{ __('admin.reviews.previous') }}
				</a>
			@else
				<span class="btn btn-ghost btn-sm" aria-disabled="true">{{ __('admin.reviews.previous') }}</span>
			@endif

			@if ($nextId)
				<a class="btn btn-secondary btn-sm" data-next href="{{ $focusUrl($nextId) }}">
					{{ __('admin.reviews.next') }}
				</a>
			@else
				<span class="btn btn-ghost btn-sm" aria-disabled="true">{{ __('admin.reviews.next') }}</span>
			@endif
		</nav>
	</header>

	@if (session('status'))
		<div class="alert alert-success review-flash" role="status">{{ session('status') }}</div>
	@endif

	@if ($errors->any())
		<div class="alert alert-error review-flash" role="alert">
			<strong>{{ __('admin.errors.title') }}</strong>
			<ul>
				@foreach ($errors->all() as $error)
					<li>{{ $error }}</li>
				@endforeach
			</ul>
		</div>
	@endif

	<main class="review-content">
		<article class="review-book">
			<p class="review-kicker">{{ __('admin.reviews.book_details') }}</p>
			<h1 class="review-title" dir="auto">{{ $book->title }}</h1>
			<p class="review-authors" dir="auto">
				{{ $book->authors->isNotEmpty() ? $book->authors->pluck('name')->implode('، ') : __('admin.common.not_set') }}
			</p>

			<div class="review-meta">
				<span class="review-chip">
					<strong>{{ __('admin.reviews.library') }}</strong>
					<span dir="auto">{{ $book->library?->name ?? __('admin.common.not_set') }}</span>
				</span>
				<span class="review-chip">
					<strong>{{ __('admin.reviews.category') }}</strong>
					<span dir="auto">{{ $book->category?->name ?? __('admin.common.not_set') }}</span>
				</span>
				@foreach ($book->categories as $extraCategory)
					<span class="review-chip" dir="auto">{{ $extraCategory->name }}</span>
				@endforeach
				<span class="review-chip">
					<strong>{{ __('admin.reviews.volumes') }}</strong>
					<span>{{ $book->volumes_count }}</span>
				</span>
				@if ($book->paper_quality)
					<span class="review-chip">
						<strong>{{ __('admin.reviews.paper_quality') }}</strong>
						<span dir="auto">{{ $book->paper_quality }}</span>
					</span>
				@endif
				@if ($book->verifier)
					<span class="review-chip">
						<strong>{{ __('admin.reviews.verifier') }}</strong>
						<span dir="auto">{{ $book->verifier }}</span>
					</span>
				@endif
				@if ($book->price !== null)
					<span class="review-chip">
						<strong>{{ __('admin.reviews.price') }}</strong>
						<span>{{ number_format($book->price) }} DZD</span>
					</span>
				@endif
				@if ($book->created_at)
					<span class="review-chip">
						<strong>{{ __('admin.reviews.submitted') }}</strong>
						<span>{{ $book->created_at->format('Y-m-d H:i') }}</span>
					</span>
				@endif
			</div>

			<section class="review-section">
				<h2>{{ __('admin.reviews.description') }}</h2>
				@if (filled($book->details))
					<div class="review-rich" dir="auto">{!! \App\Support\RichText::toHtml($book->details) !!}</div>
				@else
					<p class="review-empty">{{ __('admin.reviews.no_description') }}</p>
				@endif
			</section>

			<section class="review-section">
				<h2>{{ __('admin.reviews.index') }}</h2>
				@if ($indexTree !== [])
					@include('admin.reviews._index-tree', ['nodes' => $indexTree])
				@else
					<p class="review-empty">{{ __('admin.reviews.no_index') }}</p>
				@endif
			</section>
		</article>

		<aside class="review-side">
			<div class="review-cover">
				@if ($images->isNotEmpty())
					<div class="review-cover-main">
						<img src="{{ \App\Support\Media::url($images->first()->path) }}" alt="">
					</div>
					@if ($images->count() > 1)
						<div class="review-thumbs">
							@foreach ($images as $image)
								<a href="{{ \App\Support\Media::url($image->path) }}" target="_blank" rel="noopener">
									<img src="{{ \App\Support\Media::url($image->path) }}" alt="">
								</a>
							@endforeach
						</div>
					@endif
				@else
					<p class="review-empty">{{ __('admin.reviews.no_images') }}</p>
				@endif
			</div>

			<section class="review-actions">
				<h2>{{ __('admin.reviews.actions') }}</h2>

				<form method="POST" action="{{ route('admin.reviews.accept', $book) }}">
					@csrf
					<input type="hidden" name="focus" value="1">
					<input type="hidden" name="next" value="{{ $nextId ?? '' }}">
					@foreach ($filters as $key => $value)
						<input type="hidden" name="{{ $key }}" value="{{ $value }}">
					@endforeach
					<button type="submit" class="btn btn-primary">{{ __('admin.reviews.accept') }}</button>
				</form>

				<form method="POST" action="{{ route('admin.reviews.reject', $book) }}">
					@csrf
					<input type="hidden" name="focus" value="1">
					<input type="hidden" name="next" value="{{ $nextId ?? '' }}">
					@foreach ($filters as $key => $value)
						<input type="hidden" name="{{ $key }}" value="{{ $value }}">
					@endforeach
					<textarea name="message" maxlength="2000" placeholder="{{ __('admin.reviews.reject_note') }}" dir="auto"></textarea>
					<button type="submit" class="btn btn-danger">{{ __('admin.reviews.reject') }}</button>
				</form>

				<p class="hint">{{ __('admin.reviews.decision_hint') }}</p>
			</section>
		</aside>
	</main>

	<script>
		(() => {
			document.addEventListener('keydown', (event) => {
				if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.altKey) return;
				if (event.target instanceof HTMLElement && event.target.closest('input, textarea, select, button')) return;

				const link =
					event.key === 'ArrowLeft'
						? document.querySelector('[data-prev]')
						: event.key === 'ArrowRight'
							? document.querySelector('[data-next]')
							: null;

				if (link instanceof HTMLAnchorElement) {
					event.preventDefault();
					window.location.href = link.href;
				}
			});
		})();
	</script>
</body>
</html>
