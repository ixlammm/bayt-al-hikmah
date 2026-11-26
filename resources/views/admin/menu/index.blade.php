@extends('admin.layouts.app')

@section('title', __('admin.menu.title'))
@section('eyebrow', __('admin.menu.eyebrow'))
@section('heading', __('admin.menu.title'))
@section('subheading', __('admin.menu.subheading'))

@php($assetsReady = file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))

@if ($assetsReady)
	@push('head')
		@vite('resources/js/admin/main.ts')
	@endpush
@endif

@section('content')
	@if ($assetsReady)
		<div id="menu-manager" data-data-url="{{ route('admin.menu.data') }}" data-save-url="{{ route('admin.menu.save') }}">
			<div class="manager-loading">{{ __('admin.menu.loading') }}</div>
		</div>
		<noscript>
			<div class="alert alert-error">{{ __('admin.menu.needs_js') }}</div>
		</noscript>
	@else
		<div class="alert alert-error">
			{{ __('admin.menu.assets_missing') }}
		</div>
	@endif
@endsection
