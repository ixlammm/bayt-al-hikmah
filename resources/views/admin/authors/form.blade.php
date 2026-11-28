@extends('admin.layouts.app')

@php
	$editing = $author->exists;
@endphp

@section('title', $editing ? __('admin.authors.edit_title', ['name' => $author->display_name]) : __('admin.authors.create_title'))
@section('heading', $editing ? __('admin.authors.edit_title', ['name' => $author->display_name]) : __('admin.authors.create_title'))
@section('subheading', __('admin.authors.subheading'))

@section('actions')
	<a class="btn btn-secondary btn-sm" href="{{ route('admin.authors.index') }}">{{ __('admin.common.back') }}</a>
@endsection

@section('content')
	<form method="POST" action="{{ $editing ? route('admin.authors.update', $author) : route('admin.authors.store') }}" class="panel form-panel">
		@csrf
		@if ($editing)
			@method('PUT')
		@endif

		<div class="panel-body">
			<div class="form-grid">
				<label class="field" style="grid-column: 1 / -1">
					<span class="field-label">{{ __('admin.authors.display_name') }}</span>
					<input class="input" type="text" name="display_name" value="{{ old('display_name', $author->display_name) }}" placeholder="{{ __('admin.authors.display_name_placeholder') }}" dir="auto" maxlength="255" required autofocus>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.authors.source') }}</span>
					<input class="input" type="text" name="source" value="{{ old('source', $author->source) }}" placeholder="{{ __('admin.authors.source_placeholder') }}" dir="ltr" maxlength="50">
					<span class="field-hint">{{ __('admin.authors.source_help') }}</span>
				</label>

				<label class="field">
					<span class="field-label">{{ __('admin.authors.source_id') }}</span>
					<input class="input" type="text" name="source_id" value="{{ old('source_id', $author->source_id) }}" placeholder="{{ __('admin.authors.source_id_placeholder') }}" dir="ltr" maxlength="100">
					<span class="field-hint">{{ __('admin.authors.source_id_help') }}</span>
				</label>
			</div>
		</div>

		<div class="panel-foot">
			<a class="btn btn-ghost btn-sm" href="{{ route('admin.authors.index') }}">{{ __('admin.common.cancel') }}</a>
			<button type="submit" class="btn btn-primary btn-sm">{{ __('admin.common.save') }}</button>
		</div>
	</form>
@endsection
