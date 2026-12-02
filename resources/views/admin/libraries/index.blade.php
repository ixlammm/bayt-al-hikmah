@extends('admin.layouts.app')

@section('title', __('admin.libraries.title'))
@section('heading', __('admin.libraries.title'))
@section('subheading', __('admin.libraries.subheading'))

@section('actions')
	<a class="btn btn-primary btn-sm" href="{{ route('admin.libraries.create') }}">+ {{ __('admin.libraries.create_action') }}</a>
@endsection

@section('content')
	<section class="panel">
		<div class="panel-head has-border">
			<div>
				<h2 class="panel-title">{{ __('admin.libraries.title') }}</h2>
				<p class="panel-desc">{{ __('admin.libraries.subheading') }}</p>
			</div>
		</div>
		<div class="panel-body flush">
			<div class="table-wrap">
				<table class="data-table">
					<thead>
						<tr>
							<th>{{ __('admin.libraries.name') }}</th>
							<th>{{ __('admin.libraries.slug') }}</th>
							<th>{{ __('admin.libraries.books') }}</th>
							<th>{{ __('admin.libraries.trust') }}</th>
							<th>{{ __('admin.libraries.contact') }}</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						@forelse ($libraries as $library)
							<tr>
								<td>
									<div class="library-meta">
										@if (filled($library->picture))
											<img class="thumb" src="{{ \App\Support\Media::url($library->picture) }}" alt="">
										@endif
										<div>
											<div class="cell-main" dir="auto">{{ $library->name }}</div>
											@if ($library->has_physical_location)
												<div class="cell-sub" dir="auto">{{ $library->physical_location }}</div>
											@endif
										</div>
									</div>
								</td>
								<td><span class="cell-mono">{{ $library->slug }}</span></td>
								<td class="cell-main">{{ $library->books_count }}</td>
								<td>
									@if ($library->is_verified)
										<span class="badge badge-success">{{ __('admin.libraries.is_verified') }}</span>
									@endif
									@if ($library->is_partner)
										<span class="badge badge-info">{{ __('admin.libraries.is_partner') }}</span>
									@endif
									@if ($library->is_trusted)
										<span class="badge badge-success">{{ __('admin.libraries.trusted_short') }}</span>
									@endif
									@if (! $library->is_verified && ! $library->is_partner && ! $library->is_trusted)
										<span class="cell-sub">—</span>
									@endif
								</td>
								<td class="cell-sub" dir="ltr">
									{{ $library->email ?: $library->phone ?: '—' }}
								</td>
								<td>
									<div class="row-actions">
										<a class="btn btn-secondary btn-sm" href="{{ route('admin.libraries.edit', $library) }}">{{ __('admin.common.edit') }}</a>
										<form method="POST" action="{{ route('admin.libraries.destroy', $library) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('admin.libraries.delete_confirm', ['name' => $library->name])) }})">
											@csrf
											@method('DELETE')
											<button type="submit" class="btn btn-danger btn-sm">{{ __('admin.common.delete') }}</button>
										</form>
									</div>
								</td>
							</tr>
						@empty
							<tr class="is-empty">
								<td colspan="6">
									<div class="cell-main">{{ __('admin.libraries.empty_title') }}</div>
									<div class="cell-sub">{{ __('admin.libraries.empty_help') }}</div>
								</td>
							</tr>
						@endforelse
					</tbody>
				</table>
			</div>
		</div>
		<div class="panel-foot">
			<span>{{ trans_choice('admin.common.books_count', $libraries->sum('books_count'), ['count' => $libraries->sum('books_count')]) }}</span>
			<span>{{ __('admin.libraries.subheading') }}</span>
		</div>
	</section>
@endsection
