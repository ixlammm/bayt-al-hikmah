@extends('admin.advanced.layouts.app')

@php($editing = $user->exists)
@php($selectedPermissions = old('permissions', $user->permissions ?? []))

@section('title', $editing ? __('admin.users.edit_title', ['name' => $user->name]) : __('admin.users.create_title'))
@section('heading', $editing ? __('admin.users.edit_title', ['name' => $user->name]) : __('admin.users.create_title'))
@section('subheading', __('admin.users.subheading'))

@section('actions')
	<a class="btn btn-secondary btn-sm" href="{{ route('admin.users.index') }}">{{ __('admin.common.back') }}</a>
@endsection

@section('content')
	<form method="POST" action="{{ $editing ? route('admin.users.update', $user) : route('admin.users.store') }}" class="panel form-panel">
		@csrf
		@if ($editing)
			@method('PUT')
		@endif

		<div class="panel-body">
			<div class="field-grid">
				<label class="field">
					<span class="field-label">{{ __('admin.users.name') }}</span>
					<input class="input" type="text" name="name" value="{{ old('name', $user->name) }}" placeholder="{{ __('admin.users.name_placeholder') }}" dir="auto" maxlength="255" required autofocus>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.users.email') }}</span>
					<input class="input" type="email" name="email" value="{{ old('email', $user->email) }}" dir="ltr" maxlength="255" required>
				</label>
			</div>

			<div class="field-grid" style="margin-top: 14px">
				<label class="field">
					<span class="field-label">{{ $editing ? __('admin.users.password_new') : __('admin.users.password') }}</span>
					<input class="input" type="password" name="password" dir="ltr" autocomplete="new-password" minlength="8" @unless ($editing) required @endunless>
					<span class="field-hint">{{ $editing ? __('admin.users.password_keep') : __('admin.users.password_help') }}</span>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.users.password_confirmation') }}</span>
					<input class="input" type="password" name="password_confirmation" dir="ltr" autocomplete="new-password" minlength="8" @unless ($editing) required @endunless>
				</label>
			</div>

			<div class="field-grid" style="margin-top: 14px">
				<label class="field">
					<span class="field-label">{{ __('admin.users.role') }}</span>
					<select class="input" name="role" id="user-role" required>
						<option value="admin" @selected(old('role', $user->role) === 'admin')>{{ __('admin.users.role_admin') }}</option>
						<option value="member" @selected(old('role', $user->role) !== 'admin')>{{ __('admin.users.role_member') }}</option>
					</select>
					<span class="field-hint">{{ __('admin.users.role_help') }}</span>
				</label>

				<div class="field">
					<span class="field-label">{{ __('admin.users.status') }}</span>
					<input type="hidden" name="is_active" value="0">
					<label class="checkbox">
						<input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))>
						{{ __('admin.users.active') }}
					</label>
					<span class="field-hint">{{ __('admin.users.active_help') }}</span>
				</div>
			</div>

			<div class="field" style="margin-top: 18px">
				<span class="field-label">{{ __('admin.users.permissions') }}</span>
				<span class="field-hint">{{ __('admin.users.permissions_help') }}</span>
				<div class="check-grid" id="permission-grid" style="margin-top: 10px">
					@foreach ($permissionGroups as $group => $keys)
						<div class="check-group">
							<div class="check-group-title">{{ __('admin.sections.'.$group) }}</div>
							<div class="check-list">
								@foreach ($keys as $key)
									<label class="checkbox check-option">
										<input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, (array) $selectedPermissions, true))>
										{{ $permissionLabels[$key] }}
									</label>
								@endforeach
							</div>
						</div>
					@endforeach
				</div>
			</div>
		</div>

		<div class="panel-foot">
			<a class="btn btn-ghost btn-sm" href="{{ route('admin.users.index') }}">{{ __('admin.common.cancel') }}</a>
			<button type="submit" class="btn btn-primary btn-sm">{{ __('admin.common.save') }}</button>
		</div>
	</form>
@endsection

@push('scripts')
	<script>
		(() => {
			const role = document.getElementById('user-role');
			const grid = document.getElementById('permission-grid');
			if (!role || !grid) return;
			const sync = () => {
				const admin = role.value === 'admin';
				grid.classList.toggle('is-disabled', admin);
				grid.querySelectorAll('input[type="checkbox"]').forEach((box) => {
					box.disabled = admin;
				});
			};
			role.addEventListener('change', sync);
			sync();
		})();
	</script>
@endpush
