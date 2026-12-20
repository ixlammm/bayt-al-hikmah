@extends('admin.advanced.layouts.app')

@section('title', __('admin.users.title'))
@section('heading', __('admin.users.title'))
@section('subheading', __('admin.users.subheading'))

@section('actions')
	<a class="btn btn-primary btn-sm" href="{{ route('admin.users.create') }}">+ {{ __('admin.users.create_action') }}</a>
@endsection

@section('content')
	<section class="panel">
		<div class="panel-head has-border">
			<div>
				<h2 class="panel-title">{{ __('admin.users.title') }}</h2>
				<p class="panel-desc">{{ __('admin.users.subheading') }}</p>
			</div>
			<form method="GET" action="{{ route('admin.users.index') }}" class="panel-actions">
				<input class="input" type="search" name="q" value="{{ $search }}" placeholder="{{ __('admin.users.search_placeholder') }}" dir="auto" style="width: 240px">
				<button type="submit" class="btn btn-secondary btn-sm">{{ __('admin.users.search') }}</button>
				@if ($search !== '')
					<a class="btn btn-ghost btn-sm" href="{{ route('admin.users.index') }}">{{ __('admin.users.clear_search') }}</a>
				@endif
			</form>
		</div>
		<div class="panel-body flush">
			<div class="table-wrap">
				<table class="data-table">
					<thead>
						<tr>
							<th>{{ __('admin.users.name') }}</th>
							<th>{{ __('admin.users.role') }}</th>
							<th>{{ __('admin.users.permissions') }}</th>
							<th>{{ __('admin.users.status') }}</th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						@forelse ($users as $user)
							<tr>
								<td>
									<div class="cell-main" dir="auto">
										{{ $user->name }}
										@if ($user->is(auth()->user()))
											<span class="badge badge-muted badge-no-dot">{{ __('admin.users.you') }}</span>
										@endif
									</div>
									<div class="cell-sub" dir="ltr">{{ $user->email }}</div>
								</td>
								<td>
									<span class="badge {{ $user->isAdmin() ? 'badge-info' : 'badge-muted' }} badge-no-dot">
										{{ $user->isAdmin() ? __('admin.users.role_admin') : __('admin.users.role_member') }}
									</span>
								</td>
								<td>
									@if ($user->isAdmin())
										<span class="badge badge-success badge-no-dot">{{ __('admin.users.all_permissions') }}</span>
									@elseif (empty($user->permissions))
										<span class="cell-sub">{{ __('admin.users.no_permissions') }}</span>
									@else
										<div class="tag-list">
											@foreach ($user->permissions as $permission)
												@if (isset($permissionLabels[$permission]))
													<span class="badge badge-muted badge-no-dot">{{ $permissionLabels[$permission] }}</span>
												@endif
											@endforeach
										</div>
									@endif
								</td>
								<td>
									<span class="badge {{ $user->is_active ? 'badge-success' : 'badge-danger' }}">
										{{ $user->is_active ? __('admin.users.active_label') : __('admin.users.inactive_label') }}
									</span>
								</td>
								<td>
									<div class="row-actions">
										<a class="btn btn-secondary btn-sm" href="{{ route('admin.users.edit', $user) }}">{{ __('admin.common.edit') }}</a>
										@unless ($user->is(auth()->user()))
											<form method="POST" action="{{ route('admin.users.destroy', $user) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('admin.users.delete_confirm', ['name' => $user->name])) }})">
												@csrf
												@method('DELETE')
												<button type="submit" class="btn btn-danger btn-sm">{{ __('admin.common.delete') }}</button>
											</form>
										@endunless
									</div>
								</td>
							</tr>
						@empty
							<tr class="is-empty">
								<td colspan="5">
									<div class="cell-main">{{ $search !== '' ? __('admin.users.no_results') : __('admin.users.empty_title') }}</div>
									<div class="cell-sub">{{ __('admin.users.empty_help') }}</div>
								</td>
							</tr>
						@endforelse
					</tbody>
				</table>
			</div>
		</div>
		<div class="panel-foot">
			<span>{{ trans_choice('admin.users.count', $users->total(), ['count' => $users->total()]) }}</span>
			@if ($users->hasPages())
				<span>
					@if ($users->onFirstPage())
						<span class="btn btn-ghost btn-sm" aria-disabled="true">{{ __('admin.list_previous') }}</span>
					@else
						<a class="btn btn-ghost btn-sm" href="{{ $users->previousPageUrl() }}">{{ __('admin.list_previous') }}</a>
					@endif
					<span class="cell-sub">{{ $users->currentPage() }} / {{ $users->lastPage() }}</span>
					@if ($users->hasMorePages())
						<a class="btn btn-ghost btn-sm" href="{{ $users->nextPageUrl() }}">{{ __('admin.list_next') }}</a>
					@else
						<span class="btn btn-ghost btn-sm" aria-disabled="true">{{ __('admin.list_next') }}</span>
					@endif
				</span>
			@endif
		</div>
	</section>
@endsection
