@extends('admin.layouts.app')

@section('title', __('admin.topbar.title'))
@section('eyebrow', __('admin.topbar.eyebrow'))
@section('heading', __('admin.topbar.title'))
@section('subheading', __('admin.topbar.subheading'))

@php($assetsReady = file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))

@if ($assetsReady)
	@push('head')
		@vite('resources/js/admin/main.ts')
	@endpush
@endif

@section('content')
	@if ($assetsReady)
		<div id="top-bar-manager" data-data-url="{{ route('admin.topbar.data') }}" data-save-url="{{ route('admin.topbar.save') }}">
			<div class="manager-loading">{{ __('admin.topbar.loading') }}</div>
		</div>
		<noscript>
			<div class="alert alert-error">{{ __('admin.topbar.needs_js') }}</div>
		</noscript>
	@else
		<div class="alert alert-error">
			{{ __('admin.topbar.assets_missing') }}
		</div>
	@endif
@endsection
