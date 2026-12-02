@extends('admin.layouts.app')

@php
	$editing = $library->exists;
@endphp

@section('title', $editing ? __('admin.libraries.edit_title', ['name' => $library->name]) : __('admin.libraries.create_title'))
@section('heading', $editing ? __('admin.libraries.edit_title', ['name' => $library->name]) : __('admin.libraries.create_title'))
@section('subheading', __('admin.libraries.subheading'))

@section('actions')
	<a class="btn btn-secondary btn-sm" href="{{ route('admin.libraries.index') }}">{{ __('admin.common.back') }}</a>
@endsection

@section('content')
	@php
		$urls = old('links', $editing ? $library->links->pluck('url')->all() : []);
		$rows = array_values(array_pad($urls, max(3, count($urls) + 1), ''));
	@endphp

	<form method="POST" action="{{ $editing ? route('admin.libraries.update', $library) : route('admin.libraries.store') }}" enctype="multipart/form-data" class="panel form-panel">
		@csrf
		@if ($editing)
			@method('PUT')
		@endif

		<div class="panel-body form-stack">
			<div class="form-grid">
				<label class="field">
					<span class="field-label">{{ __('admin.libraries.name') }}</span>
					<input class="input" type="text" name="name" value="{{ old('name', $library->name) }}" placeholder="{{ __('admin.libraries.name_placeholder') }}" dir="auto" maxlength="150" required autofocus>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.libraries.slug') }}</span>
					<input class="input" type="text" name="slug" value="{{ old('slug', $library->slug) }}" dir="ltr" maxlength="160" required>
					<span class="field-hint">{{ __('admin.libraries.slug_help') }}</span>
				</label>
			</div>

			<div class="panel-head has-border" style="padding-left: 0; padding-right: 0">
				<div>
					<h2 class="panel-title">{{ __('admin.libraries.picture') }}</h2>
					<p class="panel-desc">{{ __('admin.libraries.upload_help') }}</p>
				</div>
			</div>

			<div class="form-grid">
				<label class="field">
					<span class="field-label">{{ __('admin.libraries.picture_url') }}</span>
					<input class="input" type="text" name="picture_url" value="{{ old('picture_url', $editing && ! str_starts_with((string) $library->picture, 'http') ? '' : $library->picture) }}" dir="ltr" placeholder="https://…">
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.libraries.upload') }}</span>
					<input class="input" type="file" name="picture_upload" accept="image/*">
				</label>

				@if ($editing && filled($library->picture))
					<div class="field">
						<span class="field-label">{{ __('admin.libraries.picture') }}</span>
						<img class="thumb" src="{{ \App\Support\Media::url($library->picture) }}" alt="">
						<label class="checkbox">
							<input type="checkbox" name="remove_picture" value="1">
							{{ __('admin.libraries.remove') }}
						</label>
					</div>
				@endif
			</div>

			<div class="panel-head has-border" style="padding-left: 0; padding-right: 0">
				<div>
					<h2 class="panel-title">{{ __('admin.libraries.banner') }}</h2>
					<p class="panel-desc">{{ __('admin.libraries.upload_help') }}</p>
				</div>
			</div>

			<div class="form-grid">
				<label class="field">
					<span class="field-label">{{ __('admin.libraries.banner_url') }}</span>
					<input class="input" type="text" name="banner_url" value="{{ old('banner_url', $editing && ! str_starts_with((string) $library->banner, 'http') ? '' : $library->banner) }}" dir="ltr" placeholder="https://…">
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.libraries.upload') }}</span>
					<input class="input" type="file" name="banner_upload" accept="image/*">
				</label>

				@if ($editing && filled($library->banner))
					<div class="field">
						<span class="field-label">{{ __('admin.libraries.banner') }}</span>
						<img class="thumb-wide" src="{{ \App\Support\Media::url($library->banner) }}" alt="">
						<label class="checkbox">
							<input type="checkbox" name="remove_banner" value="1">
							{{ __('admin.libraries.remove') }}
						</label>
					</div>
				@endif
			</div>

			<div class="panel-head has-border" style="padding-left: 0; padding-right: 0">
				<div>
					<h2 class="panel-title">{{ __('admin.libraries.physical') }}</h2>
				</div>
			</div>

			<label class="checkbox">
				<input type="checkbox" name="has_physical_location" value="1" @checked(old('has_physical_location', $library->has_physical_location))>
				{{ __('admin.libraries.has_physical_location') }}
			</label>

			<label class="field">
				<span class="field-label">{{ __('admin.libraries.physical_location') }}</span>
				<input class="input" type="text" name="physical_location" value="{{ old('physical_location', $library->physical_location) }}" placeholder="{{ __('admin.libraries.physical_location_placeholder') }}" dir="auto" maxlength="255">
			</label>

			<div class="panel-head has-border" style="padding-left: 0; padding-right: 0">
				<div>
					<h2 class="panel-title">{{ __('admin.libraries.contact') }}</h2>
				</div>
			</div>

			<div class="form-grid">
				<label class="field">
					<span class="field-label">{{ __('admin.libraries.email') }}</span>
					<input class="input" type="email" name="email" value="{{ old('email', $library->email) }}" dir="ltr" maxlength="255">
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.libraries.phone') }}</span>
					<input class="input" type="text" name="phone" value="{{ old('phone', $library->phone) }}" dir="ltr" maxlength="50">
				</label>
			</div>

			<label class="checkbox">
				<input type="checkbox" name="show_contact_details" value="1" @checked(old('show_contact_details', $library->show_contact_details))>
				{{ __('admin.libraries.show_contact_details') }}
			</label>

			<div class="panel-head has-border" style="padding-left: 0; padding-right: 0">
				<div>
					<h2 class="panel-title">{{ __('admin.libraries.links') }}</h2>
					<p class="panel-desc">{{ __('admin.libraries.links_help') }}</p>
				</div>
			</div>

			<div class="link-rows">
				@foreach ($rows as $index => $url)
					<div class="link-row">
						<input class="input" type="url" name="links[]" value="{{ $url }}" placeholder="{{ __('admin.libraries.link_placeholder') }}" maxlength="500">
						@if ($editing && filled($url) && ($link = $library->links->firstWhere('url', $url)))
							<span class="platform-chip">{{ $link->platform ? str_replace('_', ' ', $link->platform) : __('admin.common.not_set') }}</span>
						@else
							<span class="platform-chip">{{ __('admin.common.not_set') }}</span>
						@endif
					</div>
				@endforeach
			</div>

			<div class="panel-head has-border" style="padding-left: 0; padding-right: 0">
				<div>
					<h2 class="panel-title">{{ __('admin.libraries.trust') }}</h2>
				</div>
			</div>

			<div class="checkbox-row">
				<label class="checkbox">
					<input type="checkbox" name="is_verified" value="1" @checked(old('is_verified', $library->is_verified))>
					{{ __('admin.libraries.is_verified') }}
				</label>
				<label class="checkbox">
					<input type="checkbox" name="is_partner" value="1" @checked(old('is_partner', $library->is_partner))>
					{{ __('admin.libraries.is_partner') }}
				</label>
				<label class="checkbox">
					<input type="checkbox" name="is_trusted" value="1" @checked(old('is_trusted', $library->is_trusted))>
					{{ __('admin.libraries.is_trusted') }}
				</label>
			</div>
		</div>

		<div class="panel-foot">
			<a class="btn btn-ghost btn-sm" href="{{ route('admin.libraries.index') }}">{{ __('admin.common.cancel') }}</a>
			<button type="submit" class="btn btn-primary btn-sm">{{ __('admin.common.save') }}</button>
		</div>
	</form>
@endsection
