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

	@php
		$connectionAllowed = (bool) ($connectionVerdict['allowed'] ?? false);
		$connectionReasons = $connectionVerdict['reasons'] ?? [];
		$connectionCountry = $connectionVerdict['country'] ?? [];
		$connectionAsn = $connectionVerdict['asn'] ?? null;
		$connectionNetwork = $connectionVerdict['network'] ?? [];
		$connectionBad = $connectionVerdict['bad'] ?? [];
		$inspectCountry = $connection['cfCountry'] && preg_match('/^([A-Z]{2}|T1)$/', $connection['cfCountry'])
			? $connection['cfCountry']
			: null;
		$inspectUrl = auth()->user()?->hasPermission('ipguard') && filter_var($connection['ip'], FILTER_VALIDATE_IP) !== false
			? route('admin.ipguard.show', array_filter(['ip' => $connection['ip'], 'country' => $inspectCountry]))
			: null;
		$sourceLabel = fn (string $source): string => match ($source) {
			'flashproxy-lite' => __('admin.ipguard.source_flashproxy'),
			'tor' => __('admin.ipguard.source_tor'),
			default => $source,
		};
	@endphp

	<div class="dash-grid">
		<section class="panel">
			<div class="panel-head has-border">
				<div>
					<h2 class="panel-title">{{ __('admin.advanced.connection_title') }}</h2>
					<p class="panel-desc">{{ __('admin.advanced.connection_desc') }}</p>
				</div>
				<div class="panel-actions">
					@if ($connectionVerdict)
						<span class="badge {{ $connectionAllowed ? 'badge-success' : 'badge-danger' }}">
							{{ $connectionAllowed ? __('admin.ipguard.allowed') : __('admin.ipguard.denied') }}
						</span>
					@endif
					@if ($inspectUrl)
						<a class="btn btn-secondary btn-sm" href="{{ $inspectUrl }}">{{ __('admin.advanced.connection_inspect') }}</a>
					@endif
				</div>
			</div>
			<div class="panel-body pt">
				<dl class="kv-list">
					<dt>{{ __('admin.advanced.connection_ip') }}</dt>
					<dd>
						<span class="mono">{{ $connection['ip'] }}</span>
						<span class="cell-sub">
							· {{ $connection['source'] ? __('admin.advanced.connection_source', ['source' => $connection['source']]) : __('admin.advanced.connection_direct') }}
						</span>
					</dd>

					<dt>CF-Connecting-IP</dt>
					<dd>
						@if ($connection['cfConnectingIp'])
							<span class="mono">{{ $connection['cfConnectingIp'] }}</span>
						@else
							<span class="cell-sub">{{ __('admin.advanced.connection_not_sent') }}</span>
						@endif
					</dd>

					<dt>CF-IPCountry</dt>
					<dd>
						@if ($connection['cfCountry'])
							<span class="mono">{{ $connection['cfCountry'] }}</span>
							@if ($connectionVerdict)
								· <span class="badge {{ ! empty($connectionCountry['allowed']) ? 'badge-success' : 'badge-danger' }} badge-no-dot">
									{{ ! empty($connectionCountry['allowed']) ? __('admin.ipguard.country_allowed') : __('admin.ipguard.denied') }}
								</span>
							@endif
						@else
							<span class="cell-sub">{{ __('admin.advanced.connection_not_sent') }}</span>
						@endif
					</dd>

					<dt>{{ __('admin.advanced.connection_remote') }}</dt>
					<dd>
						@if ($connection['remoteIp'])
							<span class="mono">{{ $connection['remoteIp'] }}</span>
						@else
							<span class="cell-sub">{{ __('admin.advanced.connection_not_sent') }}</span>
						@endif
					</dd>

					@if ($connectionVerdict)
						<dt>{{ __('admin.ipguard.db_country') }}</dt>
						<dd>
							@if (! empty($connectionCountry['db']))
								<span class="mono">{{ $connectionCountry['db'] }}</span>
								@if (! empty($connectionCountry['dbName']))
									· {{ $connectionCountry['dbName'] }}
								@endif
							@else
								<span class="cell-sub">{{ __('admin.ipguard.none') }}</span>
							@endif
						</dd>

						<dt>{{ __('admin.ipguard.asn_info') }}</dt>
						<dd>
							@if ($connectionAsn)
								<span class="mono">AS{{ $connectionAsn['asn'] }}</span>
								· {{ $connectionAsn['org'] ?: $connectionAsn['name'] ?: __('admin.ipguard.no_asn') }}
								@if (! empty($connectionAsn['domain']))
									· <span class="mono">{{ $connectionAsn['domain'] }}</span>
								@endif
							@else
								<span class="cell-sub">{{ __('admin.ipguard.no_asn') }}</span>
							@endif
						</dd>

						<dt>{{ __('admin.ipguard.network') }}</dt>
						<dd>
							<div class="reason-list">
								@if (! empty($connectionNetwork['private']))
									<span class="badge badge-success badge-no-dot">{{ __('admin.ipguard.private_network') }}</span>
								@endif
								@if (! empty($connectionNetwork['trustedCidr']))
									<span class="badge badge-info badge-no-dot mono">{{ __('admin.ipguard.trusted_cidr') }}: {{ $connectionNetwork['trustedCidr'] }}</span>
								@endif
								@if (! empty($connectionNetwork['trustedAsn']))
									<span class="badge badge-info badge-no-dot mono">{{ __('admin.ipguard.trusted_asn') }}: AS{{ $connectionNetwork['trustedAsn'] }}</span>
								@endif
								@unless (! empty($connectionNetwork['private']) || ! empty($connectionNetwork['trustedCidr']) || ! empty($connectionNetwork['trustedAsn']))
									<span class="badge badge-muted badge-no-dot">{{ __('admin.ipguard.public_network') }}</span>
								@endunless
							</div>
						</dd>

						<dt>{{ __('admin.ipguard.bad_sources') }}</dt>
						<dd>
							<div class="reason-list">
								@forelse ($connectionBad as $source)
									<span class="badge {{ $source === 'tor' ? 'badge-danger' : 'badge-warning' }} badge-no-dot">{{ $sourceLabel((string) $source) }}</span>
								@empty
									<span class="cell-sub">{{ __('admin.ipguard.none') }}</span>
								@endforelse
							</div>
						</dd>

						<dt>{{ __('admin.ipguard.tor_seen_flag') }}</dt>
						<dd>
							<span class="badge {{ ! empty($connectionVerdict['torSeen']) ? 'badge-danger' : 'badge-muted' }} badge-no-dot">
								{{ ! empty($connectionVerdict['torSeen']) ? __('admin.ipguard.yes') : __('admin.ipguard.no') }}
							</span>
						</dd>

						<dt>{{ __('admin.ipguard.reasons') }}</dt>
						<dd>
							<div class="reason-list">
								@forelse ($connectionReasons as $reason)
									<span class="badge badge-muted badge-no-dot mono">{{ $reason }}</span>
								@empty
									<span class="cell-sub">{{ __('admin.ipguard.none') }}</span>
								@endforelse
							</div>
						</dd>
					@endif
				</dl>
				@if ($connectionError)
					<div class="alert alert-error" role="alert" style="margin-top: 12px">{{ $connectionError }}</div>
				@endif
			</div>
			<div class="panel-foot">
				<span>{{ __('admin.advanced.connection_foot') }}</span>
				@if ($inspectUrl)
					<a href="{{ $inspectUrl }}">
						{{ __('admin.advanced.connection_inspect') }}
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
					</a>
				@endif
			</div>
		</section>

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
