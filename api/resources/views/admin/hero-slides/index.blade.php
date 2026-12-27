@extends('admin.layouts.app')

@section('title', __('admin.hero.title'))
@section('heading', __('admin.hero.title'))
@section('subheading', __('admin.hero.subheading'))

@php($assetsReady = file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))

@if ($assetsReady)
	@push('head')
		@vite('resources/js/admin/main.ts')
	@endpush
@endif

@section('content')
	@if ($assetsReady)
		<div
			id="hero-manager"
			data-data-url="{{ route('admin.hero-slides.data') }}"
			data-save-url="{{ route('admin.hero-slides.save') }}"
			data-books-url="{{ route('admin.hero-slides.books') }}"
		>
			<div class="manager-loading">{{ __('admin.hero.loading') }}</div>
		</div>
		<noscript>
			<div class="alert alert-error">{{ __('admin.hero.needs_js') }}</div>
		</noscript>
	@else
		<div class="alert alert-error">
			{{ __('admin.hero.assets_missing') }}
		</div>
	@endif
@endsection
