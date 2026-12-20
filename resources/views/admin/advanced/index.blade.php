@extends('admin.advanced.layouts.app')

@section('title', __('admin.advanced.title'))
@section('heading', __('admin.advanced.title'))
@section('subheading', __('admin.advanced.subheading'))

@section('content')
	@php
		$formatBytes = function (int $bytes): string {
			if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2).' GB';
			if ($bytes >= 1048576) return number_format($bytes / 1048576, 1).' MB';
			if ($bytes >= 1024) return number_format($bytes / 1024, 1).' KB';
			return $bytes.' B';
		};
	@endphp

	<div class="dash-grid">
		@if ($userStats)
			<section class="panel">
				<div class="panel-head has-border">
					<div>
						<h2 class="panel-title">{{ __('admin.advanced.users_title') }}</h2>
						<p class="panel-desc">{{ __('admin.advanced.users_desc') }}</p>
					</div>
					<div class="panel-actions">
						<a class="btn btn-primary btn-sm" href="{{ route('admin.users.index') }}">{{ __('admin.advanced.users_manage') }}</a>
					</div>
				</div>
				<div class="panel-body">
					<dl class="kv-list">
						<dt>{{ __('admin.advanced.users_total') }}</dt>
						<dd>{{ number_format($userStats['total']) }}</dd>
						<dt>{{ __('admin.advanced.users_active') }}</dt>
						<dd>{{ number_format($userStats['active']) }}</dd>
						<dt>{{ __('admin.advanced.users_admins') }}</dt>
						<dd>{{ number_format($userStats['admins']) }}</dd>
					</dl>
				</div>
				<div class="panel-foot">
					<span>{{ __('admin.advanced.users_foot') }}</span>
					<a href="{{ route('admin.users.index') }}">
						{{ __('admin.common.manage') }}
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
					</a>
				</div>
			</section>
		@endif

		@if ($ipguardError)
			<section class="panel">
				<div class="panel-head has-border">
					<div>
						<h2 class="panel-title">{{ __('admin.advanced.ipguard_title') }}</h2>
						<p class="panel-desc">{{ __('admin.advanced.ipguard_desc') }}</p>
					</div>
					<div class="panel-actions">
						<a class="btn btn-primary btn-sm" href="{{ route('admin.ipguard.index') }}">{{ __('admin.advanced.ipguard_open') }}</a>
					</div>
				</div>
				<div class="panel-body">
					<div class="alert alert-error" role="alert">{{ $ipguardError }}</div>
				</div>
			</section>
		@elseif ($ipguardStats)
			@php
				$badIps = $ipguardStats['badIps'] ?? [];
				$usage = $ipguardStats['proxyUsageToday'] ?? ['bytes' => 0];
				$limitBytes = (int) ($ipguardStats['proxyDailyLimit']['limitBytes'] ?? 0);
			@endphp
			<section class="panel">
				<div class="panel-head has-border">
					<div>
						<h2 class="panel-title">{{ __('admin.advanced.ipguard_title') }}</h2>
						<p class="panel-desc">{{ __('admin.advanced.ipguard_desc') }}</p>
					</div>
					<div class="panel-actions">
						<a class="btn btn-primary btn-sm" href="{{ route('admin.ipguard.index') }}">{{ __('admin.advanced.ipguard_open') }}</a>
					</div>
				</div>
				<div class="panel-body">
					<dl class="kv-list">
						<dt>{{ __('admin.ipguard.stats.bad_ips') }}</dt>
						<dd>{{ number_format((int) ($badIps['active'] ?? 0)) }}</dd>
						<dt>{{ __('admin.ipguard.stats.tor_seen') }}</dt>
						<dd>{{ number_format((int) ($ipguardStats['torSeen'] ?? 0)) }}</dd>
						<dt>{{ __('admin.ipguard.stats.proxy_usage') }}</dt>
						<dd>
							{{ $formatBytes((int) ($usage['bytes'] ?? 0)) }}
							@if ($limitBytes > 0)
								· {{ __('admin.ipguard.stats.proxy_usage_note', ['used' => $formatBytes((int) ($usage['bytes'] ?? 0)), 'limit' => $formatBytes($limitBytes)]) }}
							@endif
						</dd>
					</dl>
				</div>
				<div class="panel-foot">
					<span>{{ __('admin.advanced.ipguard_foot') }}</span>
					<a href="{{ route('admin.ipguard.index') }}">
						{{ __('admin.common.manage') }}
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
					</a>
				</div>
			</section>
		@elseif (auth()->user()?->hasPermission('ipguard'))
			<section class="panel">
				<div class="panel-head has-border">
					<div>
						<h2 class="panel-title">{{ __('admin.advanced.ipguard_title') }}</h2>
						<p class="panel-desc">{{ __('admin.advanced.ipguard_desc') }}</p>
					</div>
					<div class="panel-actions">
						<a class="btn btn-primary btn-sm" href="{{ route('admin.ipguard.index') }}">{{ __('admin.advanced.ipguard_open') }}</a>
					</div>
				</div>
			</section>
		@endif

		@if (auth()->user()?->hasPermission('crowdsec'))
			<section class="panel">
				<div class="panel-head has-border">
					<div>
						<h2 class="panel-title">{{ __('admin.advanced.crowdsec_title') }}</h2>
						<p class="panel-desc">{{ __('admin.advanced.crowdsec_desc') }}</p>
					</div>
					<div class="panel-actions">
						<a class="btn btn-primary btn-sm" href="{{ route('admin.crowdsec.index') }}">{{ __('admin.advanced.crowdsec_open') }}</a>
					</div>
				</div>
				<div class="panel-body">
					@if ($crowdsecError)
						<div class="alert alert-error" role="alert">{{ $crowdsecError }}</div>
					@elseif ($crowdsecStats)
						<dl class="kv-list">
							<dt>{{ __('admin.crowdsec.stats.decisions') }}</dt>
							<dd>{{ number_format($crowdsecStats['decisions']) }}</dd>
							<dt>{{ __('admin.crowdsec.stats.alerts') }}</dt>
							<dd>{{ number_format($crowdsecStats['alerts']) }}</dd>
						</dl>
					@endif
				</div>
				<div class="panel-foot">
					<span>{{ __('admin.advanced.crowdsec_foot') }}</span>
					<a href="{{ route('admin.crowdsec.index') }}">
						{{ __('admin.common.manage') }}
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
					</a>
				</div>
			</section>
		@endif
	</div>
@endsection
