@extends('admin.advanced.layouts.app')

@section('title', __('admin.crowdsec.title'))
@section('heading', __('admin.crowdsec.title'))
@section('subheading', __('admin.crowdsec.subheading'))

@section('actions')
	<form method="GET" action="{{ route('admin.crowdsec.index') }}" class="filter-bar">
		<input class="input" type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('admin.crowdsec.search_placeholder') }}" dir="auto" aria-label="{{ __('admin.crowdsec.search_placeholder') }}" style="width: 220px">
		<button type="submit" class="btn btn-primary btn-sm">{{ __('admin.crowdsec.apply') }}</button>
		@if ($filters['q'] !== '')
			<a class="btn btn-ghost btn-sm" href="{{ route('admin.crowdsec.index') }}">{{ __('admin.crowdsec.reset') }}</a>
		@endif
	</form>
	<a class="btn btn-secondary btn-sm" href="{{ route('admin.crowdsec.index', $filters) }}">{{ __('admin.crowdsec.refresh') }}</a>
@endsection

@section('content')
	@php
		$online = $decisions !== null;
		$formatTime = function (string $iso): string {
			$ts = strtotime($iso);
			return $ts !== false ? gmdate('Y-m-d H:i:s', $ts).' UTC' : $iso;
		};
	@endphp

	<div class="stat-grid">
		<article class="kpi">
			<div class="kpi-head">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M12 8v4"/><path d="M12 16h.01"/>
				</svg>
				<span class="kpi-label">{{ __('admin.crowdsec.stats.status') }}</span>
				<span class="kpi-scope">CrowdSec LAPI</span>
			</div>
			<div class="kpi-body">
				<div class="kpi-value">{{ $online ? __('admin.crowdsec.stats.online') : __('admin.crowdsec.stats.offline') }}</div>
				<p class="kpi-note">{{ __('admin.crowdsec.stats.lapi_url') }}: <span class="mono">{{ config('crowdsec.url') ?: '—' }}</span></p>
			</div>
			<div class="kpi-visual">
				<div class="meter" role="progressbar" aria-valuenow="{{ $online ? 100 : 0 }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('admin.crowdsec.stats.status') }}">
					<span class="meter-fill {{ $online ? 'is-success' : 'is-danger' }}" style="width: {{ $online ? 100 : 0 }}%"></span>
				</div>
			</div>
			<div class="kpi-foot">
				<span>{{ __('admin.crowdsec.stats.status_note') }}</span>
			</div>
		</article>

		<article class="kpi">
			<div class="kpi-head">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<circle cx="12" cy="12" r="10"/><path d="m4.93 4.93 14.14 14.14"/>
				</svg>
				<span class="kpi-label">{{ __('admin.crowdsec.stats.decisions') }}</span>
				<span class="kpi-scope">{{ __('admin.dashboard.live') }}</span>
			</div>
			<div class="kpi-body">
				<div class="kpi-value">{{ $decisions !== null ? number_format(count($decisions)) : '—' }}</div>
				<p class="kpi-note">{{ __('admin.crowdsec.stats.decisions_note') }}</p>
			</div>
			<div class="kpi-visual">
				<div class="meter" role="progressbar" aria-valuenow="{{ $decisions !== null && count($decisions) > 0 ? 100 : 0 }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('admin.crowdsec.stats.decisions') }}">
					<span class="meter-fill {{ $decisions !== null && count($decisions) > 0 ? 'is-danger' : '' }}" style="width: {{ $decisions !== null && count($decisions) > 0 ? 100 : 0 }}%"></span>
				</div>
			</div>
			<div class="kpi-foot">
				<span>{{ __('admin.crowdsec.stats.decisions_foot') }}</span>
			</div>
		</article>

		<article class="kpi">
			<div class="kpi-head">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<path d="M10.268 21a2 2 0 0 0 3.464 0"/><path d="M3.262 15.326A1 1 0 0 0 4 17h16a1 1 0 0 0 .74-1.673C19.41 13.956 18 12.499 18 8A6 6 0 0 0 6 8c0 4.499-1.411 5.956-2.738 7.326"/>
				</svg>
				<span class="kpi-label">{{ __('admin.crowdsec.stats.alerts') }}</span>
				<span class="kpi-scope">{{ __('admin.crowdsec.stats.alerts_scope') }}</span>
			</div>
			<div class="kpi-body">
				<div class="kpi-value">{{ $alerts !== null ? number_format(count($alerts)) : '—' }}</div>
				<p class="kpi-note">{{ __('admin.crowdsec.stats.alerts_note') }}</p>
			</div>
			<div class="kpi-visual">
				<div class="meter" role="progressbar" aria-valuenow="{{ $alerts !== null && count($alerts) > 0 ? 100 : 0 }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('admin.crowdsec.stats.alerts') }}">
					<span class="meter-fill {{ $alerts !== null && count($alerts) > 0 ? 'is-warning' : '' }}" style="width: {{ $alerts !== null && count($alerts) > 0 ? 100 : 0 }}%"></span>
				</div>
			</div>
			<div class="kpi-foot">
				<span>{{ __('admin.crowdsec.stats.alerts_foot') }}</span>
			</div>
		</article>
	</div>

	<section class="panel">
		<div class="panel-head has-border">
			<div>
				<h2 class="panel-title">{{ __('admin.crowdsec.decisions_title') }}</h2>
				<p class="panel-desc">{{ __('admin.crowdsec.decisions_desc') }}</p>
			</div>
		</div>
		@if ($decisionsError)
			<div class="panel-body">
				<div class="alert alert-error" role="alert">{{ $decisionsError }}</div>
			</div>
		@else
			<div class="panel-body flush">
				<div class="table-wrap">
					<table class="data-table">
						<thead>
							<tr>
								<th>{{ __('admin.crowdsec.table.value') }}</th>
								<th>{{ __('admin.crowdsec.table.type') }}</th>
								<th>{{ __('admin.crowdsec.table.scope') }}</th>
								<th>{{ __('admin.crowdsec.table.origin') }}</th>
								<th>{{ __('admin.crowdsec.table.scenario') }}</th>
								<th>{{ __('admin.crowdsec.table.duration') }}</th>
							</tr>
						</thead>
						<tbody>
							@forelse ($decisions as $decision)
								<tr>
									<td class="cell-main">
										<span class="mono">{{ $decision['value'] }}</span>
									</td>
									<td><span class="badge badge-danger badge-no-dot">{{ $decision['type'] }}</span></td>
									<td class="cell-sub">{{ $decision['scope'] }}</td>
									<td class="cell-sub">{{ $decision['origin'] ?: '—' }}</td>
									<td class="cell-sub">{{ $decision['scenario'] ?: '—' }}</td>
									<td class="cell-sub">{{ $decision['duration'] ?: '—' }}</td>
								</tr>
							@empty
								<tr class="is-empty">
									<td colspan="6">
										<div class="cell-main">{{ __('admin.crowdsec.decisions_empty') }}</div>
										<div class="cell-sub">{{ __('admin.crowdsec.decisions_empty_help') }}</div>
									</td>
								</tr>
							@endforelse
						</tbody>
					</table>
				</div>
			</div>
		@endif
	</section>

	<section class="panel" style="margin-top: 16px">
		<div class="panel-head has-border">
			<div>
				<h2 class="panel-title">{{ __('admin.crowdsec.alerts_title') }}</h2>
				<p class="panel-desc">{{ __('admin.crowdsec.alerts_desc') }}</p>
			</div>
		</div>
		@if ($alertsError)
			<div class="panel-body">
				<div class="alert alert-error" role="alert">{{ $alertsError }}</div>
			</div>
		@else
			<div class="panel-body flush">
				<div class="table-wrap">
					<table class="data-table">
						<thead>
							<tr>
								<th>{{ __('admin.crowdsec.table.time') }}</th>
								<th>{{ __('admin.crowdsec.table.source_ip') }}</th>
								<th>{{ __('admin.crowdsec.table.scenario') }}</th>
								<th>{{ __('admin.crowdsec.table.message') }}</th>
								<th>{{ __('admin.crowdsec.table.events') }}</th>
								<th>{{ __('admin.crowdsec.table.decisions') }}</th>
							</tr>
						</thead>
						<tbody>
							@forelse ($alerts as $alert)
								<tr>
									<td class="cell-sub">{{ $formatTime($alert['createdAt']) }}</td>
									<td>
										@if ($alert['sourceIp'] !== '' && filter_var($alert['sourceIp'], FILTER_VALIDATE_IP) !== false && auth()->user()?->hasPermission('ipguard'))
											<a class="ip-link" href="{{ route('admin.ipguard.show', ['ip' => $alert['sourceIp']]) }}">{{ $alert['sourceIp'] }}</a>
										@else
											<span class="mono">{{ $alert['sourceIp'] ?: '—' }}</span>
										@endif
									</td>
									<td>
										<div class="cell-main">{{ $alert['scenario'] ?: '—' }}</div>
										<div class="cell-sub">{{ $alert['kind'] ?: '' }}@if ($alert['simulated']) · {{ __('admin.crowdsec.simulated') }}@endif</div>
										@if (! empty($alert['meta']['score_reasons']))
											<div class="cell-sub mono">{{ $alert['meta']['score_reasons'] }}</div>
										@endif
									</td>
									<td class="cell-sub">{{ $alert['message'] ?: '—' }}</td>
									<td class="cell-main">{{ $alert['eventsCount'] }}</td>
									<td>
										@if (! empty($alert['decisions']))
											<div class="reason-list">
												@foreach ($alert['decisions'] as $decision)
													<span class="badge badge-danger badge-no-dot mono">{{ $decision['value'] }} · {{ $decision['type'] }}</span>
												@endforeach
											</div>
										@else
											<span class="cell-sub">{{ __('admin.crowdsec.no_decisions') }}</span>
										@endif
									</td>
								</tr>
							@empty
								<tr class="is-empty">
									<td colspan="6">
										<div class="cell-main">{{ __('admin.crowdsec.alerts_empty') }}</div>
										<div class="cell-sub">{{ __('admin.crowdsec.alerts_empty_help') }}</div>
									</td>
								</tr>
							@endforelse
						</tbody>
					</table>
				</div>
			</div>
		@endif
	</section>
@endsection
