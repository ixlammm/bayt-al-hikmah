@extends('admin.layouts.app')

@php($editing = $category->exists)

@section('title', $editing ? __('admin.categories.edit_title', ['name' => $category->name]) : __('admin.categories.create_title'))
@section('heading', $editing ? __('admin.categories.edit_title', ['name' => $category->name]) : __('admin.categories.create_title'))
@section('subheading', __('admin.categories.subheading'))

@section('actions')
	<a class="btn btn-secondary btn-sm" href="{{ route('admin.categories.index') }}">{{ __('admin.common.back') }}</a>
@endsection

@section('content')
	<form method="POST" action="{{ $editing ? route('admin.categories.update', $category) : route('admin.categories.store') }}" class="panel form-panel">
		@csrf
		@if ($editing)
			@method('PUT')
		@endif

		<div class="panel-body">
			<div class="form-grid">
				<label class="field">
					<span class="field-label">{{ __('admin.categories.name') }}</span>
					<input class="input" type="text" name="name" value="{{ old('name', $category->name) }}" placeholder="{{ __('admin.categories.name_placeholder') }}" dir="auto" maxlength="100" required autofocus>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.categories.slug') }}</span>
					<input class="input" type="text" name="slug" value="{{ old('slug', $category->slug) }}" dir="ltr" maxlength="140" required>
					<span class="field-hint">{{ __('admin.categories.slug_help') }}</span>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.categories.position') }}</span>
					<input class="input" type="number" name="position" value="{{ old('position', $category->position) }}" min="0" max="9999">
					<span class="field-hint">{{ __('admin.categories.position_help') }}</span>
				</label>
			</div>

			<label class="field" style="margin-top: 14px">
				<span class="field-label">{{ __('admin.categories.description') }}</span>
				<textarea class="input textarea" name="description" rows="4" dir="auto" maxlength="2000">{{ old('description', $category->description) }}</textarea>
				<span class="field-hint">{{ __('admin.categories.description_help') }}</span>
			</label>
		</div>

		<div class="panel-foot">
			<a class="btn btn-ghost btn-sm" href="{{ route('admin.categories.index') }}">{{ __('admin.common.cancel') }}</a>
			<button type="submit" class="btn btn-primary btn-sm">{{ __('admin.common.save') }}</button>
		</div>
	</form>
@endsection
